// Same file as resources/js/utils/crossfilter.js on the website (kept in step by tests/dashboard.test.js).
/**
 * Dashboard charts that filter each other. Rows come from /api/dashboard (facts.rows):
 * [request id, "YYYY-MM-DD", status index, doctor index, patient index, [purpose indexes]].
 * A filter is { time: [], status: [], doctor: [], purpose: [] }: values of one chart add up (or),
 * different charts narrow each other (and). A chart ignores its own filter, so its other bars stay clickable.
 */
export const emptyFilter = () => ({ time: [], status: [], doctor: [], purpose: [] });

export const isFiltered = (f) => Object.keys(f).some((k) => f[k].length > 0);

const VALUES = {
  time: (r, monthly) => [monthly ? r[1].slice(0, 7) : r[1]],
  status: (r) => [r[2]],
  doctor: (r) => [r[3]],
  purpose: (r) => r[5],
};

export function matching(rows, filter, monthly, except) {
  const dims = Object.keys(VALUES).filter((d) => d !== except && filter[d].length);
  return rows.filter((r) => dims.every((d) => VALUES[d](r, monthly).some((v) => filter[d].indexOf(v) > -1)));
}

/** value => number of requests, for one chart */
export function countBy(rows, dim, monthly) {
  const out = {};
  rows.forEach((r) => VALUES[dim](r, monthly).forEach((v) => { out[v] = (out[v] || 0) + 1; }));
  return out;
}

/** The keys of the time chart, oldest first: 30 days or 12 months ending today. */
export function timeKeys(today, monthly) {
  const [y, m, d] = today.split("-").map(Number);
  const out = [];
  for (let i = monthly ? 11 : 29; i >= 0; i--) {
    const at = monthly ? new Date(Date.UTC(y, m - 1 - i, 1)) : new Date(Date.UTC(y, m - 1, d - i));
    out.push(at.toISOString().slice(0, monthly ? 7 : 10));
  }
  return out;
}

/** The busiest entries first; chosen ones stay in the list even when others overtake them. */
export function top(counts, chosen, size) {
  const keys = Object.keys(counts).map(Number).filter((k) => k >= 0);
  chosen.forEach((k) => { if (keys.indexOf(k) < 0) keys.push(k); });
  keys.sort((a, b) => (counts[b] || 0) - (counts[a] || 0) || a - b);
  const first = keys.slice(0, size);
  const lost = chosen.filter((k) => first.indexOf(k) < 0);
  return first.slice(0, Math.max(0, size - lost.length)).concat(lost);
}

/** A click picks one value or lets it go; with Ctrl/Cmd/Shift it is added to the others. */
export function toggle(list, value, add) {
  const has = list.indexOf(value) > -1;
  if (add) return has ? list.filter((v) => v !== value) : list.concat([value]);
  return has && list.length === 1 ? [] : [value];
}
