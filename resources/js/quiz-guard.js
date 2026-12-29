// Notices when a learner leaves an open quiz, and covers the question until they go on. It only
// reports: the server counts, and decides what follows (App\Modules\Quizzes\Actions\TakeQuiz).
document.addEventListener('alpine:init', () => window.Alpine.data('quizGuard', ({ watches, needsFullScreen, isResumed }) => ({
    // Why the question is covered: begin, page, tab, window or full_screen. Null shows it.
    reason: null,
    isAway: false,
    timer: null,
    listeners: null,

    init() {
        // iPhones, for example, cannot show a page in full screen. The quiz goes on without it there.
        needsFullScreen = needsFullScreen && document.fullscreenEnabled === true;
        this.listeners = new AbortController();
        const listen = (target, name, run) => target.addEventListener(name, run, { signal: this.listeners.signal });

        if (watches) {
            listen(window, 'blur', () => this.blurred());
            listen(window, 'focus', () => this.back());
            listen(document, 'visibilitychange', () => document.hidden ? this.leave('tab') : this.back());
        }

        if (needsFullScreen) {
            listen(document, 'fullscreenchange', () => this.screenChanged());
        }

        if (watches && isResumed) {
            this.reason = 'page';
            this.$wire.resumed();
        } else if (needsFullScreen && document.fullscreenElement === null) {
            this.reason = 'begin';
        }
    },

    destroy() {
        clearTimeout(this.timer);
        this.listeners.abort();

        if (needsFullScreen && document.fullscreenElement !== null) {
            document.exitFullscreen().catch(() => {});
        }
    },

    // A moment later it is known whether it was another tab, and whether the focus came right back.
    blurred() {
        if (this.isAway) {
            return;
        }

        const before = this.reason;
        this.reason ??= 'window';
        clearTimeout(this.timer);
        this.timer = setTimeout(() => document.hasFocus() ? (this.reason = before) : this.leave(document.hidden ? 'tab' : 'window'), 300);
    },

    screenChanged() {
        if (document.fullscreenElement === null) {
            this.leave('full_screen');
        } else if (this.reason === 'begin') {
            this.reason = null;
        }
    },

    leave(kind) {
        clearTimeout(this.timer);

        if (! this.isAway) {
            this.isAway = true;
            this.reason = kind;
            this.$wire.left(kind);
            this.$nextTick(() => this.$refs.goOn?.focus());
        }
    },

    back() {
        if (this.isAway) {
            this.isAway = false;
            this.$wire.returned();
        }
    },

    async goOn() {
        if (needsFullScreen && document.fullscreenElement === null) {
            await document.documentElement.requestFullscreen().catch(() => {});
        }

        this.back();
        this.reason = null;
    },
})));
