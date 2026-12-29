// Same rules as resources/js/utils/people.js on the website: the Arabic name is the official one and
// PNT-/DCTR- codes are the IDs people see and that go in requests.
const ARABIC = /[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF\uFB50-\uFDFF\uFE70-\uFEFF]/;
const clean = (v) => String(v || '').trim();

export const isArabic = (v) => ARABIC.test(clean(v));
export const patientName = (p) => (p ? clean(p.name_ar) || clean(p.name_en) || clean(p.display_name || p.name) : '');
export const patientOtherName = (p) => { const en = clean(p && p.name_en); return en && en !== patientName(p) ? en : ''; };
export const personKey = (p) => (p && (p.code || p.id)) || null;
/** text search over a patient or doctor: names, ID, phone, email */
export const matchesPerson = (p, q) => {
  const s = clean(q).toLowerCase();
  return !s || [p.name_ar, p.name_en, p.name, p.code, p.telephone || p.phone, p.email].map(clean).join(' ').toLowerCase().includes(s);
};
/** Doctors without a login have a made-up address that nobody can write to. */
export const realEmail = (v) => { const e = clean(v); return /@no-login\.invalid$/i.test(e) ? '' : e; };
