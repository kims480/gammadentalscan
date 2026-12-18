// Scan room (the web "Radiologist" screen): pick a room, call the next patient, see what to scan, start / complete,
// no show, back to queue, call a specific token, rescan, transfer. Contracts: /api/radiologist/* (RadiologistController).
// The case panel never shows prices or payments (the API does not send them).
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { View, Text } from 'react-native';
import { useIsFocused } from '@react-navigation/native';
import { Ionicons } from '../ui/icons';
import { Sheet } from '../ui/Sheet';
import { Screen, Card, H, P, Row, Chip, Button, Field, Loading, ErrorState, C, confirm, notify } from '../ui';
import { useI18n } from '../i18n';
import { useAuth } from '../auth/AuthContext';
import { useBranches } from '../branch';
import { ScanRoom } from '../api/client';
import { friendlyError } from '../api/friendlyError';
import { getItem, setItem, removeItem } from '../storage';
import { servicesOf } from '../requestSummary';
import TransferSheet from './TransferSheet';

const ROOM_KEY = 'gds_scanroom';
const POLL_MS = 5000;
const EMPTY = { room: null, current: null, case: null, waiting: [], finished: [], counts: { waiting: 0, done: 0, other_rooms: 0 }, rooms: [] };

function Group({ icon, title, items, tone }) {
  if (!items || !items.length) return null;
  return (
    <View style={{ marginTop: 12 }}>
      <Row style={{ marginBottom: 6 }}><Ionicons name={icon} size={16} color={C.primary} /><Text style={{ color: C.muted, fontWeight: '800', marginStart: 6, fontSize: 13 }}>{title}</Text></Row>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
        {items.map((x) => <View key={x} style={{ backgroundColor: tone === 'tooth' ? '#e3f2fd' : C.soft, borderRadius: 14, paddingHorizontal: 10, paddingVertical: 4 }}><Text style={{ color: tone === 'tooth' ? '#0d47a1' : C.dark, fontSize: 13 }}>{x}</Text></View>)}
      </View>
    </View>
  );
}

function Note({ children, internal }) {
  return <View style={{ backgroundColor: internal ? '#ffe0b2' : '#fff8e1', borderRadius: 10, padding: 10, marginTop: 8 }}><Text style={{ color: '#4e342e', fontSize: 13 }}>{children}</Text></View>;
}

export default function ScanRoomScreen() {
  const { t } = useI18n();
  const { can } = useAuth();
  const branches = useBranches();
  const focused = useIsFocused();
  const [rooms, setRooms] = useState(null); // null = loading
  const [room, setRoom] = useState('');
  const [board, setBoard] = useState(EMPTY);
  const [loadErr, setLoadErr] = useState('');
  const [busy, setBusy] = useState(false);
  const [completeOpen, setCompleteOpen] = useState(false);
  const [notes, setNotes] = useState('');
  const [transferOpen, setTransferOpen] = useState(false);
  const busyRef = useRef(false);
  busyRef.current = busy;
  const roomRef = useRef('');
  roomRef.current = room;

  // rooms of the branch + the remembered choice
  const loadRooms = useCallback(async () => {
    try {
      const [r, saved] = await Promise.all([ScanRoom.rooms(), getItem(ROOM_KEY)]);
      const list = r.rooms || [];
      setRooms(list);
      setRoom((cur) => { const pick = cur || saved || ''; return list.includes(pick) ? pick : ''; });
      setLoadErr('');
    } catch (e) { setRooms((cur) => cur || []); setLoadErr(friendlyError(e)); }
  }, []);
  useEffect(() => { loadRooms(); }, [loadRooms]);

  const load = useCallback(async (forRoom) => {
    if (!forRoom) return;
    try {
      const d = await ScanRoom.board(forRoom);
      if (roomRef.current === forRoom) setBoard({ ...EMPTY, ...d }); // an answer for a room we have since left is dropped
      setLoadErr('');
    } catch (e) { setLoadErr(friendlyError(e)); }
  }, []);

  // the queue refreshes by itself while this screen is open (other screens and the reception move the same tokens)
  useEffect(() => {
    if (!room || !focused) return undefined;
    load(room);
    const id = setInterval(() => { if (!busyRef.current) load(room); }, POLL_MS);
    return () => clearInterval(id);
  }, [room, focused, load]);

  const pick = (r) => {
    setRoom(r); setBoard(EMPTY);
    if (r) setItem(ROOM_KEY, r); else removeItem(ROOM_KEY);
  };

  const run = async (call, okMsg) => {
    setBusy(true);
    try { const r = await call(); if (okMsg) notify(okMsg(r)); await load(room); return true; }
    catch (e) { notify(friendlyError(e)); await load(room); return false; }
    finally { setBusy(false); }
  };

  const cur = board.current;
  const cs = board.case || {};
  const patient = cs.patient || {};
  const pname = patient.name_en || patient.name_ar || (cur && cur.name) || '';
  const services = cs.request ? servicesOf(cs.request) : null;
  const total = services ? services.purposes.length + services.twoD.length + services.teeth.length + services.printing.length + services.photography.length : 0;

  const next = () => run(() => ScanRoom.next(room), (r) => t('scan.calling') + ' ' + r.token.code);
  const act = (what) => run(() => ScanRoom.act(cur.id, what));
  const complete = async () => {
    const ok = await run(() => ScanRoom.act(cur.id, 'complete', { notes: notes.trim() || null }), () => cur.code + ' ' + t('scan.completed'));
    if (ok) { setCompleteOpen(false); setNotes(''); }
  };
  const callSpecific = (tok) => {
    const park = !!cur && cur.id !== tok.id;
    const go = () => run(() => ScanRoom.call(tok.id, room, park), () => t('scan.calling') + ' ' + tok.code);
    if (park) confirm(t('scan.parkConfirm').replace('{a}', cur.code).replace('{b}', tok.code), go, t); else go();
  };
  const confirmAct = (what, msgKey) => confirm(t(msgKey).replace('{a}', cur.code), () => act(what), t);

  if (rooms === null) return <Loading />;

  return (
    <Screen onRefresh={() => { loadRooms(); load(room); }} refreshing={false} bottom={32}>
      <Card>
        <H>{t('scan.myRoom')}</H>
        {rooms.length === 0 ? (
          loadErr ? <P muted style={{ marginTop: 6 }}>{loadErr}</P> : <P muted style={{ marginTop: 6 }}>{t('scan.noRooms')}</P>
        ) : (
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginTop: 10 }}>
            {rooms.map((r) => <Chip key={r} label={r} active={room === r} onPress={() => pick(r)} />)}
          </View>
        )}
      </Card>

      {!room && rooms.length > 0 && (
        <Card tonal>
          <Row><Ionicons name="door-open" size={26} color={C.primary} /><View style={{ marginStart: 12, flex: 1 }}><H>{t('scan.choose')}</H><P muted>{t('scan.chooseHint')}</P></View></Row>
        </Card>
      )}

      {!!room && loadErr && board === EMPTY ? <ErrorState message={loadErr} onRetry={() => load(room)} /> : null}

      {!!room && (cur ? (
        <Card style={{ borderStartWidth: 6, borderStartColor: cur.status === 'serving' ? '#1565c0' : '#fb8c00' }}>
          <Row style={{ gap: 10 }}>
            <Text style={{ fontSize: 32, fontWeight: '900', color: C.primary, minWidth: 88 }}>{cur.code}</Text>
            <View style={{ flex: 1 }}>
              <Text style={{ fontSize: 19, fontWeight: '800', color: C.text }}>{pname}</Text>
              <P muted style={{ fontSize: 13 }}>
                {[patient.age ? `${patient.age} ${t('req.years')}` : '', patient.gender && patient.gender !== 'NA' ? patient.gender : '', patient.telephone, cs.doctor ? `${t('scan.referredBy')} ${cs.doctor.name}` : ''].filter(Boolean).join(' · ')}
              </P>
            </View>
          </Row>
          <Row style={{ marginTop: 8, flexWrap: 'wrap', gap: 8 }}>
            <View style={{ backgroundColor: cur.status === 'serving' ? '#1565c01f' : '#fb8c001f', borderRadius: 100, paddingHorizontal: 12, paddingVertical: 4 }}>
              <Text style={{ fontWeight: '800', fontSize: 12, color: cur.status === 'serving' ? '#1565c0' : '#e65100' }}>{cur.status === 'serving' ? t('scan.scanning') : t('scan.called')}</Text>
            </View>
            {cur.attempts > 1 ? <View style={{ backgroundColor: '#ffcdd2', borderRadius: 100, paddingHorizontal: 12, paddingVertical: 4 }}><Text style={{ fontWeight: '800', fontSize: 12, color: '#b71c1c' }}>{t('scan.attempt')} {cur.attempts}</Text></View> : null}
          </Row>

          <View style={{ gap: 8, marginTop: 14 }}>
            {cur.status === 'called' ? <Button icon="play" title={t('scan.start')} loading={busy} onPress={() => act('start')} /> : null}
            {cur.status === 'serving' ? <Button icon="check-bold" title={t('scan.complete')} loading={busy} onPress={() => setCompleteOpen(true)} /> : null}
            <Row style={{ gap: 8 }}>
              <Button style={{ flex: 1 }} kind="outline" icon="account-off-outline" title={t('scan.noShow')} disabled={busy} onPress={() => confirmAct('skip', 'scan.noShowConfirm')} />
              <Button style={{ flex: 1 }} kind="outline" icon="undo-variant" title={t('scan.back')} disabled={busy} onPress={() => act('release')} />
            </Row>
            {can('scanroom.transfer') && branches.active.length > 1 ? <Button kind="tonal" icon="swap-horizontal" title={t('transfer.title')} disabled={busy} onPress={() => setTransferOpen(true)} /> : null}
          </View>

          {cs.request ? (
            <View style={{ marginTop: 18, paddingTop: 14, borderTopWidth: 1, borderTopColor: C.line }}>
              <Row><Ionicons name="clipboard-text-outline" size={20} color={C.primary} /><H style={{ marginStart: 8 }}>{t('scan.requirements')}</H><P muted style={{ marginStart: 8, fontSize: 12 }}>{cs.request.rqNum}</P></Row>
              {!total ? <P muted style={{ marginTop: 8 }}>{t('scan.noServices')}</P> : null}
              <Group icon="bullseye-arrow" title={t('purposes')} items={services.purposes} />
              <Group icon="scan-helper" title={t('imaging2d')} items={services.twoD} />
              <Group icon="cube-scan" title={`${t('imaging3d')} · ${services.teeth.length}`} items={services.teeth} tone="tooth" />
              <Group icon="camera-outline" title={t('photography')} items={services.photography} />
              <Group icon="printer-3d" title={t('printing')} items={services.printing} />
              <Group icon="package-variant-closed" title={t('delivery')} items={services.delivery} />
              {cs.request.details ? <Note><Text style={{ fontWeight: '800' }}>{t('scan.doctorDetails')}: </Text>{cs.request.details}</Note> : null}
              {cur.notes ? <Note><Text style={{ fontWeight: '800' }}>{t('scan.receptionNote')}: </Text>{cur.notes}</Note> : null}
              {(cs.notes || []).map((n) => <Note key={n.id} internal={!!Number(n.is_internal)}><Text style={{ fontWeight: '800' }}>{n.by || t('req.notes')}{Number(n.is_internal) ? ` (${t('req.internal')})` : ''}: </Text>{n.body}</Note>)}
            </View>
          ) : <P muted style={{ marginTop: 14 }}>{t('scan.noRequest')}</P>}
        </Card>
      ) : (
        <Card>
          <View style={{ alignItems: 'center', paddingVertical: 12, gap: 8 }}>
            <Ionicons name="account-clock-outline" size={52} color={C.primary} />
            <H>{board.counts.waiting ? t('scan.ready') : t('scan.nobody')}</H>
            <P muted>{room} · {board.counts.done} {t('scan.finishedToday')}</P>
            <Button style={{ alignSelf: 'stretch' }} icon="bullhorn-outline" title={t('scan.next')} disabled={!board.counts.waiting} loading={busy} onPress={next} />
          </View>
        </Card>
      ))}

      {!!room && (
        <Card>
          <Row style={{ justifyContent: 'space-between' }}>
            <H>{t('scan.waiting')} · {board.waiting.length}</H>
            {board.counts.other_rooms ? <P muted style={{ fontSize: 12 }}>{board.counts.other_rooms} {t('scan.otherRooms')}</P> : null}
          </Row>
          {board.waiting.length === 0 ? <P muted style={{ marginTop: 8 }}>{t('scan.nobodyIn')} {room}.</P> : board.waiting.map((tok) => (
            <Row key={tok.id} style={{ paddingVertical: 8, borderTopWidth: 1, borderTopColor: C.line, marginTop: 8, gap: 10 }}>
              <Text style={{ fontWeight: '900', color: C.primary, minWidth: 56 }}>{tok.code}</Text>
              <View style={{ flex: 1 }}>
                <Row><Text style={{ fontWeight: '700', color: C.text, flexShrink: 1 }} numberOfLines={1}>{tok.name}</Text>{tok.priority ? <Ionicons name="flag" size={14} color={C.danger} style={{ marginStart: 6 }} /> : null}</Row>
                <P muted style={{ fontSize: 12 }}>{[tok.scheduled_at, tok.service, !tok.room ? t('scan.anyRoom') : ''].filter(Boolean).join(' · ')}</P>
              </View>
              <Button kind="outline" title={t('queue.do.call')} disabled={busy} onPress={() => callSpecific(tok)} />
            </Row>
          ))}
        </Card>
      )}

      {!!room && (
        <Card>
          <H>{t('scan.finished')} · {board.finished.length}</H>
          {board.finished.length === 0 ? <P muted style={{ marginTop: 8 }}>{t('scan.noneFinished')}</P> : board.finished.map((tok) => (
            <Row key={tok.id} style={{ paddingVertical: 8, borderTopWidth: 1, borderTopColor: C.line, marginTop: 8, gap: 10 }}>
              <Text style={{ fontWeight: '900', color: C.muted, minWidth: 56 }}>{tok.code}</Text>
              <View style={{ flex: 1 }}>
                <Text style={{ fontWeight: '700', color: C.text }} numberOfLines={1}>{tok.name}</Text>
                <P muted style={{ fontSize: 12 }}>{tok.status === 'no_show' ? t('queue.st.no_show') : t('queue.st.done')}{tok.attempts > 1 ? ` · ${tok.attempts} ${t('scan.attempts')}` : ''}</P>
              </View>
              <Button kind="outline" title={t('scan.rescan')} disabled={busy || !!cur} onPress={() => callSpecific(tok)} />
            </Row>
          ))}
        </Card>
      )}

      <Sheet visible={completeOpen} onClose={() => setCompleteOpen(false)} title={`${t('scan.markCompleted')} ${cur ? cur.code : ''}`}>
        <Field label={t('scan.notesOptional')} value={notes} onChangeText={(v) => setNotes(v.slice(0, 300))} multiline autoCapitalize="sentences" />
        <Button icon="check-bold" title={t('scan.complete')} loading={busy} onPress={complete} />
      </Sheet>
      {cur ? (
        <TransferSheet visible={transferOpen} onClose={() => setTransferOpen(false)} requestId={cs.request ? Number(cs.request.id) : null} tokenId={cs.request ? null : cur.id}
          fromBranch={cur.branch_id} label={`${cur.code} ${pname}`} onDone={(r) => { notify(r.message || t('transfer.done')); load(room); }} />
      ) : null}
    </Screen>
  );
}
