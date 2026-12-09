const reorderActions = ['sortDay', 'sortExercise', 'moveDay', 'moveExercise', 'sortItem', 'moveItem'];

document.addEventListener('alpine:init', () => {
    window.Alpine.data('workoutOrdering', (reloadAction = 'reloadProgram') => ({
        reorderBusy: false,
        reorderInterrupted: false,
        recoveryNeeded: false,
        reconcilingOrder: false,
        unsubscribe: null,

        init() {
            const lists = this.$el;

            this.unsubscribe = this.$wire.intercept(({action, onError, onFailure, onSuccess, onFinish}) => {
                if (this.recoveryNeeded && (action.name === reloadAction || (action.name === '$refresh' && this.reconcilingOrder))) {
                    let recovered = false;
                    onError(({preventDefault}) => preventDefault());
                    onSuccess(() => { recovered = true; });
                    onFinish(() => {
                        this.reconcilingOrder = false;
                        if (recovered) {
                            this.recoveryNeeded = false;
                            this.reorderInterrupted = action.name !== reloadAction;
                        }
                    });
                    return;
                }

                if (!reorderActions.includes(action.name)) return;
                if (this.orderingBlocked()) {
                    action.cancel();
                    return;
                }

                this.reorderBusy = true;
                this.reorderInterrupted = false;
                const recover = () => {
                    this.reorderInterrupted = true;
                    this.recoveryNeeded = true;
                    restoreSavedOrder(lists);
                };
                onError(({preventDefault}) => {
                    preventDefault();
                    recover();
                });
                onFailure(recover);
                onFinish(() => {
                    this.reorderBusy = false;
                    this.reconcileOrder();
                });
            });
        },

        destroy() {
            this.unsubscribe?.();
        },

        sortOptions(handle) {
            return {
                handle,
                forceFallback: true,
                fallbackTolerance: 4,
                animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 150,
            };
        },

        orderingBlocked() {
            return this.reorderBusy || this.recoveryNeeded;
        },

        reconcileOrder() {
            if (!this.recoveryNeeded || this.reconcilingOrder || !navigator.onLine) return;

            this.reconcilingOrder = true;
            this.$wire.$refresh().catch(() => {});
        },
    }));
});

function restoreSavedOrder(root) {
    window.Alpine.mutateDom(() => {
        for (const list of root.querySelectorAll('[data-workout-sort]')) {
            const items = Array.from(list.children).filter(item => item.hasAttribute('data-sort-position'));
            const boundary = items.at(-1)?.nextSibling ?? null;
            const ordered = [...items].sort((first, second) => first.dataset.sortPosition - second.dataset.sortPosition);
            if (items.some((item, index) => item !== ordered[index])) {
                for (const item of ordered) list.insertBefore(item, boundary);
            }
        }
    });
}
