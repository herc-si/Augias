/**
 * One company is open at a time, for every tab of the browser. Somebody who
 * looks after several opens one per tab all the same: what was then typed in
 * the first tab was saved in the company of the second, without a word
 * (trial of 27/12/2026).
 *
 * Each page therefore knows the company it is for. Once another tab opens
 * another one, it says so and offers to come back, keeping what was typed;
 * and everything it sends names its company, which the server checks
 * (OpenCompanyListener).
 */
const KEY = 'augias-open-company';
const HEADER = 'X-Augias-Company';
const FIELD = '_open_company';

const isWrite = (method: string): boolean => !['GET', 'HEAD', 'OPTIONS'].includes(method.toUpperCase());

export const watchOpenCompany = (): void => {
    const dialog = document.querySelector<HTMLDialogElement>('dialog[data-open-company]');
    const company = dialog?.dataset.openCompany;

    if (!dialog || !company) {
        return;
    }

    const send = window.fetch.bind(window);
    let settled: (() => void)[] = [];

    const remember = (): void => {
        try {
            window.localStorage.setItem(KEY, company);
        } catch {
            // Refused by the browser: the server still checks.
        }
    };

    const opened = (): string => {
        try {
            return window.localStorage.getItem(KEY) ?? company;
        } catch {
            return company;
        }
    };

    const ask = (): void => {
        if (!dialog.open) {
            dialog.showModal();
        }
    };

    const check = (): void => {
        if (opened() !== company) {
            ask();
        } else if (dialog.open && settled.length === 0) {
            dialog.close();
        }
    };

    remember();

    window.addEventListener('storage', (event) => {
        if (event.key === KEY) {
            check();
        }
    });
    // Shown again by the back button, as it was left.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            check();
        }
    });

    // The question is answered, not closed.
    dialog.addEventListener('cancel', (event) => event.preventDefault());

    dialog.querySelector('[data-open-company-stay]')?.addEventListener('click', async () => {
        const answer = await send(dialog.dataset.openCompanySwitch ?? '', { redirect: 'manual' }).catch(() => null);

        // The switch answers with a redirection, which is not followed here.
        if (answer?.type !== 'opaqueredirect') {
            window.location.reload();

            return;
        }

        remember();
        dialog.close();
        settled.forEach((resume) => resume());
        settled = [];
    });

    dialog.querySelector('[data-open-company-leave]')?.addEventListener('click', () => {
        window.location.assign(dialog.dataset.openCompanyHome ?? '/');
    });

    document.addEventListener('formdata', (event) => {
        const form = event.target;

        if (form instanceof HTMLFormElement && isWrite(form.method) && new URL(form.action, window.location.href).origin === window.location.origin) {
            event.formData.set(FIELD, company);
        }
    });

    window.fetch = async (input: RequestInfo | URL, init?: RequestInit): Promise<Response> => {
        const request = input instanceof Request ? input : null;
        const url = new URL(request ? request.url : input.toString(), window.location.href);

        if (url.origin !== window.location.origin || !isWrite(init?.method ?? request?.method ?? 'GET')) {
            return send(input, init);
        }

        const headers = new Headers(init?.headers ?? request?.headers);
        headers.set(HEADER, company);

        const attempt = (): Promise<Response> => send(request ? request.clone() : input, { ...init, headers });
        const answer = await attempt();

        if (answer.status !== 409 || !answer.headers.has(HEADER)) {
            return answer;
        }

        // Refused for that reason alone: sent again once back on this company.
        await new Promise<void>((resolve) => {
            settled.push(resolve);
            ask();
        });

        return attempt();
    };
};
