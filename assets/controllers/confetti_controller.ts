import { Controller } from '@hotwired/stimulus';

interface Colour {
    front: string;
    back: string;
}

const CONFETTI_COUNT = 150;
const GRAVITY = 0.5;
const TERMINAL_VELOCITY = 5;
const DRAG = 0.075;
const COLOURS: Colour[] = [
    { front: '#206bc4', back: '#1a569d' },
    { front: '#4CAF50', back: '#45a049' },
    { front: '#d63939', back: '#bd3030' },
    { front: '#f59f00', back: '#dd8d00' },
    { front: '#4299e1', back: '#3182ce' },
];

const randomRange = (min: number, max: number): number => Math.random() * (max - min) + min;

class ConfettiPiece {
    x: number;

    y: number;

    private readonly w = randomRange(8, 16);

    private readonly h = randomRange(6, 12);

    private vx = randomRange(-4, 4);

    private vy = randomRange(-2, 0);

    private rotation = randomRange(0, 2 * Math.PI);

    private readonly rotationSpeed = randomRange(-0.2, 0.2);

    private readonly colour = COLOURS[Math.floor(randomRange(0, COLOURS.length))];

    private front = true;

    constructor(width: number, height: number) {
        this.x = randomRange(0, width);
        this.y = randomRange(-height, 0);
    }

    update(): void {
        this.vy = Math.min(this.vy + GRAVITY, TERMINAL_VELOCITY);
        this.vx *= 1 - DRAG;
        this.vy *= 1 - DRAG;
        this.x += this.vx;
        this.y += this.vy;
        this.rotation += this.rotationSpeed;

        if (Math.abs(this.vx) < 0.1) {
            this.front = !this.front;
        }
    }

    draw(ctx: CanvasRenderingContext2D): void {
        ctx.save();
        ctx.translate(this.x, this.y);
        ctx.rotate(this.rotation);
        ctx.scale(Math.cos(this.rotation * 2), 1);
        ctx.fillStyle = this.front ? this.colour.front : this.colour.back;
        ctx.fillRect(-this.w / 2, -this.h / 2, this.w, this.h);
        ctx.restore();
    }
}

/**
 * Confetti on the last installation step. Was an inline script: the CSP
 * refuses those.
 */
/* stimulusFetch: 'lazy' */
export default class Confetti extends Controller<HTMLCanvasElement> {
    private pieces: ConfettiPiece[] = [];

    private frame = 0;

    private readonly resize = (): void => {
        this.element.width = this.element.offsetWidth;
        this.element.height = this.element.offsetHeight;
    };

    connect(): void {
        const ctx = this.element.getContext('2d');

        if (!ctx) {
            return;
        }

        this.resize();
        window.addEventListener('resize', this.resize);

        this.pieces = Array.from({ length: CONFETTI_COUNT }, () => new ConfettiPiece(this.element.width, this.element.height));

        const render = (): void => {
            ctx.clearRect(0, 0, this.element.width, this.element.height);
            this.pieces = this.pieces.filter((piece) => {
                piece.update();
                piece.draw(ctx);

                return piece.y <= this.element.height + 20;
            });

            if (this.pieces.length > 0) {
                this.frame = requestAnimationFrame(render);
            }
        };

        render();
    }

    disconnect(): void {
        cancelAnimationFrame(this.frame);
        window.removeEventListener('resize', this.resize);
    }
}
