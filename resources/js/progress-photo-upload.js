import { draftValuesChanged } from './workout-draft-guard.js';

const maxPhotoBytes = 10 * 1024 * 1024;
const previewTypes = ['image/jpeg', 'image/png', 'image/webp'];

export function progressPhotoUpload(messages) {
    let request;
    let dialog;
    let baseline;

    const metadata = (data) => ({
        photo_date: data.get('photo_date'),
        angle: data.get('angle'),
        notes: data.get('notes'),
    });

    return {
        previewUrl: '',
        previewMissing: false,
        uploading: false,
        closing: false,
        errors: {},
        progress: null,
        saved: false,
        submissionToken: null,
        confirmation: null,

        setupDialog(element) {
            dialog = element.querySelector('dialog');
            dialog.setAttribute('aria-labelledby', 'progress-photo-upload-heading');
            baseline = metadata(new FormData(this.$refs.form));
        },

        previewFile(event) {
            this.clearPreview();
            this.submissionToken = null;
            const file = event.target.files[0];
            if (file && file.size <= maxPhotoBytes && (previewTypes.includes(file.type) || !file.type)) {
                this.previewUrl = URL.createObjectURL(file);
            }
        },

        inputsChanged(event) {
            const field = event.target.name;
            this.submissionToken = null;
            delete this.errors[field];
            delete this.errors.general;
        },

        clearPreview() {
            if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
            this.previewUrl = '';
            this.previewMissing = false;
        },

        resetUpload() {
            this.clearPreview();
            this.$refs.form.reset();
            this.continueEditing(false);
            this.submissionToken = null;
            this.errors = {};
            this.progress = null;
            this.saved = false;
        },

        destroy() {
            request?.abort();
            this.clearPreview();
        },

        isDirty() {
            if (!baseline || this.saved) return false;
            const data = new FormData(this.$refs.form);
            return Boolean(data.get('photo')?.name) || draftValuesChanged(baseline, metadata(data), []);
        },

        requestDiscard(destination = null) {
            if (this.uploading || this.confirmation || this.closing) return;
            if (!this.isDirty()) return this.closeUpload(destination);
            this.confirmation = { destination, focus: document.activeElement };
            this.$nextTick(() => {
                const heading = dialog.querySelector('[data-discard-heading]');
                dialog.setAttribute('aria-labelledby', heading.id);
                heading.focus();
            });
        },

        continueEditing(restoreFocus = true) {
            const focus = this.confirmation?.focus;
            this.confirmation = null;
            dialog.setAttribute('aria-labelledby', 'progress-photo-upload-heading');
            if (restoreFocus) this.$nextTick(() => focus?.focus());
        },

        discardChanges() {
            this.closeUpload(this.confirmation.destination);
        },

        closeUpload(destination = null) {
            this.closing = true;
            this.resetUpload();
            window.Flux.modal('progress-photo-upload').close();
            this.closing = false;
            if (typeof destination === 'function') {
                destination();
            } else if (destination) {
                window.Livewire.navigate(destination);
            }
        },

        guardLanguageSwitch(event) {
            if (!event.target.matches('[data-language-switcher]') || (!this.uploading && !this.isDirty())) return;
            event.preventDefault();
            if (event.submitter?.getAttribute('aria-pressed') === 'true') return;
            this.requestDiscard(() => event.target.requestSubmit(event.submitter ?? undefined));
        },

        guardNavigation(event) {
            if (!this.uploading && !this.isDirty()) return;
            event.preventDefault();
            this.requestDiscard(event.detail.url.href);
        },

        guardUnload(event) {
            if (!this.uploading && !this.isDirty()) return;
            event.preventDefault();
            event.returnValue = '';
        },

        upload() {
            if (this.uploading || this.saved || this.confirmation) return;
            const form = this.$refs.form;
            const data = new FormData(form);
            this.errors = {};
            if (data.get('photo')?.size > maxPhotoBytes) {
                this.errors = { photo: messages.tooLarge };
                return;
            }

            this.submissionToken ??= crypto.randomUUID();
            data.set('submission_token', this.submissionToken);
            this.uploading = true;
            this.progress = null;

            request = new XMLHttpRequest();
            request.open('POST', form.action);
            request.responseType = 'json';
            request.setRequestHeader('Accept', 'application/json');
            request.upload.onprogress = (event) => {
                if (event.lengthComputable) this.progress = Math.floor(event.loaded / event.total * 100);
            };
            request.onload = async () => {
                const { status, response } = request;
                request = null;
                if ((status === 201 || status === 200) && Number.isInteger(response?.id)) {
                    this.saved = true;
                    this.clearPreview();
                    form.reset();
                    try {
                        await this.$wire.uploadFinished(response.id);
                        this.closeUpload();
                    } catch {
                        this.errors = { general: messages.refresh };
                    } finally {
                        this.uploading = false;
                    }
                    return;
                }

                this.uploading = false;
                this.errors = uploadErrors(status, response, messages);
                this.$nextTick(() => {
                    const firstField = Object.keys(this.errors).find((field) => field !== 'general');
                    if (firstField) form.elements.namedItem(firstField)?.focus();
                });
            };
            request.onerror = () => {
                request = null;
                this.uploading = false;
                this.errors = { general: messages.failed };
            };
            request.send(data);
        },
    };
}

function uploadErrors(status, response, messages) {
    if (status === 422 && response?.errors) {
        const errors = {};
        for (const field of ['photo', 'photo_date', 'angle', 'notes']) {
            const message = response.errors[field]?.[0];
            if (typeof message === 'string') errors[field] = message;
        }
        if (Object.keys(errors).length) return errors;
    }
    const message = {
        401: messages.expired,
        403: messages.unavailable,
        404: messages.unavailable,
        409: messages.busy,
        413: messages.tooLarge,
        419: messages.expired,
    }[status];
    return { general: message ?? messages.failed };
}
