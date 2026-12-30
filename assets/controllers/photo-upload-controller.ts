import { Controller } from '@hotwired/stimulus';

/** What the server keeps, see PhotoReducer::FULL_SIDE. */
const MAX_SIDE = 1600;

const PREVIEW_SIDE = 144;

interface Photo {
    file: File;
    preview: HTMLCanvasElement | null;
}

/**
 * Gathers photographs, from the camera and from the gallery, until the form is
 * sent. Two fields, because a phone offers its gallery alone when a field takes
 * several pictures, and its camera when it takes one.
 *
 * Each is made smaller first: ten from a phone weigh 40 MB or more, too long to
 * send from a building site. The server draws them again anyway, so one that
 * cannot be reduced here is sent as it is.
 */
/* stimulusFetch: 'lazy' */
export default class PhotoUpload extends Controller<HTMLFormElement> {
    static targets = ['input', 'camera', 'previews', 'status', 'submit'];

    static values = {
        preparing: String,
        ready: String,
        remove: String,
    };

    declare readonly inputTarget: HTMLInputElement;

    declare readonly cameraTarget: HTMLElement;

    declare readonly previewsTarget: HTMLElement;

    declare readonly statusTarget: HTMLElement;

    declare readonly submitTarget: HTMLButtonElement;

    declare preparingValue: string;

    declare readyValue: string;

    declare removeValue: string;

    private photos: Photo[] = [];

    /** One choice after the other: a second may come while the first is reduced. */
    private queue: Promise<void> = Promise.resolve();

    private waiting = 0;

    connect(): void {
        // A computer would only open its files a second time.
        this.cameraTarget.classList.toggle('d-none', !window.matchMedia('(pointer: coarse)').matches);

        // Refused, the form comes back from its top: on a phone the reason was
        // below the screen, as if nothing had happened.
        this.element.querySelector('.invalid-feedback')?.scrollIntoView({ block: 'center' });
    }

    add(event: Event): void {
        const field = event.currentTarget as HTMLInputElement;
        const files = Array.from(field.files ?? []);

        if (field !== this.inputTarget) {
            // The same shot taken again has to count as a change.
            field.value = '';
        }

        this.waiting++;
        this.submitTarget.disabled = true;
        this.statusTarget.textContent = this.preparingValue;

        this.queue = this.queue.then(async () => {
            // One at a time: an opened photograph takes 50 MB of memory or more.
            for (const file of files) {
                this.photos.push(await this.reduce(file));
            }

            this.waiting--;
            this.show();
        });
    }

    private show(): void {
        const all = new DataTransfer();

        this.photos.forEach(({ file }) => all.items.add(file));
        this.inputTarget.files = all.files;
        this.previewsTarget.replaceChildren(...this.photos.map((photo) => this.preview(photo)));

        if (this.waiting > 0) {
            return;
        }

        this.submitTarget.disabled = false;
        this.statusTarget.textContent = this.photos.length > 0 ? this.readyValue.replace('%count%', String(this.photos.length)) : '';
    }

    private preview(photo: Photo): HTMLElement {
        const item = document.createElement('div');
        const button = document.createElement('button');

        item.className = 'intervention-preview';
        button.type = 'button';
        button.className = 'btn btn-sm btn-icon intervention-preview-remove';
        button.textContent = '×';
        button.title = this.removeValue;
        button.setAttribute('aria-label', `${this.removeValue} (${photo.file.name})`);
        button.addEventListener('click', () => {
            this.photos = this.photos.filter((other) => other !== photo);
            this.show();
        });

        if (photo.preview) {
            item.append(photo.preview);
        } else {
            item.append(photo.file.name);
        }

        item.append(button);

        return item;
    }

    private async reduce(file: File): Promise<Photo> {
        try {
            const picture = await createImageBitmap(file);
            const canvas = this.draw(picture, MAX_SIDE);
            const preview = this.draw(picture, PREVIEW_SIDE);

            picture.close();
            preview.className = 'intervention-thumbnail';

            const blob = await new Promise<Blob | null>((resolve) => {
                canvas.toBlob(resolve, 'image/jpeg', 0.88);
            });

            return {
                file: blob ? new File([blob], file.name.replace(/\.[^.]*$/, '') + '.jpg', { type: 'image/jpeg' }) : file,
                preview,
            };
        } catch {
            return { file, preview: null };
        }
    }

    private draw(picture: ImageBitmap, side: number): HTMLCanvasElement {
        const ratio = Math.min(1, side / Math.max(picture.width, picture.height));
        const canvas = document.createElement('canvas');

        canvas.width = Math.max(1, Math.round(picture.width * ratio));
        canvas.height = Math.max(1, Math.round(picture.height * ratio));

        const context = canvas.getContext('2d');

        if (!context) {
            throw new Error('No canvas to draw on.');
        }

        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(picture, 0, 0, canvas.width, canvas.height);

        return canvas;
    }
}
