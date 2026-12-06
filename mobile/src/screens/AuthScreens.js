import React, { useState } from 'react';
import { View, Text, ScrollView, Image } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Button as PButton } from 'react-native-paper';
import { colors } from '../theme';
import { Button, Field, C, notify, FadeIn, SafeAreaView, Ionicons } from '../ui';
import { useI18n } from '../i18n';
import { useAuth } from '../auth/AuthContext';
import { Auth } from '../api/client';
import { friendlyError } from '../api/friendlyError';

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function Shell({ children, title, subtitle }) {
  const { t, lang, setLang } = useI18n();
  return (
    <View style={{ flex: 1, backgroundColor: colors.surface }}>
      <LinearGradient colors={['#08300c', '#136b17', '#2f9a35']} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={{ paddingBottom: 56 }}>
        <SafeAreaView edges={['top']}>
          {/* decorative rings */}
          <View pointerEvents="none" style={{ position: 'absolute', end: -70, top: -50, width: 220, height: 220, borderRadius: 110, borderWidth: 2, borderColor: '#ffffff22' }} />
          <View pointerEvents="none" style={{ position: 'absolute', end: -20, top: 0, width: 130, height: 130, borderRadius: 65, borderWidth: 2, borderColor: '#ffffff1a' }} />
          <View style={{ flexDirection: 'row', justifyContent: 'flex-end', paddingHorizontal: 16, paddingTop: 8 }}>
            <PButton mode="contained-tonal" compact onPress={() => setLang(lang === 'ar' ? 'en' : 'ar')} icon="translate" buttonColor="#ffffff26" textColor="#fff">
              {lang === 'ar' ? t('english') : t('arabic')}
            </PButton>
          </View>
          <FadeIn style={{ alignItems: 'center', paddingTop: 8 }}>
            <Image source={require('../../assets/logo-light.png')} style={{ width: 210, height: 75 }} resizeMode="contain" accessibilityLabel="Gamma Dental Scan" />
          </FadeIn>
        </SafeAreaView>
      </LinearGradient>
      <ScrollView keyboardShouldPersistTaps="handled" style={{ marginTop: -36 }} contentContainerStyle={{ padding: 16, paddingBottom: 32 }}>
        <FadeIn delay={120} distance={24}>
          <View style={{ backgroundColor: '#fff', borderRadius: 28, padding: 22, shadowColor: '#0b3d0b', shadowOpacity: 0.16, shadowRadius: 18, shadowOffset: { width: 0, height: 6 }, elevation: 5 }}>
            <Text style={{ fontSize: 26, fontWeight: '800', color: C.dark }}>{title}</Text>
            {subtitle ? <Text style={{ color: C.muted, marginTop: 4, marginBottom: 16, fontSize: 15 }}>{subtitle}</Text> : <View style={{ height: 14 }} />}
            {children}
          </View>
          <Text style={{ textAlign: 'center', color: C.muted, marginTop: 18, fontSize: 12 }}>{t('tagline')}</Text>
        </FadeIn>
      </ScrollView>
    </View>
  );
}

const Err = ({ children }) => (
  <View style={{ backgroundColor: colors.errorContainer, padding: 12, borderRadius: 14, marginBottom: 14, flexDirection: 'row', alignItems: 'center' }}>
    <Ionicons name="close-circle" size={20} color={colors.onErrorContainer} />
    <Text style={{ color: colors.onErrorContainer, marginStart: 10, flex: 1 }} accessibilityRole="alert">{children}</Text>
  </View>
);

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
    <Shell title={t('login')} subtitle={t('appName')}>
      {err ? <Err>{err}</Err> : null}
      <Field label={t('email')} value={email} onChangeText={setEmail} keyboardType="email-address" error={touched && !EMAIL_RE.test(email.trim()) ? t('required') : ''} />
      <Field label={t('password')} value={password} onChangeText={setPassword} secure error={touched && !password ? t('required') : ''} />
      <Button title={t('login')} onPress={submit} loading={busy} icon="login" />
      <View style={{ height: 6 }} />
      <Button kind="ghost" title={t('forgot')} onPress={() => navigation.navigate('Forgot')} />
      <Button kind="tonal" icon="account-plus" title={t('register')} onPress={() => navigation.navigate('Register')} style={{ marginTop: 6 }} />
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
    <Shell title={t('forgotTitle')} subtitle={t('forgotHint')}>
      {msg ? <View style={{ backgroundColor: colors.primaryContainer, padding: 12, borderRadius: 14, marginBottom: 14 }}><Text style={{ color: colors.onPrimaryContainer }}>{msg}</Text></View> : null}
      {err ? <Err>{err}</Err> : null}
      <Field label={t('email')} value={email} onChangeText={setEmail} keyboardType="email-address" />
      <Button title={t('sendLink')} onPress={submit} loading={busy} icon="email-fast-outline" />
      <Button kind="ghost" title={t('haveAccount')} onPress={() => navigation.goBack()} style={{ marginTop: 6 }} />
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
    <Shell title={t('registerTitle')}>
      {err ? <Err>{err}</Err> : null}
      <Field label={t('name')} value={f.name} onChangeText={set('name')} autoCapitalize="words" />
      <Field label={t('email')} value={f.email} onChangeText={set('email')} keyboardType="email-address" />
      <Field label={t('phone')} value={f.phone} onChangeText={set('phone')} keyboardType="phone-pad" />
      <Field label={t('password')} value={f.password} onChangeText={set('password')} secure />
      <Field label={t('confirmPassword')} value={f.confirm_password} onChangeText={set('confirm_password')} secure />
      <Button title={t('register')} onPress={submit} loading={busy} icon="account-plus" />
      <Button kind="ghost" title={t('haveAccount')} onPress={() => navigation.goBack()} style={{ marginTop: 6 }} />
    </Shell>
  );
}
