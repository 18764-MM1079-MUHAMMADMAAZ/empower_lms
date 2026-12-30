// Notices when a learner leaves an open quiz, and covers the question until they go on. It only
// reports: the server counts, and decides what follows (App\Modules\Quizzes\Actions\TakeQuiz).
document.addEventListener('alpine:init', () => window.Alpine.data('quizGuard', ({ watches, needsFullScreen, isResumed }) => ({
    // Why the question is covered: begin, page, tab, window or full_screen. Null shows it.
    reason: null,
    // The browser did not open full screen when asked.
    isRefused: false,
    title: document.title,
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
        document.title = this.title;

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
            clearTimeout(this.timer);
            this.reason = null;
        }
    },

    leave(kind) {
        clearTimeout(this.timer);

        if (! this.isAway) {
            this.isAway = true;
            this.reason = kind;
            // Seen in the taskbar and on the tab while the quiz is minimized or behind another window.
            document.title = 'Come back to your quiz';
            this.$wire.left(kind);
            this.$nextTick(() => this.$refs.goOn?.focus());
        }
    },

    back() {
        if (this.isAway) {
            this.isAway = false;
            document.title = this.title;
            this.$wire.returned();
        }
    },

    async goOn() {
        this.isRefused = false;

        if (needsFullScreen && document.fullscreenElement === null) {
            await document.documentElement.requestFullscreen().catch(() => {});
            this.isRefused = document.fullscreenElement === null;
        }

        // The question stays covered until the quiz fills the screen.
        if (this.isRefused) {
            return;
        }

        // Changing to full screen can take the focus for a moment, which is not leaving.
        clearTimeout(this.timer);
        this.back();
        this.reason = null;
    },
})));
