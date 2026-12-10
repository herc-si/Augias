import { Controller } from '@hotwired/stimulus';

type StepStatus = 'running' | 'done' | 'failed';

interface StepError {
    message?: string;
}

/**
 * Runs the installation steps one after the other, each through a
 * server-sent event stream, and shows their output. Was an inline script:
 * the CSP refuses those. Icons come from <template> targets, so the markup
 * stays in Twig.
 */
export default class InstallationRun extends Controller<HTMLElement> {
    static targets = ['iconDone', 'iconFailed', 'iconUp', 'iconDown'];

    static values = {
        url: String,
        steps: Array,
        installing: String,
        viewLogs: String,
        hideLogs: String,
        connectionLost: String,
    };

    declare readonly iconDoneTarget: HTMLTemplateElement;

    declare readonly iconFailedTarget: HTMLTemplateElement;

    declare readonly iconUpTarget: HTMLTemplateElement;

    declare readonly iconDownTarget: HTMLTemplateElement;

    declare urlValue: string;

    declare stepsValue: string[];

    declare installingValue: string;

    declare viewLogsValue: string;

    declare hideLogsValue: string;

    declare connectionLostValue: string;

    private currentStep = 0;

    private progressBar: HTMLElement | null = null;

    private progressText: HTMLElement | null = null;

    private currentStepText: HTMLElement | null = null;

    private nextBtn: HTMLButtonElement | null = null;

    private originalBtnText = '';

    private readonly onShown = (event: Event): void => this.toggleLabel(event, true);

    private readonly onHidden = (event: Event): void => this.toggleLabel(event, false);

    connect(): void {
        this.progressBar = this.element.querySelector<HTMLElement>('#installation-progress .progress-bar');
        this.progressText = this.progressBar?.querySelector('span') ?? null;
        this.currentStepText = document.querySelector<HTMLElement>('#current_step_text');
        this.nextBtn = document.querySelector<HTMLButtonElement>('#installation_navigator_next');

        if (this.nextBtn) {
            this.nextBtn.classList.add('disabled');
            this.originalBtnText = this.nextBtn.innerHTML;
            this.nextBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-2" role="status"></span> ${this.escape(this.installingValue)}`;
            this.nextBtn.disabled = true;
        }

        document.addEventListener('shown.bs.collapse', this.onShown);
        document.addEventListener('hidden.bs.collapse', this.onHidden);

        this.runStep(this.currentStep);
    }

    disconnect(): void {
        document.removeEventListener('shown.bs.collapse', this.onShown);
        document.removeEventListener('hidden.bs.collapse', this.onHidden);
    }

    retry({ params }: { params: { step: string } }): void {
        const index = this.stepsValue.indexOf(params.step);

        if (index === -1) {
            return;
        }

        this.progressBar?.classList.add('progress-bar-striped', 'progress-bar-animated');
        this.progressBar?.classList.remove('bg-danger', 'bg-success');

        this.executeStep(params.step, index);
    }

    private runStep(index: number): void {
        if (index >= this.stepsValue.length) {
            if (this.nextBtn) {
                this.nextBtn.classList.remove('disabled');
                this.nextBtn.innerHTML = this.originalBtnText;
                this.nextBtn.disabled = false;
            }

            if (this.progressBar) {
                this.progressBar.style.width = '100%';
                this.progressBar.setAttribute('aria-valuenow', '100');
                this.progressBar.classList.remove('progress-bar-striped', 'progress-bar-animated');
                this.progressBar.classList.add('bg-success');
            }

            if (this.progressText) {
                this.progressText.textContent = '100%';
            }

            return;
        }

        this.executeStep(this.stepsValue[index], index);
    }

    private executeStep(stepId: string, index: number): void {
        const stepCard = document.querySelector<HTMLElement>(`#step-${stepId}-card`);
        const outputCollapse = document.querySelector<HTMLElement>(`#step-${stepId}-output`);
        const outputContent = document.querySelector<HTMLElement>(`#step-${stepId}-output-content`);
        const toggleBtn = document.querySelector<HTMLElement>(`#step-${stepId}-toggle`);
        const retryBtn = document.querySelector<HTMLElement>(`#step-${stepId}-retry`);

        if (!stepCard || !outputCollapse || !outputContent || !toggleBtn || !retryBtn) {
            return;
        }

        outputContent.textContent = '';
        retryBtn.classList.add('d-none');
        this.currentStepText?.classList.remove('text-danger');

        this.updateStatus(stepId, 'running');
        stepCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

        const url = new URL(this.urlValue, window.location.href);
        url.searchParams.set('action', stepId);
        const eventSource = new EventSource(url.toString());

        const fail = (message: string): void => {
            this.updateStatus(stepId, 'failed');

            if (toggleBtn.classList.contains('d-none')) {
                toggleBtn.classList.remove('d-none');
            } else if (outputContent.textContent) {
                outputContent.textContent += '\n\n';
            }

            outputContent.textContent += `❌ ${message}`;

            if (!outputCollapse.classList.contains('show')) {
                outputCollapse.classList.add('show');
                this.setToggleLabel(toggleBtn, true);
            }

            const pre = outputContent.parentElement;
            if (pre) {
                pre.scrollTop = pre.scrollHeight;
            }

            retryBtn.classList.remove('d-none');
            this.progressBar?.classList.remove('progress-bar-striped', 'progress-bar-animated');
            this.progressBar?.classList.add('bg-danger');
            this.currentStepText?.classList.add('text-danger');
        };

        eventSource.addEventListener('message', (event: MessageEvent<string>) => {
            const message = event.data.trim();

            if (!message) {
                return;
            }

            toggleBtn.classList.remove('d-none');
            outputContent.textContent = outputContent.textContent ? `${outputContent.textContent}\n${message}` : message;

            if (outputCollapse.classList.contains('show')) {
                const pre = outputContent.parentElement;
                if (pre) {
                    pre.scrollTop = pre.scrollHeight;
                }
            }
        });

        eventSource.addEventListener('complete', (event: MessageEvent<string>) => {
            eventSource.close();
            const data = JSON.parse(event.data) as { status?: string };

            if (data.status === 'success') {
                this.updateStatus(stepId, 'done');
                this.updateProgress(index + 1);
                this.currentStep++;
                window.setTimeout(() => this.runStep(this.currentStep), 300);
            }
        });

        // A step that fails sends an "error" event with a JSON body; a lost
        // connection fires the same event without data.
        eventSource.addEventListener('error', (event: Event) => {
            eventSource.close();

            let error: StepError | null = null;
            if (event instanceof MessageEvent && typeof event.data === 'string') {
                try {
                    error = JSON.parse(event.data) as StepError;
                } catch {
                    error = null;
                }
            }

            fail(error?.message ?? this.connectionLostValue);
        });
    }

    private updateStatus(stepId: string, status: StepStatus): void {
        const statusElement = document.querySelector<HTMLElement>(`#step-${stepId}-status`);
        const card = document.querySelector<HTMLElement>(`#step-${stepId}-card`);

        if (!statusElement || !card) {
            return;
        }

        card.classList.remove('border-primary', 'border-success', 'border-danger');
        statusElement.replaceChildren();

        switch (status) {
            case 'running': {
                const spinner = document.createElement('span');
                spinner.className = 'text-primary spinner-border spinner-border-sm';
                spinner.setAttribute('role', 'status');
                statusElement.append(spinner);
                card.classList.add('border-primary');
                break;
            }
            case 'done':
                statusElement.append(this.iconDoneTarget.content.cloneNode(true));
                card.classList.add('border-success');
                break;
            case 'failed':
                statusElement.append(this.iconFailedTarget.content.cloneNode(true));
                card.classList.add('border-danger');
                break;
        }
    }

    private updateProgress(completedSteps: number): void {
        const progress = Math.round((completedSteps / this.stepsValue.length) * 100);

        if (this.progressBar) {
            this.progressBar.style.width = `${progress}%`;
            this.progressBar.setAttribute('aria-valuenow', String(progress));
        }

        if (this.progressText) {
            this.progressText.textContent = `${progress}%`;
        }
    }

    private toggleLabel(event: Event, shown: boolean): void {
        const target = event.target as HTMLElement | null;
        const match = target?.id.match(/^step-(.+)-output$/);

        if (!match) {
            return;
        }

        const toggleBtn = document.querySelector<HTMLElement>(`#step-${match[1]}-toggle`);
        if (toggleBtn) {
            this.setToggleLabel(toggleBtn, shown);
        }
    }

    private setToggleLabel(toggleBtn: HTMLElement, shown: boolean): void {
        const label = document.createElement('span');
        label.className = 'ms-1';
        label.textContent = shown ? this.hideLogsValue : this.viewLogsValue;

        toggleBtn.replaceChildren((shown ? this.iconUpTarget : this.iconDownTarget).content.cloneNode(true), label);
    }

    private escape(text: string): string {
        const span = document.createElement('span');
        span.textContent = text;

        return span.innerHTML;
    }
}
