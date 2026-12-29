// The server keeps UTC and sends it with or without a zone ("2026-12-29T21:17:45.000000Z", "2026-12-29 21:17:45").
// People read their own clock, so every moment goes through here. Plain dates ("2026-12-29") are not moments: they stay as they are.
const RE = /^(\d{4})-(\d\d)-(\d\d)[T ](\d\d):(\d\d)(?::(\d\d))?(?:\.\d+)?\s*(Z|[+-]\d\d:?\d\d)?$/i;
const pad = (n) => String(n).padStart(2, '0');
const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

export function parseMoment(v) {
  const m = RE.exec(String(v || '').trim());
  if (!m) return null;
  let ms = Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0));
  if (m[7] && m[7].toUpperCase() !== 'Z') {
    const z = m[7].replace(':', '');
    ms -= (z[0] === '-' ? -1 : 1) * (Number(z.slice(1, 3)) * 60 + Number(z.slice(3, 5))) * 60000;
  }
  return new Date(ms);
}

/** "2026-12-30 01:17" on this phone's clock */
export const localDateTime = (v) => { const d = parseMoment(v); return d ? `${ymd(d)} ${pad(d.getHours())}:${pad(d.getMinutes())}` : String(v || '').slice(0, 16); };
/** "2026-12-30" on this phone's calendar */
export const localDate = (v) => { const d = parseMoment(v); return d ? ymd(d) : String(v || '').slice(0, 10); };
export const localToday = () => ymd(new Date());
