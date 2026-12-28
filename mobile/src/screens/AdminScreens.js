import React, { useMemo, useState } from 'react';
import { View, Text, FlatList, RefreshControl } from 'react-native';
import { Ionicons } from '../ui/icons';
import { Screen, Card, H, P, Row, Chip, SearchBox, Loading, ErrorState, Empty, Avatar, Stat, StatusChip, C } from '../ui';
import { useI18n } from '../i18n';
import { useLoad } from '../hooks';
import { Doctors, Users, api } from '../api/client';

export function DoctorListScreen({ navigation }) {
  const { t } = useI18n();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Doctors.list(), []);
  const [q, setQ] = useState('');
  const rows = useMemo(() => (data || []).filter((d) => !q.trim() || [d.name, d.name_ar, d.code].join(' ').toLowerCase().includes(q.trim().toLowerCase())), [data, q]);
  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      <View style={{ padding: 12 }}><SearchBox value={q} onChangeText={setQ} placeholder={t('search')} /></View>
      <FlatList data={rows} keyExtractor={(d) => String(d.id)} contentContainerStyle={{ padding: 12, paddingTop: 0, gap: 10 }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} colors={[C.primary]} />}
        ListEmptyComponent={<Empty icon="medkit-outline" text={t('noResults')} />}
        renderItem={({ item: d }) => (
          <Card onPress={() => navigation.navigate('DoctorDetail', { id: d.code || d.id })}>
            <Row>
              <Avatar name={d.name} color="#00897b" />
              <View style={{ marginStart: 12, flex: 1 }}>
                <Text style={{ fontWeight: '800', color: C.text, fontSize: 16 }} numberOfLines={1}>{d.name}</Text>
                {d.name_ar ? <P muted>{d.name_ar}</P> : null}
                {d.code ? <P muted style={{ fontSize: 12 }}>{d.code}</P> : null}
              </View>
              <View style={{ paddingHorizontal: 10, paddingVertical: 3, borderRadius: 12, backgroundColor: d.active ? C.soft : C.variant }}>
                <Text style={{ color: d.active ? C.dark : C.muted, fontSize: 12, fontWeight: '700' }}>{d.active ? t('active') : t('inactive')}</Text>
              </View>
            </Row>
          </Card>
        )} />
    </View>
  );
}

export function DoctorDetailScreen({ route }) {
  const { t } = useI18n();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Doctors.profile(route.params.id), [route.params.id]);
  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  const d = data.doctor || data;
  const u = data.user || {};
  const stats = data.requests || data.stats || {};
  return (
    <Screen onRefresh={refresh} refreshing={refreshing}>
      <Card>
        <Row>
          <Avatar name={d.name || u.name} size={64} color="#00897b" />
          <View style={{ marginStart: 14, flex: 1 }}>
            <Text style={{ fontSize: 20, fontWeight: '800', color: C.dark }}>{d.name || u.name}</Text>
            {d.name_ar ? <P muted>{d.name_ar}</P> : null}
            {d.code ? <P style={{ color: C.primary, fontWeight: '700' }}>{d.code}</P> : null}
          </View>
        </Row>
        {[['mail', u.email || d.email], ['call', u.phone || d.phone], ['logo-whatsapp', u.whatsapp]].map(([ic, v]) => v ? (
          <Row key={ic} style={{ marginTop: 8 }}><Ionicons name={ic} size={18} color={C.muted} /><P style={{ marginStart: 10 }}>{v}</P></Row>
        ) : null)}
      </Card>
      {stats.total != null && <View style={{ flexDirection: 'row', gap: 10 }}><Stat icon="document-text" label={t('totalRequests')} value={stats.total} color="#1e88e5" /></View>}
    </Screen>
  );
}

export function UserListScreen() {
  const { t } = useI18n();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Users.list(), []);
  const [q, setQ] = useState('');
  const [role, setRole] = useState('');
  const rows = useMemo(() => (data || []).filter((u) => (!role || (u.roles || []).some((r) => r.name === role)) &&
    (!q.trim() || [u.name, u.email, u.phone].join(' ').toLowerCase().includes(q.trim().toLowerCase()))), [data, q, role]);
  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      <View style={{ padding: 12, gap: 10 }}>
        <SearchBox value={q} onChangeText={setQ} placeholder={t('search')} />
        <Row style={{ flexWrap: 'wrap', gap: 6 }}>
          <Chip label={t('all')} active={!role} onPress={() => setRole('')} />
          {['SUPER_ADMIN', 'DEVELOPER', 'ADMIN', 'DOCTOR', 'USER'].map((r) => <Chip key={r} label={t('role.' + r)} active={role === r} onPress={() => setRole(role === r ? '' : r)} />)}
        </Row>
      </View>
      <FlatList data={rows} keyExtractor={(u) => String(u.id)} contentContainerStyle={{ padding: 12, paddingTop: 0, gap: 10 }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} colors={[C.primary]} />}
        ListEmptyComponent={<Empty icon="people-outline" text={t('noResults')} />}
        renderItem={({ item: u }) => (
          <Card>
            <Row>
              <Avatar name={u.name} color="#3949ab" />
              <View style={{ marginStart: 12, flex: 1 }}>
                <Text style={{ fontWeight: '800', color: C.text }} numberOfLines={1}>{u.name}</Text>
                <P muted numberOfLines={1} style={{ fontSize: 13 }}>{u.email}</P>
                <Row style={{ flexWrap: 'wrap', gap: 4, marginTop: 4 }}>
                  {(u.roles || []).map((r) => <View key={r.name} style={{ backgroundColor: C.soft, borderRadius: 10, paddingHorizontal: 8, paddingVertical: 2 }}><Text style={{ fontSize: 11, color: C.dark, fontWeight: '700' }}>{t('role.' + r.name)}</Text></View>)}
                </Row>
              </View>
              <View style={{ paddingHorizontal: 10, paddingVertical: 3, borderRadius: 12, backgroundColor: u.active ? C.soft : C.variant }}>
                <Text style={{ color: u.active ? C.dark : C.muted, fontSize: 12, fontWeight: '700' }}>{u.active ? t('active') : t('inactive')}</Text>
              </View>
            </Row>
          </Card>
        )} />
    </View>
  );
}

export function MessagesScreen() {
  const { t } = useI18n();
  const { data, error, loading, refresh, refreshing, reload } = useLoad(() => api.get('/messages').then((r) => r.data), []);
  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  const list = Array.isArray(data) ? data : (data && (data.messages || data.data)) || [];
  return (
    <Screen onRefresh={refresh} refreshing={refreshing}>
      {list.length === 0 ? <Empty icon="chatbubbles-outline" text={t('noResults')} /> : list.map((m, i) => (
        <Card key={m.id || i}><P style={{ fontWeight: '700' }}>{m.subject || m.title || m.name || ''}</P><P muted>{m.message || m.body || ''}</P></Card>
      ))}
    </Screen>
  );
}
