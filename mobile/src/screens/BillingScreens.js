import React, { useMemo, useState } from 'react';
import { View, Text, FlatList, RefreshControl, ScrollView } from 'react-native';
import { Ionicons } from '../ui/icons';
import { Screen, Card, H, P, Row, Chip, SearchBox, Loading, ErrorState, Empty, Button, Field, C, confirm, notify } from '../ui';
import { useI18n } from '../i18n';
import { useLoad } from '../hooks';
import { useAuth } from '../auth/AuthContext';
import { Billing } from '../api/client';
import { friendlyError } from '../api/friendlyError';

const STATUS_COLOR = { unpaid: '#c62828', partial: '#e65100', paid: '#2e7d32', cancelled: '#757575' };
const METHODS = ['cash', 'card', 'transfer', 'wallet'];

const num = (v) => (Number.isFinite(Number(v)) ? Number(v) : 0);
const fmt = (v) => num(v).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 3 });
const money = (v, cur) => fmt(v) + (cur ? ' ' + cur : '');
const methodKey = (m) => (m === 'cash' ? 'billing.cash_' : 'billing.' + m);

function StatusPill({ status }) {
  const { t } = useI18n();
  const color = STATUS_COLOR[status] || C.muted;
  return (
    <View style={{ alignSelf: 'flex-start', backgroundColor: color + '1f', borderRadius: 100, paddingHorizontal: 10, paddingVertical: 4 }}>
      <Text style={{ color, fontSize: 12, fontWeight: '800' }}>{t('billing.' + status)}</Text>
    </View>
  );
}

function Tile({ label, value, color = C.primary }) {
  return (
    <View style={{ minWidth: 112, backgroundColor: C.card, borderRadius: 16, padding: 12, marginEnd: 10, borderWidth: 1, borderColor: C.line }}>
      <Text style={{ color: C.muted, fontSize: 12, fontWeight: '600' }}>{label}</Text>
      <Text style={{ color, fontSize: 18, fontWeight: '800', marginTop: 2 }}>{value}</Text>
    </View>
  );
}

function Line({ label, value, bold, color }) {
  return (
    <Row style={{ justifyContent: 'space-between', paddingVertical: 3 }}>
      <Text style={{ color: bold ? C.text : C.muted, fontWeight: bold ? '800' : '500', flexShrink: 1 }}>{label}</Text>
      <Text style={{ color: color || C.text, fontWeight: bold ? '800' : '600', marginStart: 12 }}>{value}</Text>
    </Row>
  );
}

// ---------------------------------------------------------------- list

export function BillingListScreen({ navigation }) {
  const { t } = useI18n();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Billing.list(), []);
  const [q, setQ] = useState('');
  const [filter, setFilter] = useState('all');
  const cur = data && data.currency;

  const rows = useMemo(() => {
    if (!data) return [];
    const needle = q.trim().toLowerCase();
    const source = filter === 'unbilled' ? data.unbilled || [] : (data.bills || []).filter((b) => filter === 'all' || b.status === filter);
    return source.filter((b) => !needle || [b.patient, b.patient_code, b.invoice_no, b.rq_num, b.doctor, b.phone].join(' ').toLowerCase().includes(needle));
  }, [data, q, filter]);

  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;

  const st = data.stats || {};
  const counts = st.counts || {};
  const chips = [
    ['all', t('billing.all')], ['unpaid', `${t('billing.unpaid')} (${counts.unpaid || 0})`], ['partial', `${t('billing.partial')} (${counts.partial || 0})`],
    ['paid', `${t('billing.paid')} (${counts.paid || 0})`], ['cancelled', t('billing.cancelled')], ['unbilled', `${t('billing.unbilled')} (${(data.unbilled || []).length})`],
  ];

  const header = (
    <View style={{ gap: 10, paddingBottom: 10 }}>
      <ScrollView horizontal showsHorizontalScrollIndicator={false}>
        <Tile label={t('billing.billed')} value={money(st.billed, cur)} />
        <Tile label={t('billing.collected')} value={money(st.collected, cur)} color="#2e7d32" />
        <Tile label={t('billing.outstanding')} value={money(st.outstanding, cur)} color="#c62828" />
        <Tile label={t('billing.discounts')} value={money(st.discounts, cur)} color="#e65100" />
        <Tile label={t('billing.insuranceTotal')} value={money(st.insurance, cur)} color="#1565c0" />
        <Tile label={t('billing.today')} value={money(st.today, cur)} />
        <Tile label={t('billing.month')} value={money(st.month, cur)} />
      </ScrollView>
      <SearchBox value={q} onChangeText={setQ} placeholder={t('billing.search')} />
      <ScrollView horizontal showsHorizontalScrollIndicator={false}>
        {chips.map(([k, label]) => <Chip key={k} label={label} active={filter === k} onPress={() => setFilter(k)} />)}
      </ScrollView>
    </View>
  );

  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      <FlatList data={rows} keyExtractor={(b) => String(b.id)} contentContainerStyle={{ padding: 12, gap: 10 }}
        ListHeaderComponent={header}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} colors={[C.primary]} />}
        ListEmptyComponent={<Empty icon="receipt" text={filter === 'unbilled' ? t('billing.emptyUnbilled') : t('billing.empty')} />}
        renderItem={({ item: b }) => (
          <Card onPress={filter === 'unbilled' ? undefined : () => navigation.navigate('BillingDetail', { id: b.id })}>
            <Row style={{ justifyContent: 'space-between' }}>
              <Text style={{ color: C.muted, fontSize: 12, fontWeight: '700' }}>{filter === 'unbilled' ? b.rq_num : b.invoice_no}</Text>
              {filter === 'unbilled' ? null : <StatusPill status={b.status} />}
            </Row>
            <Text style={{ color: C.text, fontWeight: '800', fontSize: 16, marginTop: 4 }} numberOfLines={1}>{b.patient || '—'}</Text>
            <P muted style={{ fontSize: 13 }} numberOfLines={1}>{[b.doctor, b.date].filter(Boolean).join(' · ')}</P>
            {filter === 'unbilled' ? (
              <P muted style={{ fontSize: 13, marginTop: 4 }}>{t('billing.noPrice')}</P>
            ) : (
              <View>
                <Row style={{ justifyContent: 'space-between', marginTop: 8 }}>
                  <Row>
                    <Ionicons name={b.mode === 'insurance' ? 'shield-check' : 'cash'} size={14} color={C.muted} />
                    <Text style={{ color: C.muted, fontSize: 13, marginStart: 4 }}>{b.mode === 'insurance' ? (b.insurer || t('billing.insurance')) : t('billing.cash')}</Text>
                  </Row>
                  <Text style={{ color: C.text, fontWeight: '800' }}>{money(b.total, cur)}</Text>
                </Row>
                {b.status !== 'cancelled' && num(b.balance) > 0 ? (
                  <Text style={{ color: STATUS_COLOR.unpaid, fontWeight: '700', fontSize: 13, marginTop: 2 }}>{t('billing.balance')}: {money(b.balance, cur)}</Text>
                ) : null}
              </View>
            )}
          </Card>
        )} />
    </View>
  );
}

// ---------------------------------------------------------------- detail

function TermsForm({ bill, insurers, canDiscount, onSaved, onCancel }) {
  const { t } = useI18n();
  const tm = bill.terms || {};
  const [mode, setMode] = useState(tm.mode || 'cash');
  const [percent, setPercent] = useState(num(tm.discount_percent) ? String(num(tm.discount_percent)) : '');
  const [reason, setReason] = useState(tm.discount_reason || '');
  const [insurerId, setInsurerId] = useState(tm.insurer_id || null);
  const [card, setCard] = useState({
    policy_no: tm.policy_no || '', certificate_no: tm.certificate_no || '', employee_no: tm.employee_no || '', class_name: tm.class_name || '',
    approval_no: tm.approval_no || '', id_card: tm.id_card || '', nationality: tm.nationality || '',
  });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState(null);
  const setC = (k) => (v) => setCard((c) => ({ ...c, [k]: v }));

  const save = async () => {
    setError(null);
    if (mode === 'insurance' && !insurerId) return setError(t('billing.chooseCompany'));
    setSaving(true);
    try {
      const body = { mode, discount_percent: num(percent), discount_reason: reason, insurer_id: mode === 'insurance' ? insurerId : null, ...card };
      const res = await Billing.terms(bill.id, body);
      notify(t('billing.termsSaved'));
      onSaved(res.bill);
    } catch (e) {
      setError(friendlyError(e));
    } finally {
      setSaving(false);
    }
  };

  return (
    <Card>
      <H>{t('billing.terms')}</H>
      <Row style={{ flexWrap: 'wrap', marginTop: 8 }}>
        <Chip label={t('billing.cash')} active={mode === 'cash'} onPress={() => setMode('cash')} />
        <Chip label={t('billing.insurance')} active={mode === 'insurance'} onPress={() => setMode('insurance')} />
      </Row>
      {mode === 'insurance' ? (
        <View style={{ marginTop: 8 }}>
          <P muted style={{ marginBottom: 4 }}>{t('billing.company')}</P>
          <Row style={{ flexWrap: 'wrap' }}>
            {(insurers || []).map((i) => <Chip key={i.id} label={i.name} active={insurerId === i.id} onPress={() => setInsurerId(i.id)} />)}
          </Row>
        </View>
      ) : null}
      <View style={{ marginTop: 12 }}>
        <Field label={t('billing.discountPercent')} value={percent} onChangeText={setPercent} keyboardType="decimal-pad" editable={canDiscount} />
        {canDiscount
          ? <Field label={t('billing.discountReason')} value={reason} onChangeText={setReason} autoCapitalize="sentences" />
          : <P muted style={{ marginBottom: 10, fontSize: 13 }}>{t('billing.noDiscountRight')}</P>}
        {mode === 'insurance' ? (
          <View>
            <P muted style={{ marginBottom: 6 }}>{t('billing.cardDetails')}</P>
            <Field label={t('billing.policy')} value={card.policy_no} onChangeText={setC('policy_no')} />
            <Field label={t('billing.certificate')} value={card.certificate_no} onChangeText={setC('certificate_no')} />
            <Field label={t('billing.employee')} value={card.employee_no} onChangeText={setC('employee_no')} />
            <Field label={t('billing.class')} value={card.class_name} onChangeText={setC('class_name')} />
            <Field label={t('billing.approval')} value={card.approval_no} onChangeText={setC('approval_no')} />
            <Field label={t('billing.idCard')} value={card.id_card} onChangeText={setC('id_card')} />
            <Field label={t('billing.nationality')} value={card.nationality} onChangeText={setC('nationality')} autoCapitalize="words" />
          </View>
        ) : null}
      </View>
      {error ? <Text style={{ color: C.danger, marginBottom: 8 }}>{error}</Text> : null}
      <Row style={{ gap: 10 }}>
        <Button title={t('save')} onPress={save} loading={saving} style={{ flex: 1 }} />
        <Button title={t('cancel')} kind="outline" onPress={onCancel} style={{ flex: 1 }} />
      </Row>
    </Card>
  );
}

function PaymentForm({ bill, onSaved, onCancel }) {
  const { t } = useI18n();
  const [amount, setAmount] = useState(num(bill.balance) ? String(num(bill.balance)) : '');
  const [method, setMethod] = useState('cash');
  const [note, setNote] = useState('');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState(null);

  const save = async () => {
    const a = num(amount);
    if (a <= 0) return setError(t('billing.amountInvalid'));
    if (a > num(bill.balance) + 0.0005) return setError(t('billing.amountTooHigh'));
    setError(null);
    setSaving(true);
    try {
      const res = await Billing.pay(bill.id, { amount: a, method, note: note.trim() || undefined });
      notify(t('billing.paymentSaved'));
      onSaved(res.bill);
    } catch (e) {
      setError(friendlyError(e));
    } finally {
      setSaving(false);
    }
  };

  return (
    <Card>
      <H>{t('billing.addPayment')}</H>
      <View style={{ marginTop: 10 }}>
        <Field label={t('billing.amount') + (bill.currency ? ' (' + bill.currency + ')' : '')} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" />
        <Row style={{ flexWrap: 'wrap', marginBottom: 12 }}>
          {METHODS.map((m) => <Chip key={m} label={t(methodKey(m))} active={method === m} onPress={() => setMethod(m)} />)}
        </Row>
        <Field label={t('billing.note')} value={note} onChangeText={setNote} autoCapitalize="sentences" />
      </View>
      {error ? <Text style={{ color: C.danger, marginBottom: 8 }}>{error}</Text> : null}
      <Row style={{ gap: 10 }}>
        <Button title={t('save')} icon="checkmark" onPress={save} loading={saving} style={{ flex: 1 }} />
        <Button title={t('cancel')} kind="outline" onPress={onCancel} style={{ flex: 1 }} />
      </Row>
    </Card>
  );
}

export function BillingDetailScreen({ route }) {
  const { t } = useI18n();
  const { can } = useAuth();
  const { data, error, loading, refreshing, refresh, reload, setData } = useLoad(() => Billing.get(route.params.id), [route.params.id]);
  const [panel, setPanel] = useState(null); // 'pay' | 'terms'
  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;

  const b = data.bill;
  const cur = b.currency;
  const f = b.figures || {};
  const insured = b.mode === 'insurance';
  const cancelled = b.status === 'cancelled';
  const locked = !!b.claimed;
  const apply = (nb) => { setData({ ...data, bill: nb }); setPanel(null); };

  const voidPayment = (p) => confirm(t('billing.voidAsk'), async () => {
    try {
      const res = await Billing.voidPayment(p.id);
      notify(t('billing.voidDone'));
      apply(res.bill);
    } catch (e) {
      notify(friendlyError(e));
    }
  }, t);

  const extraDiscount = num(f.discount) - num(f.offer_discount);
  return (
    <Screen onRefresh={refresh} refreshing={refreshing}>
      <Card>
        <Row style={{ justifyContent: 'space-between' }}>
          <Text style={{ color: C.muted, fontWeight: '700' }}>{b.invoice_no}</Text>
          <StatusPill status={b.status} />
        </Row>
        <Text style={{ color: C.dark, fontWeight: '800', fontSize: 20, marginTop: 6 }}>{b.patient || '—'}</Text>
        {b.phone ? <P muted>{b.phone}</P> : null}
        <View style={{ marginTop: 8 }}>
          {b.doctor ? <Line label={t('billing.doctor')} value={b.doctor} /> : null}
          <Line label={t('billing.date')} value={b.date || '—'} />
          <Line label={t('billing.request')} value={[b.rq_num, b.patient].filter(Boolean).join(' · ') || '—'} />
          <Line label={t('billing.mode')} value={insured ? (b.insurer || t('billing.insurance')) : t('billing.cash')} />
          {locked ? <Text style={{ color: C.info, fontWeight: '700', marginTop: 4 }}>{t('billing.claimed')}</Text> : null}
        </View>
      </Card>

      <Card>
        <H>{t('billing.items')}</H>
        {(f.lines || []).map((l, i) => (
          <View key={i} style={{ paddingVertical: 8, borderTopWidth: i ? 1 : 0, borderTopColor: C.line }}>
            <Row style={{ justifyContent: 'space-between' }}>
              <Text style={{ color: C.text, fontWeight: '700', flex: 1 }}>{l.label}</Text>
              <Text style={{ color: C.text, fontWeight: '800', marginStart: 10 }}>{fmt(l.amount)}</Text>
            </Row>
            {(l.includes || []).length ? <Text style={{ color: C.muted, fontSize: 12 }}>{l.includes.join(' + ')}</Text> : null}
            <Text style={{ color: C.muted, fontSize: 12 }}>
              {[l.code, `${t('billing.qty')} ${l.qty} × ${fmt(l.rate)}`, num(l.discount) > 0 ? `${t('billing.discount')} ${fmt(l.discount)}` : null, insured && !l.covered ? t('billing.notCovered') : null].filter(Boolean).join(' · ')}
            </Text>
          </View>
        ))}
        <View style={{ marginTop: 8, borderTopWidth: 1, borderTopColor: C.line, paddingTop: 8 }}>
          <Line label={t('billing.gross')} value={money(f.gross, cur)} />
          {num(f.offer_discount) > 0 ? <Line label={t('billing.offer') + (b.offer && b.offer.title ? ' · ' + b.offer.title : '')} value={'− ' + money(f.offer_discount, cur)} /> : null}
          {extraDiscount > 0.0005 ? <Line label={t('billing.discount')} value={'− ' + money(extraDiscount, cur)} color="#e65100" /> : null}
          {num(f.tax) > 0 ? <Line label={t('billing.vat')} value={money(f.tax, cur)} /> : null}
          <Line label={t('billing.total')} value={money(f.total, cur)} bold />
          {insured ? <Line label={t('billing.companyPays')} value={money(f.company_total, cur)} color={C.info} /> : null}
          <Line label={t('billing.patientPays')} value={money(f.patient_total, cur)} bold />
          <Line label={t('billing.paidSoFar')} value={money(b.paid, cur)} color="#2e7d32" />
          <Line label={t('billing.due')} value={money(b.balance, cur)} bold color={num(b.balance) > 0 ? '#c62828' : '#2e7d32'} />
        </View>
      </Card>

      {panel === 'pay' ? <PaymentForm bill={b} onSaved={apply} onCancel={() => setPanel(null)} /> : null}
      {panel === 'terms' ? <TermsForm bill={b} insurers={b.insurers} canDiscount={!!b.can_discount} onSaved={apply} onCancel={() => setPanel(null)} /> : null}
      {!panel && !cancelled ? (
        <Row style={{ gap: 10 }}>
          {num(b.balance) > 0 ? <Button title={t('billing.addPayment')} icon="cash" onPress={() => setPanel('pay')} style={{ flex: 1 }} /> : null}
          {!locked ? <Button title={t('billing.editTerms')} icon="create" kind="outline" onPress={() => setPanel('terms')} style={{ flex: 1 }} /> : null}
        </Row>
      ) : null}

      <Card>
        <H>{t('billing.payments')}</H>
        {(b.payments || []).length === 0 ? <P muted style={{ marginTop: 6 }}>{t('billing.noPayments')}</P> : null}
        {(b.payments || []).map((p, i) => (
          <View key={p.id} style={{ paddingVertical: 8, borderTopWidth: i ? 1 : 0, borderTopColor: C.line, opacity: p.voided ? 0.55 : 1 }}>
            <Row style={{ justifyContent: 'space-between' }}>
              <Text style={{ color: C.text, fontWeight: '800', textDecorationLine: p.voided ? 'line-through' : 'none' }}>{money(p.amount, cur)}</Text>
              <Text style={{ color: C.muted, fontSize: 13 }}>{t(methodKey(p.method))} · {p.paid_on}</Text>
            </Row>
            <Text style={{ color: C.muted, fontSize: 12 }}>
              {[p.by ? `${t('billing.by')} ${p.by}` : null, p.note, p.voided ? `${t('billing.voided')}${p.voided_by ? ' ' + t('billing.by') + ' ' + p.voided_by : ''}` : null].filter(Boolean).join(' · ')}
            </Text>
            {can('billing.void') && !p.voided ? <Button title={t('billing.void')} kind="ghost" icon="close-circle" onPress={() => voidPayment(p)} style={{ alignSelf: 'flex-start', marginTop: 2 }} /> : null}
          </View>
        ))}
      </Card>
    </Screen>
  );
}
