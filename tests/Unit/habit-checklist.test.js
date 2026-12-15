import assert from 'node:assert/strict';
import test from 'node:test';
import { habitChecklist } from '../../resources/js/habit-checklist.js';

function checklist() {
    const component = habitChecklist();
    const requests = [];
    component.$el = { dataset: { habitChanged: 'Review the updated habit.', habitSaveError: 'Save failed.' } };
    component.$wire = {
        controls: {
            1: { date: '2026-12-15', scheduleId: 101, revision: 0, checked: false },
            2: { date: '2026-12-15', scheduleId: 102, revision: 3, checked: true },
        },
        saveCompletion(id, date, scheduleId, revision, checked) {
            return new Promise((resolve, reject) => requests.push({
                args: [id, date, scheduleId, revision, checked],
                confirm() {
                    component.$wire.controls[id] = { date, scheduleId, revision: revision + 1, checked };
                    resolve({ revision: revision + 1 });
                },
                resolve,
                reject,
            }));
        },
    };

    function select(id, checked) {
        return component.change({ dataset: { habitId: String(id) }, checked });
    }

    function shown(id) {
        const element = { dataset: { habitId: String(id) }, checked: null };
        component.syncCheckbox(element);
        return element.checked;
    }

    return { component, requests, select, shown };
}

test('rapid intent coalesces per habit and reuses the confirmed revision in the next write', async () => {
    const { component, requests, select, shown } = checklist();
    const pending = select(1, true);
    await select(1, false);
    await select(1, true);
    await select(1, false);
    await select(2, false);
    assert.equal(shown(1), false);
    assert.equal(shown(2), false);
    assert.deepEqual(requests.map(({ args }) => args), [[1, '2026-12-15', 101, 0, true]]);

    requests[0].confirm();
    await Promise.resolve();
    assert.deepEqual(requests[1].args, [1, '2026-12-15', 101, 1, false]);
    requests[1].confirm();
    await Promise.resolve();
    assert.deepEqual(requests[2].args, [2, '2026-12-15', 102, 3, false]);
    requests[2].confirm();
    await pending;

    assert.deepEqual(component.pending, {});
    assert.deepEqual(component.failures, {});
    assert.equal(shown(1), false);
    assert.equal(shown(2), false);
});

test('transport failure restores the confirmed checkbox and leaves other habits able to save', async () => {
    const { component, requests, select, shown } = checklist();
    const pending = select(1, true);
    await select(2, false);
    requests[0].reject(new Error('Network disconnected'));
    await Promise.resolve();

    assert.equal(shown(1), false);
    assert.equal(shown(2), false);
    assert.deepEqual(component.failures, { 1: 'Save failed.' });
    requests[1].confirm();
    await pending;
    assert.deepEqual(component.pending, {});
    assert.equal(shown(2), false);
});

test('a rejected stale check-in adopts the refreshed server state and discards queued intent', async () => {
    const { component, requests, select, shown } = checklist();
    const pending = select(1, true);
    await select(1, false);
    component.$wire.controls[1] = { ...component.$wire.controls[1], revision: 5, checked: true };
    requests[0].resolve({ error: 'Check-in changed elsewhere.' });
    await pending;

    assert.equal(requests.length, 1);
    assert.equal(shown(1), true);
    assert.deepEqual(component.failures, { 1: 'Check-in changed elsewhere.' });
});

test('a queued change cannot move to a different date or schedule after a refresh', async () => {
    const { component, requests, select, shown } = checklist();
    const pending = select(2, false);
    await select(1, true);
    component.$wire.controls[1] = { date: '2026-12-16', scheduleId: 103, revision: 0, checked: false };
    requests[0].confirm();
    await pending;

    assert.equal(requests.length, 1);
    assert.equal(shown(1), false);
    assert.deepEqual(component.failures, { 1: 'Review the updated habit.' });
    delete component.$wire.controls[1];
    assert.equal(component.removedRowErrors(), 'Review the updated habit.');
});
