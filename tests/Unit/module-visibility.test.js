import assert from 'node:assert/strict';
import test from 'node:test';
import { moduleVisibility } from '../../resources/js/module-visibility.js';

function preferences(initial) {
    const component = moduleVisibility(initial);
    const requests = [];
    component.$wire = {
        visibility: { ...initial },
        saveVisibility(key, value) {
            return new Promise((resolve, reject) => requests.push({
                key,
                value,
                finish(saved) {
                    if (saved) component.$wire.visibility[key] = value;
                    resolve(saved);
                },
                reject,
            }));
        },
    };

    return { component, requests };
}

test('a rapid reversal applies the latest choice while other switches can still save', async () => {
    const { component, requests } = preferences({ workouts: true, cardio: false });
    const first = component.change('cardio', true);
    await component.change('cardio', false);
    const strength = component.change('workouts', false);
    assert.deepEqual(requests.map(({ key, value }) => [key, value]), [['cardio', true], ['workouts', false]]);
    assert.equal(component.selected.cardio, false);

    requests[0].finish(true);
    await Promise.resolve();
    assert.deepEqual(requests.map(({ key, value }) => [key, value]), [['cardio', true], ['workouts', false], ['cardio', false]]);
    requests[1].finish(true);
    requests[2].finish(true);
    await Promise.all([first, strength]);
    assert.deepEqual(component.selected, { workouts: false, cardio: false });
    assert.deepEqual(component.$wire.visibility, component.selected);
});

test('a rejected save restores the last acknowledged value and shows a local error', async () => {
    const { component, requests } = preferences({ recovery: false });
    const failed = component.change('recovery', true);
    requests[0].reject(new Error('Network failure'));
    await failed;
    assert.equal(component.selected.recovery, false);
    assert.equal(component.saving.recovery, false);
    assert.equal(component.failed.recovery, true);

    const retry = component.change('recovery', true);
    assert.equal(component.failed.recovery, false);
    requests[1].finish(false);
    await retry;
    assert.equal(component.selected.recovery, false);
    assert.equal(component.failed.recovery, true);
});
