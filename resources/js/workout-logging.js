import {draftValuesChanged} from './workout-draft-guard.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('workoutLogging', () => ({
        tick: 0,
        serverAnchor: 0,
        browserAnchor: 0,
        interval: null,
        unsubscribe: null,
        pendingDraftAction: null,
        leaving: false,
        setSaveInterrupted: false,

        init() {
            this.unsubscribe = this.$wire.intercept('saveSet', ({onError, onFailure, onSuccess}) => {
                onError(({preventDefault}) => {
                    preventDefault();
                    this.setSaveInterrupted = true;
                });
                onFailure(() => { this.setSaveInterrupted = true; });
                onSuccess(() => { this.setSaveInterrupted = false; });
            });
        },

        destroy() {
            clearInterval(this.interval);
            this.unsubscribe?.();
        },

        syncWorkoutClock(serverNow) {
            this.serverAnchor = serverNow;
            if (serverNow === 0) {
                clearInterval(this.interval);
                this.interval = null;
                return;
            }

            if (this.interval === null) {
                this.interval = setInterval(() => this.advanceWorkoutClock(), 1000);
            }
            this.browserAnchor = Date.now();
            this.tick = Math.floor(serverNow / 1000);
        },

        advanceWorkoutClock() {
            if (this.serverAnchor === 0) return;

            const elapsed = Math.max(0, Date.now() - this.browserAnchor);
            this.tick = Math.floor((this.serverAnchor + elapsed) / 1000);
        },

        elapsed() {
            return clockLabel(this.tick - this.$wire.$get('startedAt'));
        },

        remaining() {
            return Math.max(0, (this.$wire.$get('restEnds') ?? 0) - this.tick);
        },

        restLabel() {
            return clockLabel(this.remaining());
        },

        hasSetDrafts(setIds = null) {
            const drafts = this.$wire.$get('setDrafts');
            return Object.entries(this.$wire.$get('setBaselines')).some(([id, baseline]) =>
                (setIds === null || setIds.includes(Number(id))) && draftValuesChanged(baseline, drafts[id]),
            );
        },

        guardWorkoutUnload(event) {
            if (!this.hasSetDrafts() && !this.isDirty()) return;
            event.preventDefault();
            event.returnValue = '';
        },

        guardWorkoutNavigation(event) {
            if (this.leaving) return;
            if (this.isDirty()) {
                this.guardNavigation(event);
                return;
            }
            if (!this.hasSetDrafts()) return;

            event.preventDefault();
            this.pendingDraftAction = {url: event.detail.url.href};
            window.Flux.modal('workout-discard').show();
        },

        requestDraftAction(action) {
            if (!this.hasSetDrafts()) return this.$wire[action]();

            this.pendingDraftAction = {action};
            window.Flux.modal('workout-discard').show();
        },

        acceptDraftAction() {
            const pending = this.pendingDraftAction;
            window.Flux.modal('workout-discard').close();
            if (pending.url) {
                this.leaving = true;
                window.Livewire.navigate(pending.url);
            } else {
                return this.$wire[pending.action]();
            }
        },

        async checkSavedWorkout() {
            try {
                await this.$wire.$refresh();
                this.setSaveInterrupted = false;
            } catch {
                this.setSaveInterrupted = true;
            }
        },
    }));
});

function clockLabel(seconds) {
    const count = Math.max(0, seconds);
    return [
        Math.floor(count / 3600),
        String(Math.floor(count / 60) % 60).padStart(2, '0'),
        String(count % 60).padStart(2, '0'),
    ].join(':');
}
