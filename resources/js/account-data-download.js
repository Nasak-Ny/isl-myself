document.addEventListener('alpine:init', () => {
    window.Alpine.data('accountDataDownload', () => ({
        preparing: false,
        waiting: false,
        timer: null,

        prepare(event) {
            if (this.preparing) {
                event.preventDefault();
                return;
            }

            this.preparing = true;
            this.waiting = false;
            const cookie = 'account_export_' + this.$refs.signal.value;
            const deadline = Date.now() + 120_000;
            this.timer = setInterval(() => {
                if (document.cookie.split('; ').some(value => value.startsWith(cookie + '='))) {
                    const secure = location.protocol === 'https:' ? '; Secure' : '';
                    document.cookie = cookie + '=; Max-Age=0; Path=' + location.pathname + '; SameSite=Strict' + secure;
                    this.reset();
                } else if (Date.now() >= deadline) {
                    this.reset();
                    this.waiting = true;
                }
            }, 300);
        },

        reset() {
            clearInterval(this.timer);
            this.timer = null;
            this.preparing = false;
        },

        destroy() {
            this.reset();
        },
    }));
});
