import React, { useState } from 'react';
import { View, Text, ScrollView, TouchableOpacity } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Button, Field, C, notify } from '../ui';
import { useI18n } from '../i18n';
import { useAuth } from '../auth/AuthContext';
import { Auth } from '../api/client';
import { friendlyError } from '../api/friendlyError';

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function Shell({ children }) {
  const { t, lang, setLang } = useI18n();
  return (
    <View style={{ flex: 1, backgroundColor: C.dark }}>
      <SafeAreaView style={{ flex: 1 }}>
        <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ flexGrow: 1, padding: 20, justifyContent: 'center' }}>
          <TouchableOpacity onPress={() => setLang(lang === 'ar' ? 'en' : 'ar')} style={{ alignSelf: 'flex-end', padding: 8 }} accessibilityRole="button">
            <Text style={{ color: '#a5e6a8', fontWeight: '700' }}>{lang === 'ar' ? t('english') : t('arabic')}</Text>
          </TouchableOpacity>
          <View style={{ alignItems: 'center', marginBottom: 24 }}>
            <View style={{ width: 72, height: 72, borderRadius: 36, backgroundColor: '#ffffff22', alignItems: 'center', justifyContent: 'center' }}>
              <Ionicons name="scan" size={38} color="#a5e6a8" />
            </View>
            <Text style={{ color: '#fff', fontSize: 24, fontWeight: '800', marginTop: 12 }}>{t('appName')}</Text>
            <Text style={{ color: '#d8f3d9', marginTop: 4 }}>{t('tagline')}</Text>
          </View>
          <View style={{ backgroundColor: '#fff', borderRadius: 18, padding: 20 }}>{children}</View>
        </ScrollView>
      </SafeAreaView>
    </View>
  );
}

export function LoginScreen({ navigation }) {
  const { t } = useI18n();
  const { login } = useAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const [touched, setTouched] = useState(false);

  const submit = async () => {
    setTouched(true);
    setErr('');
    if (!EMAIL_RE.test(email.trim()) || !password) return;
    setBusy(true);
    try {
      await login(email.trim(), password);
    } catch (e) {
      const st = e.response && e.response.status;
      const msg = e.response && e.response.data && String(e.response.data.message || '').toLowerCase();
      setErr(st === 401 || st === 403 || st === 422 || st === 406
        ? (msg && (msg.includes('contact') || msg.includes('inactive')) ? t('err.inactive') : t('err.badLogin'))
        : friendlyError(e));
    } finally { setBusy(false); }
  };

  return (
    <Shell>
      <Text style={{ fontSize: 22, fontWeight: '800', color: C.dark, marginBottom: 14 }}>{t('login')}</Text>
      {err ? <View style={{ backgroundColor: '#fdecea', padding: 12, borderRadius: 10, marginBottom: 12 }}><Text style={{ color: C.danger }} accessibilityRole="alert">{err}</Text></View> : null}
      <Field label={t('email')} value={email} onChangeText={setEmail} keyboardType="email-address" error={touched && !EMAIL_RE.test(email.trim()) ? t('required') : ''} />
      <Field label={t('password')} value={password} onChangeText={setPassword} secure error={touched && !password ? t('required') : ''} />
      <Button title={t('login')} onPress={submit} loading={busy} />
      <TouchableOpacity onPress={() => navigation.navigate('Forgot')} style={{ padding: 14, alignItems: 'center' }}><Text style={{ color: C.primary, fontWeight: '700' }}>{t('forgot')}</Text></TouchableOpacity>
      <TouchableOpacity onPress={() => navigation.navigate('Register')} style={{ padding: 6, alignItems: 'center' }}><Text style={{ color: C.primary, fontWeight: '700' }}>{t('register')}</Text></TouchableOpacity>
    </Shell>
  );
}

export function ForgotScreen({ navigation }) {
  const { t } = useI18n();
  const [email, setEmail] = useState('');
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const submit = async () => {
    setErr(''); setMsg('');
    if (!EMAIL_RE.test(email.trim())) return setErr(t('err.422'));
    setBusy(true);
    try { await Auth.forgot(email.trim()); setMsg(t('forgotSent')); } catch (e) { setErr(friendlyError(e)); } finally { setBusy(false); }
  };
  return (
    <Shell>
      <Text style={{ fontSize: 22, fontWeight: '800', color: C.dark }}>{t('forgotTitle')}</Text>
      <Text style={{ color: C.muted, marginVertical: 10 }}>{t('forgotHint')}</Text>
      {msg ? <Text style={{ color: C.primary, marginBottom: 10 }}>{msg}</Text> : null}
      {err ? <Text style={{ color: C.danger, marginBottom: 10 }}>{err}</Text> : null}
      <Field label={t('email')} value={email} onChangeText={setEmail} keyboardType="email-address" />
      <Button title={t('sendLink')} onPress={submit} loading={busy} />
      <TouchableOpacity onPress={() => navigation.goBack()} style={{ padding: 14, alignItems: 'center' }}><Text style={{ color: C.primary, fontWeight: '700' }}>{t('haveAccount')}</Text></TouchableOpacity>
    </Shell>
  );
}

export function RegisterScreen({ navigation }) {
  const { t } = useI18n();
  const [f, setF] = useState({ name: '', email: '', phone: '', password: '', confirm_password: '' });
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const set = (k) => (v) => setF((o) => ({ ...o, [k]: v }));
  const submit = async () => {
    setErr('');
    if (!f.name.trim() || !EMAIL_RE.test(f.email.trim()) || !f.phone.trim() || f.password.length < 8 || f.password !== f.confirm_password) return setErr(t('err.422'));
    setBusy(true);
    try { await Auth.register({ ...f, name: f.name.trim(), email: f.email.trim() }); notify(t('registered')); navigation.goBack(); }
    catch (e) { setErr(friendlyError(e)); } finally { setBusy(false); }
  };
  return (
    <Shell>
      <Text style={{ fontSize: 22, fontWeight: '800', color: C.dark, marginBottom: 12 }}>{t('registerTitle')}</Text>
      {err ? <Text style={{ color: C.danger, marginBottom: 10 }}>{err}</Text> : null}
      <Field label={t('name')} value={f.name} onChangeText={set('name')} autoCapitalize="words" />
      <Field label={t('email')} value={f.email} onChangeText={set('email')} keyboardType="email-address" />
      <Field label={t('phone')} value={f.phone} onChangeText={set('phone')} keyboardType="phone-pad" />
      <Field label={t('password')} value={f.password} onChangeText={set('password')} secure />
      <Field label={t('confirmPassword')} value={f.confirm_password} onChangeText={set('confirm_password')} secure />
      <Button title={t('register')} onPress={submit} loading={busy} />
      <TouchableOpacity onPress={() => navigation.goBack()} style={{ padding: 14, alignItems: 'center' }}><Text style={{ color: C.primary, fontWeight: '700' }}>{t('haveAccount')}</Text></TouchableOpacity>
    </Shell>
  );
}
