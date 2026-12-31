// Run with: node --test tests/js/history-text.test.mjs
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { add, compose, find, mentions, remove, replace, tidyTime } from '../../resources/js/history-text.js';

const tinnitus = { label: 'Tinnitus', yes: 'H/O [ear] tinnitus.', no: 'No H/O tinnitus.', ear: true, time: true };

test('puts the ear and the time into the sentence', () => {
    assert.equal(compose(tinnitus, 'yes'), 'H/O tinnitus.');
    assert.equal(compose(tinnitus, 'yes', 'both', [], ' at  times. '), 'H/O B/L tinnitus at times.');
    assert.equal(compose(tinnitus, 'no', 'both', ['at times'], 'at times'), 'No H/O tinnitus.');
    assert.equal(compose({ ...tinnitus, yes: 'H/O tinnitus.' }, 'yes', 'left'), 'H/O left tinnitus.');
    assert.equal(compose({ ...tinnitus, yes: '[ear] ear pain.' }, 'yes', 'right', [], 'for 1.5 years'), 'Right ear pain for 1.5 years.');
    assert.equal(compose({ ...tinnitus, ear: false, time: false, yes: 'H/O tinnitus.' }, 'yes', 'left', [], 'at times'), 'H/O tinnitus.');
});

test('adds the choices that were clicked', () => {
    assert.equal(compose(tinnitus, 'yes', 'both', ['at times', 'pulsatile']), 'H/O B/L tinnitus at times, pulsatile.');
    assert.equal(compose(tinnitus, 'yes', null, ['continuous', 'non pulsatile'], '2 years'), 'H/O tinnitus, continuous, non pulsatile, since 2 years.');
    assert.equal(compose({ yes: 'H/O vertigo.' }, 'yes', null, ['lasting for few seconds to minutes']), 'H/O vertigo lasting for few seconds to minutes.');
});

test('completes a time that is typed short', () => {
    const typed = { '1year': 'since 1 year', '2 year': 'since 2 years', '3 Years.': 'since 3 years', 'few years': 'since few years', '6months': 'since 6 months', 'for 1 week': 'for 1 week', '10 min': 'for 10 minutes', 'since 2 yr': 'since 2 years', 'at night': 'at night', 'since birth': 'since birth', 'years': 'years', '': '' };
    for (const [from, to] of Object.entries(typed)) assert.equal(tidyTime(from), to);
    for (const to of Object.values(typed)) assert.equal(tidyTime(to), to);
});

test('does not find a Yes sentence inside the No sentence', () => {
    assert.equal(find('No H/O tinnitus.', 'H/O tinnitus.'), -1);
    assert.equal(find('No H/O tinnitus. H/O tinnitus.', 'H/O tinnitus.'), 17);
    assert.equal(find('Typed\nH/O tinnitus.', 'H/O tinnitus.'), 6);
});

test('adds, replaces and removes only its own sentence', () => {
    assert.equal(add('', 'B.'), 'B.');
    assert.equal(add('Typed by hand', 'B.'), 'Typed by hand. B.');
    assert.equal(add('Typed.\n', 'B.'), 'Typed.\nB.');
    assert.equal(replace('A. No H/O tinnitus. C.', 'No H/O tinnitus.', 'H/O tinnitus at times.'), 'A. H/O tinnitus at times. C.');
    assert.equal(remove('A. B. C.', 'B.'), 'A. C.');
    assert.equal(remove('A. B.', 'B.'), 'A.');
    assert.equal(remove('A. B.\nC.', 'B.'), 'A.\nC.');
    assert.equal(remove('B.', 'B.'), '');
    assert.equal(remove('A. Changed by hand.', 'B.'), 'A. Changed by hand.');
});

test('sees what was typed about the same thing', () => {
    assert.equal(mentions('He hears tinnitus at night', tinnitus), true);
    assert.equal(mentions('No H/O earache.', tinnitus), false);
    assert.equal(mentions('Father has hearing loss', { label: 'Family H/O hearing loss', no: 'No family H/O hearing loss.' }), true);
});
