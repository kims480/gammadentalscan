import React, { useState } from 'react';
import {
  View, Text, TextInput, TouchableOpacity, ActivityIndicator, ScrollView, RefreshControl,
  StyleSheet, KeyboardAvoidingView, Platform, Alert,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useI18n } from '../i18n';
import { STATUS } from '../permissions';

export const C = {
  primary: '#138012', dark: '#0b3d0b', accent: '#4caf50', soft: '#e8f5e9', bg: '#f1f6f1',
  card: '#ffffff', text: '#1b2a1b', muted: '#667766', line: '#dde7dd', danger: '#d32f2f', warn: '#f57c00', info: '#1e88e5',
};

export const confirm = (title, onYes, t) =>
  Platform.OS === 'web'
    ? window.confirm(title) && onYes()
    : Alert.alert('', title, [{ text: t('cancel'), style: 'cancel' }, { text: t('yes'), style: 'destructive', onPress: onYes }]);

export const notify = (msg) => (Platform.OS === 'web' ? window.alert(msg) : Alert.alert('', msg));

/** Scrollable page with pull-to-refresh. */
export function Screen({ children, onRefresh, refreshing, scroll = true, padded = true, style }) {
  const body = (
    <View style={[padded && { padding: 16, gap: 12 }, style]}>{children}</View>
  );
  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      {scroll ? (
        <ScrollView
          keyboardShouldPersistTaps="handled"
          contentContainerStyle={{ paddingBottom: 32 }}
          refreshControl={onRefresh ? <RefreshControl refreshing={!!refreshing} onRefresh={onRefresh} tintColor={C.primary} /> : undefined}
        >
          {body}
        </ScrollView>
      ) : (
        body
      )}
    </View>
  );
}

export const Card = ({ children, style, onPress }) => {
  const Comp = onPress ? TouchableOpacity : View;
  return (
    <Comp onPress={onPress} activeOpacity={0.7} style={[s.card, style]} accessibilityRole={onPress ? 'button' : undefined}>
      {children}
    </Comp>
  );
};

export const H = ({ children, style }) => <Text style={[s.h, style]} accessibilityRole="header">{children}</Text>;
export const P = ({ children, style, muted, numberOfLines }) => (
  <Text numberOfLines={numberOfLines} style={[{ color: muted ? C.muted : C.text, fontSize: 15 }, style]}>{children}</Text>
);

export function Button({ title, onPress, kind = 'primary', loading, disabled, icon, style }) {
  const bg = kind === 'primary' ? C.primary : kind === 'danger' ? C.danger : 'transparent';
  const fg = kind === 'ghost' || kind === 'outline' ? C.primary : '#fff';
  return (
    <TouchableOpacity
      accessibilityRole="button"
      accessibilityLabel={title}
      disabled={disabled || loading}
      onPress={onPress}
      activeOpacity={0.8}
      style={[s.btn, { backgroundColor: bg, opacity: disabled ? 0.5 : 1 }, kind === 'outline' && { borderWidth: 1.5, borderColor: C.primary }, style]}
    >
      {loading ? <ActivityIndicator color={fg} /> : (
        <View style={s.row}>
          {icon ? <Ionicons name={icon} size={18} color={fg} style={{ marginHorizontal: 6 }} /> : null}
          <Text style={{ color: fg, fontWeight: '700', fontSize: 15 }}>{title}</Text>
        </View>
      )}
    </TouchableOpacity>
  );
}

export function Field({ label, value, onChangeText, error, secure, keyboardType, multiline, placeholder, autoCapitalize = 'none', right, editable = true }) {
  const [hidden, setHidden] = useState(!!secure);
  const { t } = useI18n();
  return (
    <View style={{ marginBottom: 12 }}>
      {label ? <Text style={s.label}>{label}</Text> : null}
      <View style={[s.input, error && { borderColor: C.danger }, !editable && { backgroundColor: '#f3f5f3' }]}>
        <TextInput
          style={[{ flex: 1, fontSize: 16, color: C.text, paddingVertical: 12 }, Platform.OS === 'web' && { outlineStyle: 'none' }, multiline && { minHeight: 80, textAlignVertical: 'top' }]}
          value={value}
          onChangeText={onChangeText}
          secureTextEntry={hidden}
          keyboardType={keyboardType}
          multiline={multiline}
          placeholder={placeholder}
          placeholderTextColor="#9aa89a"
          autoCapitalize={autoCapitalize}
          autoCorrect={false}
          editable={editable}
          accessibilityLabel={label}
        />
        {secure ? (
          <TouchableOpacity onPress={() => setHidden((h) => !h)} accessibilityLabel={hidden ? t('showPassword') : t('hidePassword')} hitSlop={10}>
            <Ionicons name={hidden ? 'eye-outline' : 'eye-off-outline'} size={22} color={C.muted} />
          </TouchableOpacity>
        ) : right}
      </View>
      {error ? <Text style={{ color: C.danger, fontSize: 12, marginTop: 4 }}>{error}</Text> : null}
    </View>
  );
}

export function SearchBox({ value, onChangeText, placeholder }) {
  return (
    <View style={[s.input, { backgroundColor: '#fff' }]}>
      <Ionicons name="search" size={20} color={C.muted} style={{ marginEnd: 8 }} />
      <TextInput
        style={[{ flex: 1, fontSize: 15, color: C.text, paddingVertical: 10 }, Platform.OS === 'web' && { outlineStyle: 'none' }]}
        value={value} onChangeText={onChangeText} placeholder={placeholder} placeholderTextColor="#9aa89a" autoCorrect={false} autoCapitalize="none"
        accessibilityLabel={placeholder}
      />
      {value ? <TouchableOpacity onPress={() => onChangeText('')} hitSlop={10}><Ionicons name="close-circle" size={20} color={C.muted} /></TouchableOpacity> : null}
    </View>
  );
}

export function StatusChip({ id }) {
  const { t } = useI18n();
  const m = STATUS[id] || { key: 'dispatched', color: '#607d8b' };
  return (
    <View style={[s.chip, { backgroundColor: m.color }]}>
      <Text style={{ color: '#fff', fontSize: 12, fontWeight: '700' }}>{t('status.' + m.key)}</Text>
    </View>
  );
}

export function Chip({ label, active, onPress, color }) {
  return (
    <TouchableOpacity onPress={onPress} activeOpacity={0.8} style={[s.pill, active && { backgroundColor: color || C.primary, borderColor: color || C.primary }]} accessibilityRole="button" accessibilityState={{ selected: !!active }}>
      <Text style={{ color: active ? '#fff' : C.text, fontWeight: '600', fontSize: 13 }}>{label}</Text>
    </TouchableOpacity>
  );
}

export const Row = ({ children, style }) => <View style={[s.row, style]}>{children}</View>;

export function Stat({ icon, label, value, color = C.primary }) {
  return (
    <View style={s.stat}>
      <View style={[s.statIcon, { backgroundColor: color + '22' }]}><Ionicons name={icon} size={20} color={color} /></View>
      <Text style={{ color: C.muted, fontSize: 12, marginTop: 8 }} numberOfLines={1}>{label}</Text>
      <Text style={{ color: C.text, fontSize: 24, fontWeight: '800' }}>{value}</Text>
    </View>
  );
}

export function Loading() {
  return <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 40 }}><ActivityIndicator size="large" color={C.primary} /></View>;
}

export function Empty({ icon = 'file-tray-outline', text, action }) {
  return (
    <View style={{ alignItems: 'center', padding: 32, gap: 10 }}>
      <Ionicons name={icon} size={48} color="#b7c7b7" />
      <Text style={{ color: C.muted, fontSize: 15, textAlign: 'center' }}>{text}</Text>
      {action}
    </View>
  );
}

export function ErrorState({ message, onRetry }) {
  const { t } = useI18n();
  return (
    <View style={{ alignItems: 'center', padding: 32, gap: 12 }}>
      <Ionicons name="cloud-offline-outline" size={48} color={C.danger} />
      <Text style={{ color: C.text, fontSize: 15, textAlign: 'center' }}>{message}</Text>
      {onRetry ? <Button title={t('retry')} onPress={onRetry} kind="outline" /> : null}
    </View>
  );
}

export function Avatar({ name = '?', size = 44, color = C.primary }) {
  const letters = String(name).trim().split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase();
  return (
    <View style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: color + '22', alignItems: 'center', justifyContent: 'center' }}>
      <Text style={{ color, fontWeight: '800', fontSize: size / 2.6 }}>{letters}</Text>
    </View>
  );
}

export function Form({ children }) {
  return <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>{children}</KeyboardAvoidingView>;
}

export { SafeAreaView };

const s = StyleSheet.create({
  card: { backgroundColor: C.card, borderRadius: 14, padding: 14, shadowColor: '#0b3d0b', shadowOpacity: 0.08, shadowRadius: 8, shadowOffset: { width: 0, height: 2 }, elevation: 2 },
  h: { fontSize: 18, fontWeight: '800', color: C.dark },
  btn: { minHeight: 48, borderRadius: 12, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 18 },
  row: { flexDirection: 'row', alignItems: 'center' },
  label: { fontSize: 13, fontWeight: '600', color: C.muted, marginBottom: 6 },
  input: { flexDirection: 'row', alignItems: 'center', borderWidth: 1.5, borderColor: C.line, borderRadius: 12, paddingHorizontal: 12, backgroundColor: '#fff', minHeight: 48 },
  chip: { paddingHorizontal: 10, paddingVertical: 3, borderRadius: 12, alignSelf: 'flex-start' },
  pill: { paddingHorizontal: 14, paddingVertical: 8, borderRadius: 18, borderWidth: 1.5, borderColor: C.line, backgroundColor: '#fff', marginEnd: 8 },
  stat: { flexBasis: '47%', flexGrow: 1, backgroundColor: '#fff', borderRadius: 14, padding: 14 },
  statIcon: { width: 36, height: 36, borderRadius: 18, alignItems: 'center', justifyContent: 'center' },
});
