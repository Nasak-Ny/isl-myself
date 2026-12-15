function sameDateAndSchedule(current, pending) {
    return current?.date === pending.date && current.scheduleId === pending.scheduleId;
}

export function habitChecklist() {
    return {
        pending: {},
        failures: {},
        running: false,
        stopped: false,
        destination: null,

        init() {
            this.stopIntercepting = this.$wire.intercept('saveCompletion', ({ onError }) => {
                onError(({ preventDefault }) => preventDefault());
            });
        },

        destroy() {
            this.stopped = true;
            this.stopIntercepting?.();
        },

        syncCheckbox(element) {
            const id = element.dataset.habitId;
            const current = this.$wire.controls[id];
            const edit = this.pending[id];
            const checked = edit && sameDateAndSchedule(current, edit) ? edit.desired : current?.checked ?? false;
            if ('checked' in element && element.checked !== checked) {
                element.checked = checked;
            }
        },

        change(element) {
            const id = element.dataset.habitId;
            const current = this.$wire.controls[id];
            const edit = this.pending[id];
            if (!current || (edit && !sameDateAndSchedule(current, edit))) {
                this.syncCheckbox(element);
                return;
            }

            if (edit) {
                edit.desired = element.checked;
            } else {
                this.pending[id] = { ...current, desired: element.checked };
            }
            delete this.failures[id];

            return this.flush();
        },

        async flush() {
            if (this.running) return;
            this.running = true;

            try {
                // The response also updates the totals and the controls for the other rows.
                while (!this.stopped && Object.keys(this.pending).length > 0) {
                    const [id, edit] = Object.entries(this.pending)[0];
                    const current = this.$wire.controls[id];
                    if (!sameDateAndSchedule(current, edit) || current.revision !== edit.revision) {
                        this.fail(id, this.$el.dataset.habitChanged);
                        continue;
                    }

                    const desired = edit.desired;
                    let result;
                    try {
                        result = await this.$wire.saveCompletion(Number(id), edit.date, edit.scheduleId, edit.revision, desired);
                    } catch {
                        this.fail(id);
                        continue;
                    }

                    if (!Number.isInteger(result?.revision)) {
                        this.fail(id, result?.error);
                    } else if (edit.desired === desired) {
                        delete this.pending[id];
                    } else {
                        edit.revision = result.revision;
                    }
                }
            } finally {
                this.running = false;
            }

            if (!this.stopped && this.destination) {
                const destination = this.destination;
                this.destination = null;
                window.Livewire.navigate(destination);
            }
        },

        fail(id, message = this.$el.dataset.habitSaveError) {
            delete this.pending[id];
            this.failures[id] = message;
            this.destination = null;
        },

        removedRowErrors() {
            return Object.entries(this.failures)
                .filter(([id]) => !this.$wire.controls[id])
                .map(([, message]) => message)
                .join(' ');
        },

        guardNavigation(event) {
            if (!this.running) return;
            event.preventDefault();
            this.destination = event.detail.url.href;
        },

        guardUnload(event) {
            if (!this.running) return;
            event.preventDefault();
            event.returnValue = '';
        },
    };
}
