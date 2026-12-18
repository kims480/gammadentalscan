// Plain-text summary of a request for the platform Share sheet ("print / share request details").
// Never contains prices, payments totals or internal notes.
import { PURPOSES, TWO_D, PHOTOGRAPHY, PRINTING, DELIVERY } from './requestConfig';

const trueKeys = (o) => Object.keys(o || {}).filter((k) => o[k] === true || o[k] === 'true' || o[k] === 1 || o[k] === '1');
const label = (list, k) => (list.find((i) => i.key === k) || { label: k }).label;

/** Groups of selected services from the keys a request carries (purposesFinal, twoDImaging, ...). */
export function servicesOf(r) {
  const tmj = trueKeys(r.twoDImaging).filter((k) => k.startsWith('TMJ'));
  const tmjSide = tmj.includes('TMJboth') || (tmj.includes('TMJleft') && tmj.includes('TMJright')) ? 'both' : tmj.includes('TMJright') ? 'right' : tmj.includes('TMJleft') ? 'left' : '';
  return {
    purposes: [...trueKeys(r.purposesFinal).map((k) => label(PURPOSES, k)), ...(r.getOtherPurpose ? [r.getOtherPurpose] : [])],
    twoD: [...trueKeys(r.twoDImaging).filter((k) => !k.startsWith('TMJ')).map((k) => label(TWO_D, k)), ...(tmj.length ? ['TMJ' + (tmjSide ? ' (' + tmjSide + ')' : '')] : [])],
    teeth: trueKeys(r.threeDImaging).map((k) => k.replace('GammaTeeth', '')),
    printing: trueKeys(r.ThreeDPrinting).map((k) => label(PRINTING, k)),
    photography: trueKeys(r.Photography).map((k) => label(PHOTOGRAPHY, k)),
    delivery: typeof r.requiredPhoto === 'string' ? (r.requiredPhoto ? [r.requiredPhoto] : []) : trueKeys(r.requiredPhoto).map((k) => label(DELIVERY, k)),
  };
}

/**
 * opts: { t, statusText, branch, payment, age, notes } - notes must already be limited to what the viewer may see;
 * internal notes are dropped here as well.
 */
export function buildSummary(r, opts) {
  const { t } = opts;
  const g = servicesOf(r);
  const line = (k, v) => (v ? `${t(k)}: ${v}` : null);
  const patient = (r.patient_details && (r.patient_details.name_en || r.patient_details.name_ar)) || r.patient || '';
  const out = [
    `${t('appName')} - ${t('requests.title')} ${r.rqNum}`,
    line('status', opts.statusText),
    line('created', String(r.created_at || '').replace('T', ' ').slice(0, 16)),
    line('branch.scan', opts.branch),
    line('patient', patient + (opts.age != null ? ` (${opts.age} ${t('req.years')})` : '')),
    line('doctor', r.doctor_details && r.doctor_details.name),
    line('req.payment', opts.payment),
    '',
    line('purposes', g.purposes.join(', ')),
    line('imaging2d', g.twoD.join(', ')),
    line('imaging3d', g.teeth.join(', ')),
    line('printing', g.printing.join(', ')),
    line('photography', g.photography.join(', ')),
    line('delivery', g.delivery.join(', ')),
  ];
  const notes = (opts.notes || []).filter((n) => !n.is_internal);
  if (notes.length) {
    out.push('', t('req.notes') + ':');
    notes.forEach((n) => out.push(`- ${n.author ? n.author.name + ': ' : ''}${n.body}`));
  }
  return out.filter((x) => x !== null).join('\n').replace(/\n{3,}/g, '\n\n');
}
