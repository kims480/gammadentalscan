// Patient names and request payload. Run: node tests/people.test.js
const fs = require('fs');
const path = require('path');
const load = (f, names) => new Function(fs.readFileSync(path.join(__dirname, '../src/' + f), 'utf8').replace(/^export /gm, '') + `\nreturn { ${names} };`)();
const P = load('people.js', 'isArabic, patientName, patientOtherName, personKey, matchesPerson');
const R = load('requestConfig.js', 'defaultState, buildPayload');

let fail = 0;
const check = (ok, name) => { if (!ok) { fail++; console.log('FAIL', name); } };

const p = { id: 'PNT-00000004', code: 'PNT-00000004', name_ar: 'منى عادل', name_en: 'Mona Adel', telephone: '0111' };
check(P.isArabic('منى') && !P.isArabic('Mona') && !P.isArabic('') && !P.isArabic(null), 'Arabic letters');
check(P.patientName(p) === 'منى عادل' && P.patientOtherName(p) === 'Mona Adel', 'Arabic first, English second');
check(P.patientName({ name_en: 'Mona' }) === 'Mona' && P.patientOtherName({ name_en: 'Mona' }) === '', 'English only when there is no Arabic');
check(P.patientName(null) === '' && P.patientName({ name: 'x' }) === 'x', 'empty and short shapes');
check(P.personKey(p) === 'PNT-00000004' && P.personKey({ id: 77, code: 'DCTR-00000001' }) === 'DCTR-00000001', 'the ID goes in links, never a login number');
check(['منى', 'mona', 'pnt-00000004', '0111', ''].every((q) => P.matchesPerson(p, q)) && !P.matchesPerson(p, 'zzz'), 'search by name, ID and phone');
const s = { ...R.defaultState(), patient: p, notes: '  look at 38 ' };
check(R.buildPayload(s).notes === 'look at 38' && R.buildPayload(R.defaultState()).notes === '', "doctor's notes are sent");

console.log(fail ? fail + ' failed' : 'all people checks passed');
process.exit(fail ? 1 : 0);
