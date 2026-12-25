import test from 'node:test';
import assert from 'node:assert/strict';
import { guardedDialog } from '../../resources/js/guarded-dialog.js';

// Invariants: an untouched popup closes at once; a changed one closes only after the person agrees to lose the change;
// a popup without closeUrl is clean when opened again; nothing closes while the form is being sent.

function popup(options = {}, agree = true) {
    const asked = [];
    const visited = [];
    const form = { values: [['_token', 'x'], ['name', 'Nhóm A']], resets: 0, reset() { this.resets += 1; this.values = [['_token', 'x'], ['name', 'Nhóm A']]; } };
    const win = {
        FormData: class { constructor(source) { this.source = source; } [Symbol.iterator]() { return this.source.values[Symbol.iterator](); } },
        LFConfirm: { open: async question => { asked.push(question); return agree; } },
        location: { assign: url => visited.push(url) },
    };
    const state = guardedDialog({ discard: { title: 'Bỏ?' }, ...options }, win);
    let closes = 0;
    state.$root = { querySelector: () => form, close() { closes += 1; state.closed(); } };
    state.$nextTick = callback => callback();
    state.init();
    return { state, form, asked, visited, closes: () => closes };
}

test('an untouched popup closes without a question', async () => {
    const { state, asked, closes, form } = popup();
    await state.requestClose();
    assert.equal(asked.length, 0);
    assert.equal(closes(), 1);
    assert.equal(form.resets, 1);
});

test('a changed popup asks: refusing keeps it open with the change, agreeing closes it clean', async () => {
    const kept = popup({}, false);
    kept.form.values[1][1] = 'Đang gõ dở';
    await kept.state.requestClose();
    assert.deepEqual(kept.asked, [{ title: 'Bỏ?', tone: 'danger' }]);
    assert.equal(kept.closes(), 0);
    assert.equal(kept.form.values[1][1], 'Đang gõ dở');

    const dropped = popup();
    dropped.form.values[1][1] = 'Đang gõ dở';
    await dropped.state.requestClose();
    assert.equal(dropped.closes(), 1);
    assert.equal(dropped.state.dirty(), false, 'opening it again starts clean');
});

test('a popup opened by the address leaves it once closed, and one shown again with errors counts as changed', async () => {
    const { state, asked, visited, form } = popup({ closeUrl: '/list', startsDirty: true });
    await state.requestClose();
    assert.equal(asked.length, 1);
    assert.deepEqual(visited, ['/list']);
    assert.equal(form.resets, 0);
});

test('nothing closes and nothing is sent twice while the form is being sent', async () => {
    const { state, closes } = popup();
    let prevented = 0;
    const event = { preventDefault: () => { prevented += 1; } };
    state.onSubmit(event);
    state.onSubmit(event);
    await state.requestClose();
    assert.equal(prevented, 1);
    assert.equal(closes(), 0);
});
