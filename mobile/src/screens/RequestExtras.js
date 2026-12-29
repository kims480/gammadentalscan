// Request extras: live price quote, saved price, result sharing and the DICOM viewer link.
// Prices are shown only to roles with the 'pricing.view' capability (never to doctors).
import React, { useEffect, useMemo, useRef, useState } from 'react';
import { View, Text, Linking, Share as NativeShare } from 'react-native';
import { Checkbox, TouchableRipple } from 'react-native-paper';
import { Card, H, P, Row, Chip, Button, Field, C, confirm, notify } from '../ui';
import { Ionicons } from '../ui/icons';
import { useI18n } from '../i18n';
import { useAuth } from '../auth/AuthContext';
import { Pricing, Share, Dicom, RequestExtras } from '../api/client';
import { friendlyError } from '../api/friendlyError';
import { localDate, localDateTime } from '../dates';
import { realEmail } from '../people';
import { buildPayload, totalSelected, PAYMENT_METHODS } from '../requestConfig';

const fill = (s, vars) => String(s).replace(/\{(\w+)\}/g, (_, k) => (vars && vars[k] != null ? vars[k] : ''));
const money = (v, cur) => `${Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 3 })} ${cur || ''}`.trim();

function Check({ label, on, onPress }) {
  return (
    <TouchableRipple onPress={onPress} accessibilityRole="checkbox" accessibilityState={{ checked: on }} style={{ borderRadius: 12 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', paddingVertical: 2 }}>
        <Checkbox.Android status={on ? 'checked' : 'unchecked'} onPress={onPress} color={C.primary} />
        <Text style={{ color: C.text, fontSize: 14, flex: 1, marginStart: 6 }} numberOfLines={2}>{label}</Text>
      </View>
    </TouchableRipple>
  );
}

/** Lines, subtotal, offer and total of a price object returned by the pricing API. */
export function PriceBreakdown({ price }) {
  const { t, lang } = useI18n();
  if (!price) return null;
  const lines = price.lines || [];
  return (
    <View style={{ marginTop: 8 }}>
      {lines.length === 0 ? <P muted>{t('pricing.none')}</P> : lines.map((l, i) => (
        <Row key={l.code + i} style={{ justifyContent: 'space-between', alignItems: 'flex-start', paddingVertical: 3 }}>
          {l.package ? <Ionicons name="cube" size={16} color={C.primary} style={{ marginEnd: 6, marginTop: 2 }} /> : null}
          <View style={{ flex: 1 }}>
            <Text style={{ color: C.text, fontWeight: l.package ? '700' : '400' }} numberOfLines={2}>{(lang === 'ar' && l.label_ar) || l.label}{l.qty > 1 ? ` × ${l.qty}` : ''}</Text>
            {l.includes && l.includes.length ? <Text style={{ color: C.muted, fontSize: 12 }}>{t('pkg.package')}: {l.includes.join(' + ')}</Text> : null}
          </View>
          <View style={{ alignItems: 'flex-end', marginStart: 8 }}>
            <Text style={{ color: C.text, fontWeight: '600' }}>{money(l.amount, price.currency)}</Text>
            {l.package && l.separately > l.amount ? <Text style={{ color: C.muted, fontSize: 12, textDecorationLine: 'line-through' }}>{money(l.separately, price.currency)}</Text> : null}
          </View>
        </Row>
      ))}
      {lines.length > 0 && (
        <View style={{ borderTopWidth: 1, borderTopColor: C.line, marginTop: 6, paddingTop: 6 }}>
          {price.offer ? (
            <>
              <Row style={{ justifyContent: 'space-between' }}><P muted>{t('pricing.subtotal')}</P><P muted>{money(price.subtotal, price.currency)}</P></Row>
              <Row style={{ justifyContent: 'space-between' }}>
                <Text style={{ color: C.primary, flex: 1 }} numberOfLines={2}>{t('pricing.offer')}: {price.offer.title} ({price.offer.discount}%)</Text>
                <Text style={{ color: C.primary, fontWeight: '700' }}>− {money(price.offer.amount, price.currency)}</Text>
              </Row>
            </>
          ) : null}
          <Row style={{ justifyContent: 'space-between', marginTop: 4 }}>
            <Text style={{ color: C.dark, fontWeight: '800', fontSize: 16 }}>{t('pricing.total')}</Text>
            <Text style={{ color: C.dark, fontWeight: '800', fontSize: 16 }}>{money(price.total, price.currency)}</Text>
          </Row>
        </View>
      )}
      {(price.missing || []).length > 0 && (
        <Text style={{ color: C.warn, fontSize: 12, marginTop: 6 }}>{fill(t('pricing.missing'), { x: price.missing.join(', ') })}</Text>
      )}
    </View>
  );
}

/** Live quote under the New Request form. Renders nothing unless the user may see prices. */
export function QuoteBox({ state, doctorId }) {
  const { t } = useI18n();
  const { can } = useAuth();
  const allowed = can('pricing.view');
  const [price, setPrice] = useState(null);
  const [busy, setBusy] = useState(false);
  const [failed, setFailed] = useState(false);
  const picked = totalSelected(state);
  const body = useMemo(() => {
    const d = doctorId || (state.doctor && state.doctor.id) || null;
    return JSON.stringify({ ...buildPayload(state), notes: undefined, patient: state.patient ? state.patient.id : null, doctor: d });
  }, [state, doctorId]);
  const latest = useRef('');

  useEffect(() => {
    if (!allowed) return undefined;
    if (!picked) { setPrice(null); return undefined; }
    latest.current = body;
    setBusy(true);
    const id = setTimeout(() => {
      Pricing.quote(JSON.parse(body))
        .then((r) => { if (latest.current === body) { setPrice(r.price); setFailed(false); } })
        .catch(() => { if (latest.current === body) setFailed(true); })
        .finally(() => { if (latest.current === body) setBusy(false); });
    }, 400);
    return () => clearTimeout(id);
  }, [allowed, body, picked]);

  if (!allowed) return null;
  return (
    <Card>
      <Row style={{ justifyContent: 'space-between' }}>
        <H>{t('pricing.quote')}</H>
        {busy ? <P muted>{t('pricing.quoting')}</P> : null}
      </Row>
      {failed && !price ? <P muted>{t('err.generic')}</P> : picked ? <PriceBreakdown price={price} /> : <P muted style={{ marginTop: 6 }}>{t('pricing.none')}</P>}
    </Card>
  );
}

/** Saved price (or estimate) of an existing request, with save / recalculate / unsave. */
export function PriceCard({ requestId, navigation }) {
  const { t } = useI18n();
  const { can } = useAuth();
  const allowed = can('pricing.view');
  const [state, setState] = useState(null); // { price, saved, can_save }
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (!allowed) return;
    Pricing.forRequest(requestId).then(setState).catch(() => {});
  }, [allowed, requestId]);

  if (!allowed || !state || !state.price) return null;
  const run = async (call, msg) => {
    setBusy(true);
    try { const r = await call(); setState((o) => ({ ...o, ...r })); if (msg) notify(msg); } catch (e) { notify(friendlyError(e)); } finally { setBusy(false); }
  };
  const p = state.price;
  return (
    <Card>
      <Row style={{ justifyContent: 'space-between' }}>
        <H>{t('pricing.title')}</H>
        <View style={{ paddingHorizontal: 10, paddingVertical: 3, borderRadius: 12, backgroundColor: state.saved ? C.soft : C.variant }}>
          <Text style={{ fontSize: 12, fontWeight: '700', color: state.saved ? C.dark : C.warn }}>{state.saved ? t('pricing.saved') : t('pricing.estimate')}</Text>
        </View>
      </Row>
      <PriceBreakdown price={p} />
      <P muted style={{ fontSize: 12, marginTop: 6 }}>
        {state.saved ? fill(t('pricing.savedBy'), { d: localDate(p.saved_at), n: p.saved_by || '' }) : t('pricing.fromList')}
      </P>
      {state.can_save ? (
        <View style={{ gap: 8, marginTop: 10 }}>
          <Button kind={state.saved ? 'outline' : 'primary'} icon="content-save-outline" loading={busy} title={state.saved ? t('pricing.recalc') : t('pricing.save')}
            onPress={() => run(() => Pricing.save(requestId, {}), t('pricing.priceSaved'))} />
          {state.saved && can('billing') && navigation ? <Button kind="tonal" icon="receipt" title={t('pricing.billing')} onPress={() => navigation.navigate('Billing', { request: requestId })} /> : null}
          {state.saved ? <Button kind="ghost" title={t('pricing.unsave')} onPress={() => confirm(t('pricing.unsaveAsk'), () => run(() => Pricing.remove(requestId)), t)} /> : null}
        </View>
      ) : null}
    </Card>
  );
}

const digits = (s) => String(s || '').replace(/\D+/g, '');

/** Share result files by email / WhatsApp / SMS (the server sends, or hands back a link that opens the sender's app). */
export function ShareCard({ requestId, results }) {
  const { t } = useI18n();
  const files = results || [];
  const [open, setOpen] = useState(false);
  const [info, setInfo] = useState(null);
  const [picked, setPicked] = useState({});
  const [channels, setChannels] = useState({ email: false, whatsapp: true, sms: false });
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const [done, setDone] = useState(null);

  useEffect(() => {
    if (!open || info) return;
    Share.info({ request_id: requestId }).then((r) => {
      setInfo({ ...r, people: (r.people || []).map((p) => ({ ...p, email: realEmail(p.email) })) });
      const first = (r.people || [])[0];
      if (first) { setEmail(realEmail(first.email)); setPhone(first.whatsapp || first.phone || ''); }
    }).catch((e) => setErr(friendlyError(e)));
  }, [open, info, requestId]);

  if (!files.length) return null;
  const allOn = files.every((f) => picked[f.id]);
  const labels = { email: t('share.emailCh'), whatsapp: t('share.whatsapp'), sms: t('share.sms') };

  const send = async () => {
    const ids = files.filter((f) => picked[f.id]).map((f) => f.id);
    const chosen = Object.keys(channels).filter((k) => channels[k]);
    if (!ids.length) return setErr(t('share.needFile'));
    if (!chosen.length) return setErr(t('share.needChannel'));
    setErr(''); setBusy(true);
    try {
      const res = await Share.share({
        request_id: requestId, file_ids: ids, channels: chosen,
        email: chosen.includes('email') ? email.trim() : undefined,
        phone: chosen.includes('whatsapp') || chosen.includes('sms') ? digits(phone) : undefined,
        message: message.trim() || undefined,
      });
      setDone(res);
    } catch (e) { setErr(friendlyError(e)); } finally { setBusy(false); }
  };

  return (
    <Card>
      <Row style={{ justifyContent: 'space-between' }}>
        <H>{t('share.title')}</H>
        <Button kind={open ? 'ghost' : 'tonal'} icon="share-variant" title={open ? t('close') : t('share.title')} onPress={() => { setOpen(!open); setDone(null); setErr(''); }} />
      </Row>
      {open && !done && (
        <View style={{ marginTop: 8 }}>
          <Text style={{ color: C.muted, fontWeight: '700', marginBottom: 2 }}>{t('share.files')}</Text>
          <Check label={t('share.selectAll')} on={allOn} onPress={() => setPicked(allOn ? {} : Object.fromEntries(files.map((f) => [f.id, true])))} />
          {files.map((f) => <Check key={f.id} label={f.file_name} on={!!picked[f.id]} onPress={() => setPicked((o) => ({ ...o, [f.id]: !o[f.id] }))} />)}

          {info && (info.people || []).length > 0 && (
            <>
              <Text style={{ color: C.muted, fontWeight: '700', marginTop: 12, marginBottom: 6 }}>{t('share.who')}</Text>
              <View style={{ flexDirection: 'row', flexWrap: 'wrap' }}>
                {info.people.map((p, i) => (
                  <Chip key={i} label={`${p.label}: ${p.name}`} active={email === (p.email || '') && digits(phone) === digits(p.whatsapp || p.phone)}
                    onPress={() => { setEmail(p.email || ''); setPhone(p.whatsapp || p.phone || ''); }} />
                ))}
              </View>
            </>
          )}
          <Text style={{ color: C.muted, fontWeight: '700', marginTop: 12, marginBottom: 6 }}>{t('share.channels')}</Text>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap' }}>
            {['whatsapp', 'email', 'sms'].map((k) => <Chip key={k} label={labels[k]} active={channels[k]} onPress={() => setChannels((o) => ({ ...o, [k]: !o[k] }))} />)}
          </View>
          <View style={{ marginTop: 8 }}>
            {channels.email && <Field label={t('share.email')} value={email} onChangeText={setEmail} keyboardType="email-address" />}
            {(channels.whatsapp || channels.sms) && <Field label={t('share.phone')} value={phone} onChangeText={setPhone} keyboardType="phone-pad" />}
            <Field label={t('share.message')} value={message} onChangeText={setMessage} multiline autoCapitalize="sentences" />
          </View>
          {err ? <Text style={{ color: C.danger, marginBottom: 8 }} accessibilityRole="alert">{err}</Text> : null}
          <Button icon="send" title={t('share.send')} loading={busy} onPress={send} />
        </View>
      )}
      {open && done && (
        <View style={{ marginTop: 8, gap: 8 }}>
          {(done.sent || []).length > 0 && <P>{fill(t('share.sentBy'), { x: done.sent.map((k) => labels[k]).join(', ') })}</P>}
          {Object.keys(done.errors || {}).length > 0 && <Text style={{ color: C.danger }}>{fill(t('share.errors'), { x: Object.keys(done.errors).map((k) => labels[k]).join(', ') })}</Text>}
          {Object.keys(done.links || {}).map((k) => <Button key={k} kind="tonal" icon={k === 'email' ? 'email-outline' : k === 'sms' ? 'message-text-outline' : 'whatsapp'} title={fill(t('share.openApp'), { x: labels[k] })} onPress={() => Linking.openURL(done.links[k]).catch(() => notify(t('err.generic')))} />)}
          {done.url ? <Button kind="outline" icon="link-variant" title={t('share.link')} onPress={() => NativeShare.share({ message: done.url }).catch(() => {})} /> : null}
          <P muted style={{ fontSize: 12 }}>{fill(t('share.expires'), { d: (info && info.days) || 7 })}</P>
          <Button kind="ghost" title={t('share.send')} onPress={() => setDone(null)} />
        </View>
      )}
    </Card>
  );
}

/** DICOM studies of a request with an "Open viewer" button (opens the web OHIF viewer). */
export function DicomCard({ requestId }) {
  const { t } = useI18n();
  const [data, setData] = useState(null);
  const [opening, setOpening] = useState(null);
  useEffect(() => { Dicom.studies({ request_id: requestId }).then(setData).catch(() => {}); }, [requestId]);
  if (!data || !(data.studies || []).length) return null;
  const open = async (uid) => {
    setOpening(uid);
    try { const r = await Dicom.viewerUrl({ request_id: requestId, study_uid: uid }); await Linking.openURL(r.url); } catch (e) { notify(friendlyError(e)); } finally { setOpening(null); }
  };
  return (
    <Card>
      <H>{t('dicom.title')}</H>
      {data.viewer_installed === false ? <P muted style={{ marginTop: 6 }}>{t('dicom.notInstalled')}</P> : null}
      {data.studies.map((s) => (
        <View key={s.study_uid} style={{ marginTop: 10 }}>
          <Row>
            <Ionicons name="image-multiple-outline" size={20} color={C.primary} />
            <View style={{ flex: 1, marginStart: 10 }}>
              <Text style={{ color: C.text, fontWeight: '700' }} numberOfLines={2}>{s.description}</Text>
              <P muted style={{ fontSize: 12 }}>{[(s.modalities || []).join('/'), fill(t('dicom.series'), { n: s.series_count }), fill(t('dicom.images'), { n: s.instance_count })].filter(Boolean).join(' · ')}</P>
            </View>
          </Row>
          {data.viewer_installed !== false && <Button style={{ marginTop: 8 }} kind="tonal" icon="open-in-new" title={t('dicom.open')} loading={opening === s.study_uid} onPress={() => open(s.study_uid)} />}
        </View>
      ))}
    </Card>
  );
}

/**
 * Payment method, patient age and the notes tied to the request process (GET /scanrequest/{id}/extras).
 * The server only returns internal notes to staff, so a doctor never receives them.
 * onData(extras) lets the request screen reuse the payload (e.g. for the share summary).
 */
export function CaseDetailsCard({ requestId, reloadKey, onData }) {
  const { t } = useI18n();
  const [d, setD] = useState(null);
  const [error, setError] = useState('');
  const [note, setNote] = useState('');
  const [internal, setInternal] = useState(false);
  const [busy, setBusy] = useState(false);
  const load = React.useCallback(() => RequestExtras.get(requestId).then((r) => { setD(r); setError(''); if (onData) onData(r); }).catch((e) => setError(friendlyError(e))), [requestId]); // eslint-disable-line
  useEffect(() => { load(); }, [load, reloadKey]);
  if (error && !d) return <Card><H>{t('req.caseDetails')}</H><P muted style={{ marginTop: 6 }}>{error}</P></Card>;
  if (!d) return null;

  const can = d.can || {};
  const pay = async (value) => {
    setBusy(true);
    try { const r = await RequestExtras.setPayment(requestId, value); setD(r); if (onData) onData(r); } catch (e) { notify(friendlyError(e)); } finally { setBusy(false); }
  };
  const add = async () => {
    if (!note.trim()) return;
    setBusy(true);
    try {
      await RequestExtras.addNote(requestId, { body: note.trim(), is_internal: can.internal_note && internal ? 1 : 0 });
      setNote(''); setInternal(false); await load();
    } catch (e) { notify(friendlyError(e)); } finally { setBusy(false); }
  };
  const remove = (n) => confirm(t('req.deleteNote'), async () => {
    try { await RequestExtras.deleteNote(requestId, n.id); await load(); } catch (e) { notify(friendlyError(e)); }
  }, t);

  return (
    <Card>
      <H>{t('req.caseDetails')}</H>
      <Row style={{ marginTop: 10 }}>
        <Ionicons name="account-clock" size={18} color={C.muted} />
        <P muted style={{ marginStart: 8 }}>{t('req.age')}: </P>
        <P style={{ fontWeight: '700' }}>{d.patient_age != null ? `${d.patient_age} ${t('req.years')}` : t('req.notRecorded')}</P>
      </Row>
      <Row style={{ marginTop: 8 }}>
        <Ionicons name="cash-multiple" size={18} color={C.muted} />
        <P muted style={{ marginStart: 8 }}>{t('req.payment')}: </P>
        <P style={{ fontWeight: '700' }}>{d.payment_method ? t('pay.' + d.payment_method) : t('req.notSet')}</P>
      </Row>
      {can.edit_payment ? (
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginTop: 8 }}>
          {PAYMENT_METHODS.map((m) => <Chip key={m.value} label={t('pay.' + m.value)} active={d.payment_method === m.value} onPress={() => !busy && pay(d.payment_method === m.value ? null : m.value)} />)}
        </View>
      ) : null}

      <Text style={{ color: C.muted, fontWeight: '700', marginTop: 14, marginBottom: 6 }}>{t('req.notes')}</Text>
      {(d.notes || []).length === 0 ? <P muted>{t('req.noNotes')}</P> : d.notes.map((n) => (
        <View key={n.id} style={{ marginBottom: 8, padding: 10, borderRadius: 12, backgroundColor: n.is_internal ? '#fff3e0' : C.soft }}>
          <Row style={{ flexWrap: 'wrap', gap: 6 }}>
            <Text style={{ fontWeight: '700', color: n.is_internal ? '#5d4037' : C.dark }}>{n.author ? n.author.name : '—'}</Text>
            {n.status_text ? <Text style={{ fontSize: 11, fontWeight: '800', color: C.primary }}>{n.status_text}</Text> : null}
            {n.is_internal ? <Text style={{ fontSize: 11, fontWeight: '800', color: '#e65100' }}>{t('req.internal')}</Text> : null}
            <Text style={{ fontSize: 11, color: n.is_internal ? '#5d4037' : C.muted, flex: 1 }}>{localDateTime(n.created_at)}</Text>
            {n.mine || can.edit_payment ? <TouchableRipple onPress={() => remove(n)} accessibilityLabel={t('delete')} style={{ padding: 4 }}><Ionicons name="trash" size={20} color={C.danger} /></TouchableRipple> : null}
          </Row>
          <Text style={{ color: n.is_internal ? '#3e2723' : C.text, marginTop: 4 }}>{n.body}</Text>
        </View>
      ))}
      {can.note ? (
        <View style={{ marginTop: 8 }}>
          <Field label={t('req.addNote')} value={note} onChangeText={setNote} multiline autoCapitalize="sentences" />
          {can.internal_note ? <Check label={t('req.internalHint')} on={internal} onPress={() => setInternal(!internal)} /> : null}
          <Button style={{ marginTop: 6 }} icon="send" title={t('req.addNoteBtn')} disabled={!note.trim()} loading={busy} onPress={add} />
        </View>
      ) : null}
    </Card>
  );
}

/** The referring doctor rates a Done / Delivered request (loyalty rating, same endpoint as the web RateRequest). */
export function RateCard({ requestId }) {
  const { t } = useI18n();
  const [st, setSt] = useState(null); // { can_rate, rating }
  const [stars, setStars] = useState(0);
  const [comment, setComment] = useState('');
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    RequestExtras.rating(requestId).then((r) => { setSt(r); if (r.rating) { setStars(r.rating.stars); setComment(r.rating.comment || ''); } }).catch(() => {});
  }, [requestId]);
  if (!st || !st.can_rate) return null;
  const send = async () => {
    setBusy(true);
    try { const r = await RequestExtras.rate(requestId, { stars, comment: comment.trim() }); setSt({ ...st, rating: r.rating }); notify(r.message || t('saved')); } catch (e) { notify(friendlyError(e)); } finally { setBusy(false); }
  };
  return (
    <Card>
      <H>{st.rating ? t('req.yourRating') : t('req.rate')}</H>
      <Row style={{ marginVertical: 10, justifyContent: 'center' }}>
        {[1, 2, 3, 4, 5].map((n) => (
          <TouchableRipple key={n} onPress={() => setStars(n)} borderless style={{ borderRadius: 24, padding: 4 }} accessibilityRole="button" accessibilityLabel={`${n} / 5`}>
            <Ionicons name={n <= stars ? 'star' : 'star-outline'} size={36} color="#f9a825" />
          </TouchableRipple>
        ))}
      </Row>
      <Field label={t('req.ratingComment')} value={comment} onChangeText={setComment} multiline autoCapitalize="sentences" />
      <Button icon="send" title={st.rating ? t('req.update') : t('req.sendRating')} disabled={!stars} loading={busy} onPress={send} />
    </Card>
  );
}
