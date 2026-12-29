import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { View, Text, Modal, ScrollView, Linking, Platform } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import { Ionicons } from '../ui/icons';
import { Screen, Card, P, Row, Chip, Button, Field, SearchBox, Loading, ErrorState, Empty, Fab, confirm, notify, C } from '../ui';
import { useI18n } from '../i18n';
import { useLoad } from '../hooks';
import { friendlyError } from '../api/friendlyError';
import { Queue } from '../api/client';
import { matchesPerson, patientName } from '../people';
import { localToday } from '../dates';

const STATUSES = ['waiting', 'called', 'serving', 'done', 'no_show', 'cancelled'];
const COLOR = { waiting: '#1e88e5', called: '#fb8c00', serving: '#00897b', done: '#43a047', no_show: '#757575', cancelled: '#e53935' };
const hhmm = (s) => (s ? String(s).replace('T', ' ').slice(11, 16) : '');
const todayStr = localToday;

function StatusPill({ status }) {
  const { t } = useI18n();
  const c = COLOR[status] || '#607d8b';
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', backgroundColor: c + '1f', borderRadius: 100, paddingHorizontal: 10, paddingVertical: 4, alignSelf: 'flex-start' }}>
      <View style={{ width: 8, height: 8, borderRadius: 4, backgroundColor: c, marginEnd: 6 }} />
      <Text style={{ color: c, fontSize: 12, fontWeight: '800' }}>{t('queue.st.' + status)}</Text>
    </View>
  );
}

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

function TokenForm({ visible, onClose, onSaved, day, patients, services, token }) {
  const { t } = useI18n();
  const blank = { name: '', phone: '', email: '', patient_id: null, time: '', service: '', room: '', priority: false, notes: '' };
  const [f, setF] = useState(blank);
  const [q, setQ] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  useEffect(() => {
    if (!visible) return;
    setErr(''); setQ('');
    setF(token ? { name: token.name || '', phone: token.phone || '', email: token.email || '', patient_id: token.patient_id || null, time: hhmm(token.scheduled_at), service: token.service || '', room: token.room || '', priority: !!token.priority, notes: token.notes || '' }
      : { ...blank, time: new Date().toTimeString().slice(0, 5) });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [visible, token]);
  const set = (k) => (v) => setF((p) => ({ ...p, [k]: v }));
  const matches = useMemo(() => {
    const s = q.trim().toLowerCase();
    if (!s) return [];
    return (patients || []).filter((p) => matchesPerson(p, s)).slice(0, 6);
  }, [q, patients]);
  const pick = (p) => { setF((x) => ({ ...x, patient_id: p.id, name: patientName(p) || x.name, phone: p.telephone || x.phone, email: p.email || x.email })); setQ(''); };
  const save = async () => {
    if (!f.name.trim()) return setErr(t('queue.nameRequired'));
    if (!/^\d{1,2}:\d{2}$/.test(f.time.trim())) return setErr(t('queue.timeInvalid'));
    setBusy(true); setErr('');
    const day0 = token ? String(token.day || token.scheduled_at).slice(0, 10) : day;
    const body = { scheduled_at: day0 + ' ' + f.time.trim().padStart(5, '0'), patient_id: f.patient_id || null, name: f.name.trim(), phone: f.phone || null, email: f.email || null, service: f.service || null, room: f.room || null, priority: f.priority, notes: f.notes || null };
    try {
      if (token) await Queue.update(token.id, body); else await Queue.add(body);
      onSaved();
    } catch (e) { setErr(friendlyError(e)); } finally { setBusy(false); }
  };
  return (
    <Sheet visible={visible} onClose={onClose} title={token ? t('queue.edit') : t('queue.add')}>
      <SearchBox value={q} onChangeText={setQ} placeholder={t('queue.findPatient')} />
      {matches.map((p) => (
        <Card key={p.id} onPress={() => pick(p)} animate={false} style={{ marginTop: 6 }}>
          <Text style={{ fontWeight: '700', color: C.text }}>{[patientName(p), p.code].filter(Boolean).join(' · ')}</Text>
          <P muted>{p.telephone}</P>
        </Card>
      ))}
      <View style={{ height: 12 }} />
      <Field label={t('name')} value={f.name} onChangeText={set('name')} autoCapitalize="words" />
      <Field label={t('phone')} value={f.phone} onChangeText={set('phone')} keyboardType="phone-pad" />
      <Field label={t('email')} value={f.email} onChangeText={set('email')} keyboardType="email-address" />
      <Field label={t('queue.time')} value={f.time} onChangeText={set('time')} placeholder="14:30" keyboardType="numbers-and-punctuation" />
      {services && services.length ? (
        <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginBottom: 14 }}>
          {services.map((s) => <Chip key={s} label={s} active={f.service === s} onPress={() => set('service')(f.service === s ? '' : s)} />)}
        </ScrollView>
      ) : null}
      <Field label={t('queue.room')} value={f.room} onChangeText={set('room')} />
      <Field label={t('queue.notes')} value={f.notes} onChangeText={set('notes')} multiline autoCapitalize="sentences" />
      <Row style={{ marginBottom: 14 }}><Chip label={t('queue.priority')} active={f.priority} onPress={() => set('priority')(!f.priority)} /></Row>
      {err ? <Text style={{ color: C.danger, marginBottom: 10 }}>{err}</Text> : null}
      <Button title={t('save')} icon="checkmark" onPress={save} loading={busy} />
      <View style={{ height: 24 }} />
    </Sheet>
  );
}

function NotifyForm({ token, direct, onClose }) {
  const { t } = useI18n();
  const [kind, setKind] = useState('turn');
  const [ch, setCh] = useState(['whatsapp']);
  const [busy, setBusy] = useState(false);
  const toggle = (c) => setCh((p) => (p.includes(c) ? p.filter((x) => x !== c) : [...p, c]));
  const send = async () => {
    if (!ch.length) return;
    setBusy(true);
    try {
      const r = await Queue.notify(token.id, { channels: ch, kind });
      const links = Object.values(r.links || {});
      const errs = Object.values(r.errors || {});
      onClose();
      if (links[0]) Linking.openURL(links[0]).catch(() => {});
      notify([(r.sent || []).length ? t('queue.sent') + ': ' + r.sent.join(', ') : '', errs.join('\n')].filter(Boolean).join('\n') || t('queue.opened'));
    } catch (e) { notify(friendlyError(e)); } finally { setBusy(false); }
  };
  return (
    <Sheet visible={!!token} onClose={onClose} title={t('queue.notify') + (token ? ' · ' + token.code : '')}>
      <Row style={{ marginBottom: 10 }}>
        <Chip label={t('queue.kindTurn')} active={kind === 'turn'} onPress={() => setKind('turn')} />
        <Chip label={t('queue.kindAppointment')} active={kind === 'appointment'} onPress={() => setKind('appointment')} />
      </Row>
      <Row style={{ marginBottom: 14, flexWrap: 'wrap' }}>
        {['whatsapp', 'sms', 'email'].map((c) => <Chip key={c} label={t('queue.ch.' + c) + (direct && direct[c] ? '' : ' ↗')} active={ch.includes(c)} onPress={() => toggle(c)} />)}
      </Row>
      <P muted style={{ marginBottom: 14 }}>{t('queue.notifyHint')}</P>
      <Button title={t('queue.send')} icon="send" onPress={send} loading={busy} disabled={!ch.length} />
      <View style={{ height: 24 }} />
    </Sheet>
  );
}

export function QueueScreen() {
  const { t } = useI18n();
  const [day] = useState(todayStr());
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Queue.list({ day }), [day]);
  const [filter, setFilter] = useState('active');
  const [form, setForm] = useState({ open: false, token: null });
  const [notifyTok, setNotifyTok] = useState(null);
  const [busy, setBusy] = useState(false);

  // auto refresh every 20s while the screen is focused
  useFocusEffect(useCallback(() => {
    const id = setInterval(() => { if (!busy) refresh(); }, 20000);
    return () => clearInterval(id);
  }, [refresh, busy]));

  const tokens = (data && data.tokens) || [];
  const counts = useMemo(() => STATUSES.reduce((a, s) => ({ ...a, [s]: tokens.filter((k) => k.status === s).length }), {}), [tokens]);
  const rows = tokens.filter((k) => (filter === 'active' ? ['waiting', 'called', 'serving'].includes(k.status) : filter === 'all' ? true : k.status === filter));

  const run = async (fn) => { setBusy(true); try { const r = await fn(); await reload(); return r; } catch (e) { notify(friendlyError(e)); } finally { setBusy(false); } };
  const callNext = () => run(async () => { const r = await Queue.next({}); if (r && r.message) notify(r.message); });
  const setStatus = (k, s) => run(() => Queue.setStatus(k.id, s));
  const remove = (k) => confirm(t('queue.confirmRemove'), () => run(() => Queue.remove(k.id)), t);

  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;

  const actions = (k) => {
    const A = [];
    if (k.status === 'waiting') A.push(['call', 'megaphone', () => setStatus(k, 'called')]);
    if (k.status === 'called') A.push(['serve', 'play', () => setStatus(k, 'serving')], ['noShow', 'person-remove', () => setStatus(k, 'no_show')]);
    if (k.status === 'serving') A.push(['finish', 'checkmark-done', () => setStatus(k, 'done')]);
    if (['waiting', 'called'].includes(k.status)) A.push(['cancel', 'close-circle', () => setStatus(k, 'cancelled')]);
    if (['done', 'no_show', 'cancelled'].includes(k.status)) A.push(['reopen', 'refresh', () => setStatus(k, 'waiting')]);
    return A;
  };

  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      <Screen onRefresh={refresh} refreshing={refreshing} bottom={90}>
        <Card>
          <Row style={{ justifyContent: 'space-between' }}>
            <View>
              <Text style={{ fontSize: 16, fontWeight: '800', color: C.dark }}>{t('queue.today')}</Text>
              <P muted>{day} · {t('queue.waitingCount') + ': ' + counts.waiting}</P>
            </View>
            <Button title={t('queue.callNext')} icon="megaphone" onPress={callNext} loading={busy} disabled={!counts.waiting} />
          </Row>
        </Card>
        <ScrollView horizontal showsHorizontalScrollIndicator={false}>
          <Chip label={t('queue.active')} active={filter === 'active'} onPress={() => setFilter('active')} />
          {STATUSES.map((s) => <Chip key={s} label={t('queue.st.' + s) + ' ' + counts[s]} active={filter === s} onPress={() => setFilter(s)} />)}
          <Chip label={t('all') + ' ' + tokens.length} active={filter === 'all'} onPress={() => setFilter('all')} />
        </ScrollView>
        {rows.length === 0 ? <Empty icon="ticket-outline" text={t('queue.empty')} /> : null}
        {rows.map((k) => (
          <Card key={k.id} animate={false}>
            <Row>
              <View style={{ width: 56, height: 56, borderRadius: 16, backgroundColor: (COLOR[k.status] || '#607d8b') + '22', alignItems: 'center', justifyContent: 'center' }}>
                <Text style={{ fontWeight: '800', color: COLOR[k.status] || C.dark, fontSize: 16 }}>{k.code}</Text>
              </View>
              <View style={{ marginStart: 12, flex: 1 }}>
                <Row><Text style={{ fontWeight: '800', color: C.text, fontSize: 16, flexShrink: 1 }} numberOfLines={1}>{k.name}</Text>{k.priority ? <Ionicons name="flash" size={16} color={C.warn} style={{ marginStart: 6 }} /> : null}</Row>
                <P muted numberOfLines={1}>{[hhmm(k.scheduled_at), k.service, k.room].filter(Boolean).join(' · ')}</P>
                {k.notes ? <P muted numberOfLines={1}>{k.notes}</P> : null}
              </View>
              <StatusPill status={k.status} />
            </Row>
            <Row style={{ marginTop: 10, flexWrap: 'wrap' }}>
              {actions(k).map(([id, ic, fn]) => <Button key={id} kind="tonal" icon={ic} title={t('queue.do.' + id)} onPress={fn} disabled={busy} style={{ marginEnd: 8, marginBottom: 6 }} />)}
              <Button kind="ghost" icon="notifications" title={t('queue.notify')} onPress={() => setNotifyTok(k)} style={{ marginEnd: 4 }} />
              <Button kind="ghost" icon="create" title={t('edit')} onPress={() => setForm({ open: true, token: k })} style={{ marginEnd: 4 }} />
              <Button kind="ghost" icon="trash" title={t('delete')} onPress={() => remove(k)} />
            </Row>
          </Card>
        ))}
      </Screen>
      <Fab icon="add" label={t('queue.add')} onPress={() => setForm({ open: true, token: null })} />
      <TokenForm visible={form.open} token={form.token} day={day} patients={data && data.patients} services={data && data.services}
        onClose={() => setForm({ open: false, token: null })} onSaved={() => { setForm({ open: false, token: null }); reload(); }} />
      <NotifyForm token={notifyTok} direct={data && data.direct} onClose={() => setNotifyTok(null)} />
    </View>
  );
}
