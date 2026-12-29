import React from 'react';
import { View, Text } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Screen, Card, H, P, Stat, Loading, ErrorState, Row, Button, C, Avatar, Fab, IconBadge } from '../ui';
import { useI18n } from '../i18n';
import { useAuth } from '../auth/AuthContext';
import { useLoad } from '../hooks';
import { Dashboard } from '../api/client';
import { STATUS } from '../permissions';
import { colors } from '../theme';
import DashboardCharts, { RequestRow, PatientRow } from './DashboardCharts';

const STATUS_ORDER = ['Dispatched', 'Accepted', 'Processing', 'Done', 'Delivered', 'Rejected', 'Canceled'];
const STATUS_ID = { Dispatched: 1, Accepted: 2, Processing: 3, Done: 4, Delivered: 5, Rejected: 9, Canceled: 10 };

function Hero({ user, role, t, greeting }) {
  return (
    <LinearGradient colors={colors.hero} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={{ borderRadius: 28, padding: 20, overflow: 'hidden' }}>
      <View pointerEvents="none" style={{ position: 'absolute', end: -40, top: -40, width: 160, height: 160, borderRadius: 80, borderWidth: 2, borderColor: '#ffffff26' }} />
      <View pointerEvents="none" style={{ position: 'absolute', end: 10, bottom: -50, width: 120, height: 120, borderRadius: 60, backgroundColor: '#ffffff12' }} />
      <Row>
        <Avatar name={user && user.name} size={56} color="#ffffff" />
        <View style={{ marginStart: 14, flex: 1 }}>
          <Text style={{ color: '#d8f3d9', fontSize: 14 }}>{greeting}</Text>
          <Text style={{ color: '#fff', fontSize: 22, fontWeight: '800' }} numberOfLines={1}>{user && user.name}</Text>
          <View style={{ alignSelf: 'flex-start', backgroundColor: '#ffffff26', borderRadius: 100, paddingHorizontal: 10, paddingVertical: 3, marginTop: 6 }}>
            <Text style={{ color: '#fff', fontSize: 12, fontWeight: '700' }}>{t('role.' + role)}</Text>
          </View>
        </View>
      </Row>
    </LinearGradient>
  );
}

export default function HomeScreen({ navigation }) {
  const { t } = useI18n();
  const { user, role, can } = useAuth();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Dashboard.get(), []);

  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  const d = data || {};
  const view = d.role_view; // admin | doctor | user (decided by the server from the roles)
  const req = d.requests || {};
  const counts = d.counts || {};
  const canCreate = can('requests.create');

  const tiles = (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12 }}>
      <Stat icon="people" label={t('statPatients')} value={counts.patients ?? 0} />
      {view === 'admin' && <Stat icon="medkit" label={t('statDoctors')} value={counts.doctors ?? 0} color="#00897b" />}
      <Stat icon="document-text" label={t('statRequests')} value={req.total ?? 0} color="#1e88e5" />
      <Stat icon="hourglass" label={t('statAwaiting')} value={req.awaiting_action ?? 0} color="#fb8c00" />
      <Stat icon="calendar" label={t('statMonth')} value={(req.this_month && req.this_month.current) ?? 0} color="#43a047" />
      <Stat icon="cube" label={t('statDelivered')} value={req.delivered ?? 0} color="#1b5e20" />
      {view === 'admin' && can('users.view') && <Stat icon="people-circle" label={t('statUsers')} value={counts.users ?? 0} color="#3949ab" />}
    </View>
  );
  // only for a server that does not send the facts behind the charts yet
  const byStatus = d.status_counts ? (
      <Card>
        <H>{t('byStatus')}</H>
        <View style={{ marginTop: 14, gap: 12 }}>
          {STATUS_ORDER.map((k) => {
            const n = d.status_counts[k] || 0;
            const max = Math.max(1, ...Object.values(d.status_counts));
            const meta = STATUS[STATUS_ID[k]];
            return (
              <Row key={k}>
                <Text style={{ width: 92, color: C.muted, fontSize: 13 }}>{t('status.' + meta.key)}</Text>
                <View style={{ flex: 1, height: 12, backgroundColor: colors.surfaceVariant, borderRadius: 6, overflow: 'hidden' }}>
                  <View style={{ width: `${Math.max(n ? 6 : 0, (n / max) * 100)}%`, height: 12, borderRadius: 6, backgroundColor: meta.color }} />
                </View>
                <Text style={{ width: 32, textAlign: 'right', fontWeight: '800', color: C.text }}>{n}</Text>
              </Row>
            );
          })}
        </View>
      </Card>
    ) : null;
  const recent = (
    <View style={{ gap: 12 }}>
      {!!(d.recent_requests || []).length && (
        <View style={{ gap: 10 }}>
          <H style={{ marginTop: 4 }}>{t('recentRequests')}</H>
          {d.recent_requests.slice(0, 5).map((r) => <RequestRow key={r.id} r={r} admin={view === 'admin'} navigation={navigation} />)}
        </View>
      )}
      {!!(d.recent_patients || []).length && can('patients.view') && (
        <View style={{ gap: 10 }}>
          <H style={{ marginTop: 4 }}>{t('recentPatients')}</H>
          {d.recent_patients.slice(0, 4).map((p) => <PatientRow key={p.id} id={p.id} name={p.name} navigation={navigation} />)}
        </View>
      )}
    </View>
  );

  return (
    <View style={{ flex: 1 }}>
      <Screen onRefresh={refresh} refreshing={refreshing} bottom={canCreate ? 100 : 24}>
        <Hero user={user} role={role} t={t} greeting={t('greeting')} />

        {view === 'user' && can('scanroom') ? (
          <Card tonal>
            <Row>
              <IconBadge icon="scan" bg={colors.tertiaryContainer} fg={colors.onTertiaryContainer} />
              <P style={{ marginStart: 14, flex: 1 }}>{t('scan.homeHint')}</P>
            </Row>
            <Button style={{ marginTop: 12 }} icon="scan" title={t('title.scanroom')} onPress={() => navigation.navigate('scanroom')} />
          </Card>
        ) : view === 'user' ? (
          <Card tonal>
            <Row>
              <IconBadge icon="information-circle" bg={colors.tertiaryContainer} fg={colors.onTertiaryContainer} />
              <P style={{ marginStart: 14, flex: 1 }}>{t('userHome')}</P>
            </Row>
          </Card>
        ) : (
          <>
            {can('patients.edit') && (
              <Row style={{ gap: 10 }}>
                <Button style={{ flex: 1 }} kind="tonal" icon="add-circle" title={t('addPatient')} onPress={() => navigation.navigate('PatientForm')} />
              </Row>
            )}
            {d.facts && d.facts.rows ? (
              <DashboardCharts facts={d.facts} admin={view === 'admin'} tiles={tiles} navigation={navigation} canPatients={can('patients.view')}>{recent}</DashboardCharts>
            ) : <>{tiles}{byStatus}{recent}</>}
          </>
        )}
      </Screen>
      {canCreate && <Fab icon="add" label={t('more.newRequest')} onPress={() => navigation.navigate('NewRequest')} />}
    </View>
  );
}
