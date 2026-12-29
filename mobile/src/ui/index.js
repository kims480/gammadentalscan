import React, { useEffect, useRef, useState } from 'react';
import { View, Text, Animated, Easing, ScrollView, RefreshControl, KeyboardAvoidingView, Platform, Alert, StyleSheet } from 'react-native';
import { Button as PButton, TextInput, Searchbar, Chip as PChip, Avatar as PAvatar, ActivityIndicator, FAB as PFAB, TouchableRipple } from 'react-native-paper';
import { SafeAreaView } from 'react-native-safe-area-context';
import { MaterialCommunityIcons } from '@expo/vector-icons';
import { useI18n } from '../i18n';
import { STATUS } from '../permissions';
import { colors, tone, onModeApplied, isGlass } from '../theme';
import { iconName, Ionicons } from './icons';

// Static aliases kept for the screens that still reference them. Rewritten in place when the theme changes.
export const C = {};
const syncC = () => Object.assign(C, {
  primary: colors.primary, dark: colors.heading, accent: colors.accent, soft: colors.soft, bg: isGlass() ? 'transparent' : colors.background, card: colors.card,
  text: colors.onSurface, muted: colors.onSurfaceVariant, line: colors.outlineVariant, danger: colors.error, warn: colors.warn, info: colors.info,
  container: colors.primaryContainer, onContainer: colors.onPrimaryContainer, tonal: colors.secondaryContainer, variant: colors.surfaceVariant,
  field: colors.field, sheet: colors.sheet, solid: colors.solid,
});
syncC();
onModeApplied(syncC);
export { Ionicons };

export const confirm = (title, onYes, t) =>
  Platform.OS === 'web'
    ? window.confirm(title) && onYes()
    : Alert.alert('', title, [{ text: t('cancel'), style: 'cancel' }, { text: t('yes'), style: 'destructive', onPress: onYes }], { cancelable: true });

export const notify = (msg) => (Platform.OS === 'web' ? window.alert(msg) : Alert.alert('', msg));

/** Fade + rise on mount (Material "emphasized decelerate" feel). */
export function FadeIn({ children, delay = 0, style, distance = 14 }) {
  const v = useRef(new Animated.Value(0)).current;
  useEffect(() => {
    Animated.timing(v, { toValue: 1, duration: 320, delay, easing: Easing.out(Easing.cubic), useNativeDriver: Platform.OS !== 'web' }).start();
  }, [v, delay]);
  return (
    <Animated.View style={[{ opacity: v, transform: [{ translateY: v.interpolate({ inputRange: [0, 1], outputRange: [distance, 0] }) }] }, style]}>
      {children}
    </Animated.View>
  );
}

/** Scrollable page with pull-to-refresh; children rise in one after another. */
export function Screen({ children, onRefresh, refreshing, scroll = true, padded = true, style, bottom = 24 }) {
  // flatten fragments so every section gets its own spacing and entrance
  const flat = (c) => React.Children.toArray(c).flatMap((k) => (k && k.type === React.Fragment ? flat(k.props.children) : [k]));
  const kids = flat(children).filter(Boolean);
  const body = (
    <View style={[padded && { padding: 16, gap: 12 }, style]}>
      {kids.map((k, i) => <FadeIn key={k.key || i} delay={Math.min(i, 8) * 45}>{k}</FadeIn>)}
    </View>
  );
  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      {scroll ? (
        <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingBottom: bottom }}
          refreshControl={onRefresh ? <RefreshControl refreshing={!!refreshing} onRefresh={onRefresh} colors={[C.primary]} progressBackgroundColor={colors.surface} /> : undefined}>
          {body}
        </ScrollView>
      ) : body}
    </View>
  );
}

/** Elevated Material card; pressable cards get a ripple. */
export const Card = ({ children, style, onPress, tonal, animate = true }) => {
  const inner = <View style={{ padding: 16 }}>{children}</View>;
  const box = [cardBox(), tonal && { backgroundColor: tonal === true ? colors.secondaryContainer : tonal, elevation: 0, shadowOpacity: 0, ...(isGlass() ? { boxShadow: 'none' } : null) }, style];
  const content = onPress ? (
    <View style={[box, { padding: 0, overflow: 'hidden' }]}>
      <TouchableRipple onPress={onPress} borderless={false} rippleColor="rgba(26,107,30,0.12)" accessibilityRole="button" style={{ padding: 16 }}>
        <View>{children}</View>
      </TouchableRipple>
    </View>
  ) : <View style={[box, { padding: 0 }]}>{inner}</View>;
  return animate ? <FadeIn distance={10}>{content}</FadeIn> : content;
};

export const H = ({ children, style }) => <Text style={[hStyle(), style]} accessibilityRole="header">{children}</Text>;
export const P = ({ children, style, muted, numberOfLines }) => (
  <Text numberOfLines={numberOfLines} style={[{ color: muted ? C.muted : C.text, fontSize: 15, lineHeight: 22 }, style]}>{children}</Text>
);

export function Button({ title, onPress, kind = 'primary', loading, disabled, icon, style }) {
  const mode = kind === 'outline' ? 'outlined' : kind === 'ghost' ? 'text' : kind === 'tonal' ? 'contained-tonal' : 'contained';
  const danger = kind === 'danger';
  return (
    <PButton mode={mode} onPress={onPress} loading={loading} disabled={disabled || loading} icon={icon ? ({ size, color }) => <Ionicons name={icon} size={size} color={color} /> : undefined}
      buttonColor={danger ? colors.error : undefined} textColor={danger ? colors.onError : undefined}
      style={[{ borderRadius: 100 }, style]} contentStyle={{ minHeight: 48, paddingHorizontal: 6 }} labelStyle={{ fontSize: 15, fontWeight: '700', letterSpacing: 0.2 }}
      accessibilityLabel={title}>
      {title}
    </PButton>
  );
}

export function Field({ label, value, onChangeText, error, secure, keyboardType, multiline, placeholder, autoCapitalize = 'none', right, editable = true }) {
  const [hidden, setHidden] = useState(!!secure);
  const { t } = useI18n();
  return (
    <View style={{ marginBottom: 14 }}>
      <TextInput mode="outlined" label={label} value={value} onChangeText={onChangeText} secureTextEntry={hidden} keyboardType={keyboardType}
        multiline={multiline} placeholder={placeholder} autoCapitalize={autoCapitalize} autoCorrect={false} editable={editable} error={!!error}
        outlineStyle={{ borderRadius: 14 }} style={{ backgroundColor: colors.solid, fontSize: 16 }} activeOutlineColor={C.primary}
        right={secure ? <TextInput.Icon icon={hidden ? 'eye-outline' : 'eye-off-outline'} onPress={() => setHidden((h) => !h)} forceTextInputFocus={false} accessibilityLabel={hidden ? t('showPassword') : t('hidePassword')} /> : right} />
      {error ? <Text style={{ color: C.danger, fontSize: 12, marginTop: 4, marginStart: 14 }}>{error}</Text> : null}
    </View>
  );
}

export function SearchBox({ value, onChangeText, placeholder }) {
  return <Searchbar value={value} onChangeText={onChangeText} placeholder={placeholder} elevation={0} style={{ backgroundColor: colors.search, borderRadius: 28, height: 52, borderWidth: isGlass() ? 1 : 0, borderColor: colors.glassLine }}
    inputStyle={{ minHeight: 0, fontSize: 15 }} iconColor={C.muted} />;
}

export function StatusChip({ id }) {
  const { t } = useI18n();
  const m = STATUS[id] || { key: 'dispatched', color: '#607d8b' };
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', backgroundColor: m.color + '1f', borderRadius: 100, paddingHorizontal: 10, paddingVertical: 4, alignSelf: 'flex-start' }}>
      <View style={{ width: 8, height: 8, borderRadius: 4, backgroundColor: m.color, marginEnd: 6 }} />
      <Text style={{ color: m.color, fontSize: 12, fontWeight: '800' }}>{t('status.' + m.key)}</Text>
    </View>
  );
}

export function Chip({ label, active, onPress }) {
  return (
    <PChip selected={!!active} showSelectedCheck onPress={onPress} mode={active ? 'flat' : 'outlined'} style={{ marginEnd: 8, backgroundColor: active ? colors.secondaryContainer : 'transparent' }}
      textStyle={{ fontWeight: '600' }} accessibilityState={{ selected: !!active }}>
      {label}
    </PChip>
  );
}

export const Row = ({ children, style }) => <View style={[{ flexDirection: 'row', alignItems: 'center' }, style]}>{children}</View>;

/** Round tonal container that holds an icon (Material "icon in tonal circle"). */
export function IconBadge({ icon, size = 44, bg = colors.primaryContainer, fg = colors.onPrimaryContainer }) {
  return <View style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: bg, alignItems: 'center', justifyContent: 'center' }}><Ionicons name={icon} size={size * 0.5} color={fg} /></View>;
}

const TONES = { '#1a6b1e': 'green', '#138012': 'green', '#00897b': 'teal', '#1e88e5': 'blue', '#fb8c00': 'orange', '#43a047': 'green', '#1b5e20': 'dark', '#3949ab': 'indigo' };
export function Stat({ icon, label, value, color = C.primary }) {
  const [bg, fg] = tone[TONES[color] || 'green'];
  return (
    <FadeIn style={{ flexBasis: '47%', flexGrow: 1 }}>
      <View style={[s.stat, { backgroundColor: bg }]}>
        <Row style={{ justifyContent: 'space-between' }}>
          <Text style={{ color: fg, fontSize: 30, fontWeight: '800' }}>{value}</Text>
          <Ionicons name={icon} size={26} color={fg} style={{ opacity: 0.8 }} />
        </Row>
        <Text style={{ color: fg, fontSize: 13, fontWeight: '600', marginTop: 6, opacity: 0.85 }} numberOfLines={1}>{label}</Text>
      </View>
    </FadeIn>
  );
}

export function Loading() {
  return <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 40, backgroundColor: C.bg }}><ActivityIndicator size="large" color={C.primary} /></View>;
}

export function Empty({ icon = 'file-tray-outline', text, action }) {
  return (
    <FadeIn style={{ alignItems: 'center', padding: 32, gap: 14 }}>
      <IconBadge icon={icon} size={88} bg={colors.secondaryContainer} fg={colors.onSecondaryContainer} />
      <Text style={{ color: C.muted, fontSize: 15, textAlign: 'center' }}>{text}</Text>
      {action}
    </FadeIn>
  );
}

export function ErrorState({ message, onRetry }) {
  const { t } = useI18n();
  return (
    <FadeIn style={{ alignItems: 'center', padding: 32, gap: 14, flex: 1, justifyContent: 'center', backgroundColor: C.bg }}>
      <IconBadge icon="cloud-offline-outline" size={88} bg={colors.errorContainer} fg={colors.onErrorContainer} />
      <Text style={{ color: C.text, fontSize: 15, textAlign: 'center' }}>{message}</Text>
      {onRetry ? <Button title={t('retry')} onPress={onRetry} kind="tonal" icon="refresh" /> : null}
    </FadeIn>
  );
}

export function Avatar({ name = '?', size = 44, color = C.primary }) {
  const letters = String(name).trim().split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase();
  const tones = { '#00897b': tone.teal, '#3949ab': tone.indigo, '#ffffff': ['#ffffff33', '#ffffff'] };
  const [bg, fg] = tones[color] || [colors.primaryContainer, colors.onPrimaryContainer];
  return <PAvatar.Text size={size} label={letters} style={{ backgroundColor: bg }} color={fg} labelStyle={{ fontWeight: '800' }} />;
}

export function Fab({ icon, label, onPress, style }) {
  return <PFAB icon={({ size, color }) => <Ionicons name={icon} size={size} color={color} />} label={label} onPress={onPress} mode="elevated" color={colors.onPrimaryContainer}
    style={[{ position: 'absolute', end: 16, bottom: 16, backgroundColor: colors.primaryContainer, borderRadius: 18 }, style]} accessibilityLabel={label} />;
}

export function Form({ children }) {
  return <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>{children}</KeyboardAvoidingView>;
}

export { SafeAreaView, MaterialCommunityIcons, iconName };

// Android draws `elevation` shadows through see-through cards, so glass uses boxShadow (drawn outside the box only).
const cardBox = () => (isGlass() ? { backgroundColor: colors.card, borderRadius: 22, borderWidth: 1, borderColor: colors.glassLine, boxShadow: colors.glassShadow } : { backgroundColor: colors.card, borderRadius: 20, borderWidth: colors.card === '#ffffff' ? 0 : 1, borderColor: colors.outlineVariant, shadowColor: '#0b3d0b', shadowOpacity: 0.1, shadowRadius: 10, shadowOffset: { width: 0, height: 3 }, elevation: 2 });
const hStyle = () => ({ fontSize: 18, fontWeight: '800', color: colors.heading, letterSpacing: 0.1 });
const s = StyleSheet.create({
  stat: { borderRadius: 22, padding: 16 },
});

export { default as AnimatedLogo } from './AnimatedLogo';
export { Page, withPage, EdgeTop, EdgeBottom } from './Backdrop';
