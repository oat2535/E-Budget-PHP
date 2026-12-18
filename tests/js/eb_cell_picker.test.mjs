// Run: node --test tests/js
// eb_cell_picker.js is a classic browser script (no bundler); load it in a
// sandbox that offers `module` so it exposes its pure helpers for testing.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const src = readFileSync(new URL('../../public/static/budget_app/js/eb_cell_picker.js', import.meta.url), 'utf8');
const sandbox = { module: { exports: {} } };
vm.runInNewContext(src, sandbox);
const { filterOptions, resolveCommit } = sandbox.module.exports;

const positions = ['สัตวแพทย์ทั่วไป', 'สัตวแพทย์เฉพาะทาง', 'ผู้ช่วยสัตวแพทย์', 'Toyota Yaris', 'Honda City'];
const plain = (arr) => Array.from(arr);

test('an empty query lists every option in order', () => {
    assert.deepEqual(plain(filterOptions(positions, '').items), positions);
    assert.deepEqual(plain(filterOptions(positions, '   ').items), positions);
});

test('a query matches anywhere in the name, ignoring case and surrounding spaces', () => {
    assert.deepEqual(plain(filterOptions(positions, 'เฉพาะ').items), ['สัตวแพทย์เฉพาะทาง']);
    assert.deepEqual(plain(filterOptions(positions, '  ผู้ช่วย ').items), ['ผู้ช่วยสัตวแพทย์']);
    assert.deepEqual(plain(filterOptions(positions, 'YARIS').items), ['Toyota Yaris']);
    assert.deepEqual(plain(filterOptions(positions, 'ไม่มีจริง').items), []);
});

test('Thai text typed in a different Unicode form still matches', () => {
    // "ำ" (U+0E33) vs "ํ" + "า" (U+0E4D U+0E32) — NFKC folds the second into the first.
    const names = ['ค่าน้ำมัน'];
    assert.deepEqual(plain(filterOptions(names, 'น\u0E49\u0E4D\u0E32').items), names);
});

test('results are capped at the limit and report that more exist', () => {
    const many = Array.from({ length: 10 }, (_, i) => `item ${i}`);
    const res = filterOptions(many, 'item', 3);
    assert.deepEqual(plain(res.items), ['item 0', 'item 1', 'item 2']);
    assert.equal(res.truncated, true);
    assert.equal(filterOptions(many, 'item 9', 3).truncated, false);
});

test('leaving the cell without typing or picking keeps the original value', () => {
    assert.deepEqual({ ...resolveCommit({ typed: '', picked: null, original: 'Honda City', strict: false, options: positions }) },
        { value: 'Honda City', rejected: false });
    assert.deepEqual({ ...resolveCommit({ typed: '   ', picked: null, original: 'Honda City', strict: true, options: positions }) },
        { value: 'Honda City', rejected: false });
});

test('a picked option wins over whatever was typed', () => {
    assert.deepEqual({ ...resolveCommit({ typed: 'yar', picked: 'Toyota Yaris', original: '', strict: true, options: positions }) },
        { value: 'Toyota Yaris', rejected: false });
});

test('free-text columns keep typed text that is not in the list', () => {
    assert.deepEqual({ ...resolveCommit({ typed: ' ตำแหน่งพิเศษ ', picked: null, original: '', strict: false, options: positions }) },
        { value: 'ตำแหน่งพิเศษ', rejected: false });
});

test('strict columns accept typed text only when it names an option exactly (ignoring case)', () => {
    assert.deepEqual({ ...resolveCommit({ typed: 'honda city', picked: null, original: '', strict: true, options: positions }) },
        { value: 'Honda City', rejected: false });
});

test('strict columns reject unknown text and fall back to the original value', () => {
    assert.deepEqual({ ...resolveCommit({ typed: 'มั่ว', picked: null, original: 'Honda City', strict: true, options: positions }) },
        { value: 'Honda City', rejected: true });
});
