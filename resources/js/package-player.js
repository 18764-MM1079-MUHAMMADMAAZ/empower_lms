// The LMS side of a SCORM package. Its frame comes from another address, so the two only send messages.
document.addEventListener('alpine:init', () => window.Alpine.data('packagePlayer', (origin, start) => ({
    next: null,
    isSaving: false,

    init() {
        this.listen = (event) => {
            if (event.source !== this.$refs.frame.contentWindow || event.origin !== origin) { return }

            if (event.data?.type === 'package-ready') { event.source.postMessage({ type: 'package-start', start }, origin) }
            if (event.data?.type === 'package-save') { this.save(event.data.state) }
        };
        window.addEventListener('message', this.listen);
        // Only now, so that its first message is heard.
        this.$refs.frame.src = this.$refs.frame.dataset.src;
    },

    destroy() { window.removeEventListener('message', this.listen) },

    // One after the other. Every report is complete, so only the latest one counts.
    async save(state) {
        this.next = state;

        if (this.isSaving) { return }

        this.isSaving = true;

        try {
            while (this.next !== null) {
                const report = this.next;
                this.next = null;
                await this.$wire.save(report);
            }
        } finally {
            this.isSaving = false;
        }
    },

    enlarge() { this.$refs.frame.requestFullscreen?.() },
})));
