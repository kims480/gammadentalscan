import { translate } from '../i18n';

// A server message is only shown when it reads like a sentence a person can act on.
const human = (m) =>
  typeof m === 'string' &&
  m.trim().length > 0 &&
  m.length <= 160 &&
  !/SQLSTATE|Exception|Stack trace|Undefined|Trying to|Call to|vendor\/|Server Error|status code|<\w+>/i.test(m) &&
  !/^(the given data was invalid\.?|unauthenticated\.?|forbidden\.?)$/i.test(m.trim());

const firstValidation = (data) => {
  for (const pool of [data && data.errors, data && data.error]) {
    if (pool && typeof pool === 'object') {
      const first = Object.values(pool).reduce((a, v) => a.concat(v), []).find((v) => typeof v === 'string' && v.trim());
      if (first) return first;
    }
  }
  return null;
};

/** Turns any thrown error into a short, translated sentence. Never shows "status code 422". */
export function friendlyError(err, fallbackKey = 'err.generic') {
  const t = (k) => translate(k);
  if (!err) return t(fallbackKey);
  const res = err.response;
  if (!res) {
    if (err.code === 'ECONNABORTED' || /timeout/i.test(err.message || '')) return t('err.timeout');
    return t('err.network');
  }
  const s = res.status;
  const data = res.data;
  if (s === 422 || s === 406) {
    const v = firstValidation(data);
    if (v) return v;
    return t('err.422');
  }
  if (s >= 400 && s < 500 && s !== 401 && s !== 403 && s !== 404 && s !== 429 && data) {
    const m = data.message || data.Message;
    if (human(m)) return m;
  }
  if (s === 401) return t('err.401');
  if (s === 403) return t('err.403');
  if (s === 404) return t('err.404');
  if (s === 429) return t('err.429');
  if (s >= 500) return t('err.5xx');
  return t(fallbackKey);
}
