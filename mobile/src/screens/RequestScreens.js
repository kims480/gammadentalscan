import React, { useMemo, useState } from 'react';
import { View, Text, FlatList, ScrollView, RefreshControl, Share as NativeShare, Platform } from 'react-native';
import { Ionicons } from '../ui/icons';
import { Fab, Screen, Card, H, P, Row, StatusChip, Chip, SearchBox, Loading, ErrorState, Empty, Button, C, confirm, notify } from '../ui';
import { useI18n } from '../i18n';
import { useAuth } from '../auth/AuthContext';
import { useLoad } from '../hooks';
import { Requests } from '../api/client';
import { friendlyError } from '../api/friendlyError';
import { STATUS, FLOW, allowedStatusChanges } from '../permissions';
import { PURPOSES, TWO_D, PHOTOGRAPHY, PRINTING, DELIVERY } from '../requestConfig';
import { patientName, patientOtherName, realEmail } from '../people';
import { localDateTime } from '../dates';
import NotesCard from './NotesCard';
import { PriceCard, ShareCard, DicomCard, CaseDetailsCard, RateCard } from './RequestExtras';
import TransferSheet from './TransferSheet';
import { useBranches } from '../branch';
import { buildSummary } from '../requestSummary';

const fmt = localDateTime;
const trueKeys = (o) => Object.keys(o || {}).filter((k) => o[k] === true || o[k] === 'true' || o[k] === 1 || o[k] === '1');
const label = (list, k) => (list.find((i) => i.key === k) || { label: k }).label;

export function RequestListScreen({ navigation }) {
  const { t } = useI18n();
  const { can } = useAuth();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Requests.list(), []);
  const [q, setQ] = useState('');
  const [status, setStatus] = useState(0);

  const rows = useMemo(() => {
    const s = q.trim().toLowerCase();
    return (data || []).filter((r) => (!status || (r.status && r.status.id === status)) &&
      (!s || [r.rqNum, patientName(r.patient), patientOtherName(r.patient), r.patient && r.patient.code, r.doctor && r.doctor.name].join(' ').toLowerCase().includes(s)));
  }, [data, q, status]);
  const countOf = (id) => (data || []).filter((r) => r.status && r.status.id === id).length;

  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      <View style={{ padding: 12, gap: 10 }}>
        <SearchBox value={q} onChangeText={setQ} placeholder={t('searchRequests')} />
        <ScrollView horizontal showsHorizontalScrollIndicator={false}>
          <Chip label={`${t('all')} ${(data || []).length}`} active={!status} onPress={() => setStatus(0)} />
          {[1, 2, 3, 4, 5, 9, 10].map((id) => (
            <Chip key={id} label={`${t('status.' + STATUS[id].key)} ${countOf(id)}`} active={status === id} color={STATUS[id].color} onPress={() => setStatus(status === id ? 0 : id)} />
          ))}
        </ScrollView>
      </View>
      <FlatList
        data={rows}
        keyExtractor={(r) => String(r.id)}
        contentContainerStyle={{ padding: 12, paddingTop: 0, paddingBottom: 96, gap: 10 }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} colors={[C.primary]} />}
        ListEmptyComponent={<Empty text={t('noRequests')} action={can('requests.create') ? <Button title={t('more.newRequest')} onPress={() => navigation.navigate('NewRequest')} /> : null} />}
        renderItem={({ item: r }) => (
          <Card onPress={() => navigation.navigate('RequestDetail', { id: r.id })}>
            <Row style={{ justifyContent: 'space-between' }}>
              <Text style={{ color: C.primary, fontWeight: '800', fontSize: 15 }}>{r.rqNum}</Text>
              <StatusChip id={r.status && r.status.id} />
            </Row>
            <Text style={{ fontWeight: '700', color: C.text, marginTop: 6 }} numberOfLines={1}>{patientName(r.patient)}</Text>
            {r.patient && r.patient.code ? <P muted style={{ fontSize: 12 }}>{r.patient.code}</P> : null}
            <Row style={{ justifyContent: 'space-between', marginTop: 4 }}>
              {can('requests.allScope') ? <P muted numberOfLines={1} style={{ flex: 1 }}>{r.doctor && r.doctor.name}</P> : <View />}
              <P muted style={{ fontSize: 12 }}>{fmt(r.created_at)}</P>
            </Row>
          </Card>
        )}
      />
      {can('requests.create') && <Fab icon="add" label={t('more.newRequest')} onPress={() => navigation.navigate('NewRequest')} />}
    </View>
  );
}

function Group({ title, items }) {
  if (!items.length) return null;
  return (
    <Card>
      <H>{title}</H>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 8 }}>
        {items.map((x) => <View key={x} style={{ backgroundColor: C.soft, borderRadius: 14, paddingHorizontal: 10, paddingVertical: 4 }}><Text style={{ color: C.dark, fontSize: 13 }}>{x}</Text></View>)}
      </View>
    </Card>
  );
}

export function RequestDetailScreen({ route, navigation }) {
  const { t } = useI18n();
  const { roles, can } = useAuth();
  const branches = useBranches();
  const [extras, setExtras] = useState(null);
  const [transferOpen, setTransferOpen] = useState(false);
  const id = route.params.id;
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Requests.get(id), [id]);
  const [busy, setBusy] = useState(false);
  const [notesKey, setNotesKey] = useState(0); // raised after a note is added at the top, so Case details loads it too
  const { lang } = useI18n();

  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  const r = data && data.data && data.data[0];
  if (!r) return <ErrorState message={t('err.403')} />;

  const current = r.status && r.status.id;
  const options = allowedStatusChanges(roles, current);

  const change = (target) => {
    const run = async () => {
      setBusy(true);
      try { await Requests.setStatus(id, STATUS[target].action); notify(t('statusChanged')); await reload(); }
      catch (e) { notify(friendlyError(e)); } finally { setBusy(false); }
    };
    target === 9 || target === 10 ? confirm(t('confirm'), run, t) : run();
  };

  const branchName = r.branch_id ? branches.nameOf(r.branch_id, lang) : '';
  const shareDetails = async () => {
    const text = buildSummary(r, { t, statusText: t('status.' + (STATUS[current] || STATUS[1]).key), branch: branches.active.length > 1 ? branchName : '',
      payment: extras && extras.payment_method ? t('pay.' + extras.payment_method) : '', age: extras ? extras.patient_age : null, notes: extras ? extras.notes : [] });
    try {
      if (Platform.OS === 'web' && !(typeof navigator !== 'undefined' && navigator.share)) { window.alert(text); return; }
      await NativeShare.share({ message: text, title: r.rqNum });
    } catch (e) { /* the user closed the share sheet */ }
  };
  const canTransfer = can('requests.transfer') && branches.active.length > 1 && !!r.branch_id;

  const tmj = trueKeys(r.twoDImaging).filter((k) => k.startsWith('TMJ'));
  const teeth = trueKeys(r.threeDImaging).map((k) => k.replace('GammaTeeth', ''));
  const delivery = typeof r.requiredPhoto === 'string' ? r.requiredPhoto : trueKeys(r.requiredPhoto).map((k) => label(DELIVERY, k)).join(', ');

  return (
    <Screen onRefresh={refresh} refreshing={refreshing}>
      <Card>
        <Row style={{ justifyContent: 'space-between' }}>
          <Text style={{ color: C.primary, fontWeight: '800', fontSize: 18 }}>{r.rqNum}</Text>
          <StatusChip id={current} />
        </Row>
        <Text style={{ color: C.text, fontWeight: '800', fontSize: 18, marginTop: 4 }}>{patientName(r.patient_details || r.patient)}</Text>
        <P muted style={{ marginTop: 4 }}>{t('created')}: {fmt(r.created_at)}</P>
        {branches.active.length > 1 && branchName ? <Row style={{ marginTop: 4 }}><Ionicons name="source-branch" size={16} color={C.muted} /><P muted style={{ marginStart: 6 }}>{t('branch.scan')}: {branchName}</P></Row> : null}
        <Row style={{ gap: 8, marginTop: 10, flexWrap: 'wrap' }}>
          <Button kind="tonal" icon="share-variant" title={t('req.shareDetails')} onPress={shareDetails} />
          {canTransfer ? <Button kind="outline" icon="swap-horizontal" title={t('transfer.title')} onPress={() => setTransferOpen(true)} /> : null}
        </Row>
        {/* progress along the normal flow */}
        <Row style={{ marginTop: 12 }}>
          {FLOW.map((sid, i) => {
            const reached = FLOW.indexOf(current) >= i;
            return (
              <React.Fragment key={sid}>
                <View style={{ width: 22, height: 22, borderRadius: 11, alignItems: 'center', justifyContent: 'center', backgroundColor: reached ? STATUS[sid].color : C.variant }}>
                  <Ionicons name={reached ? 'checkmark' : 'ellipse-outline'} size={13} color="#fff" />
                </View>
                {i < FLOW.length - 1 && <View style={{ flex: 1, height: 3, backgroundColor: FLOW.indexOf(current) > i ? C.accent : C.variant }} />}
              </React.Fragment>
            );
          })}
        </Row>
      </Card>

      <NotesCard request={{ id: r.id || id, notes: r.notes }} extras={extras} canAdd={can('requests.notes')} onSaved={() => setNotesKey((k) => k + 1)} />

      {options.length > 0 && (
        <Card>
          <H>{t('changeStatus')}</H>
          <View style={{ gap: 8, marginTop: 10 }}>
            {options.map((sid) => (
              <Button key={sid} loading={busy} kind={sid === 9 || sid === 10 ? 'danger' : sid === FLOW[FLOW.indexOf(current) + 1] ? 'primary' : 'outline'}
                title={sid === 10 && !can('requests.status') ? t('cancelRequest') : t('action.' + STATUS[sid].key)} onPress={() => change(sid)} />
            ))}
          </View>
        </Card>
      )}

      <Card>
        <H>{t('patient')}</H>
        <P style={{ marginTop: 6, fontWeight: '700' }}>{patientName(r.patient_details || r.patient)}</P>
        {patientOtherName(r.patient_details) ? <P muted>{patientOtherName(r.patient_details)}</P> : null}
        {r.patient_details && r.patient_details.code ? <P muted>{r.patient_details.code}</P> : null}
        {r.patient_details && r.patient_details.phone ? <P muted>{r.patient_details.phone}</P> : null}
        {r.patient_details && r.patient_details.email ? <P muted>{r.patient_details.email}</P> : null}
      </Card>
      {r.doctor_details && (
        <Card>
          <H>{t('doctor')}</H>
          <P style={{ marginTop: 6, fontWeight: '700' }}>{r.doctor_details.name}</P>
          {r.doctor_details.code ? <P muted>{r.doctor_details.code}</P> : null}
          {r.doctor_details.phone ? <P muted>{r.doctor_details.phone}</P> : null}
          {realEmail(r.doctor_details.email) ? <P muted>{r.doctor_details.email}</P> : null}
        </Card>
      )}

      <CaseDetailsCard requestId={r.id || id} reloadKey={notesKey} onData={setExtras} />
      {can('requests.rate') && (current === 4 || current === 5) ? <RateCard requestId={r.id || id} /> : null}

      <Group title={t('purposes')} items={[...trueKeys(r.purposesFinal).map((k) => label(PURPOSES, k)), ...(r.getOtherPurpose ? [r.getOtherPurpose] : [])]} />
      <Group title={t('imaging2d')} items={[...trueKeys(r.twoDImaging).filter((k) => !k.startsWith('TMJ')).map((k) => label(TWO_D, k)), ...(tmj.length ? ['TMJ'] : [])]} />
      <Group title={t('imaging3d')} items={teeth} />
      <Group title={t('printing')} items={trueKeys(r.ThreeDPrinting).map((k) => label(PRINTING, k))} />
      <Group title={t('photography')} items={trueKeys(r.Photography).map((k) => label(PHOTOGRAPHY, k))} />
      {delivery ? <Group title={t('delivery')} items={[delivery]} /> : null}

      {!!(r.history || []).length && (
        <Card>
          <H>{t('history')}</H>
          <View style={{ marginTop: 8, gap: 8 }}>
            {r.history.map((h) => (
              <Row key={h.id} style={{ justifyContent: 'space-between' }}>
                <Text style={{ fontWeight: '700', color: C.text }}>{h.text}</Text>
                <P muted style={{ fontSize: 12 }}>{h.by} · {fmt(h.at)}</P>
              </Row>
            ))}
          </View>
        </Card>
      )}
      {!!(r.results || []).length && (
        <Card><H>{t('results')}</H><P muted style={{ marginTop: 6 }}>{r.results.length}</P></Card>
      )}
      <DicomCard requestId={r.id || id} />
      {(can('results.share') || roles.includes('DOCTOR')) && <ShareCard requestId={r.id || id} results={r.results} />}
      <PriceCard requestId={r.id || id} navigation={navigation} />
      <TransferSheet visible={transferOpen} onClose={() => setTransferOpen(false)} requestId={Number(r.id)} fromBranch={r.branch_id} label={r.rqNum}
        onDone={(res) => { notify(res.message || t('transfer.done')); if (branches.restricted) navigation.goBack(); else reload(); }} />
    </Screen>
  );
}
