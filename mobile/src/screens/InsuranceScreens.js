import React, { useEffect, useMemo, useState } from 'react';
import { View, Text, FlatList, RefreshControl, TouchableOpacity } from 'react-native';
import { Ionicons } from '../ui/icons';
import { Screen, Card, H, P, Row, Chip, Button, Field, Fab, Loading, ErrorState, Empty, IconBadge, C, confirm, notify } from '../ui';
import { useI18n } from '../i18n';
import { useAuth } from '../auth/AuthContext';
import { useLoad } from '../hooks';
import { Insurance } from '../api/client';
import { friendlyError } from '../api/friendlyError';
import { localToday } from '../dates';

// ---- helpers ----------------------------------------------------------------------------------
const num = (v) => {
  const n = Number(v);
  return Number.isFinite(n) ? n : 0;
};
const money = (v, cur) => num(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 3 }) + (cur ? ' ' + cur : '');
const optNum = (v) => (v === '' || v == null ? null : num(v));
const today = localToday;
/** t() takes no parameters, so `{n}` placeholders are filled in here. */
const tf = (t, key, vars) => t(key).replace(/\{(\w+)\}/g, (_, k) => (vars[k] != null ? vars[k] : ''));

const CLAIM_TONE = { draft: ['#e1e3dd', '#191d17'], submitted: ['#d6e6ff', '#00315f'], partial: ['#ffdcc0', '#2e1500'], settled: ['#c9f0c1', '#002204'] };

function Badge({ label, tone }) {
  const [bg, fg] = tone;
  return (
    <View style={{ backgroundColor: bg, borderRadius: 100, paddingHorizontal: 10, paddingVertical: 3, alignSelf: 'flex-start' }}>
      <Text style={{ color: fg, fontSize: 12, fontWeight: '800' }}>{label}</Text>
    </View>
  );
}

function Figure({ label, value, currency, color }) {
  return (
    <View style={{ flex: 1, minWidth: 90 }}>
      <Text style={{ color: C.muted, fontSize: 12 }} numberOfLines={1}>{label}</Text>
      <Text style={{ color: color || C.text, fontWeight: '800', fontSize: 15 }} numberOfLines={1}>{money(value, currency)}</Text>
    </View>
  );
}

function KV({ label, value }) {
  if (value == null || value === '') return null;
  return (
    <Row style={{ justifyContent: 'space-between', paddingVertical: 3 }}>
      <Text style={{ color: C.muted, fontSize: 13, flexShrink: 1 }}>{label}</Text>
      <Text style={{ color: C.text, fontWeight: '600', fontSize: 14, marginStart: 12, flexShrink: 1 }}>{value}</Text>
    </Row>
  );
}

/** One-line description of how a company's contract splits an invoice. */
function termsText(i, t, cur) {
  const parts = [];
  if (num(i.discount_percent) > 0) parts.push(tf(t, 'insurance.discountOf', { n: num(i.discount_percent) }));
  if (i.patient_type === 'percent') parts.push(tf(t, 'insurance.patientPercent', { n: num(i.patient_value) }));
  else if (i.patient_type === 'fixed') parts.push(tf(t, 'insurance.patientFixed', { n: money(i.patient_value, cur) }));
  else parts.push(t('insurance.patientNone'));
  return parts.join(' · ');
}

// ---- list of companies ------------------------------------------------------------------------
export function InsuranceListScreen({ navigation }) {
  const { t } = useI18n();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Insurance.list(), []);
  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  const cur = data.currency;
  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      <FlatList data={data.insurers || []} keyExtractor={(i) => String(i.id)} contentContainerStyle={{ padding: 12, gap: 10, paddingBottom: 96 }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} colors={[C.primary]} />}
        ListEmptyComponent={<Empty icon="shield-check-outline" text={t('insurance.empty')} />}
        renderItem={({ item: i }) => {
          const f = i.figures || {};
          return (
            <Card onPress={() => navigation.navigate('InsuranceDetail', { id: i.id })}>
              <Row>
                <IconBadge icon="shield-check-outline" />
                <View style={{ marginStart: 12, flex: 1 }}>
                  <Text style={{ fontWeight: '800', color: C.text, fontSize: 16 }} numberOfLines={1}>{i.name}</Text>
                  {i.name_ar ? <P muted numberOfLines={1}>{i.name_ar}</P> : null}
                </View>
                {!i.active ? <Badge label={t('inactive')} tone={CLAIM_TONE.draft} /> : null}
              </Row>
              <P muted style={{ marginTop: 8, fontSize: 13 }}>{termsText(i, t, cur)}</P>
              <Row style={{ marginTop: 10, flexWrap: 'wrap', gap: 8 }}>
                <Figure label={t('insurance.toClaim')} value={f.unclaimed} currency={cur} />
                <Figure label={t('insurance.claimed')} value={f.claimed} currency={cur} />
                <Figure label={t('insurance.received')} value={f.received} currency={cur} color={C.primary} />
                <Figure label={t('insurance.outstanding')} value={f.outstanding} currency={cur} color={num(f.outstanding) > 0 ? C.warn : C.text} />
              </Row>
            </Card>
          );
        }} />
      {data.can_manage ? <Fab icon="plus" label={t('insurance.addCompany')} onPress={() => navigation.navigate('InsuranceForm')} /> : null}
    </View>
  );
}

// ---- one company: terms, invoices not yet claimed, claims -------------------------------------
export function InsuranceDetailScreen({ route, navigation }) {
  const { t } = useI18n();
  const id = route.params.id;
  const { data, error, loading, refreshing, refresh, reload } = useLoad(async () => {
    const [detail, list] = await Promise.all([Insurance.get(id), Insurance.list()]);
    return { ...detail, currency: list.currency, canManage: list.can_manage, categories: list.categories || [], insurer: (list.insurers || []).find((x) => x.id === id) || {} };
  }, [id]);
  const [picked, setPicked] = useState({});
  const [busy, setBusy] = useState(false);

  const unclaimed = (data && data.unclaimed) || [];
  const chosen = useMemo(() => unclaimed.filter((b) => picked[b.bill_id]), [unclaimed, picked]);
  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;

  const cur = data.currency;
  const ins = data.insurer;
  const f = data.figures || {};
  const allOn = unclaimed.length > 0 && chosen.length === unclaimed.length;
  const toggleAll = () => setPicked(allOn ? {} : unclaimed.reduce((a, b) => ({ ...a, [b.bill_id]: true }), {}));
  const total = chosen.reduce((s, b) => s + num(b.amount), 0);

  const createClaim = async () => {
    setBusy(true);
    try {
      const r = await Insurance.createClaim(id, { bill_ids: chosen.map((b) => b.bill_id) });
      setPicked({});
      notify(r.message || t('saved'));
      reload();
      if (r.claim_id) navigation.navigate('ClaimDetail', { id: r.claim_id });
    } catch (e) { notify(friendlyError(e)); } finally { setBusy(false); }
  };

  return (
    <Screen onRefresh={refresh} refreshing={refreshing}>
      <Card>
        <Row>
          <IconBadge icon="shield-check-outline" size={52} />
          <View style={{ marginStart: 12, flex: 1 }}>
            <Text style={{ fontSize: 19, fontWeight: '800', color: C.dark }} numberOfLines={2}>{ins.name}</Text>
            {ins.name_ar ? <P muted>{ins.name_ar}</P> : null}
          </View>
          {ins.active === false || ins.active === 0 ? <Badge label={t('inactive')} tone={CLAIM_TONE.draft} /> : null}
        </Row>
        <View style={{ marginTop: 10 }}>
          <KV label={t('insurance.terms')} value={termsText(ins, t, cur)} />
          {ins.patient_type === 'percent' && num(ins.patient_max) > 0 ? <KV label={t('insurance.patientMax')} value={money(ins.patient_max, cur)} /> : null}
          <KV label={t('insurance.uncovered')} value={(ins.excluded_categories || []).join(', ') || t('none')} />
          <KV label={t('insurance.creditDays')} value={ins.credit_days != null ? String(ins.credit_days) : ''} />
          <KV label={t('insurance.vatin')} value={ins.vatin} />
          <KV label={t('phone')} value={ins.phone} />
          <KV label={t('email')} value={ins.email} />
          <KV label={t('insurance.address')} value={ins.address} />
        </View>
        {data.canManage ? <Button kind="tonal" icon="create" title={t('edit')} style={{ marginTop: 10 }} onPress={() => navigation.navigate('InsuranceForm', { id, insurer: ins, categories: data.categories })} /> : null}
      </Card>

      <Card>
        <Row style={{ flexWrap: 'wrap', gap: 10 }}>
          <Figure label={t('insurance.toClaim')} value={f.unclaimed} currency={cur} />
          <Figure label={t('insurance.claimed')} value={f.claimed} currency={cur} />
          <Figure label={t('insurance.received')} value={f.received} currency={cur} color={C.primary} />
          <Figure label={t('insurance.rejected')} value={f.rejected} currency={cur} color={num(f.rejected) > 0 ? C.danger : C.text} />
          <Figure label={t('insurance.outstanding')} value={f.outstanding} currency={cur} color={num(f.outstanding) > 0 ? C.warn : C.text} />
        </Row>
      </Card>

      <View>
        <Row style={{ justifyContent: 'space-between', marginBottom: 8 }}>
          <H>{t('insurance.unclaimedTitle')}</H>
          {unclaimed.length ? <Chip label={t('insurance.selectAll')} active={allOn} onPress={toggleAll} /> : null}
        </Row>
        {unclaimed.length === 0 ? <Card><P muted>{t('insurance.noUnclaimed')}</P></Card> : (
          <View style={{ gap: 8 }}>
            {unclaimed.map((b) => (
              <Card key={b.bill_id} animate={false} onPress={() => setPicked((p) => ({ ...p, [b.bill_id]: !p[b.bill_id] }))}>
                <Row>
                  <Ionicons name={picked[b.bill_id] ? 'checkbox-marked' : 'checkbox-blank-outline'} size={26} color={picked[b.bill_id] ? C.primary : C.muted} />
                  <View style={{ marginStart: 12, flex: 1 }}>
                    <Text style={{ fontWeight: '700', color: C.text }} numberOfLines={1}>{b.invoice_no} · {b.patient}</Text>
                    <P muted style={{ fontSize: 12 }}>{b.date}{b.policy_no ? ' · ' + t('insurance.policy') + ' ' + b.policy_no : ''}{b.approval_no ? ' · ' + t('insurance.approval') + ' ' + b.approval_no : ''}</P>
                  </View>
                  <Text style={{ fontWeight: '800', color: C.text }}>{money(b.amount, cur)}</Text>
                </Row>
              </Card>
            ))}
            <Button icon="file-plus-outline" title={chosen.length ? tf(t, 'insurance.createClaim', { n: chosen.length, total: money(total, cur) }) : t('insurance.pickInvoices')}
              disabled={!chosen.length} loading={busy} onPress={createClaim} />
          </View>
        )}
      </View>

      <View>
        <H style={{ marginBottom: 8 }}>{t('insurance.claims')}</H>
        {(data.claims || []).length === 0 ? <Card><P muted>{t('insurance.noClaims')}</P></Card> : (
          <View style={{ gap: 8 }}>
            {data.claims.map((c) => (
              <Card key={c.id} animate={false} onPress={() => navigation.navigate('ClaimDetail', { id: c.id })}>
                <Row style={{ justifyContent: 'space-between' }}>
                  <Text style={{ fontWeight: '800', color: C.text }}>{c.claim_no}</Text>
                  <Badge label={t('insurance.status.' + c.status)} tone={CLAIM_TONE[c.status] || CLAIM_TONE.draft} />
                </Row>
                <P muted style={{ fontSize: 12, marginTop: 2 }}>{tf(t, 'insurance.invoicesCount', { n: c.count })} · {c.submitted_on || c.created}</P>
                <Row style={{ marginTop: 8, gap: 8, flexWrap: 'wrap' }}>
                  <Figure label={t('insurance.claimed')} value={c.total} currency={cur} />
                  <Figure label={t('insurance.received')} value={c.paid} currency={cur} color={C.primary} />
                  <Figure label={t('insurance.balance')} value={c.balance} currency={cur} color={num(c.balance) > 0 ? C.warn : C.text} />
                </Row>
              </Card>
            ))}
          </View>
        )}
      </View>
    </Screen>
  );
}

// ---- create / edit a company ------------------------------------------------------------------
const formFrom = (i) => ({
  name: i.name || '', name_ar: i.name_ar || '', vatin: i.vatin || '', phone: i.phone || '', email: i.email || '', address: i.address || '',
  discount_percent: i.discount_percent != null && num(i.discount_percent) ? String(num(i.discount_percent)) : '', patient_type: i.patient_type || 'none',
  patient_value: i.patient_value != null && num(i.patient_value) ? String(num(i.patient_value)) : '', patient_max: i.patient_max != null ? String(num(i.patient_max)) : '',
  excluded_categories: i.excluded_categories || [], credit_days: i.credit_days != null ? String(i.credit_days) : '30', active: i.active === undefined ? true : !!i.active,
});

export function InsuranceFormScreen({ route, navigation }) {
  const { t } = useI18n();
  const params = route.params || {};
  const id = params.id;
  const { data, error, loading, reload } = useLoad(async () => {
    if (params.insurer) return { insurer: params.insurer, categories: params.categories || [] };
    const list = await Insurance.list();
    return { insurer: id ? (list.insurers || []).find((x) => x.id === id) || {} : {}, categories: list.categories || [] };
  }, [id]);
  const [f, setF] = useState(null);
  const [errs, setErrs] = useState({});
  const [busy, setBusy] = useState(false);
  useEffect(() => { if (data && !f) setF(formFrom(data.insurer)); }, [data, f]);

  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  if (!data || !f) return <Loading />;
  const set = (k) => (v) => setF((p) => ({ ...p, [k]: v }));
  const toggleCat = (c) => setF((p) => ({ ...p, excluded_categories: p.excluded_categories.includes(c) ? p.excluded_categories.filter((x) => x !== c) : [...p.excluded_categories, c] }));

  const save = async () => {
    if (!f.name.trim()) return setErrs({ name: t('required') });
    setBusy(true); setErrs({});
    try {
      await Insurance.save(id, {
        name: f.name.trim(), name_ar: f.name_ar.trim() || null, vatin: f.vatin.trim() || null, phone: f.phone.trim() || null, email: f.email.trim() || null,
        address: f.address.trim() || null, discount_percent: optNum(f.discount_percent) || 0, patient_type: f.patient_type,
        patient_value: f.patient_type === 'none' ? 0 : optNum(f.patient_value) || 0, patient_max: f.patient_type === 'percent' ? optNum(f.patient_max) : null,
        excluded_categories: f.excluded_categories, credit_days: optNum(f.credit_days) == null ? 30 : Math.round(num(f.credit_days)), active: f.active,
      });
      notify(t('saved'));
      navigation.goBack();
    } catch (e) {
      const v = e.response && e.response.data && e.response.data.errors;
      if (v) setErrs(Object.keys(v).reduce((a, k) => ({ ...a, [k]: v[k][0] }), {}));
      else notify(friendlyError(e));
    } finally { setBusy(false); }
  };

  return (
    <Screen>
      <Card>
        <Field label={t('insurance.name')} value={f.name} onChangeText={set('name')} error={errs.name} autoCapitalize="words" />
        <Field label={t('insurance.nameAr')} value={f.name_ar} onChangeText={set('name_ar')} error={errs.name_ar} autoCapitalize="words" />
        <Field label={t('insurance.vatin')} value={f.vatin} onChangeText={set('vatin')} error={errs.vatin} />
        <Field label={t('phone')} value={f.phone} onChangeText={set('phone')} error={errs.phone} keyboardType="phone-pad" />
        <Field label={t('email')} value={f.email} onChangeText={set('email')} error={errs.email} keyboardType="email-address" />
        <Field label={t('insurance.address')} value={f.address} onChangeText={set('address')} error={errs.address} multiline autoCapitalize="sentences" />
      </Card>
      <Card>
        <H style={{ marginBottom: 10 }}>{t('insurance.contract')}</H>
        <Field label={t('insurance.discountPercent')} value={f.discount_percent} onChangeText={set('discount_percent')} error={errs.discount_percent} keyboardType="decimal-pad" />
        <P muted style={{ marginBottom: 6 }}>{t('insurance.patientPays')}</P>
        <Row style={{ flexWrap: 'wrap', marginBottom: 12 }}>
          {['none', 'percent', 'fixed'].map((k) => <Chip key={k} label={t('insurance.type.' + k)} active={f.patient_type === k} onPress={() => set('patient_type')(k)} />)}
        </Row>
        {f.patient_type !== 'none' ? <Field label={f.patient_type === 'percent' ? t('insurance.patientPercentLabel') : t('insurance.patientFixedLabel')} value={f.patient_value} onChangeText={set('patient_value')} error={errs.patient_value} keyboardType="decimal-pad" /> : null}
        {f.patient_type === 'percent' ? <Field label={t('insurance.patientMax')} value={f.patient_max} onChangeText={set('patient_max')} error={errs.patient_max} keyboardType="decimal-pad" /> : null}
        <Field label={t('insurance.creditDays')} value={f.credit_days} onChangeText={set('credit_days')} error={errs.credit_days} keyboardType="number-pad" />
        {data.categories.length ? (
          <View style={{ marginBottom: 8 }}>
            <P muted style={{ marginBottom: 6 }}>{t('insurance.uncoveredHint')}</P>
            <Row style={{ flexWrap: 'wrap', rowGap: 6 }}>
              {data.categories.map((c) => <Chip key={c} label={c} active={f.excluded_categories.includes(c)} onPress={() => toggleCat(c)} />)}
            </Row>
          </View>
        ) : null}
        <Row style={{ marginTop: 6 }}>
          <Chip label={t('active')} active={f.active} onPress={() => set('active')(true)} />
          <Chip label={t('inactive')} active={!f.active} onPress={() => set('active')(false)} />
        </Row>
      </Card>
      <Button icon="checkmark" title={t('save')} onPress={save} loading={busy} />
    </Screen>
  );
}

// ---- one claim: invoices, status, receipts ----------------------------------------------------
export function ClaimDetailScreen({ route, navigation }) {
  const { t } = useI18n();
  const { can } = useAuth();
  const id = route.params.id;
  const { data, error, loading, refreshing, refresh, reload, setData } = useLoad(() => Insurance.claim(id), [id]);
  const [amount, setAmount] = useState('');
  const [reference, setReference] = useState('');
  const [paidOn, setPaidOn] = useState('');
  const [rejected, setRejected] = useState(null);
  const [busy, setBusy] = useState('');

  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;

  const { claim, items = [], payments = [], company = {}, currency: cur } = data;
  const draft = claim.status === 'draft';
  const canVoid = data.can_void && can('billing.void');
  const rejectedText = rejected == null ? String(num(claim.rejected) || '') : rejected;

  const run = (key, fn, done) => async () => {
    setBusy(key);
    try {
      const r = await fn();
      if (r && r.claim) setData(r);
      if (done) done(r);
    } catch (e) { notify(friendlyError(e)); } finally { setBusy(''); }
  };
  const submit = run('submit', () => Insurance.updateClaim(id, { submit: true }));
  const saveRejected = run('rej', () => Insurance.updateClaim(id, { rejected_amount: num(rejectedText) }), () => { setRejected(null); notify(t('saved')); });
  const receive = run('pay', () => Insurance.receive(id, { amount: num(amount), reference: reference.trim() || null, paid_on: paidOn.trim() || undefined }),
    () => { setAmount(''); setReference(''); setPaidOn(''); notify(t('insurance.receiptSaved')); });
  const removeDraft = () => confirm(t('insurance.removeDraft'), async () => {
    try { await Insurance.deleteClaim(id); navigation.goBack(); } catch (e) { notify(friendlyError(e)); }
  }, t);
  const voidPay = (p) => confirm(t('insurance.voidReceipt'), async () => {
    try { setData(await Insurance.voidReceipt(p.id)); } catch (e) { notify(friendlyError(e)); }
  }, t);

  return (
    <Screen onRefresh={refresh} refreshing={refreshing}>
      <Card>
        <Row style={{ justifyContent: 'space-between' }}>
          <View style={{ flex: 1 }}>
            <Text style={{ fontSize: 19, fontWeight: '800', color: C.dark }}>{claim.claim_no}</Text>
            <P muted numberOfLines={2}>{company.name}</P>
          </View>
          <Badge label={t('insurance.status.' + claim.status)} tone={CLAIM_TONE[claim.status] || CLAIM_TONE.draft} />
        </Row>
        <KV label={t('insurance.submittedOn')} value={claim.submitted_on} />
        <KV label={t('insurance.creditDays')} value={company.credit_days != null ? String(company.credit_days) : ''} />
        <Row style={{ marginTop: 10, flexWrap: 'wrap', gap: 10 }}>
          <Figure label={t('insurance.claimed')} value={claim.total} currency={cur} />
          <Figure label={t('insurance.received')} value={claim.paid} currency={cur} color={C.primary} />
          <Figure label={t('insurance.rejected')} value={claim.rejected} currency={cur} color={num(claim.rejected) > 0 ? C.danger : C.text} />
          <Figure label={t('insurance.balance')} value={claim.balance} currency={cur} color={num(claim.balance) > 0 ? C.warn : C.text} />
        </Row>
        {draft ? (
          <View style={{ marginTop: 12, gap: 8 }}>
            <Button icon="send" title={t('insurance.submitClaim')} onPress={submit} loading={busy === 'submit'} />
            <Button kind="danger" icon="trash" title={t('insurance.removeDraftBtn')} onPress={removeDraft} />
          </View>
        ) : null}
      </Card>

      <View>
        <H style={{ marginBottom: 8 }}>{t('insurance.invoices')} ({items.length})</H>
        <View style={{ gap: 8 }}>
          {items.map((b) => (
            <Card key={b.bill_id} animate={false}>
              <Row style={{ justifyContent: 'space-between' }}>
                <Text style={{ fontWeight: '700', color: C.text, flex: 1 }} numberOfLines={1}>{b.invoice_no} · {b.patient}</Text>
                <Text style={{ fontWeight: '800', color: C.text }}>{money(b.amount, cur)}</Text>
              </Row>
              <P muted style={{ fontSize: 12 }}>{b.date}{b.policy_no ? ' · ' + t('insurance.policy') + ' ' + b.policy_no : ''}{b.certificate_no ? ' · ' + t('insurance.certificate') + ' ' + b.certificate_no : ''}{b.approval_no ? ' · ' + t('insurance.approval') + ' ' + b.approval_no : ''}</P>
              <P muted style={{ fontSize: 12 }}>{t('insurance.gross')} {money(b.gross)} · {t('insurance.discount')} {money(b.discount)} · {t('insurance.patientShare')} {money(b.patient_share)}</P>
            </Card>
          ))}
        </View>
      </View>

      {!draft ? (
        <Card>
          <H style={{ marginBottom: 8 }}>{t('insurance.receipts')}</H>
          {payments.length === 0 ? <P muted>{t('insurance.noReceipts')}</P> : payments.map((p) => (
            <Row key={p.id} style={{ paddingVertical: 6, borderBottomWidth: 1, borderBottomColor: C.line }}>
              <View style={{ flex: 1 }}>
                <Text style={{ fontWeight: '700', color: C.text }}>{money(p.amount, cur)}</Text>
                <P muted style={{ fontSize: 12 }}>{String(p.paid_on).slice(0, 10)}{p.reference ? ' · ' + p.reference : ''}</P>
              </View>
              {canVoid ? <TouchableOpacity onPress={() => voidPay(p)} accessibilityLabel={t('insurance.voidReceipt')} style={{ padding: 8 }}><Ionicons name="trash" size={22} color={C.danger} /></TouchableOpacity> : null}
            </Row>
          ))}
          {num(claim.balance) > 0 ? (
            <View style={{ marginTop: 14 }}>
              <Field label={t('insurance.amount')} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" placeholder={String(num(claim.balance))} />
              <Field label={t('insurance.reference')} value={reference} onChangeText={setReference} />
              <Field label={t('insurance.paidOn')} value={paidOn} onChangeText={setPaidOn} placeholder={today()} />
              <Button icon="cash" title={t('insurance.recordReceipt')} onPress={receive} loading={busy === 'pay'} disabled={num(amount) <= 0} />
            </View>
          ) : null}
        </Card>
      ) : null}

      {!draft ? (
        <Card>
          <H style={{ marginBottom: 8 }}>{t('insurance.rejection')}</H>
          <Field label={t('insurance.rejectedAmount')} value={rejectedText} onChangeText={setRejected} keyboardType="decimal-pad" />
          <Button kind="tonal" icon="checkmark" title={t('save')} onPress={saveRejected} loading={busy === 'rej'} disabled={rejected == null} />
        </Card>
      ) : null}
    </Screen>
  );
}
