// Locale checks. Run: node tests/locale.test.js
//  - Arabic has every English key and vice versa (each file and the base dictionary)
//  - every literal t('key') used in src exists in the English dictionary
const fs = require('fs');
const path = require('path');
const src = path.join(__dirname, '../src');
let fail = 0;
const check = (ok, msg) => { if (!ok) { fail++; console.log('FAIL', msg); } };

const dict = { en: {}, ar: {} };
// base dictionary in i18n.js
const i18n = fs.readFileSync(path.join(src, 'i18n.js'), 'utf8');
['EN', 'AR'].forEach((k) => {
  const m = new RegExp('const ' + k + ' = (\\{[\\s\\S]*?\\n\\});').exec(i18n);
  check(!!m, 'found ' + k + ' in i18n.js');
  if (m) Object.assign(dict[k.toLowerCase()], new Function('return ' + m[1])());
});
check(Object.keys(dict.en).filter((k) => !(k in dict.ar)).length === 0, 'i18n.js: Arabic lacks ' + Object.keys(dict.en).filter((k) => !(k in dict.ar)).join(', '));
// locale files
fs.readdirSync(path.join(src, 'locale')).filter((f) => f !== 'index.js').forEach((f) => {
  const code = fs.readFileSync(path.join(src, 'locale', f), 'utf8').replace(/^export default /m, 'return ');
  const d = new Function(code)();
  const miss = (a, b) => Object.keys(a).filter((k) => !(k in b));
  check(miss(d.en, d.ar).length === 0, f + ': Arabic lacks ' + miss(d.en, d.ar).join(', '));
  check(miss(d.ar, d.en).length === 0, f + ': English lacks ' + miss(d.ar, d.en).join(', '));
  Object.assign(dict.en, d.en); Object.assign(dict.ar, d.ar);
});

// literal keys used in code (dynamic keys such as t('pay.' + x) are checked by their known sets below)
const files = [];
(function walk(d) { fs.readdirSync(d, { withFileTypes: true }).forEach((e) => { const p = path.join(d, e.name); if (e.isDirectory()) walk(p); else if (/\.js$/.test(e.name)) files.push(p); }); })(src);
files.forEach((f) => {
  const text = fs.readFileSync(f, 'utf8');
  const re = /\bt\('([A-Za-z0-9_.]+)'\)/g;
  let m;
  while ((m = re.exec(text))) check(m[1] in dict.en, `${path.relative(src, f)} uses missing key ${m[1]}`);
});
['cash', 'card', 'bank_transfer', 'mobile_wallet', 'insurance', 'credit', 'other'].forEach((k) => check('pay.' + k in dict.en && 'pay.' + k in dict.ar, 'pay.' + k));
['SUPER_ADMIN', 'DEVELOPER', 'ADMIN', 'CASHIER', 'RADIOLOGIST', 'DOCTOR', 'USER'].forEach((r) => check('role.' + r in dict.en && 'role.' + r in dict.ar, 'role.' + r));
['phone', 'email', 'name'].forEach((k) => check('doc.reason.' + k in dict.en, 'doc.reason.' + k));
console.log(fail ? `${fail} FAILED` : 'all locale checks passed');
process.exit(fail ? 1 : 0);
