const editorSelector = ':is([data-program-form], [data-food-form])';

function normalize(field, value, decimalFields) {
    if (value == null) return '';
    if (Array.isArray(value)) return JSON.stringify(value);
    if (typeof value !== 'string' && typeof value !== 'number') return value;

    const text = String(value).replace(/\r\n?/g, '\n').trim();
    if (!decimalFields.includes(field)) return text;

    const decimal = text.match(/^([+-]?)(\d*)(?:\.(\d+))?$/);
    if (!decimal || (!decimal[2] && !decimal[3])) return text;

    const whole = decimal[2].replace(/^0+/, '') || '0';
    const fraction = (decimal[3] ?? '').replace(/0+$/, '');
    const sign = decimal[1] === '-' && (whole !== '0' || fraction) ? '-' : '';

    return sign + whole + (fraction ? '.' + fraction : '');
}

export function draftValuesChanged(baseline, draft, decimalFields = ['planned_load', 'load'], preserveWhitespace = []) {
    return Object.entries(baseline).some(([field, original]) => {
        if (preserveWhitespace.includes(field)) {
            const before = String(original ?? '').replace(/\r\n?/g, '\n');
            const after = String(draft?.[field] ?? '').replace(/\r\n?/g, '\n');

            return before === '' ? after.trim() !== '' : before !== after;
        }

        return normalize(field, draft?.[field], decimalFields) !== normalize(field, original, decimalFields);
    });
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('workoutDraftGuard', (closeAction, decimalFields, { inline = false, preserveWhitespace = [] } = {}) => ({
        confirmation: null,
        closing: false,
        returnFocus: null,
        editorScope: null,

        init() {
            this.editorScope = this.$el;
        },

        isDirty() {
            const baseline = this.$wire.$get('editorBaseline');
            if (!baseline) return false;

            const draft = this.$wire.$get(baseline.property);
            const fieldsChanged = draftValuesChanged(baseline.values, draft, decimalFields, preserveWhitespace);

            if (fieldsChanged || baseline.property !== 'prescription') return fieldsChanged;

            const exercise = this.$wire.$get('pickedId') ?? baseline.exerciseId;
            const recording = this.$wire.$get('recording');
            return exercise !== baseline.exerciseId || JSON.stringify(recording) !== JSON.stringify(baseline.recording);
        },

        requestDiscard(action = closeAction, destination = null) {
            if (this.closing || this.confirmation) return;
            if (!this.isDirty()) return this.finishClose(action, destination);

            if (inline) {
                this.confirmation = { action, destination, focus: document.activeElement };
                this.$nextTick(() => this.editorScope.querySelector('[data-discard-heading]')?.focus());
                return;
            }

            const dialog = this.editorScope.querySelector(`${editorSelector} > dialog[open]`);
            if (!dialog) return;

            this.confirmation = {
                action,
                destination,
                focus: document.activeElement,
                label: dialog.getAttribute('aria-labelledby'),
            };
            this.$nextTick(() => {
                const heading = dialog.querySelector('[data-discard-heading]');
                dialog.setAttribute('aria-labelledby', heading.id);
                heading.focus();
            });
        },

        continueEditing() {
            const {focus, label} = this.confirmation;
            this.confirmation = null;
            if (inline) {
                this.$nextTick(() => {
                    const form = this.editorScope.querySelector('[data-journal-editor]');
                    (form?.contains(focus) ? focus : form?.querySelector('textarea'))?.focus();
                });
                return;
            }

            const dialog = this.editorScope.querySelector(`${editorSelector} > dialog[open]`);
            if (!dialog) return;

            dialog.setAttribute('aria-labelledby', label);
            this.$nextTick(() => {
                (dialog.contains(focus) ? focus : dialog.querySelector('[autofocus]'))?.focus();
            });
        },

        discardChanges() {
            const {action, destination} = this.confirmation;
            return this.finishClose(action, destination);
        },

        async finishClose(action, destination) {
            this.closing = true;
            try {
                await this.$wire[action]();
                if (inline && !this.$wire.$get('editorBaseline')) this.confirmation = null;
                if (destination && !this.$wire.$get('editorBaseline')) {
                    window.Livewire.navigate(destination);
                }
            } finally {
                this.closing = false;
            }
        },

        handleEditorClose(event) {
            const dialog = event.target;
            if (!dialog.matches('dialog') || !dialog.parentElement?.matches(editorSelector)) return;

            if (this.confirmation?.label) dialog.setAttribute('aria-labelledby', this.confirmation.label);
            this.confirmation = null;
        },

        guardNavigation(event) {
            if (!this.isDirty()) return;
            event.preventDefault();
            this.requestDiscard(closeAction, event.detail.url.href);
        },

        guardUnload(event) {
            if (!this.isDirty()) return;
            event.preventDefault();
            event.returnValue = '';
        },
    }));
});
