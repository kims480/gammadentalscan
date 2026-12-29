import React, { useMemo, useState } from 'react';
import { View, Text, Modal, ScrollView } from 'react-native';
import { Ionicons } from '../ui/icons';
import { Screen, Card, H, P, Row, Chip, Button, Field, SearchBox, Loading, ErrorState, Empty, Stat, Fab, confirm, notify, C } from '../ui';
import { useI18n } from '../i18n';
import { useLoad } from '../hooks';
import { useAuth } from '../auth/AuthContext';
import { friendlyError } from '../api/friendlyError';
import { Loyalty } from '../api/client';
import { localDate } from '../dates';

const TIER = { Bronze: '#a1673a', Silver: '#78909c', Gold: '#e0a100', Platinum: '#00838f' };
const RULES = ['doctor_request', 'patient_request', 'doctor_rating', 'patient_rating'];

function Sheet({ visible, onClose, title, children }) {
  const { t } = useI18n();
  return (
    <Modal visible={visible} animationType="slide" onRequestClose={onClose} transparent>
      <View style={{ flex: 1, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'flex-end' }}>
        <View style={{ backgroundColor: C.sheet, borderTopLeftRadius: 24, borderTopRightRadius: 24, maxHeight: '92%', padding: 16 }}>
          <Row style={{ justifyContent: 'space-between', marginBottom: 8 }}>
            <Text style={{ fontSize: 18, fontWeight: '800', color: C.dark, flex: 1 }}>{title}</Text>
            <Button kind="ghost" title={t('close')} onPress={onClose} />
          </Row>
          <ScrollView keyboardShouldPersistTaps="handled">{children}</ScrollView>
        </View>
      </View>
    </Modal>
  );
}

const TierBadge = ({ tier }) => {
  const { t } = useI18n();
  const c = TIER[tier] || C.muted;
  return <View style={{ backgroundColor: c + '22', borderRadius: 100, paddingHorizontal: 10, paddingVertical: 3 }}><Text style={{ color: c, fontWeight: '800', fontSize: 12 }}>{t('loyalty.tier.' + tier)}</Text></View>;
};
const Stars = ({ n }) => <Row>{[1, 2, 3, 4, 5].map((i) => <Ionicons key={i} name={i <= n ? 'star' : 'star-outline'} size={14} color="#e0a100" />)}</Row>;

/** A doctor: own balance, history, rewards on offer and current offers. */
function MyRewards() {
  const { t } = useI18n();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Loyalty.mine(), []);
  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  const p = data.points || {};
  return (
    <Screen onRefresh={refresh} refreshing={refreshing}>
      <Card>
        <Row style={{ justifyContent: 'space-between' }}>
          <View>
            <P muted>{t('loyalty.balance')}</P>
            <Text style={{ fontSize: 34, fontWeight: '800', color: C.dark }}>{p.balance || 0}</Text>
            <P muted>{t('loyalty.earned')}: {p.earned || 0}</P>
          </View>
          <TierBadge tier={p.tier || 'Bronze'} />
        </Row>
      </Card>
      {(data.offers || []).length ? <Card><H>{t('loyalty.offers')}</H>
        {data.offers.map((o) => <View key={o.id} style={{ marginTop: 8 }}><Text style={{ fontWeight: '700', color: C.text }}>{o.title}</Text>{o.description ? <P muted>{o.description}</P> : null}</View>)}
      </Card> : null}
      <Card><H>{t('loyalty.rewards')}</H>
        {(data.rewards || []).length === 0 ? <P muted>{t('loyalty.noRewards')}</P> : null}
        {(data.rewards || []).map((r, i) => {
          const ok = (p.balance || 0) >= r.cost;
          return <Row key={i} style={{ justifyContent: 'space-between', marginTop: 10 }}>
            <Text style={{ color: C.text, flex: 1, fontWeight: '600' }}>{r.title}</Text>
            <Text style={{ color: ok ? C.primary : C.muted, fontWeight: '800' }}>{r.cost} {t('loyalty.pts')}</Text>
          </Row>;
        })}
        <P muted style={{ marginTop: 10, fontSize: 12 }}>{t('loyalty.redeemHint')}</P>
      </Card>
      <Card><H>{t('loyalty.history')}</H>
        {(data.history || []).length === 0 ? <P muted>{t('loyalty.noHistory')}</P> : null}
        {(data.history || []).map((h, i) => (
          <Row key={i} style={{ justifyContent: 'space-between', paddingVertical: 6, borderBottomWidth: 1, borderBottomColor: C.line }}>
            <View style={{ flex: 1 }}><Text style={{ color: C.text }} numberOfLines={2}>{h.reason}</Text><P muted style={{ fontSize: 12 }}>{localDate(h.created_at)}</P></View>
            <Text style={{ fontWeight: '800', color: h.amount > 0 ? '#2e7d32' : C.danger }}>{h.amount > 0 ? '+' : ''}{h.amount}</Text>
          </Row>
        ))}
      </Card>
    </Screen>
  );
}

function RewardForm({ reward, visible, onClose, onSaved }) {
  const { t } = useI18n();
  const [f, setF] = useState({ title: '', cost: '', audience: 'doctor', active: true });
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  React.useEffect(() => {
    if (visible) { setErr(''); setF(reward ? { title: reward.title, cost: String(reward.cost), audience: reward.audience, active: !!reward.active } : { title: '', cost: '', audience: 'doctor', active: true }); }
  }, [visible, reward]);
  const save = async () => {
    if (!f.title.trim() || !(parseInt(f.cost, 10) > 0)) return setErr(t('loyalty.rewardInvalid'));
    setBusy(true); setErr('');
    try { await Loyalty.saveReward(reward && reward.id, { title: f.title.trim(), cost: parseInt(f.cost, 10), audience: f.audience, active: f.active }); onSaved(); }
    catch (e) { setErr(friendlyError(e)); } finally { setBusy(false); }
  };
  return (
    <Sheet visible={visible} onClose={onClose} title={reward ? t('loyalty.editReward') : t('loyalty.addReward')}>
      <Field label={t('loyalty.rewardTitle')} value={f.title} onChangeText={(v) => setF({ ...f, title: v })} autoCapitalize="sentences" />
      <Field label={t('loyalty.cost')} value={f.cost} onChangeText={(v) => setF({ ...f, cost: v.replace(/\D/g, '') })} keyboardType="number-pad" />
      <Row style={{ marginBottom: 14 }}>
        <Chip label={t('loyalty.doctors')} active={f.audience === 'doctor'} onPress={() => setF({ ...f, audience: 'doctor' })} />
        <Chip label={t('loyalty.patients')} active={f.audience === 'patient'} onPress={() => setF({ ...f, audience: 'patient' })} />
        <Chip label={t('active')} active={f.active} onPress={() => setF({ ...f, active: !f.active })} />
      </Row>
      {err ? <Text style={{ color: C.danger, marginBottom: 10 }}>{err}</Text> : null}
      <Button title={t('save')} icon="checkmark" onPress={save} loading={busy} />
      <View style={{ height: 24 }} />
    </Sheet>
  );
}

function PersonSheet({ person, type, rewards, onClose, onDone }) {
  const { t } = useI18n();
  const [amount, setAmount] = useState('');
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const act = async (fn, msg) => {
    setBusy(true); setErr('');
    try { const r = await fn(); notify((r && r.message) || msg); onDone(); } catch (e) { setErr(friendlyError(e)); } finally { setBusy(false); }
  };
  const adjust = (sign) => {
    const n = parseInt(amount, 10);
    if (!(n > 0) || !reason.trim()) return setErr(t('loyalty.adjustInvalid'));
    act(() => Loyalty.adjust({ type, id: person.id, amount: sign * n, reason: reason.trim() }), t('saved'));
  };
  const mine = (rewards || []).filter((r) => r.audience === type && r.active);
  return (
    <Sheet visible={!!person} onClose={onClose} title={person ? person.name : ''}>
      {person ? <>
        <Row style={{ justifyContent: 'space-between', marginBottom: 12 }}>
          <Text style={{ fontSize: 28, fontWeight: '800', color: C.dark }}>{person.balance} <Text style={{ fontSize: 14 }}>{t('loyalty.pts')}</Text></Text>
          <TierBadge tier={person.tier} />
        </Row>
        <Field label={t('loyalty.amount')} value={amount} onChangeText={(v) => setAmount(v.replace(/\D/g, ''))} keyboardType="number-pad" />
        <Field label={t('loyalty.reason')} value={reason} onChangeText={setReason} autoCapitalize="sentences" />
        {err ? <Text style={{ color: C.danger, marginBottom: 10 }}>{err}</Text> : null}
        <Row style={{ gap: 8 }}>
          <Button title={t('loyalty.give')} icon="add-circle" onPress={() => adjust(1)} loading={busy} style={{ flex: 1 }} />
          <Button kind="outline" title={t('loyalty.take')} icon="remove-circle" onPress={() => adjust(-1)} loading={busy} style={{ flex: 1 }} />
        </Row>
        <H style={{ marginTop: 18 }}>{t('loyalty.redeem')}</H>
        {mine.length === 0 ? <P muted>{t('loyalty.noRewards')}</P> : null}
        {mine.map((r) => (
          <Row key={r.id} style={{ justifyContent: 'space-between', marginTop: 8 }}>
            <Text style={{ flex: 1, color: C.text, fontWeight: '600' }}>{r.title} · {r.cost}</Text>
            <Button kind="tonal" title={t('loyalty.redeem')} disabled={busy || person.balance < r.cost} onPress={() => confirm(t('loyalty.confirmRedeem') + ' ' + r.title + '?', () => act(() => Loyalty.redeem(r.id, { id: person.id }), t('saved')), t)} />
          </Row>
        ))}
        <View style={{ height: 24 }} />
      </> : null}
    </Sheet>
  );
}

function Programme() {
  const { t } = useI18n();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Loyalty.overview(), []);
  const [tab, setTab] = useState('doctor');
  const [q, setQ] = useState('');
  const [rules, setRules] = useState(null);
  const [savingRules, setSavingRules] = useState(false);
  const [person, setPerson] = useState(null);
  const [reward, setReward] = useState({ open: false, item: null });

  const people = useMemo(() => {
    if (!data) return [];
    const board = (tab === 'doctor' ? data.doctors : data.patients) || [];
    const byId = {}; board.forEach((b) => { byId[b.id] = b; });
    const all = ((data.people && data.people[tab]) || []).map((p) => byId[p.id] || { id: p.id, name: p.name, balance: 0, earned: 0, tier: 'Bronze' });
    const s = q.trim().toLowerCase();
    return all.filter((p) => !s || String(p.name).toLowerCase().includes(s)).sort((a, b) => b.earned - a.earned).slice(0, 60);
  }, [data, tab, q]);

  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  const r = rules || data.rules || {};
  const saveRules = async () => {
    setSavingRules(true);
    try { const out = await Loyalty.saveRules(RULES.reduce((a, k) => ({ ...a, [k]: parseInt(r[k], 10) || 0 }), {})); notify(out.message || t('saved')); setRules(null); reload(); }
    catch (e) { notify(friendlyError(e)); } finally { setSavingRules(false); }
  };
  const delReward = (x) => confirm(t('loyalty.confirmDelete'), async () => { try { await Loyalty.deleteReward(x.id); reload(); } catch (e) { notify(friendlyError(e)); } }, t);
  const publish = async (x) => { try { await Loyalty.publishRating(x.id, { published: !x.published }); reload(); } catch (e) { notify(friendlyError(e)); } };

  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      <Screen onRefresh={refresh} refreshing={refreshing} bottom={90}>
        <Row style={{ gap: 10 }}>
          <Stat icon="star" label={t('loyalty.average')} value={data.average || 0} />
          <Stat icon="chatbubble-ellipses" label={t('loyalty.ratings')} value={data.count || 0} />
        </Row>
        <Card><H>{t('loyalty.rules')}</H>
          <P muted style={{ marginBottom: 8 }}>{t('loyalty.rulesHint')}</P>
          {RULES.map((k) => <Field key={k} label={t('loyalty.rule.' + k)} value={String(r[k] == null ? '' : r[k])} keyboardType="number-pad" onChangeText={(v) => setRules({ ...r, [k]: v.replace(/\D/g, '') })} />)}
          <Button title={t('save')} icon="checkmark" onPress={saveRules} loading={savingRules} disabled={!rules} />
        </Card>
        <Card><H>{t('loyalty.points')}</H>
          <Row style={{ marginVertical: 8 }}>
            <Chip label={t('loyalty.doctors')} active={tab === 'doctor'} onPress={() => setTab('doctor')} />
            <Chip label={t('loyalty.patients')} active={tab === 'patient'} onPress={() => setTab('patient')} />
          </Row>
          <SearchBox value={q} onChangeText={setQ} placeholder={t('search')} />
          {people.length === 0 ? <Empty icon="people-outline" text={t('noResults')} /> : null}
          {people.map((p) => (
            <Row key={p.id} style={{ justifyContent: 'space-between', paddingVertical: 10, borderBottomWidth: 1, borderBottomColor: C.line }}>
              <View style={{ flex: 1 }}><Text style={{ color: C.text, fontWeight: '700' }} numberOfLines={1}>{p.name}</Text><TierBadge tier={p.tier} /></View>
              <Text style={{ fontWeight: '800', color: C.dark, marginEnd: 10 }}>{p.balance}</Text>
              <Button kind="tonal" title={t('loyalty.manage')} onPress={() => setPerson(p)} />
            </Row>
          ))}
        </Card>
        <Card><H>{t('loyalty.rewards')}</H>
          {(data.rewards || []).length === 0 ? <P muted>{t('loyalty.noRewards')}</P> : null}
          {(data.rewards || []).map((x) => (
            <Row key={x.id} style={{ justifyContent: 'space-between', paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: C.line }}>
              <View style={{ flex: 1 }}>
                <Text style={{ color: x.active ? C.text : C.muted, fontWeight: '700' }}>{x.title}</Text>
                <P muted style={{ fontSize: 12 }}>{x.cost} {t('loyalty.pts')} · {t(x.audience === 'doctor' ? 'loyalty.doctors' : 'loyalty.patients')}{x.active ? '' : ' · ' + t('inactive')}</P>
              </View>
              <Button kind="ghost" icon="create" title="" onPress={() => setReward({ open: true, item: x })} />
              <Button kind="ghost" icon="trash" title="" onPress={() => delReward(x)} />
            </Row>
          ))}
        </Card>
        <Card><H>{t('loyalty.ratings')}</H>
          {(data.ratings || []).length === 0 ? <P muted>{t('loyalty.noRatings')}</P> : null}
          {(data.ratings || []).map((x) => (
            <View key={x.id} style={{ paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: C.line }}>
              <Row style={{ justifyContent: 'space-between' }}>
                <View style={{ flex: 1 }}><Text style={{ color: C.text, fontWeight: '700' }} numberOfLines={1}>{x.name}{x.rq_num ? ' · ' + [x.rq_num, x.patient].filter(Boolean).join(' · ') : ''}</Text><Stars n={x.stars} /></View>
                <Button kind={x.published ? 'tonal' : 'outline'} icon={x.published ? 'eye' : 'eye-off'} title={t(x.published ? 'loyalty.published' : 'loyalty.hidden')} onPress={() => publish(x)} />
              </Row>
              {x.comment ? <P muted style={{ marginTop: 4 }}>{x.comment}</P> : null}
            </View>
          ))}
        </Card>
      </Screen>
      <Fab icon="add" label={t('loyalty.addReward')} onPress={() => setReward({ open: true, item: null })} />
      <RewardForm visible={reward.open} reward={reward.item} onClose={() => setReward({ open: false, item: null })} onSaved={() => { setReward({ open: false, item: null }); reload(); }} />
      <PersonSheet person={person} type={tab} rewards={data.rewards} onClose={() => setPerson(null)} onDone={() => { setPerson(null); reload(); }} />
    </View>
  );
}

export function LoyaltyScreen() {
  const { can } = useAuth();
  const { t } = useI18n();
  if (can('loyalty.admin')) return <Programme />;
  if (can('loyalty.mine')) return <MyRewards />;
  return <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 24 }}><Text style={{ color: C.muted, textAlign: 'center' }}>{t('err.403')}</Text></View>;
}
