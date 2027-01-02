// Run with: node --test tests/js/frame.test.mjs
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { align, bounds, cropSide, distribute, nearest, resize } from '../../resources/js/components/frame/geometry.js';
import * as rich from '../../resources/js/components/frame/rich-text.js';

const box = { x: 10, y: 10, w: 40, h: 20, rot: 0 };
const near = (a, b, by = 0.03) => assert.ok(Math.abs(a - b) <= by, `${a} is not ${b}`);

test('a turned item takes the room of its corners', () => {
    const b = bounds({ ...box, rot: 90 });
    near(b.x, 20); near(b.y, 0); near(b.w, 20); near(b.h, 40);
});

test('resizing keeps the opposite side where it is', () => {
    assert.deepEqual(resize(box, 'e', 10, 99), { x: 10, y: 10, w: 50, h: 20 });
    assert.deepEqual(resize(box, 'nw', 5, 5), { x: 15, y: 15, w: 35, h: 15 });
    assert.deepEqual(resize(box, 'w', 100, 0), { x: 48, y: 10, w: 2, h: 20 });
    assert.deepEqual(resize(box, 'se', 20, 0, { ratio: true }), { x: 10, y: 10, w: 60, h: 30 });
    // Turned a quarter: its right side points down.
    const r = resize({ ...box, rot: 90 }, 'e', 0, 10);
    near(r.w, 50); near(bounds({ ...r, rot: 90 }).y, 0); near(bounds({ ...r, rot: 90 }).h, 50);
});

test('cropping hides a part without changing the size of the picture', () => {
    const cut = cropSide({ ...box, crop: [0, 0, 0, 0] }, 'e', -10, 0);
    assert.deepEqual([cut.x, cut.w, cut.crop], [10, 30, [0, 0, 0.25, 0]]);
    const back = cropSide({ ...box, ...cut }, 'e', 500, 0);
    assert.deepEqual([back.w, back.crop], [40, [0, 0, 0, 0]]);
});

test('finds the nearest guide line within reach', () => {
    assert.deepEqual(nearest([9.5, 30], [10, 31], 1), { by: 0.5, at: [10], hit: true });
    assert.equal(nearest([5], [10], 1).hit, false);
});

test('lines up and spreads evenly', () => {
    const boxes = [{ x: 0, y: 0, w: 10, h: 5 }, { x: 50, y: 9, w: 10, h: 5 }, { x: 14, y: 3, w: 20, h: 5 }];
    assert.deepEqual(align(boxes, { x: 0, y: 0, w: 60, h: 20 }, 'right'), [{ x: 50 }, { x: 50 }, { x: 40 }]);
    assert.deepEqual(distribute(boxes), [0, 50, 20]);
});

const base = { size: 10, color: '#000000', font: 'arial' };
const paras = [{ align: 'left', runs: [{ t: 'Hearing Care' }] }, { align: 'center', runs: [{ t: 'Bahawalpur', b: true }] }];

test('changes the look of some words only', () => {
    const red = rich.style(paras, 8, 16, { c: '#c0392b' });
    assert.deepEqual(red[0].runs, [{ t: 'Hearing ' }, { t: 'Care', c: '#c0392b' }]);
    assert.deepEqual(red[1].runs, [{ t: 'Bah', b: true, c: '#c0392b' }, { t: 'awalpur', b: true }]);
    assert.equal(rich.plain(red), 'Hearing Care\nBahawalpur');
    assert.deepEqual(rich.style(red, 0, 99, { c: null }), paras);
    assert.equal(rich.styleOf(red, 8, 12, base).c, '#c0392b');
    assert.equal(rich.styleOf(red, 0, 12, base).c, null);
    assert.equal(rich.styleOf(red, 13, 15, base).b, true);
    assert.deepEqual(rich.parasBetween(paras, 2, 4), [0]);
    assert.deepEqual(rich.parasBetween(paras, 2, 14), [0, 1]);
});

test('makes all sizes of a text larger together', () => {
    const big = rich.scale({ size: 10, paras: [{ align: 'left', runs: [{ t: 'a', s: 20 }, { t: 'b' }] }] }, 1.5);
    assert.deepEqual([big.size, big.paras[0].runs], [15, [{ t: 'a', s: 30 }, { t: 'b' }]]);
});

test('shows clinic details filled in, and never text as code', () => {
    const html = rich.toHtml([{ align: 'left', runs: [{ t: '{clinic} {email} <b>' }] }], { arial: 'Arial' }, { clinic: 'A & B', email: '' }, { email: 'Email' });
    assert.match(html, /A &amp; B \[Email\] &lt;b&gt;/);
});
