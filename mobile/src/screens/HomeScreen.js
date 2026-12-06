import React from 'react';
import { View, Text } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { Screen, Card, H, P, Stat, Loading, ErrorState, Row, StatusChip, Button, C, Avatar } from '../ui';
import { useI18n } from '../i18n';
import { useAuth } from '../auth/AuthContext';
import { useLoad } from '../hooks';
import { Dashboard } from '../api/client';
import { STATUS } from '../permissions';

const STATUS_ORDER = ['Dispatched', 'Accepted', 'Processing', 'Done', 'Delivered', 'Rejected', 'Canceled'];
const STATUS_ID = { Dispatched: 1, Accepted: 2, Processing: 3, Done: 4, Delivered: 5, Rejected: 9, Canceled: 10 };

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

  return (
    <Screen onRefresh={refresh} refreshing={refreshing}>
      <Card style={{ backgroundColor: C.primary }}>
        <Row>
          <Avatar name={user && user.name} color="#fff" />
          <View style={{ marginStart: 12, flex: 1 }}>
            <Text style={{ color: '#d8f3d9' }}>{t('greeting')}</Text>
            <Text style={{ color: '#fff', fontSize: 18, fontWeight: '800' }} numberOfLines={1}>{user && user.name}</Text>
            <Text style={{ color: '#d8f3d9', fontSize: 12, marginTop: 2 }}>{t('role.' + role)}</Text>
          </View>
        </Row>
      </Card>

      {view === 'user' ? (
        <Card><Row><Ionicons name="information-circle" size={24} color={C.info} /><P style={{ marginStart: 10, flex: 1 }}>{t('userHome')}</P></Row></Card>
      ) : (
        <>
          {(can('requests.create')) && (
            <View style={{ flexDirection: 'row', gap: 10 }}>
              <Button style={{ flex: 1 }} icon="add-circle" title={t('more.newRequest')} onPress={() => navigation.navigate('NewRequest')} />
              {can('patients.edit') && <Button style={{ flex: 1 }} kind="outline" icon="person-add" title={t('addPatient')} onPress={() => navigation.navigate('PatientForm')} />}
            </View>
          )}
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
            <Stat icon="people" label={t('statPatients')} value={counts.patients ?? 0} />
            {view === 'admin' && <Stat icon="medkit" label={t('statDoctors')} value={counts.doctors ?? 0} color="#00897b" />}
            <Stat icon="document-text" label={t('statRequests')} value={req.total ?? 0} color="#1e88e5" />
            <Stat icon="hourglass" label={t('statAwaiting')} value={req.awaiting_action ?? 0} color="#fb8c00" />
            <Stat icon="calendar" label={t('statMonth')} value={(req.this_month && req.this_month.current) ?? 0} color="#43a047" />
            <Stat icon="cube" label={t('statDelivered')} value={req.delivered ?? 0} color="#1b5e20" />
            {view === 'admin' && can('users.view') && <Stat icon="people-circle" label={t('statUsers')} value={counts.users ?? 0} color="#3949ab" />}
          </View>

          {d.status_counts && (
            <Card>
              <H>{t('byStatus')}</H>
              <View style={{ marginTop: 10, gap: 8 }}>
                {STATUS_ORDER.map((k) => {
                  const n = d.status_counts[k] || 0;
                  const max = Math.max(1, ...Object.values(d.status_counts));
                  const meta = STATUS[STATUS_ID[k]];
                  return (
                    <Row key={k}>
                      <Text style={{ width: 96, color: C.muted, fontSize: 13 }}>{t('status.' + meta.key)}</Text>
                      <View style={{ flex: 1, height: 10, backgroundColor: '#eef3ee', borderRadius: 5 }}>
                        <View style={{ width: `${(n / max) * 100}%`, height: 10, borderRadius: 5, backgroundColor: meta.color }} />
                      </View>
                      <Text style={{ width: 30, textAlign: 'right', fontWeight: '700' }}>{n}</Text>
                    </Row>
                  );
                })}
              </View>
            </Card>
          )}

          {!!(d.recent_requests || []).length && (
            <View style={{ gap: 8 }}>
              <H>{t('recentRequests')}</H>
              {d.recent_requests.slice(0, 5).map((r) => (
                <Card key={r.id} onPress={() => navigation.navigate('RequestDetail', { id: r.id })}>
                  <Row style={{ justifyContent: 'space-between' }}>
                    <Text style={{ color: C.primary, fontWeight: '800' }}>{r.rq_num}</Text>
                    <StatusChip id={STATUS_ID[r.status] || 1} />
                  </Row>
                  <P muted numberOfLines={1} style={{ marginTop: 4 }}>{r.patient_name}{view === 'admin' && r.doctor_name ? ' · ' + r.doctor_name : ''}</P>
                </Card>
              ))}
            </View>
          )}

          {!!(d.recent_patients || []).length && can('patients.view') && (
            <View style={{ gap: 8 }}>
              <H>{t('recentPatients')}</H>
              {d.recent_patients.slice(0, 4).map((p) => (
                <Card key={p.id} onPress={() => navigation.navigate('PatientProfile', { id: p.id })}>
                  <Row><Avatar name={p.name_en || p.name} size={36} /><Text style={{ marginStart: 10, fontWeight: '700', color: C.text }}>{p.name_en || p.name}</Text></Row>
                </Card>
              ))}
            </View>
          )}
        </>
      )}
    </Screen>
  );
}
