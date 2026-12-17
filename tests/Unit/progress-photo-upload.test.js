import assert from 'node:assert/strict';
import test from 'node:test';

globalThis.document = { addEventListener() {} };
const { progressPhotoUpload } = await import('../../resources/js/progress-photo-upload.js');

function uploader(context) {
    const requests = [];
    const revoked = [];
    const refreshed = [];
    const focused = [];
    const defaults = { _token: 'synthetic-csrf', photo_date: '2026-12-15', angle: 'front', notes: '' };
    const file = { name: 'fixture.jpg', size: 50, type: 'image/jpeg' };
    const form = {
        action: '/fitness/body-progress/photos',
        values: { ...defaults },
        resets: 0,
        reset() {
            this.values = { ...defaults };
            this.resets++;
        },
        elements: { namedItem: (name) => ({ focus: () => focused.push(name) }) },
    };
    const dialog = { setAttribute() {} };
    context.mock.method(URL, 'createObjectURL', (selected) => 'blob:' + selected.name);
    context.mock.method(URL, 'revokeObjectURL', (url) => revoked.push(url));
    const oldFormData = FormData;
    globalThis.FormData = class extends Map {
        constructor(element) {
            super(Object.entries(element.values));
        }
    };
    globalThis.XMLHttpRequest = class {
        upload = {};
        headers = {};
        open(method, url) {
            this.method = method;
            this.url = url;
        }
        setRequestHeader(key, value) {
            this.headers[key] = value;
        }
        send(data) {
            this.data = data;
            requests.push(this);
        }
        abort() {
            this.aborted = true;
        }
        finish(status, response) {
            Object.assign(this, { status, response });
            return this.onload();
        }
    };
    globalThis.window = { Flux: { modal: () => ({ close() {} }) } };
    context.after(() => {
        globalThis.FormData = oldFormData;
        delete globalThis.XMLHttpRequest;
        delete globalThis.window;
    });
    const component = progressPhotoUpload({
        failed: 'Retry upload',
        unavailable: 'Uploads unavailable',
        tooLarge: 'File too large',
        invalidFile: 'Invalid image',
        singleFile: 'Select one photo',
        previewUnavailable: 'Preview unavailable',
    }, 'en');
    component.$refs = {
        form,
        browsePhotos: { focus: () => focused.push('browse') },
        replacePhoto: { focus: () => focused.push('replace') },
    };
    component.$nextTick = (callback) => callback();
    component.$wire = { uploadFinished: (id) => refreshed.push(id) };
    component.setupDialog({ querySelector: () => dialog });
    function choose(selected = file, ready = true) {
        const input = { value: selected?.name ?? '', files: selected ? [selected] : [] };
        component.previewFile({ target: input });
        assert.equal(input.value, '');
        if (ready) component.previewLoaded(component.previewUrl);
    }
    const drop = (...files) => component.dropFiles({ dataTransfer: { files } });
    return { component, requests, file, form, revoked, refreshed, focused, choose, drop };
}

test('preview URLs stay local and are revoked on replacement, removal, close and destruction', (context) => {
    const { component, requests, file, revoked, form, focused, choose } = uploader(context);
    assert.equal(component.isDirty(), false);
    form.values.notes = '  ';
    assert.equal(component.isDirty(), false);
    choose();
    assert.equal(component.isDirty(), true);
    assert.equal(component.previewUrl, 'blob:fixture.jpg');
    assert.equal(component.fileSize, '50 B');
    assert.deepEqual(focused, ['replace']);
    choose({ ...file, name: 'second.jpg' });
    assert.deepEqual(revoked, ['blob:fixture.jpg']);
    form.values.notes = 'Keep my draft';
    component.removeFile();
    assert.equal(component.canUpload, false);
    assert.equal(component.isDirty(), true);
    assert.equal(form.values.notes, 'Keep my draft');
    assert.equal(focused.at(-1), 'browse');
    choose();
    component.closeUpload();
    assert.equal(component.isDirty(), false);
    choose();
    component.destroy();
    assert.deepEqual(revoked, ['blob:fixture.jpg', 'blob:second.jpg', 'blob:fixture.jpg', 'blob:fixture.jpg']);
    assert.equal(component.previewUrl, '');
    assert.deepEqual(requests, []);
});

test('multipart upload reports progress and retries an unchanged draft with the same token', async (context) => {
    const { component, requests, file, refreshed, revoked, choose } = uploader(context);
    choose();
    component.upload();
    component.upload();
    assert.equal(requests.length, 1);
    const first = requests[0];
    assert.equal(first.method, 'POST');
    assert.equal(first.headers.Accept, 'application/json');
    assert.equal(first.data.get('_token'), 'synthetic-csrf');
    assert.equal(first.data.get('photo'), file);
    assert.ok(first.data.get('submission_token'));
    first.upload.onprogress({ lengthComputable: true, loaded: 50, total: 100 });
    assert.equal(component.progress, 50);

    first.onerror();
    assert.deepEqual(component.errors, { general: 'Retry upload' });
    assert.equal(component.isDirty(), true);
    component.upload();
    assert.equal(requests[1].data.get('submission_token'), first.data.get('submission_token'));
    await requests[1].finish(200, { id: 7 });
    assert.deepEqual(refreshed, [7]);
    assert.deepEqual(revoked, ['blob:fixture.jpg']);
    assert.equal(component.isDirty(), false);
    assert.equal(component.uploading, false);
});

test('validation preserves the draft and changing it starts a new submission', async (context) => {
    const { component, requests, form, file, focused, choose } = uploader(context);
    choose({ ...file, size: 10 * 1024 * 1024 + 1 });
    component.upload();
    assert.equal(component.errors.photo, 'File too large');
    assert.equal(requests.length, 0);
    choose();
    focused.length = 0;
    component.upload();
    await requests[0].finish(422, { errors: { photo_date: ['Invalid date'] } });
    assert.equal(component.errors.photo_date, 'Invalid date');
    assert.equal(component.file, file);
    assert.deepEqual(focused, ['photo_date']);

    form.values.photo_date = '2026-12-14';
    component.inputsChanged({ target: { name: 'photo_date' } });
    component.upload();
    assert.notEqual(requests[1].data.get('submission_token'), requests[0].data.get('submission_token'));
    component.destroy();
    assert.equal(requests[1].aborted, true);
});

test('a dropped image is prepared locally and enters the existing multipart flow only after it previews', (context) => {
    const { component, requests, file, drop } = uploader(context);
    const dropped = { ...file, name: 'dropped.webp', size: 1024 * 1024 + 512 * 1024, type: 'image/webp' };
    const drag = { dataTransfer: { types: ['Files'] } };
    component.dragOver(drag);
    assert.equal(component.dragging, true);
    assert.equal(drag.dataTransfer.dropEffect, 'copy');
    component.dragLeave({ currentTarget: { contains: () => false }, relatedTarget: null });
    assert.equal(component.dragging, false);

    drop(dropped);
    assert.equal(component.file, dropped);
    assert.equal(component.fileSize, '1.5 MiB');
    assert.equal(component.canUpload, false);
    component.upload();
    assert.equal(requests.length, 0);
    component.previewLoaded(component.previewUrl);
    assert.equal(component.canUpload, true);
    component.upload();
    assert.equal(requests[0].data.get('photo'), dropped);
});

test('invalid drops preserve the current draft and a failed image preview blocks submission', (context) => {
    const { component, requests, file, revoked, choose, drop } = uploader(context);
    choose();
    drop(file, file);
    assert.equal(component.errors.photo, 'Select one photo');
    drop({ ...file, name: 'other.pdf', type: 'application/pdf' });
    assert.equal(component.errors.photo, 'Invalid image');
    drop({ ...file, size: 0 });
    assert.equal(component.errors.photo, 'Invalid image');
    assert.equal(component.file, file);
    assert.equal(revoked.length, 0);

    choose({ ...file, name: 'mobile.PNG', type: '' }, false);
    assert.equal(component.previewUrl, 'blob:mobile.PNG');
    component.previewFailed('blob:fixture.jpg');
    assert.equal(component.errors.photo, undefined);
    component.previewFailed(component.previewUrl);
    assert.equal(component.errors.photo, 'Preview unavailable');
    assert.equal(component.canUpload, false);
    component.upload();
    assert.equal(requests.length, 0);
});
