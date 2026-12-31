import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import abrMarks from '../../resources/js/components/abr-marks.js';

/* Both ears are on the page at once. Alpine puts a value that isn't named in the component into the scope they share. */
test('keeps everything of one ear in its own component', () => {
    const source = readFileSync(new URL('../../resources/js/components/abr-marks.js', import.meta.url), 'utf8');
    const written = new Set([...source.matchAll(/this\.(\w+) = /g)].map((m) => m[1]));
    assert.ok(written.has('move'));
    assert.deepEqual([...written].filter((name) => !(name in abrMarks(1))), []);
});
