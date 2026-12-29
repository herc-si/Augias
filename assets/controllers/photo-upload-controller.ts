import { Controller } from '@hotwired/stimulus';

/** What the server keeps, see PhotoReducer::FULL_SIDE. */
const MAX_SIDE = 1600;

/**
 * Makes photographs smaller before they are sent: ten from a phone weigh 40 MB
 * or more, too long to send from a building site. The server draws them again
 * anyway, so one that cannot be reduced here is sent as it is.
 */
/* stimulusFetch: 'lazy' */
export default class PhotoUpload extends Controller<HTMLFormElement> {
    static targets = ['input', 'status', 'submit'];

    static values = {
        preparing: String,
        ready: String,
    };

    declare readonly inputTarget: HTMLInputElement;

    declare readonly statusTarget: HTMLElement;

    declare readonly submitTarget: HTMLButtonElement;

    declare preparingValue: string;

    declare readyValue: string;

    /** Only the last choice counts, if the files change while some are reduced. */
    private run = 0;

    async reduce(): Promise<void> {
        const run = ++this.run;
        const files = Array.from(this.inputTarget.files ?? []);

        if (files.length === 0) {
            this.statusTarget.textContent = '';
            this.submitTarget.disabled = false;

            return;
        }

        this.submitTarget.disabled = true;
        this.statusTarget.textContent = this.preparingValue;

        const reduced = new DataTransfer();

        // One at a time: an opened photograph takes 50 MB of memory or more.
        for (const file of files) {
            const smaller = await this.smaller(file);

            if (run !== this.run) {
                return;
            }

            reduced.items.add(smaller);
        }

        this.inputTarget.files = reduced.files;
        this.submitTarget.disabled = false;
        this.statusTarget.textContent = this.readyValue.replace('%count%', String(files.length));
    }

    private async smaller(file: File): Promise<File> {
        try {
            const picture = await createImageBitmap(file);
            const ratio = Math.min(1, MAX_SIDE / Math.max(picture.width, picture.height));
            const canvas = document.createElement('canvas');

            canvas.width = Math.max(1, Math.round(picture.width * ratio));
            canvas.height = Math.max(1, Math.round(picture.height * ratio));

            const context = canvas.getContext('2d');

            if (!context) {
                return file;
            }

            context.fillStyle = '#fff';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.drawImage(picture, 0, 0, canvas.width, canvas.height);
            picture.close();

            const blob = await new Promise<Blob | null>((resolve) => {
                canvas.toBlob(resolve, 'image/jpeg', 0.88);
            });

            return blob ? new File([blob], file.name.replace(/\.[^.]*$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
        } catch {
            return file;
        }
    }
}
