import { inspectIllustrationSource } from './food-illustration-source.js';

const outputSize = 320;
const previewPadding = 32;
const limit = (value, min, max) => Math.max(min, Math.min(max, value));

document.addEventListener('alpine:init', () => {
    window.Alpine.data('foodIllustrationCropper', (token, messages) => {
        let bitmap = null;
        let generation = 0;
        let drag = null;
        let dialog;
        let onClose;

        return {
            ready: false,
            phase: '',
            error: '',
            showServerErrors: false,
            progress: 0,
            zoom: 1,
            left: 0,
            top: 0,
            confirmation: null,

            get busy() {
                return ['processing', 'uploading', 'saving', 'closing'].includes(this.phase);
            },

            get closing() {
                return this.phase === 'closing';
            },

            get hasDraft() {
                return this.ready || this.phase === 'decoding';
            },

            init() {
                dialog = this.$root.closest('dialog');
                dialog.setAttribute('aria-labelledby', 'catalog-image-heading');
                onClose = () => this.release();
                dialog.addEventListener('close', onClose);
            },

            destroy() {
                dialog?.removeEventListener('close', onClose);
                this.release();
            },

            release() {
                generation++;
                bitmap?.close();
                bitmap = null;
                drag = null;
                this.ready = false;
                this.phase = '';
            },

            chooseImage() {
                if (!this.busy) this.$refs.source.click();
            },

            async selectImage(event) {
                const file = event.target.files[0];
                event.target.value = '';
                if (!file || this.busy) return;

                const current = ++generation;
                this.phase = 'decoding';
                this.error = '';
                this.showServerErrors = false;
                try {
                    const [width, height] = await inspectIllustrationSource(file);
                    if (current !== generation) return;
                    const decoded = await createImageBitmap(file, { imageOrientation: 'from-image' });
                    if (current !== generation) {
                        decoded.close();
                        return;
                    }
                    if (!(decoded.width === width && decoded.height === height)
                        && !(decoded.width === height && decoded.height === width)) {
                        decoded.close();
                        throw new Error('invalid');
                    }
                    if (!this.$refs.preview.getContext('2d')) {
                        decoded.close();
                        throw new Error('processing');
                    }

                    bitmap?.close();
                    bitmap = decoded;
                    this.ready = true;
                    this.resetCrop();
                    this.$nextTick(() => {
                        if (current === generation) this.$refs.crop.focus();
                    });
                } catch (error) {
                    if (current === generation) this.error = messages[error.message] ?? messages.invalid;
                } finally {
                    if (current === generation) this.phase = '';
                }
            },

            cropSize() {
                return Math.min(bitmap.width, bitmap.height) / this.zoom;
            },

            resetCrop() {
                if (!bitmap) return;
                this.zoom = 1;
                const side = this.cropSize();
                this.position((bitmap.width - side) / 2, (bitmap.height - side) / 2);
            },

            position(left, top) {
                const side = this.cropSize();
                this.left = limit(left, 0, bitmap.width - side);
                this.top = limit(top, 0, bitmap.height - side);
                this.draw(this.$refs.preview, previewPadding);
            },

            setZoom(value) {
                if (!bitmap || this.busy) return;
                const previous = this.cropSize();
                this.zoom = Number(value);
                const shift = (previous - this.cropSize()) / 2;
                this.position(this.left + shift, this.top + shift);
            },

            draw(canvas, padding) {
                const ctx = canvas.getContext('2d');
                const scale = outputSize / this.cropSize();
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                ctx.imageSmoothingQuality = 'high';
                ctx.drawImage(bitmap, padding - this.left * scale, padding - this.top * scale, bitmap.width * scale, bitmap.height * scale);
            },

            startDrag(event) {
                if (!bitmap || this.busy || drag || event.button !== 0) return;
                const cropWidth = event.currentTarget.clientWidth * outputSize / (outputSize + 2 * previewPadding);
                drag = {
                    id: event.pointerId, x: event.clientX, y: event.clientY, left: this.left, top: this.top,
                    scale: this.cropSize() / cropWidth,
                };
                event.currentTarget.setPointerCapture(event.pointerId);
                event.currentTarget.focus();
            },

            moveDrag(event) {
                if (drag?.id !== event.pointerId || this.busy) return;
                this.position(drag.left - (event.clientX - drag.x) * drag.scale, drag.top - (event.clientY - drag.y) * drag.scale);
            },

            stopDrag(event) {
                if (drag?.id === event.pointerId) drag = null;
            },

            moveWithKeys(event) {
                if (!bitmap || this.busy) return;
                const directions = { ArrowLeft: [1, 0], ArrowRight: [-1, 0], ArrowUp: [0, 1], ArrowDown: [0, -1] };
                const direction = directions[event.key];
                if (!direction) return;
                event.preventDefault();
                const step = this.cropSize() / (event.shiftKey ? 12 : 48);
                this.position(this.left + direction[0] * step, this.top + direction[1] * step);
            },

            async save() {
                if (!bitmap || this.phase || this.confirmation) return;
                const current = ++generation;
                drag = null;
                this.error = '';
                this.showServerErrors = false;
                this.phase = 'processing';
                try {
                    const canvas = document.createElement('canvas');
                    canvas.width = canvas.height = outputSize;
                    this.draw(canvas, 0);
                    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
                    if (current !== generation) return;
                    if (!blob || blob.type !== 'image/png') throw new Error('processing');
                    this.upload(blob, current);
                } catch {
                    if (current === generation) {
                        this.error = messages.processing;
                        this.phase = '';
                    }
                }
            },

            upload(blob, current) {
                this.phase = 'uploading';
                this.progress = 0;
                const file = new File([blob], 'illustration.png', { type: 'image/png' });
                const fail = () => {
                    if (this.phase === 'uploading') this.phase = '';
                    if (current === generation) this.error = messages.upload;
                };
                this.$wire.$upload('illustration', file, async filename => {
                    if (current !== generation) {
                        if (this.phase === 'uploading') this.phase = '';
                        return;
                    }

                    this.phase = 'saving';
                    this.showServerErrors = true;
                    try {
                        await this.$wire.saveImage(token, filename);
                    } catch {
                        if (current === generation) this.error = messages.save;
                    } finally {
                        if (current === generation) this.phase = '';
                    }
                }, fail, event => {
                    if (current === generation) this.progress = event.detail.progress;
                }, fail);
            },

            requestDiscard(destination = null) {
                if (this.confirmation || ['saving', 'closing'].includes(this.phase)) return;
                if (!this.hasDraft) return this.finishClose(destination);

                generation++;
                drag = null;
                // Livewire can still finish an in-flight temporary upload. The generation check prevents a save.
                if (this.phase !== 'uploading') this.phase = '';
                this.confirmation = { destination, focus: document.activeElement };
                dialog.setAttribute('aria-labelledby', 'catalog-image-discard-heading');
                this.$nextTick(() => this.$root.querySelector('[data-discard-heading]').focus());
            },

            continueEditing() {
                const { focus } = this.confirmation;
                this.confirmation = null;
                dialog.setAttribute('aria-labelledby', 'catalog-image-heading');
                this.$nextTick(() => (focus?.isConnected ? focus : this.$refs.choose).focus());
            },

            discardChanges() {
                return this.finishClose(this.confirmation.destination);
            },

            async finishClose(destination = null) {
                if (this.phase === 'closing') return;
                this.phase = 'closing';
                generation++;
                try {
                    await this.$wire.closeImage(token);
                    if (destination) window.Livewire.navigate(destination);
                } catch {
                    this.phase = '';
                    this.error = messages.save;
                    if (this.confirmation) this.continueEditing();
                }
            },

            guardNavigation(event) {
                if (this.phase === 'closing' || (!this.hasDraft && this.phase !== 'saving')) return;
                event.preventDefault();
                this.requestDiscard(event.detail.url.href);
            },

            guardUnload(event) {
                if (!this.hasDraft && this.phase !== 'saving') return;
                event.preventDefault();
                event.returnValue = '';
            },
        };
    });
});
