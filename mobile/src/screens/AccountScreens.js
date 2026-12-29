import React, { useState } from 'react';
import { View, Text, FlatList, RefreshControl, TouchableOpacity, Linking } from 'react-native';
import { Ionicons } from '../ui/icons';
import { Screen, Card, H, P, Row, Button, Field, Chip, Avatar, Loading, ErrorState, Empty, C, confirm, notify } from '../ui';
import { useI18n } from '../i18n';
import { useAuth } from '../auth/AuthContext';
import { useLoad, useUnread } from '../hooks';
import { Notifications, Profile, Doctors } from '../api/client';
import { friendlyError } from '../api/friendlyError';
import { moreItemsFor } from '../permissions';
import { useThemeMode } from '../themeContext';
import { ORIGIN } from '../config';

const when = (v) => (v ? String(v).replace('T', ' ').slice(0, 16) : '');

export function NotificationsScreen({ navigation }) {
  const { t } = useI18n();
  const { can } = useAuth();
  const { reload: reloadBadge } = useUnread();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Notifications.list(), []);
  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  const list = (data && data.data) || [];
  const sync = () => { reload(); reloadBadge(); };

  const open = async (n) => {
    if (!n.read) { try { await Notifications.bulk('read', [n.id]); } catch (e) { /* ignore */ } sync(); }
    if (n.request_id && can('requests.view')) navigation.navigate('RequestDetail', { id: n.request_id });
  };
  const readAll = async () => { try { await Notifications.markAllRead(); sync(); } catch (e) { notify(friendlyError(e)); } };
  const delRead = () => confirm(t('confirm'), async () => { try { await Notifications.deleteRead(); sync(); } catch (e) { notify(friendlyError(e)); } }, t);

  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      <Row style={{ padding: 12, gap: 8 }}>
        <Chip label={t('markAllRead')} active onPress={readAll} />
        <Chip label={t('deleteRead')} onPress={delRead} />
      </Row>
      <FlatList data={list} keyExtractor={(n) => String(n.id)} contentContainerStyle={{ padding: 12, paddingTop: 0, gap: 10 }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { refresh(); reloadBadge(); }} colors={[C.primary]} />}
        ListEmptyComponent={<Empty icon="notifications-off-outline" text={t('noNotifications')} />}
        renderItem={({ item: n }) => (
          <Card onPress={() => open(n)} style={!n.read ? { borderStartWidth: 4, borderStartColor: C.primary } : null}>
            <Row>
              <Ionicons name={n.read ? 'notifications-outline' : 'notifications'} size={22} color={n.read ? C.muted : C.primary} />
              <View style={{ marginStart: 12, flex: 1 }}>
                <Text style={{ fontWeight: n.read ? '600' : '800', color: C.text }}>{n.title}</Text>
                {n.body ? <P muted style={{ fontSize: 13 }}>{n.body}</P> : null}
                <P muted style={{ fontSize: 11, marginTop: 4 }}>{when(n.created_at)}</P>
              </View>
            </Row>
          </Card>
        )} />
    </View>
  );
}

/** A doctor's own contact details, address and clinics (GET /doctors/me), read-only. */
function DoctorInfoCard() {
  const { t } = useI18n();
  const { data } = useLoad(() => Doctors.me().catch(() => null), []);
  if (!data) return null;
  const clinics = data.clinics || [];
  const rows = [['phone2', t('doc.phone2'), data.phone2], ['address', t('doc.address'), data.address], ['notes', t('doc.notes'), data.notes], ['keywords', t('doc.keywords'), data.keywords]].filter((x) => x[2]);
  if (!rows.length && !clinics.length) return null;
  return (
    <Card>
      <H>{t('doc.myInfo')}</H>
      {rows.map(([k, label, v]) => <View key={k} style={{ marginTop: 8 }}><P muted style={{ fontSize: 12 }}>{label}</P><P>{v}</P></View>)}
      {clinics.length ? <Text style={{ color: C.muted, fontWeight: '700', marginTop: 12 }}>{t('doc.clinics')}</Text> : null}
      {clinics.map((c, i) => (
        <View key={c.id || i} style={{ marginTop: 8 }}>
          <Text style={{ fontWeight: '700', color: C.text }}>{c.name || t('doc.clinic')}{c.is_primary ? ` · ${t('doc.mainClinic')}` : ''}</Text>
          {c.address ? <P muted style={{ fontSize: 13 }}>{c.address}</P> : null}
          {c.phone ? <P muted style={{ fontSize: 13 }}>{c.phone}</P> : null}
        </View>
      ))}
    </Card>
  );
}

/** Google Play: an account must be deletable from inside the app. Closed until asked for, then needs the password. */
function DeleteAccountCard() {
  const { t } = useI18n();
  const { signOutLocal } = useAuth();
  const [open, setOpen] = useState(false);
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const remove = async () => {
    setBusy(true);
    try {
      await Profile.remove(password);
      notify(t('del.done'));
      await signOutLocal();
    } catch (e) { setBusy(false); notify(friendlyError(e)); }
  };
  return (
    <Card style={{ marginTop: 16 }}>
      <H>{t('del.title')}</H>
      {open ? (
        <View style={{ marginTop: 8 }}>
          <P>{t('del.removed')}</P>
          <P muted style={{ marginVertical: 8 }}>{t('del.kept')}</P>
          <Field label={t('currentPassword')} value={password} onChangeText={setPassword} secure />
          <Button kind="danger" icon="trash" title={t('del.go')} disabled={!password} loading={busy} onPress={() => confirm(t('del.confirm'), remove, t)} />
          <Button kind="outline" title={t('cancel')} disabled={busy} onPress={() => { setOpen(false); setPassword(''); }} style={{ marginTop: 8 }} />
        </View>
      ) : (
        <View style={{ marginTop: 8 }}>
          <P muted style={{ marginBottom: 10 }}>{t('del.hint')}</P>
          <Button kind="outline" icon="trash" title={t('del.title')} onPress={() => setOpen(true)} />
        </View>
      )}
    </Card>
  );
}

export function ProfileScreen() {
  const { t, lang, setLang } = useI18n();
  const { user, role, roles, logout, refresh: refreshMe } = useAuth();
  const { dark, setMode } = useThemeMode();
  const { data, loading, error, reload } = useLoad(() => Profile.get(), []);
  const [f, setF] = useState(null);
  const [pw, setPw] = useState({ current_password: '', password: '', password_confirmation: '' });
  const [busy, setBusy] = useState(false);
  const [busyPw, setBusyPw] = useState(false);
  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  const p = (data && data.profile) || user || {};
  const form = f || { name: p.name || '', phone: p.phone || '', whatsapp: p.whatsapp || '' };

  const save = async () => {
    setBusy(true);
    try { await Profile.update(form); await refreshMe(); notify(t('saved')); } catch (e) { notify(friendlyError(e)); } finally { setBusy(false); }
  };
  const changePw = async () => {
    setBusyPw(true);
    try { await Profile.password(pw); setPw({ current_password: '', password: '', password_confirmation: '' }); notify(t('passwordChanged')); }
    catch (e) { notify(friendlyError(e)); } finally { setBusyPw(false); }
  };

  return (
    <Screen>
      <Card>
        <Row>
          <Avatar name={p.name} size={60} />
          <View style={{ marginStart: 14, flex: 1 }}>
            <Text style={{ fontSize: 19, fontWeight: '800', color: C.dark }}>{p.name}</Text>
            <P muted>{p.email}</P>
            <P muted style={{ fontSize: 12 }}>{t('roleLabel')}: {roles.map((r) => t('role.' + r)).join(', ') || t('role.' + role)}</P>
          </View>
        </Row>
      </Card>
      <Card>
        <H>{t('account')}</H>
        <View style={{ marginTop: 10 }}>
          <Field label={t('name')} value={form.name} onChangeText={(v) => setF({ ...form, name: v })} autoCapitalize="words" />
          <Field label={t('phone')} value={form.phone} onChangeText={(v) => setF({ ...form, phone: v })} keyboardType="phone-pad" />
          <Field label={t('whatsapp')} value={form.whatsapp} onChangeText={(v) => setF({ ...form, whatsapp: v })} keyboardType="phone-pad" />
          <Button title={t('save')} onPress={save} loading={busy} />
        </View>
      </Card>
      <Card>
        <H>{t('changePassword')}</H>
        <View style={{ marginTop: 10 }}>
          <Field label={t('currentPassword')} value={pw.current_password} onChangeText={(v) => setPw({ ...pw, current_password: v })} secure />
          <Field label={t('newPassword')} value={pw.password} onChangeText={(v) => setPw({ ...pw, password: v })} secure />
          <Field label={t('confirmPassword')} value={pw.password_confirmation} onChangeText={(v) => setPw({ ...pw, password_confirmation: v })} secure />
          <Button kind="outline" title={t('changePassword')} onPress={changePw} loading={busyPw} />
        </View>
      </Card>
      {roles.includes('DOCTOR') ? <DoctorInfoCard /> : null}
      <Card>
        <H>{t('preferences')}</H>
        <P muted style={{ marginVertical: 8 }}>{t('language')}</P>
        <Row><Chip label={t('english')} active={lang === 'en'} onPress={() => setLang('en')} /><Chip label={t('arabic')} active={lang === 'ar'} onPress={() => setLang('ar')} /></Row>
        <P muted style={{ marginVertical: 8 }}>{t('theme.label')}</P>
        <Row><Chip label={t('theme.light')} active={!dark} onPress={() => setMode('light')} /><Chip label={t('theme.dark')} active={dark} onPress={() => setMode('dark')} /></Row>
      </Card>
      <Button kind="danger" icon="log-out" title={t('logout')} onPress={logout} />
      <DeleteAccountCard />
    </Screen>
  );
}

export function MoreScreen({ navigation }) {
  const { t, lang, setLang } = useI18n();
  const { roles, user, role, logout } = useAuth();
  const items = moreItemsFor(roles);
  const { dark, setMode } = useThemeMode();
  return (
    <Screen>
      <Card>
        <Row>
          <Avatar name={user && user.name} />
          <View style={{ marginStart: 12, flex: 1 }}>
            <Text style={{ fontWeight: '800', color: C.dark, fontSize: 16 }} numberOfLines={1}>{user && user.name}</Text>
            <P muted style={{ fontSize: 13 }}>{t('role.' + role)}</P>
          </View>
        </Row>
      </Card>
      {items.map((it) => (
        <Card key={it.id} onPress={() => (it.web ? Linking.openURL(ORIGIN + it.web) : navigation.navigate(it.to))}>
          <Row>
            <View style={{ width: 38, height: 38, borderRadius: 19, backgroundColor: C.soft, alignItems: 'center', justifyContent: 'center' }}><Ionicons name={it.icon} size={20} color={C.primary} /></View>
            <Text style={{ flex: 1, marginStart: 12, color: C.text, fontWeight: '600', fontSize: 15 }}>{t('more.' + it.id)}</Text>
            <Ionicons name={it.web ? 'open-outline' : 'chevron-forward'} size={20} color={C.muted} />
          </Row>
        </Card>
      ))}
      <Card>
        <Row style={{ justifyContent: 'space-between' }}>
          <Text style={{ color: C.text, fontWeight: '600' }}>{t('theme.label')}</Text>
          <Row><Chip label={t('theme.light')} active={!dark} onPress={() => setMode('light')} /><Chip label={t('theme.dark')} active={dark} onPress={() => setMode('dark')} /></Row>
        </Row>
      </Card>
      <Card>
        <Row style={{ justifyContent: 'space-between' }}>
          <Text style={{ color: C.text, fontWeight: '600' }}>{t('language')}</Text>
          <Row><Chip label={t('english')} active={lang === 'en'} onPress={() => setLang('en')} /><Chip label={t('arabic')} active={lang === 'ar'} onPress={() => setLang('ar')} /></Row>
        </Row>
      </Card>
      <Button kind="danger" icon="log-out" title={t('logout')} onPress={logout} />
    </Screen>
  );
}
