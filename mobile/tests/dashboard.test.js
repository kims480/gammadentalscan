// Local time, notes, packages and the charts that filter each other. Run: node tests/dashboard.test.js
process.env.TZ = 'Asia/Muscat'; // UTC+4, no summer time
const fs = require('fs');
const path = require('path');
const read = (f) => fs.readFileSync(path.join(__dirname, '../src', f), 'utf8').replace(/^import .*$/gm, '').replace(/^export /gm, '');
const load = (files, names) => new Function(files.map(read).join('\n') + `\nreturn { ${names} };`)();
let fail = 0;
const check = (ok, name) => { if (!ok) { fail++; console.log('FAIL', name); } };
const same = (a, b, name) => check(JSON.stringify(a) === JSON.stringify(b), `${name}: ${JSON.stringify(a)}`);

const D = load(['dates.js'], 'localDateTime, localDate');
same(['2026-12-29T21:17:45.000000Z', '2026-12-29 21:17:45', '2026-12-29T21:17:45+00:00', '2026-12-30T01:17:45+04:00'].map(D.localDateTime), Array(4).fill('2026-12-30 01:17'), 'every server format is shown in local time');
same([D.localDate('2026-12-29 21:17:45'), D.localDate('2026-12-29'), D.localDate(null), D.localDateTime('')], ['2026-12-30', '2026-12-29', '', ''], 'plain dates stay, empty stays empty');

const N = load(['dates.js', 'requestNotes.js'], 'visibleNotes');
const extras = { notes: [{ id: 1, body: 'look at 38', author: { name: 'Dr A' }, created_at: '2026-12-29 20:00:00' }, { id: 2, body: 'SECRET', is_internal: true }] };
same(N.visibleNotes({ notes: [] }, extras), [{ id: 1, body: 'look at 38', meta: 'Dr A · 2026-12-30 00:00' }], 'internal notes stay out');
same(N.visibleNotes({ notes: [{ id: 3, body: 'x', by: 'Dr B', at: '2026-12-29T20:00:00+00:00' }] }, null), [{ id: 3, body: 'x', meta: 'Dr B · 2026-12-30 00:00' }], 'the notes of the request until the details are loaded');
same(N.visibleNotes({}, null), [], 'no notes');

const P = load(['packages.js'], 'toForm, formItems, separately, packageChoices');
const services = [{ code: 'cbct.tooth.UR1', price: 100 }, { code: 'purpose.Impaction', price: 300 }, { code: 'cbct.tooth.UR2', price: 120 }, { code: 'photo.x', price: null }];
const items = [{ code: 'purpose.Impaction' }, { code: 'cbct.tooth.*', min: 2, max: null }];
same(P.formItems(P.toForm({ id: 1, name: 'a', price: 5, items })), items, 'editing keeps the services');
same(P.separately(items, services), { sum: 500, open: true }, 'price one by one, from the smallest number of teeth');
same(P.separately([{ code: 'cbct.tooth.*', min: 2, max: 2 }, { code: 'photo.x' }], services), { sum: 200, open: false }, 'exact teeth');
same(P.packageChoices(services).map((s) => s.code)[0], 'purpose.Impaction', 'single teeth last');

const X = load(['crossfilter.js'], 'matching, countBy, emptyFilter, timeKeys, toggle, top');
const rows = [[1, '2026-12-01', 0, 0, 0, [0, 1]], [2, '2026-12-02', 1, 0, 1, [1]], [3, '2026-12-02', 0, 1, 2, []]];
const f = { ...X.emptyFilter(), status: [0] };
same(X.matching(rows, f, false).map((r) => r[0]), [1, 3], 'one chart filters the list');
same([X.countBy(X.matching(rows, f, false, 'status'), 'status'), X.countBy(X.matching(rows, f, false, 'doctor'), 'doctor')], [{ 0: 2, 1: 1 }, { 0: 1, 1: 1 }], 'a chart ignores its own choice, the others follow it');
same([X.timeKeys('2026-12-30', false).length, X.timeKeys('2026-12-30', true)[0], X.toggle([1], 2, true), X.toggle([1, 2], 1, true)], [30, '2026-01', [1, 2], [2]], 'periods and tapping');
const web = path.join(__dirname, '../../resources/js/utils/crossfilter.js');
const flat = (s) => s.replace(/\r/g, '');
if (fs.existsSync(web)) check(flat(fs.readFileSync(path.join(__dirname, '../src/crossfilter.js'), 'utf8')).endsWith(flat(fs.readFileSync(web, 'utf8'))), 'crossfilter.js is the same as on the website');

console.log(fail ? `${fail} FAILED` : 'all dashboard checks passed');
process.exit(fail ? 1 : 0);
