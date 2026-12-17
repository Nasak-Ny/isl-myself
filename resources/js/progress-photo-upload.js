import { draftValuesChanged } from './workout-draft-guard.js';

const maxPhotoBytes = 10 * 1024 * 1024;
const photoTypes = ['image/jpeg', 'image/png', 'image/webp'];

export function progressPhotoUpload(messages, locale) {
    let request;
    let dialog;
    let baseline;
    const number = new Intl.NumberFormat(locale, { maximumFractionDigits: 1 });

    const metadata = (data) => ({
        photo_date: data.get('photo_date'),
        angle: data.get('angle'),
        notes: data.get('notes'),
    });

    return {
        file: null,
        dragging: false,
        previewUrl: '',
        previewReady: false,
        previewMissing: false,
        uploading: false,
        closing: false,
        errors: {},
        progress: null,
        saved: false,
        submissionToken: null,
        confirmation: null,

        get fileSize() {
            const bytes = this.file?.size ?? 0;
            if (bytes >= 1024 * 1024) return `${number.format(bytes / (1024 * 1024))} MiB`;
            if (bytes >= 1024) return `${number.format(bytes / 1024)} KiB`;
            return `${number.format(bytes)} B`;
        },

        get canUpload() {
            return this.previewReady && this.file !== null && !this.uploading && !this.saved && !this.closing && !this.confirmation;
        },

        setupDialog(element) {
            dialog = element.querySelector('dialog');
            dialog.setAttribute('aria-labelledby', 'progress-photo-upload-heading');
            baseline = metadata(new FormData(this.$refs.form));
        },

        previewFile(event) {
            const file = event.target.files[0];
            event.target.value = '';
            if (file) this.selectFile(file);
        },

        dragOver(event) {
            if (this.uploading || this.saved || !event.dataTransfer?.types.includes('Files')) return;
            event.dataTransfer.dropEffect = 'copy';
            this.dragging = true;
        },

        dragLeave(event) {
            if (!event.currentTarget.contains(event.relatedTarget)) this.dragging = false;
        },

        dropFiles(event) {
            this.dragging = false;
            const files = event.dataTransfer?.files;
            if (this.uploading || this.saved || !files?.length) return;
            if (files.length > 1) {
                this.errors.photo = messages.singleFile;
                return;
            }
            this.selectFile(files[0]);
        },

        selectFile(file) {
            if (this.uploading || this.saved) return;
            if (file.size > maxPhotoBytes) {
                this.errors.photo = messages.tooLarge;
                return;
            }
            const supported = file.type
                ? photoTypes.includes(file.type)
                : /\.(jpe?g|png|webp)$/i.test(file.name);
            if (!file.size || !supported) {
                this.errors.photo = messages.invalidFile;
                return;
            }

            this.clearFile();
            this.file = file;
            this.previewUrl = URL.createObjectURL(file);
            delete this.errors.photo;
            delete this.errors.general;
            this.$nextTick(() => this.$refs.replacePhoto?.focus());
        },

        previewLoaded(url) {
            if (this.previewUrl && url === this.previewUrl) this.previewReady = true;
        },

        previewFailed(url) {
            if (!this.previewUrl || url !== this.previewUrl) return;
            this.previewReady = false;
            this.previewMissing = true;
            this.errors.photo = messages.previewUnavailable;
        },

        removeFile() {
            if (this.uploading || this.saved) return;
            this.clearFile();
            delete this.errors.photo;
            delete this.errors.general;
            this.$nextTick(() => this.$refs.browsePhotos?.focus());
        },

        inputsChanged(event) {
            const field = event.target.name;
            if (field === 'photo') return;
            this.submissionToken = null;
            delete this.errors[field];
            delete this.errors.general;
        },

        clearFile() {
            if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
            this.file = null;
            this.dragging = false;
            this.previewUrl = '';
            this.previewReady = false;
            this.previewMissing = false;
            this.submissionToken = null;
        },

        resetUpload() {
            this.clearFile();
            this.$refs.form.reset();
            this.continueEditing(false);
            this.errors = {};
            this.progress = null;
            this.saved = false;
        },

        destroy() {
            request?.abort();
            this.clearFile();
        },

        isDirty() {
            if (!baseline || this.saved) return false;
            const data = new FormData(this.$refs.form);
            return this.file !== null || draftValuesChanged(baseline, metadata(data), []);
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
            if (!this.canUpload) return;
            const form = this.$refs.form;
            const data = new FormData(form);
            this.errors = {};

            this.submissionToken ??= crypto.randomUUID();
            data.set('photo', this.file);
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
                    this.clearFile();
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
                    if (firstField === 'photo') {
                        this.$refs.replacePhoto?.focus();
                    } else if (firstField) {
                        form.elements.namedItem(firstField)?.focus();
                    }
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
