// Referring dental doctors: list with ranked search, profile, New doctor (no login needed) and edit.
// Contracts: GET /doctors?q= (server ranks by relevance), GET /doctors/{id}/profile, POST /doctors, PUT /doctors/{id}.
// Excel import / export stays on the web dashboard.
import React, { useEffect, useState } from 'react';
import { View, Text, FlatList, RefreshControl, Linking } from 'react-native';
import { TouchableRipple } from 'react-native-paper';
import { Ionicons } from '../ui/icons';
import { Screen, Card, H, P, Row, Chip, Button, Field, SearchBox, Loading, ErrorState, Empty, Avatar, Stat, StatusChip, Fab, C, notify } from '../ui';
import { useI18n } from '../i18n';
import { useAuth } from '../auth/AuthContext';
import { useLoad } from '../hooks';
import { Doctors } from '../api/client';
import { friendlyError } from '../api/friendlyError';

const isPlaceholderEmail = (e) => /@no-login\.invalid$/i.test(String(e || ''));
const digits = (s) => String(s || '').replace(/\D+/g, '');
const fmtDate = (v) => (v ? String(v).replace('T', ' ').slice(0, 10) : '');
const mainClinic = (d) => { const c = d.clinics || []; return c.find((x) => x.is_primary) || c[0] || null; };

function ActivePill({ on }) {
  const { t } = useI18n();
  return (
    <View style={{ paddingHorizontal: 10, paddingVertical: 3, borderRadius: 12, backgroundColor: on ? C.soft : C.variant }}>
      <Text style={{ color: on ? C.dark : C.muted, fontSize: 12, fontWeight: '700' }}>{on ? t('active') : t('inactive')}</Text>
    </View>
  );
}

export function DoctorListScreen({ navigation }) {
  const { t } = useI18n();
  const { can } = useAuth();
  const [q, setQ] = useState('');
  const [qs, setQs] = useState('');
  useEffect(() => { const id = setTimeout(() => setQs(q), 350); return () => clearTimeout(id); }, [q]);
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Doctors.list(qs), [qs]);
  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      <View style={{ padding: 12, gap: 6 }}>
        <SearchBox value={q} onChangeText={setQ} placeholder={t('doc.search')} />
        <P muted style={{ fontSize: 12, marginStart: 6 }}>{(data || []).length} {t('doc.count')}{qs.trim() ? ' · ' + t('doc.ranked') : ''}</P>
      </View>
      <FlatList data={data || []} keyExtractor={(d) => String(d.id)} contentContainerStyle={{ padding: 12, paddingTop: 0, paddingBottom: 96, gap: 10 }}
        keyboardShouldPersistTaps="handled"
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} colors={[C.primary]} />}
        ListEmptyComponent={<Empty icon="medkit-outline" text={t('noResults')} />}
        renderItem={({ item: d }) => {
          const c = mainClinic(d);
          return (
            <Card onPress={() => navigation.navigate('DoctorDetail', { id: d.id })}>
              <Row>
                <Avatar name={d.name} color="#00897b" />
                <View style={{ marginStart: 12, flex: 1 }}>
                  <Text style={{ fontWeight: '800', color: C.text, fontSize: 16 }} numberOfLines={1}>{d.name}</Text>
                  {d.name_ar ? <P muted numberOfLines={1}>{d.name_ar}</P> : null}
                  {d.code ? <P muted style={{ fontSize: 12 }}>{d.code}</P> : null}
                  {d.phone ? <P muted numberOfLines={1} style={{ fontSize: 13 }}>{d.phone}</P> : null}
                  {c && c.name ? <P muted numberOfLines={1} style={{ fontSize: 13 }}>{c.name}</P> : null}
                </View>
                <View style={{ alignItems: 'flex-end', gap: 6 }}>
                  <ActivePill on={d.active} />
                  <P muted style={{ fontSize: 12 }}>{d.requests_count || 0} {t('doc.requests')}</P>
                </View>
              </Row>
            </Card>
          );
        }} />
      {can('doctors.manage') && <Fab icon="add" label={t('doc.new')} onPress={() => navigation.navigate('DoctorForm')} />}
    </View>
  );
}

function InfoLine({ icon, value, onPress }) {
  if (!value) return null;
  const body = (
    <Row style={{ marginTop: 8 }}>
      <Ionicons name={icon} size={18} color={C.muted} />
      <P style={{ marginStart: 10, flex: 1, color: onPress ? C.primary : C.text }}>{value}</P>
    </Row>
  );
  return onPress ? <TouchableRipple onPress={onPress}>{body}</TouchableRipple> : body;
}

export function DoctorDetailScreen({ route, navigation }) {
  const { t } = useI18n();
  const { can } = useAuth();
  const id = route.params.id;
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Doctors.profile(id), [id]);
  // coming back from the edit form shows the new values
  useEffect(() => navigation.addListener('focus', () => { if (data) reload(); }), [navigation, data]); // eslint-disable-line
  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  const d = data.doctor || {};
  const u = data.user || {};
  const det = data.details || {};
  const st = data.stats || {};
  const clinics = det.clinics || [];
  const kw = String(det.keywords || '').split(/[,\n;]+/).map((x) => x.trim()).filter(Boolean);
  const email = isPlaceholderEmail(u.email) ? '' : u.email;
  const call = (n) => Linking.openURL('tel:' + n).catch(() => notify(t('err.generic')));
  const wa = (n) => Linking.openURL('https://wa.me/' + digits(n)).catch(() => notify(t('err.generic')));
  const by = st.requests_by_status || {};

  return (
    <Screen onRefresh={refresh} refreshing={refreshing}>
      <Card>
        <Row>
          <Avatar name={d.name || u.name} size={64} color="#00897b" />
          <View style={{ marginStart: 14, flex: 1 }}>
            <Text style={{ fontSize: 20, fontWeight: '800', color: C.dark }}>{d.name || u.name}</Text>
            {d.name_ar ? <P muted>{d.name_ar}</P> : null}
            {d.code ? <P style={{ color: C.primary, fontWeight: '700' }}>{d.code}</P> : null}
            <View style={{ marginTop: 6, alignSelf: 'flex-start' }}><ActivePill on={!!d.active && u.active !== 0} /></View>
          </View>
        </Row>
        <InfoLine icon="call" value={u.phone} onPress={u.phone ? () => call(u.phone) : null} />
        <InfoLine icon="logo-whatsapp" value={u.whatsapp} onPress={u.whatsapp ? () => wa(u.whatsapp) : null} />
        <InfoLine icon="phone-plus" value={det.phone2} onPress={det.phone2 ? () => call(det.phone2) : null} />
        <InfoLine icon="mail" value={email} />
        <InfoLine icon="map-marker-outline" value={det.address} />
        {det.has_login ? <InfoLine icon="account-key-outline" value={t('doc.hasLogin')} /> : null}
        <Row style={{ gap: 10, marginTop: 14 }}>
          {can('doctors.manage') && <Button style={{ flex: 1 }} kind="outline" icon="create" title={t('edit')} onPress={() => navigation.navigate('DoctorForm', { id })} />}
          {can('requests.create') && u.id ? <Button style={{ flex: 1 }} icon="add-circle" title={t('more.newRequest')} onPress={() => navigation.navigate('NewRequest', { doctor: { id: u.id, code: d.code, name: d.name || u.name, phone: u.phone, notes: det.notes } })} /> : null}
        </Row>
      </Card>

      {det.notes ? <Card><H>{t('doc.notes')}</H><P style={{ marginTop: 6 }}>{det.notes}</P></Card> : null}
      {kw.length ? (
        <Card>
          <H>{t('doc.keywords')}</H>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 8 }}>
            {kw.map((k) => <View key={k} style={{ backgroundColor: C.soft, borderRadius: 14, paddingHorizontal: 10, paddingVertical: 4 }}><Text style={{ color: C.dark, fontSize: 13 }}>{k}</Text></View>)}
          </View>
        </Card>
      ) : null}

      <Card>
        <H>{t('doc.clinics')}</H>
        {clinics.length === 0 ? <P muted style={{ marginTop: 6 }}>{t('doc.noClinics')}</P> : clinics.map((c, i) => (
          <View key={c.id || i} style={{ marginTop: 10, paddingTop: 10, borderTopWidth: i ? 1 : 0, borderTopColor: C.line }}>
            <Row style={{ justifyContent: 'space-between' }}>
              <Text style={{ fontWeight: '700', color: C.text, flex: 1 }}>{c.name || t('doc.clinic')}</Text>
              {c.is_primary ? <View style={{ backgroundColor: C.soft, borderRadius: 12, paddingHorizontal: 8, paddingVertical: 2 }}><Text style={{ color: C.dark, fontSize: 11, fontWeight: '800' }}>{t('doc.mainClinic')}</Text></View> : null}
            </Row>
            <InfoLine icon="map-marker-outline" value={c.address} />
            <InfoLine icon="call" value={c.phone} onPress={c.phone ? () => call(c.phone) : null} />
            {c.notes ? <P muted style={{ marginTop: 6, fontSize: 13 }}>{c.notes}</P> : null}
          </View>
        ))}
      </Card>

      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12 }}>
        <Stat icon="document-text" label={t('totalRequests')} value={st.requests_total ?? 0} color="#1e88e5" />
        <Stat icon="calendar" label={t('statMonth')} value={st.requests_this_month ?? 0} color="#43a047" />
        <Stat icon="people" label={t('statPatients')} value={st.patients_count ?? 0} color="#00897b" />
      </View>
      {Object.keys(by).some((k) => by[k] > 0) ? (
        <Card>
          <H>{t('byStatus')}</H>
          <P muted style={{ marginTop: 6 }}>{Object.keys(by).filter((k) => by[k] > 0).map((k) => `${k}: ${by[k]}`).join(' · ')}</P>
          {st.last_request_at ? <P muted style={{ marginTop: 4, fontSize: 12 }}>{t('doc.lastRequest')}: {fmtDate(st.last_request_at)}</P> : null}
        </Card>
      ) : null}

      {!!(data.requests || []).length && (
        <View style={{ gap: 10 }}>
          <H>{t('recentRequests')}</H>
          {data.requests.slice(0, 10).map((r) => (
            <Card key={r.id} onPress={() => navigation.navigate('RequestDetail', { id: r.id })}>
              <Row style={{ justifyContent: 'space-between' }}>
                <Text style={{ color: C.primary, fontWeight: '800' }}>{r.rq_num}</Text>
                <StatusChip id={r.status_id} />
              </Row>
              <P muted numberOfLines={1} style={{ marginTop: 4 }}>{r.patient_name} · {fmtDate(r.created_at)}</P>
            </Card>
          ))}
        </View>
      )}
    </Screen>
  );
}

// ---- New doctor / edit ---------------------------------------------------------------------------
const blankClinic = () => ({ id: null, name: '', address: '', phone: '', notes: '', is_primary: false });
const fromDoctor = (d) => ({
  name: d.name || '', name_ar: d.name_ar || '', phone: d.phone || '', whatsapp: d.whatsapp || '', phone2: d.phone2 || '',
  email: isPlaceholderEmail(d.email) ? '' : (d.email || ''), address: d.address || '', notes: d.notes || '', keywords: d.keywords || '',
  active: d.active !== false, clinics: (d.clinics || []).map((c) => ({ id: c.id, name: c.name || '', address: c.address || '', phone: c.phone || '', notes: c.notes || '', is_primary: !!c.is_primary })),
});

/**
 * The doctor form. `id` = edit; otherwise it creates a doctor without a login account.
 * onSaved(doctor) gets the saved doctor row. With onUseExisting the duplicate warning offers "Use this doctor".
 */
export function DoctorForm({ id, source, onSaved, onUseExisting }) {
  const { t } = useI18n();
  const existing = useLoad(() => (id ? Doctors.show(id) : Promise.resolve(null)), [id]);
  const [f, setF] = useState(null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const [dups, setDups] = useState([]);
  const form = f || (existing.data ? fromDoctor(existing.data) : { ...fromDoctor({}), clinics: [] });
  const set = (k) => (v) => setF({ ...form, [k]: v });
  const setClinic = (i, k, v) => setF({ ...form, clinics: form.clinics.map((c, j) => (j === i ? { ...c, [k]: v } : c)) });
  const makePrimary = (i) => setF({ ...form, clinics: form.clinics.map((c, j) => ({ ...c, is_primary: j === i ? !c.is_primary : false })) });
  if (id && existing.loading && !existing.data) return <Loading />;
  if (id && existing.error && !existing.data) return <ErrorState message={existing.error} onRetry={existing.reload} />;

  const save = async (force) => {
    setErr('');
    if (!form.name.trim()) return setErr(t('doc.nameRequired'));
    const body = {
      name: form.name.trim(), name_ar: form.name_ar.trim(), phone: form.phone.trim(), whatsapp: form.whatsapp.trim(), phone2: form.phone2.trim(),
      email: form.email.trim(), address: form.address.trim(), notes: form.notes.trim(), keywords: form.keywords.trim(),
      clinics: form.clinics.map((c) => ({ id: c.id || undefined, name: c.name.trim(), address: c.address.trim(), phone: c.phone.trim(), notes: c.notes.trim(), is_primary: !!c.is_primary })),
    };
    setBusy(true);
    try {
      let res;
      if (id) { res = await Doctors.update(id, { ...body, active: !!form.active }); }
      else { res = await Doctors.create({ ...body, source: source || 'manual', force: force ? 1 : undefined }); }
      notify(t('saved'));
      onSaved && onSaved(res.doctor || res);
    } catch (e) {
      const dd = e.response && e.response.status === 409 && e.response.data && e.response.data.duplicates;
      if (dd) { setDups(dd); setErr(''); } else setErr(friendlyError(e));
    } finally { setBusy(false); }
  };

  const useExisting = async (d) => {
    try { const row = await Doctors.show(d.id); onUseExisting(row); } catch (e) { setErr(friendlyError(e)); }
  };

  return (
    <View style={{ gap: 12 }}>
      {dups.length > 0 && (
        <Card tonal>
          <H>{t('doc.dupTitle')}</H>
          {dups.map((d) => (
            <Row key={d.id} style={{ marginTop: 8, justifyContent: 'space-between' }}>
              <View style={{ flex: 1 }}>
                <Text style={{ fontWeight: '700', color: C.text }}>{d.name}</Text>
                <P muted style={{ fontSize: 12 }}>{[d.phone, t('doc.same') + ' ' + t('doc.reason.' + d.reason)].filter(Boolean).join(' · ')}</P>
              </View>
              {onUseExisting ? <Button kind="tonal" title={t('doc.useThis')} onPress={() => useExisting(d)} /> : null}
            </Row>
          ))}
          <Button style={{ marginTop: 12 }} kind="outline" title={t('doc.createAnyway')} loading={busy} onPress={() => save(true)} />
        </Card>
      )}
      {err ? <View style={{ backgroundColor: C.soft, padding: 12, borderRadius: 10 }}><Text style={{ color: C.danger }} accessibilityRole="alert">{err}</Text></View> : null}
      <Card>
        <H>{t('doc.contact')}</H>
        <View style={{ marginTop: 10 }}>
          <Field label={t('doc.name') + ' *'} value={form.name} onChangeText={set('name')} autoCapitalize="words" />
          <Field label={t('nameAr')} value={form.name_ar} onChangeText={set('name_ar')} autoCapitalize="words" />
          <Field label={t('phone')} value={form.phone} onChangeText={set('phone')} keyboardType="phone-pad" />
          <Field label={t('whatsapp')} value={form.whatsapp} onChangeText={set('whatsapp')} keyboardType="phone-pad" />
          <Field label={t('doc.phone2')} value={form.phone2} onChangeText={set('phone2')} keyboardType="phone-pad" />
          <Field label={t('email')} value={form.email} onChangeText={set('email')} keyboardType="email-address" />
          <Field label={t('doc.address')} value={form.address} onChangeText={set('address')} multiline autoCapitalize="sentences" />
          <Field label={t('doc.notes')} value={form.notes} onChangeText={set('notes')} multiline autoCapitalize="sentences" />
          <Field label={t('doc.keywords')} value={form.keywords} onChangeText={set('keywords')} placeholder={t('doc.keywordsHint')} />
          {id ? (
            <Row>
              <Chip label={t('active')} active={form.active} onPress={() => setF({ ...form, active: true })} />
              <Chip label={t('inactive')} active={!form.active} onPress={() => setF({ ...form, active: false })} />
            </Row>
          ) : null}
        </View>
      </Card>
      <Card>
        <H>{t('doc.clinics')}</H>
        {form.clinics.map((c, i) => (
          <View key={i} style={{ marginTop: 12, paddingTop: 12, borderTopWidth: i ? 1 : 0, borderTopColor: C.line }}>
            <Field label={t('doc.clinicName')} value={c.name} onChangeText={(v) => setClinic(i, 'name', v)} autoCapitalize="words" />
            <Field label={t('doc.address')} value={c.address} onChangeText={(v) => setClinic(i, 'address', v)} autoCapitalize="sentences" />
            <Field label={t('phone')} value={c.phone} onChangeText={(v) => setClinic(i, 'phone', v)} keyboardType="phone-pad" />
            <Field label={t('doc.notes')} value={c.notes} onChangeText={(v) => setClinic(i, 'notes', v)} multiline autoCapitalize="sentences" />
            <Row style={{ justifyContent: 'space-between' }}>
              <Chip label={t('doc.mainClinic')} active={!!c.is_primary} onPress={() => makePrimary(i)} />
              <Button kind="ghost" icon="trash" title={t('delete')} onPress={() => setF({ ...form, clinics: form.clinics.filter((_, j) => j !== i) })} />
            </Row>
          </View>
        ))}
        <Button style={{ marginTop: 10 }} kind="tonal" icon="add-circle" title={t('doc.addClinic')} onPress={() => setF({ ...form, clinics: [...form.clinics, blankClinic()] })} />
      </Card>
      <Button title={t('save')} icon="content-save-outline" loading={busy} onPress={() => save(false)} />
    </View>
  );
}

export function DoctorFormScreen({ route, navigation }) {
  const id = route.params && route.params.id;
  return (
    <Screen>
      <DoctorForm id={id} onSaved={() => navigation.goBack()} />
    </Screen>
  );
}
