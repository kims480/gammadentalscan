import React, { useMemo, useState } from 'react';
import { View, Text, FlatList, RefreshControl, Image, Platform, TouchableOpacity, Linking } from 'react-native';
import * as ImagePicker from 'expo-image-picker';
import * as DocumentPicker from 'expo-document-picker';
import { Ionicons } from '../ui/icons';
import { Fab, Screen, Card, H, P, Row, Chip, SearchBox, Loading, ErrorState, Empty, Button, Field, Avatar, C, confirm, notify } from '../ui';
import { useI18n } from '../i18n';
import { useAuth } from '../auth/AuthContext';
import { useLoad } from '../hooks';
import { Patients } from '../api/client';
import { friendlyError } from '../api/friendlyError';
import { ORIGIN } from '../config';
import { isArabic, matchesPerson, patientName, patientOtherName, personKey } from '../people';

const pname = patientName;

export function PatientListScreen({ navigation }) {
  const { t } = useI18n();
  const { can } = useAuth();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => (can('requests.allScope') ? Patients.list() : Patients.mine()), []);
  const [q, setQ] = useState('');
  const rows = useMemo(() => (data || []).filter((p) => matchesPerson(p, q)), [data, q]);
  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      <View style={{ padding: 12 }}><SearchBox value={q} onChangeText={setQ} placeholder={t('search')} /></View>
      <FlatList
        data={rows}
        keyExtractor={(p) => String(p.id)}
        contentContainerStyle={{ padding: 12, paddingTop: 0, paddingBottom: 96, gap: 10 }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} colors={[C.primary]} />}
        ListEmptyComponent={<Empty icon="people-outline" text={t('noResults')} action={can('patients.edit') ? <Button title={t('addPatient')} onPress={() => navigation.navigate('PatientForm')} /> : null} />}
        renderItem={({ item: p }) => (
          <Card onPress={() => navigation.navigate('PatientProfile', { id: personKey(p) })}>
            <Row>
              <Avatar name={pname(p)} />
              <View style={{ marginStart: 12, flex: 1 }}>
                <Text style={{ fontWeight: '800', color: C.text, fontSize: 16 }} numberOfLines={1}>{pname(p)}</Text>
                {patientOtherName(p) ? <P muted numberOfLines={1}>{patientOtherName(p)}</P> : null}
                <P muted style={{ fontSize: 13 }}>{[p.code, p.telephone || p.email].filter(Boolean).join(' · ')}</P>
              </View>
              <Ionicons name="chevron-forward" size={20} color={C.muted} />
            </Row>
          </Card>
        )}
      />
      {can('patients.edit') && <Fab icon="account-plus" label={t('addPatient')} onPress={() => navigation.navigate('PatientForm')} />}
    </View>
  );
}

const DOC_TYPES = ['id', 'photo', 'medical', 'other'];

export function PatientProfileScreen({ route, navigation }) {
  const { t } = useI18n();
  const { can } = useAuth();
  const id = route.params.id;
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Patients.profile(id), [id]);
  const [busy, setBusy] = useState(false);
  const [docType, setDocType] = useState('medical');

  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  const p = data.patient;
  const docs = data.documents || [];

  const upload = async (asset) => {
    setBusy(true);
    try {
      const form = new FormData();
      form.append('type', docType);
      form.append('title', asset.name || 'Document');
      if (Platform.OS === 'web' && asset.file) form.append('file', asset.file, asset.name);
      else form.append('file', { uri: asset.uri, name: asset.name || 'upload.jpg', type: asset.mimeType || 'application/octet-stream' });
      await Patients.uploadDocument(id, form);
      notify(t('uploaded'));
      reload();
    } catch (e) { notify(friendlyError(e)); } finally { setBusy(false); }
  };
  const pickImage = async (camera) => {
    // The gallery uses the system photo picker, which needs no permission; only the camera asks.
    if (camera && Platform.OS !== 'web') {
      const perm = await ImagePicker.requestCameraPermissionsAsync();
      if (!perm.granted) return notify(t('err.403'));
    }
    const res = await (camera ? ImagePicker.launchCameraAsync({ quality: 0.8 }) : ImagePicker.launchImageLibraryAsync({ quality: 0.8 }));
    if (!res.canceled && res.assets && res.assets[0]) {
      const a = res.assets[0];
      upload({ uri: a.uri, name: a.fileName || `photo-${Date.now()}.jpg`, mimeType: a.mimeType || 'image/jpeg', file: a.file });
    }
  };
  const pickFile = async () => {
    const res = await DocumentPicker.getDocumentAsync({ copyToCacheDirectory: true });
    if (!res.canceled && res.assets && res.assets[0]) {
      const a = res.assets[0];
      upload({ uri: a.uri, name: a.name, mimeType: a.mimeType, file: a.file });
    }
  };
  const removeDoc = (d) => confirm(t('confirm'), async () => {
    try { await Patients.removeDocument(d.id); reload(); } catch (e) { notify(friendlyError(e)); }
  }, t);

  const Line = ({ icon, v }) => (v ? <Row style={{ marginTop: 6 }}><Ionicons name={icon} size={18} color={C.muted} /><P style={{ marginStart: 10 }}>{v}</P></Row> : null);

  return (
    <Screen onRefresh={refresh} refreshing={refreshing}>
      <Card>
        <Row>
          <Avatar name={pname(p)} size={64} />
          <View style={{ marginStart: 14, flex: 1 }}>
            <Text style={{ fontSize: 20, fontWeight: '800', color: C.dark }}>{pname(p)}</Text>
            {patientOtherName(p) ? <P muted>{patientOtherName(p)}</P> : null}
            {p.code ? <P style={{ color: C.primary, fontWeight: '700' }}>{p.code}</P> : null}
            {isArabic(p.name_ar) ? null : <P style={{ color: C.danger, fontSize: 13 }}>{t('noArabicName')}</P>}
          </View>
        </Row>
        <View style={{ marginTop: 10 }}>
          <Line icon="call" v={p.telephone} />
          <Line icon="logo-whatsapp" v={p.whatsapp} />
          <Line icon="mail" v={p.email} />
          <Line icon="calendar" v={p.dob} />
          <Line icon="account-clock" v={p.age != null && p.age !== '' ? `${p.age} ${t('req.years')}` : ''} />
          <Line icon="male-female" v={p.gender} />
          {p.referrer ? <Line icon="medkit" v={`${t('referredBy')}: ${p.referrer.name}`} /> : null}
        </View>
        <Row style={{ gap: 10, marginTop: 14 }}>
          {can('requests.create') && <Button style={{ flex: 1 }} icon="add-circle" title={t('more.newRequest')} onPress={() => navigation.navigate('NewRequest', { patient: { id: p.id, code: p.code, name: pname(p), name_ar: p.name_ar, name_en: p.name_en } })} />}
          {can('patients.edit') && <Button style={{ flex: 1 }} kind="outline" icon="create" title={t('edit')} onPress={() => navigation.navigate('PatientForm', { id: personKey(p) })} />}
        </Row>
      </Card>

      {can('patients.documents') && (
        <Card>
          <H>{t('documents')}</H>
          <Row style={{ marginTop: 10, flexWrap: 'wrap' }}>
            {DOC_TYPES.map((d) => <Chip key={d} label={d} active={docType === d} onPress={() => setDocType(d)} />)}
          </Row>
          <Row style={{ gap: 8, marginTop: 10, flexWrap: 'wrap' }}>
            <Button kind="outline" icon="camera" title={t('takePhoto')} onPress={() => pickImage(true)} disabled={busy || Platform.OS === 'web'} />
            <Button kind="outline" icon="image" title={t('chooseImage')} onPress={() => pickImage(false)} disabled={busy} />
            <Button kind="outline" icon="document" title={t('chooseFile')} onPress={pickFile} disabled={busy} />
          </Row>
          {busy ? <P muted style={{ marginTop: 8 }}>{t('uploading')}</P> : null}
          <View style={{ marginTop: 12, gap: 8 }}>
            {docs.length === 0 ? <P muted>{t('noDocuments')}</P> : docs.map((d) => (
              <Row key={d.id} style={{ borderTopWidth: 1, borderTopColor: C.line, paddingTop: 8 }}>
                {d.is_image && Platform.OS !== 'web' ? null : <Ionicons name={d.is_image ? 'image' : 'document-text'} size={26} color={C.primary} />}
                <TouchableOpacity style={{ flex: 1, marginStart: 10 }} onPress={() => Linking.openURL(d.url || `${ORIGIN}/api/patient-documents/${d.id}/file`)}>
                  <Text style={{ color: C.text, fontWeight: '600' }} numberOfLines={1}>{d.title || d.original_name}</Text>
                  <P muted style={{ fontSize: 12 }}>{d.type} · {Math.max(1, Math.round((d.size || 0) / 1024))} KB</P>
                </TouchableOpacity>
                <TouchableOpacity onPress={() => removeDoc(d)} hitSlop={10} accessibilityLabel={t('delete')}><Ionicons name="trash" size={22} color={C.danger} /></TouchableOpacity>
              </Row>
            ))}
          </View>
        </Card>
      )}
    </Screen>
  );
}

/** Whole years from a YYYY-MM-DD date of birth, or null when empty / not a valid past date. */
export function ageFromDob(dob) {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(dob || '').trim());
  if (!m) return null;
  const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
  if (isNaN(d.getTime())) return null;
  const now = new Date();
  let age = now.getFullYear() - d.getFullYear();
  const mo = now.getMonth() - d.getMonth();
  if (mo < 0 || (mo === 0 && now.getDate() < d.getDate())) age--;
  return age >= 0 ? age : null;
}

export function PatientFormScreen({ route, navigation }) {
  const { t } = useI18n();
  const { can } = useAuth();
  const id = route.params && route.params.id;
  const existing = useLoad(() => (id ? Patients.profile(id) : Promise.resolve(null)), [id]);
  const [f, setF] = useState(null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const base = existing.data && existing.data.patient;
  const form = f || (base ? { name_en: base.name_en || '', name_ar: base.name_ar || '', phone: base.telephone || '', whatsapp: base.whatsapp || '', email: base.email || '', dob: base.dob || '', age: base.dob || base.age == null ? '' : String(base.age), gender: base.gender || 'Male' }
    : { name_en: '', name_ar: '', phone: '', whatsapp: '', email: '', dob: '', age: '', gender: 'Male' });
  // age comes from the date of birth when there is one, otherwise the typed age (same rule as the web form)
  const dobAge = ageFromDob(form.dob);
  const set = (k) => (v) => setF({ ...form, [k]: v });
  if (id && existing.loading) return <Loading />;

  const save = async () => {
    setErr('');
    if (!isArabic(form.name_ar)) return setErr(t('needArabicName'));
    if (!form.phone.trim()) return setErr(t('err.422'));
    setBusy(true);
    try {
      const clean = {};
      Object.keys(form).forEach((k) => { if (k !== 'age' && String(form[k]).trim() !== '') clean[k] = String(form[k]).trim(); });
      const typedAge = dobAge == null && /^\d{1,3}$/.test(String(form.age).trim()) ? String(form.age).trim() : '';
      if (typedAge) clean.age = typedAge;
      if (id && !clean.name_en) clean.name_en = ''; // the English name may be removed
      if (id) await Patients.update(id, { ...clean, telephone: clean.phone, age: typedAge }); else await Patients.create(clean);
      notify(t('saved'));
      navigation.goBack();
    } catch (e) { setErr(friendlyError(e)); } finally { setBusy(false); }
  };
  const remove = () => confirm(t('confirm'), async () => {
    try { await Patients.remove(id); navigation.popToTop(); } catch (e) { notify(friendlyError(e)); }
  }, t);

  return (
    <Screen>
      {err ? <View style={{ backgroundColor: C.soft, padding: 12, borderRadius: 10 }}><Text style={{ color: C.danger }} accessibilityRole="alert">{err}</Text></View> : null}
      <Card>
        <Field label={t('nameAr') + ' *'} value={form.name_ar} onChangeText={set('name_ar')} autoCapitalize="words" />
        <Field label={`${t('nameEn')} (${t('optional')})`} value={form.name_en} onChangeText={set('name_en')} autoCapitalize="words" />
        <Field label={t('phone')} value={form.phone} onChangeText={set('phone')} keyboardType="phone-pad" />
        <Field label={t('whatsapp')} value={form.whatsapp} onChangeText={set('whatsapp')} keyboardType="phone-pad" />
        <Field label={t('email')} value={form.email} onChangeText={set('email')} keyboardType="email-address" />
        <Field label={t('dob')} value={form.dob} onChangeText={set('dob')} />
        <Field label={t('patient.age')} value={dobAge != null ? String(dobAge) : String(form.age)} onChangeText={(v) => setF({ ...form, age: v.replace(/\D+/g, '').slice(0, 3) })} keyboardType="number-pad" editable={dobAge == null} />
        <P muted style={{ marginTop: -8, marginBottom: 12, marginStart: 4, fontSize: 12 }}>{dobAge != null ? t('patient.ageFromDob') : t('patient.ageTyped')}</P>
        <Text style={{ fontSize: 13, fontWeight: '600', color: C.muted, marginBottom: 6 }}>{t('gender')}</Text>
        <Row>{['Male', 'Female'].map((g) => <Chip key={g} label={t(g.toLowerCase())} active={form.gender === g} onPress={() => setF({ ...form, gender: g })} />)}</Row>
      </Card>
      <Button title={t('save')} onPress={save} loading={busy} />
      {id && can('patients.delete') ? <Button kind="danger" title={t('deletePatient')} onPress={remove} /> : null}
    </Screen>
  );
}
