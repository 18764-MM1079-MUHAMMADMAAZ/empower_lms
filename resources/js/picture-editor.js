// Cuts and adjusts a picture in the browser: <livewire:course-image>. The canvas has the size of the
// result, so what is on the screen is what is saved. The server checks the files and keeps the picture
// as it was chosen, with the edits, so that it can be cut again later.
const PLAIN = { turn: 0, isFlipped: false, isWhole: false, angle: 0, zoom: 1, x: 0, y: 0, brightness: 0, contrast: 0, saturation: 0 };
const TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const [MOST_MB, MOST_SENT_MB, LONGEST] = [25, 5, 2000];

const between = (value, min, max) => Math.min(max, Math.max(min, value));

const open = (url) => new Promise((resolve, reject) => {
    const image = new Image();
    image.onload = () => resolve(image);
    image.onerror = reject;
    image.src = url;
});

const canvasOf = (width, height) => Object.assign(document.createElement('canvas'), { width, height });

/** As JPEG, a little plainer when it would be too large to send. */
const jpeg = async (canvas) => {
    for (const quality of [0.9, 0.8, 0.6]) {
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));

        if (blob !== null && blob.size < MOST_SENT_MB * 1024 * 1024) { return blob }
    }

    throw new Error('too large');
};

document.addEventListener('alpine:init', () => window.Alpine.data('pictureEditor', () => {
    // Not in the state of Alpine: the canvas does not draw what Alpine wraps.
    let image = null;
    // Taken once: inside the dialog, which is a component of its own, $root and $refs are those of the dialog.
    let root = null;
    let canvas = null;
    let isNew = false;
    let frame = null;
    let thirds = null;
    // Of several pictures that are opened quickly, only the last one counts.
    let opened = 0;
    const fingers = new Map();

    return {
        edits: { ...PLAIN },
        hasPicture: false,
        isLoading: false,
        isSaving: false,
        isOver: false,
        isMoving: false,
        maxZoom: 1,
        problem: '',

        init() {
            root = this.$root;
            canvas = root.querySelector('canvas');
            this.$watch('edits', () => this.fit());
        },

        destroy() {
            cancelAnimationFrame(frame);
            clearTimeout(thirds);
        },

        async openEditor() {
            const { original, edits } = root.dataset;
            [image, isNew, this.hasPicture, this.problem] = [null, false, false, ''];
            this.$dispatch('open-modal', { name: 'course-image' });

            if (original !== '') {
                await this.load(() => open(original), { ...PLAIN, ...JSON.parse(edits) }, false);
            }
        },

        async pick(file) {
            if (! file) { return }

            this.problem = '';

            if (! TYPES.includes(file.type)) { return this.refuse('This kind of file cannot be used. Please choose JPG, PNG or WebP.') }
            if (file.size > MOST_MB * 1024 * 1024) { return this.refuse(`This picture is too large. The limit is ${MOST_MB} MB.`) }

            await this.load(async () => {
                const url = URL.createObjectURL(file);

                try {
                    return this.prepare(await open(url));
                } finally {
                    URL.revokeObjectURL(url);
                }
            }, { ...PLAIN }, true);
        },

        async load(get, edits, isChosen) {
            const turn = ++opened;
            this.isLoading = true;

            try {
                const found = await get();

                if (turn !== opened || found === null) { return }

                [image, isNew, this.hasPicture] = [found, isChosen, true];
                this.edits = edits;
                this.fit();
            } catch {
                if (turn === opened) { this.refuse('This picture cannot be opened. Please choose another one.') }
            } finally {
                if (turn === opened) { this.isLoading = false }
            }
        },

        // Upright, not larger than needed, and without what the camera wrote into the file, such as the place.
        prepare(photo) {
            const [long, short] = root.dataset.smallest.split(',').map(Number);
            const [width, height] = [photo.naturalWidth, photo.naturalHeight];

            if (Math.max(width, height) < long || Math.min(width, height) < short) {
                this.refuse(`This picture is too small (${width} by ${height}). It must be at least ${long} by ${short} pixels.`);

                return null;
            }

            // A very long and narrow one keeps the height that the server asks for.
            const scale = Math.min(1, Math.max(LONGEST / Math.max(width, height), short / Math.min(width, height)));
            const copy = canvasOf(Math.round(width * scale), Math.round(height * scale));
            const pen = copy.getContext('2d');
            pen.imageSmoothingQuality = 'high';
            pen.fillStyle = '#fff';
            pen.fillRect(0, 0, copy.width, copy.height);
            pen.drawImage(photo, 0, 0, copy.width, copy.height);

            return copy;
        },

        refuse(problem) {
            this.problem = problem;
        },

        /** How large the picture is drawn, and how far its middle may be from the middle of the frame. */
        measure() {
            const { width, height } = canvas;
            const isSideways = this.edits.turn % 2 === 1;
            const [w, h] = isSideways ? [image.height, image.width] : [image.width, image.height];
            const angle = this.edits.angle * Math.PI / 180;
            const [sin, cos] = [Math.abs(Math.sin(angle)), Math.cos(angle)];
            // The frame, seen from the straightened picture.
            const [needW, needH] = [width * cos + height * sin, width * sin + height * cos];
            const base = this.edits.isWhole ? Math.min(width / w, height / h) : Math.max(needW / w, needH / h);
            const scale = base * this.edits.zoom;

            return { w, h, angle, base, scale, farX: Math.max(0, (1 - needW / scale / w) / 2), farY: Math.max(0, (1 - needH / scale / h) / 2) };
        },

        /** Keeps the frame full, and then draws. */
        fit() {
            if (image === null) { return }

            const edits = this.edits;
            // Closer than this, the picture would look blurred.
            const smallest = Number(root.dataset.smallest.split(',')[0]);
            this.maxZoom = between(Math.floor(100 * canvas.width / this.measure().base / smallest) / 100, 1, 5);
            edits.zoom = between(edits.zoom, 1, this.maxZoom);
            const { farX, farY } = this.measure();
            edits.x = between(edits.x, -farX, farX);
            edits.y = between(edits.y, -farY, farY);
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => this.draw());
        },

        draw() {
            const pen = canvas.getContext('2d', { willReadFrequently: true });
            const { w, h, angle, scale } = this.measure();
            pen.imageSmoothingQuality = 'high';
            pen.fillStyle = '#fff';
            pen.fillRect(0, 0, canvas.width, canvas.height);

            if (this.edits.isWhole) { this.fillSides(pen, Math.max(canvas.width / w, canvas.height / h)) }

            this.paint(pen, canvas, angle, scale, this.edits.x * w, this.edits.y * h);
            this.colour(pen, canvas);
        },

        // A soft copy behind the whole picture. Drawn very small and then large, because Safari cannot blur.
        fillSides(pen, scale) {
            const [small, middle] = [canvasOf(16, 9), canvasOf(128, 72)];
            this.paint(small.getContext('2d'), small, 0, scale * small.width / canvas.width, 0, 0);
            middle.getContext('2d').drawImage(small, 0, 0, middle.width, middle.height);
            // Larger than the frame, without the edge that fades out.
            pen.drawImage(middle, -canvas.width / 16, -canvas.height / 9, canvas.width * 9 / 8, canvas.height * 11 / 9);
        },

        /** The picture, with this point of it in the middle. */
        paint(pen, size, angle, scale, x, y) {
            const { turn, isFlipped } = this.edits;
            pen.translate(size.width / 2, size.height / 2);
            pen.rotate(angle);
            pen.scale(scale, scale);
            pen.translate(-x, -y);
            pen.scale(isFlipped ? -1 : 1, 1);
            pen.rotate(turn * Math.PI / 2);
            pen.drawImage(image, -image.width / 2, -image.height / 2);
            pen.setTransform(1, 0, 0, 1, 0, 0);
        },

        // By hand, because Safari has no filters for a canvas.
        colour(pen, { width, height }) {
            const { brightness, contrast, saturation } = this.edits;

            if (brightness === 0 && contrast === 0 && saturation === 0) { return }

            const pixels = pen.getImageData(0, 0, width, height);
            const data = pixels.data;
            const light = Uint8ClampedArray.from({ length: 256 }, (_, value) => (value * (1 + brightness / 100) - 128) * (1 + contrast / 100) + 128);
            const strength = 1 + saturation / 100;

            for (let i = 0; i < data.length; i += 4) {
                const [red, green, blue] = [light[data[i]], light[data[i + 1]], light[data[i + 2]]];
                const grey = 0.299 * red + 0.587 * green + 0.114 * blue;
                data[i] = grey + (red - grey) * strength;
                data[i + 1] = grey + (green - grey) * strength;
                data[i + 2] = grey + (blue - grey) * strength;
            }

            pen.putImageData(pixels, 0, 0);
        },

        /** By pixels of the result. */
        move(right, down) {
            const { w, h, angle, scale } = this.measure();
            const [sin, cos] = [Math.sin(angle), Math.cos(angle)];
            this.edits.x -= (right * cos + down * sin) / scale / w;
            this.edits.y -= (down * cos - right * sin) / scale / h;
        },

        zoomBy(factor) {
            this.edits.zoom = between(this.edits.zoom * factor, 1, this.maxZoom);
            this.showThirds();
        },

        turn(quarters) {
            const { isFlipped, turn, x, y } = this.edits;
            this.edits.turn = (turn + (isFlipped ? -quarters : quarters) + 4) % 4;
            [this.edits.x, this.edits.y] = quarters === 1 ? [-y, x] : [y, -x];
        },

        mirror() {
            this.edits.isFlipped = ! this.edits.isFlipped;
            this.edits.x = -this.edits.x;
            this.edits.angle = -this.edits.angle;
        },

        reset() {
            this.edits = { ...PLAIN };
        },

        isUnchanged() {
            return Object.keys(PLAIN).every((name) => this.edits[name] === PLAIN[name]);
        },

        grab(event) {
            event.target.setPointerCapture(event.pointerId);
            fingers.set(event.pointerId, [event.clientX, event.clientY]);
            clearTimeout(thirds);
            this.isMoving = true;
        },

        drag(event) {
            if (! fingers.has(event.pointerId)) { return }

            const spread = () => {
                const [one, two] = [...fingers.values()];

                return Math.hypot(one[0] - two[0], one[1] - two[1]);
            };
            const [fromX, fromY] = fingers.get(event.pointerId);
            const before = fingers.size === 2 ? spread() : 0;
            fingers.set(event.pointerId, [event.clientX, event.clientY]);

            if (before > 0) { this.edits.zoom = between(this.edits.zoom * spread() / before, 1, this.maxZoom) }

            const size = canvas.width / canvas.getBoundingClientRect().width / fingers.size;
            this.move((event.clientX - fromX) * size, (event.clientY - fromY) * size);
        },

        release(event) {
            fingers.delete(event.pointerId);
            this.isMoving = fingers.size > 0;
        },

        key(event) {
            const step = event.shiftKey ? 100 : 20;
            const does = {
                ArrowLeft: () => this.move(-step, 0), ArrowRight: () => this.move(step, 0), ArrowUp: () => this.move(0, -step), ArrowDown: () => this.move(0, step),
                '+': () => this.zoomBy(1.06), '=': () => this.zoomBy(1.06), '-': () => this.zoomBy(1 / 1.06),
            }[event.key];

            if (does && ! event.ctrlKey && ! event.metaKey) {
                event.preventDefault();
                does();
                this.showThirds();
            }
        },

        showThirds() {
            this.isMoving = true;
            clearTimeout(thirds);
            thirds = setTimeout(() => { this.isMoving = false }, 600);
        },

        async store() {
            if (image === null || this.isSaving) { return }

            [this.isSaving, this.problem] = [true, ''];
            const edits = { ...this.edits };
            const send = (name, blob) => new Promise((resolve, reject) => this.$wire.upload(name, new File([blob], `${name}.jpg`, { type: 'image/jpeg' }), resolve, reject));

            try {
                cancelAnimationFrame(frame);
                this.draw();
                const picture = await jpeg(canvas);

                if (isNew) { await send('original', await jpeg(image)) }

                await send('picture', picture);
                await this.$wire.save(edits, root.dataset.basis);
            } catch {
                this.refuse('The picture could not be sent. Check your connection and try again.');
            } finally {
                this.isSaving = false;
            }
        },
    };
}));
