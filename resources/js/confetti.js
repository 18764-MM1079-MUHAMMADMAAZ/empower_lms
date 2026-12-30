/**
 * Confetti over the whole page, once, when a passed quiz has completed a course (see take-quiz). Only decoration: the
 * page says the same in words, nothing can be clicked by it, and it stays away for people who asked for less motion.
 */
const LASTS = 3500;
const COLORS = ['navy', 'accent', 'success', 'warning-mark'];

const piece = (width, height, side, colors) => {
    // Two bursts, from the lower left and the lower right, towards the middle.
    const angle = (Math.PI / 180) * (50 + Math.random() * 35);
    const speed = height * (0.9 + Math.random() * 0.9);

    return {
        x: side < 0 ? 0 : width,
        y: height * 0.85,
        speedX: -side * Math.cos(angle) * speed * Math.min(1.2, width / height),
        speedY: -Math.sin(angle) * speed,
        size: 6 + Math.random() * 6,
        turn: Math.random() * Math.PI,
        turning: (Math.random() - 0.5) * 12,
        color: colors[Math.floor(Math.random() * colors.length)],
    };
};

function celebrate() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || document.querySelector('[data-confetti]') !== null) {
        return;
    }

    const canvas = document.createElement('canvas');
    canvas.dataset.confetti = '';
    canvas.setAttribute('aria-hidden', 'true');
    canvas.className = 'pointer-events-none fixed inset-0 z-50 size-full print:hidden';
    document.body.append(canvas);

    const [width, height, scale] = [window.innerWidth, window.innerHeight, Math.min(2, window.devicePixelRatio || 1)];
    [canvas.width, canvas.height] = [width * scale, height * scale];
    const pen = canvas.getContext('2d');
    const style = getComputedStyle(document.documentElement);
    const colors = COLORS.map((name) => style.getPropertyValue(`--color-${name}`).trim());
    const pieces = Array.from({ length: width < 640 ? 90 : 180 }, (_, index) => piece(width, height, index % 2 ? 1 : -1, colors));
    let [begin, last] = [null, null];

    const draw = (now) => {
        begin ??= now;
        // After a pause, for example in another tab, it goes on instead of jumping.
        const step = Math.min(0.04, (now - (last ?? now)) / 1000);
        last = now;

        // The canvas is gone when somebody has moved on to another page.
        if (now - begin > LASTS || !canvas.isConnected) {
            canvas.remove();

            return;
        }

        pen.setTransform(scale, 0, 0, scale, 0, 0);
        pen.clearRect(0, 0, width, height);
        pen.globalAlpha = Math.min(1, (LASTS - (now - begin)) / 800);

        for (const it of pieces) {
            it.speedY += height * 1.3 * step;
            it.speedX *= 1 - 0.9 * step;
            it.x += it.speedX * step;
            it.y += it.speedY * step;
            it.turn += it.turning * step;
            pen.setTransform(scale * Math.cos(it.turn), scale * Math.sin(it.turn), -scale * Math.sin(it.turn), scale * Math.cos(it.turn), it.x * scale, it.y * scale);
            pen.fillStyle = it.color;
            pen.fillRect(-it.size / 2, -it.size / 4, it.size, it.size / 2);
        }

        requestAnimationFrame(draw);
    };

    requestAnimationFrame(draw);
}

window.addEventListener('course-passed', celebrate);
