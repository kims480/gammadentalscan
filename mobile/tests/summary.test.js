// Share summary + branch/permission-independent helpers. Run: node tests/summary.test.js
const fs = require('fs');
const path = require('path');
const read = (f) => fs.readFileSync(path.join(__dirname, '../src', f), 'utf8');
const dates = read('dates.js').replace(/^export /gm, '');
const cfg = read('requestConfig.js').replace(/^export /gm, '');
const sum = read('requestSummary.js').replace(/^import .*$/gm, '').replace(/^export /gm, '');
const M = new Function(dates + '\n' + cfg + '\n' + sum + '\nreturn { buildSummary, servicesOf };')();
let fail = 0;
const check = (ok, name) => { if (!ok) { fail++; console.log('FAIL', name); } };
const T = { appName: 'Gamma', status: 'Status', created: 'Created', 'branch.scan': 'Scan branch', patient: 'Patient', doctor: 'Doctor', 'req.payment': 'Payment', purposes: 'Purpose',
  imaging2d: '2D', imaging3d: '3D', printing: 'Printing', photography: 'Photography', delivery: 'Delivery', 'req.years': 'years', 'req.notes': 'Notes' };
const t = (k) => T[k] || k;
const r = {
  rqNum: 'RQ-1', created_at: '2026-01-02T10:30:00Z', patient: 'Sam', doctor_details: { name: 'Dr X' },
  purposesFinal: { Implant: true, Lesion: false }, getOtherPurpose: 'Custom', twoDImaging: { DigitalPanotama: true, TMJleft: true, TMJright: true },
  threeDImaging: { GammaTeethUR1: true, GammaTeethLL3: 'true', GammaTeethLR2: false }, ThreeDPrinting: {}, Photography: { UpperArch: 1 }, requiredPhoto: { cdOnly: true },
};
const out = M.buildSummary(r, { t, statusText: 'Done', branch: 'Nasr City', payment: 'Cash', age: 31, notes: [{ author: { name: 'A' }, body: 'public one' }, { author: { name: 'B' }, body: 'SECRET', is_internal: true }] });
check(out.includes('RQ-1') && out.includes('Status: Done') && out.includes('Scan branch: Nasr City') && out.includes('Payment: Cash'), 'header lines');
check(out.includes('Patient: Sam (31 years)') && out.includes('Doctor: Dr X'), 'patient + age + doctor');
check(out.includes('Purpose: Implant, Custom') && out.includes('3D: UR1, LL3') && !out.includes('LR2'), 'purposes and teeth');
check(out.includes('TMJ (both)') && out.includes('Digital Panoramic'), '2D + TMJ side');
check(out.includes('Photography: Upper Arch') && out.includes('Delivery: CD Only') && !out.includes('Printing'), 'groups, empty ones skipped');
check(out.includes('public one') && !out.includes('SECRET'), 'internal notes never shared');
check(!/price|total|EGP/i.test(out), 'no prices');
console.log(fail ? `${fail} FAILED` : 'all summary checks passed');
process.exit(fail ? 1 : 0);
