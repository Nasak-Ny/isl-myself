import assert from 'node:assert/strict';
import test from 'node:test';

globalThis.document = { addEventListener() {} };
const { draftValuesChanged } = await import('../../resources/js/workout-draft-guard.js');

test('equivalent nested schedule drafts do not prompt before closing', () => {
    const baseline = { default_amount: '0.500', slots: { morning: { label: 'Morning', amount: '1.250', weekdays: { 1: true, 2: false } } } };
    const draft = structuredClone(baseline);
    draft.default_amount = '0.5';
    draft.slots.morning.amount = '1.25';
    assert.equal(draftValuesChanged(baseline, draft, ['default_amount', 'amount']), false);
    draft.slots.morning.weekdays[2] = true;
    assert.equal(draftValuesChanged(baseline, draft, ['default_amount', 'amount']), true);
});

test('adding or removing a schedule slot counts as an unsaved change', () => {
    const baseline = { slots: { morning: { label: '', amount: '1' } } };
    assert.equal(draftValuesChanged(baseline, { slots: [] }), true);
    assert.equal(draftValuesChanged(baseline, { slots: { morning: baseline.slots.morning, evening: { label: 'Evening', amount: '1' } } }), true);
});
