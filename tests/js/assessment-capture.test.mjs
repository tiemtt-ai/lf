import test from 'node:test';
import assert from 'node:assert/strict';

const { fitSize, boxBetween, nudgeBox } = await import('../../resources/js/assessment-capture.js');

test('a photo keeps its shape and is only ever made smaller', () => {
    assert.deepEqual(fitSize(4000, 3000, 2000), { width: 2000, height: 1500 });
    assert.deepEqual(fitSize(800, 600, 2000), { width: 800, height: 600 });
});

test('a frame dragged in any direction stays on the page', () => {
    assert.deepEqual(boxBetween({ x: 80, y: 50 }, { x: 20, y: 10 }, 100, 100), { x: 0.2, y: 0.1, w: 0.6000000000000001, h: 0.4 });
    assert.deepEqual(boxBetween({ x: 50, y: 50 }, { x: 400, y: -20 }, 100, 100), { x: 0.5, y: 0, w: 0.5, h: 0.5 });
});

test('the keyboard moves and resizes the frame inside the page', () => {
    const box = { x: 0.5, y: 0, w: 0.5, h: 0.5 };
    assert.equal(nudgeBox(box, 'ArrowRight', false).x, 0.5);
    assert.equal(nudgeBox(box, 'ArrowUp', false).y, 0);
    assert.equal(nudgeBox(box, 'ArrowLeft', false).x, 0.49);
    assert.equal(nudgeBox(box, 'ArrowRight', true).w, 0.5);
    assert.equal(nudgeBox(box, 'ArrowDown', true).h, 0.51);
});
