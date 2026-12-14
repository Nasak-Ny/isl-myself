export function moduleVisibility(persisted) {
    return {
        selected: { ...persisted },
        saving: {},
        failed: {},

        init() {
            this.stopIntercepting = this.$wire.intercept('saveVisibility', ({ onError }) => {
                onError(({ preventDefault }) => preventDefault());
            });
        },

        destroy() {
            this.stopIntercepting?.();
        },

        syncSwitch(element, key) {
            const checked = this.selected[key];
            if ('checked' in element && element.checked !== checked) {
                element.checked = checked;
            }
        },

        async change(key, enabled) {
            this.selected[key] = enabled;
            if (this.saving[key]) return;

            this.saving[key] = true;
            this.failed[key] = false;
            let requested;
            let saved;
            do {
                requested = this.selected[key];
                try {
                    saved = await this.$wire.saveVisibility(key, requested);
                } catch {
                    saved = false;
                }
            } while (this.selected[key] !== requested);

            this.selected[key] = this.$wire.visibility[key];
            this.failed[key] = saved !== true;
            this.saving[key] = false;
        },
    };
}
