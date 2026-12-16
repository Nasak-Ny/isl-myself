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
    const component = progressPhotoUpload({ failed: 'Retry upload', unavailable: 'Uploads unavailable', tooLarge: 'File too large' });
    component.$refs = { form };
    component.$nextTick = (callback) => callback();
    component.$wire = { uploadFinished: (id) => refreshed.push(id) };
    component.setupDialog({ querySelector: () => dialog });
    function choose(selected = file) {
        form.values.photo = selected;
        component.previewFile({ target: { files: selected ? [selected] : [] } });
    }
    return { component, requests, file, form, revoked, refreshed, focused, choose };
}

test('preview URLs stay local and are revoked on replacement, close and destruction', (context) => {
    const { component, requests, file, revoked, form, choose } = uploader(context);
    assert.equal(component.isDirty(), false);
    form.values.notes = '  ';
    assert.equal(component.isDirty(), false);
    choose();
    assert.equal(component.isDirty(), true);
    assert.equal(component.previewUrl, 'blob:fixture.jpg');
    choose({ ...file, name: 'second.jpg' });
    assert.deepEqual(revoked, ['blob:fixture.jpg']);
    component.closeUpload();
    assert.equal(component.isDirty(), false);
    choose();
    component.destroy();
    assert.deepEqual(revoked, ['blob:fixture.jpg', 'blob:second.jpg', 'blob:fixture.jpg']);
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
    component.upload();
    await requests[0].finish(422, { errors: { photo_date: ['Invalid date'] } });
    assert.equal(component.errors.photo_date, 'Invalid date');
    assert.equal(form.values.photo, file);
    assert.deepEqual(focused, ['photo_date']);

    form.values.photo_date = '2026-12-14';
    component.inputsChanged({ target: { name: 'photo_date' } });
    component.upload();
    assert.notEqual(requests[1].data.get('submission_token'), requests[0].data.get('submission_token'));
    component.destroy();
    assert.equal(requests[1].aborted, true);
});
