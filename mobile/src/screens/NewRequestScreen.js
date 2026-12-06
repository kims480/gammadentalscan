import React, { useEffect, useMemo, useState } from 'react';
import { View, Text, TouchableOpacity } from 'react-native';
import { Screen, Card, H, P, Row, Chip, Button, Field, SearchBox, Loading, ErrorState, C, notify } from '../ui';
import { useI18n } from '../i18n';
import { useAuth } from '../auth/AuthContext';
import { Requests } from '../api/client';
import { friendlyError } from '../api/friendlyError';
import {
  PURPOSES, TWO_D, TMJ_VIEWS, PHOTOGRAPHY, PRINTING, DELIVERY, QUADRANTS, toothKey, defaultState, totalSelected, buildPayload,
} from '../requestConfig';

const STEPS = 4;

function Toggle({ label, on, onPress }) {
  return (
    <TouchableOpacity onPress={onPress} activeOpacity={0.8} accessibilityRole="checkbox" accessibilityState={{ checked: on }}
      style={{ flexDirection: 'row', alignItems: 'center', paddingVertical: 10, borderBottomWidth: 1, borderBottomColor: '#eef3ee' }}>
      <View style={{ width: 22, height: 22, borderRadius: 6, borderWidth: 2, borderColor: on ? C.primary : '#b7c7b7', backgroundColor: on ? C.primary : '#fff', alignItems: 'center', justifyContent: 'center', marginEnd: 12 }}>
        {on ? <Text style={{ color: '#fff', fontWeight: '900', fontSize: 14 }}>✓</Text> : null}
      </View>
      <Text style={{ color: C.text, fontSize: 15, flex: 1 }}>{label}</Text>
    </TouchableOpacity>
  );
}

export default function NewRequestScreen({ navigation, route }) {
  const { t } = useI18n();
  const { can } = useAuth();
  const isAdmin = can('requests.allScope');
  const [opts, setOpts] = useState(null);
  const [loadErr, setLoadErr] = useState(null);
  const [s, setS] = useState(() => {
    const d = defaultState();
    if (route && route.params && route.params.patient) d.patient = route.params.patient;
    return d;
  });
  const [step, setStep] = useState(1);
  const [q, setQ] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');

  const load = () => Requests.options().then(setOpts).catch((e) => setLoadErr(friendlyError(e)));
  useEffect(() => { load(); }, []); // eslint-disable-line

  const patients = useMemo(() => ((opts && opts.patients) || []).filter((p) => p.name.toLowerCase().includes(q.toLowerCase())), [opts, q]);
  const doctors = (opts && Array.isArray(opts.doctors) ? opts.doctors : []);

  const flip = (group, key) => setS((o) => ({ ...o, [group]: { ...o[group], [key]: !o[group][key] } }));
  const setTmj = (v) => setS((o) => {
    const twoD = { ...o.twoD, TMJright: false, TMJleft: false, TMJboth: false };
    if (v) TMJ_VIEWS.find((x) => x.value === v).keys.forEach((k) => { twoD[k] = true; });
    return { ...o, twoD };
  });
  const tmjNow = s.twoD.TMJboth || (s.twoD.TMJleft && s.twoD.TMJright) ? 'both' : s.twoD.TMJright ? 'right' : s.twoD.TMJleft ? 'left' : null;
  const quadAll = (code, on) => setS((o) => {
    const threeD = { ...o.threeD };
    for (let n = 1; n <= 8; n++) threeD[toothKey(code, n)] = on;
    return { ...o, threeD };
  });

  const validate = (target) => {
    if (target >= 2) {
      if (!s.patient) return t('needPatient');
      if (isAdmin && !s.doctor) return t('needDoctor');
    }
    return '';
  };
  const go = (n) => { const e = validate(n); if (e) { setErr(e); return; } setErr(''); setStep(n); };

  const submit = async () => {
    const e = validate(2) || (totalSelected(s) === 0 ? t('needScan') : '');
    if (e) return setErr(e);
    setBusy(true);
    try {
      await Requests.dispatch(buildPayload(s));
      notify(t('requestSent'));
      navigation.replace('Main', { screen: 'requests' });
    } catch (x) { setErr(friendlyError(x)); } finally { setBusy(false); }
  };

  if (!opts && !loadErr) return <Loading />;
  if (loadErr && !opts) return <ErrorState message={loadErr} onRetry={() => { setLoadErr(null); load(); }} />;

  return (
    <Screen>
      <Row style={{ justifyContent: 'space-between' }}>
        <H>{t('step')} {step}/{STEPS}</H>
        <P muted>{totalSelected(s)} ✓</P>
      </Row>
      <View style={{ flexDirection: 'row', gap: 4 }}>
        {Array.from({ length: STEPS }).map((_, i) => <View key={i} style={{ flex: 1, height: 5, borderRadius: 3, backgroundColor: i < step ? C.primary : '#dfe7df' }} />)}
      </View>
      {err ? <View style={{ backgroundColor: '#fdecea', padding: 12, borderRadius: 10 }}><Text style={{ color: C.danger }} accessibilityRole="alert">{err}</Text></View> : null}

      {step === 1 && (
        <>
          {isAdmin && (
            <Card>
              <H>{t('pickDoctor')}</H>
              <View style={{ marginTop: 8 }}>
                {doctors.map((d) => <Toggle key={d.id} label={d.name} on={s.doctor && s.doctor.id === d.id} onPress={() => setS((o) => ({ ...o, doctor: d }))} />)}
              </View>
            </Card>
          )}
          <Card>
            <H>{t('pickPatient')}</H>
            <View style={{ marginVertical: 10 }}><SearchBox value={q} onChangeText={setQ} placeholder={t('search')} /></View>
            {patients.length === 0 ? <P muted>{t('noResults')}</P> : patients.map((p) => (
              <Toggle key={p.id} label={p.name} on={s.patient && s.patient.id === p.id} onPress={() => setS((o) => ({ ...o, patient: p }))} />
            ))}
          </Card>
        </>
      )}

      {step === 2 && (
        <>
          <Card>
            <H>{t('purposes')}</H>
            {PURPOSES.map((p) => <Toggle key={p.key} label={p.label} on={s.purposes[p.key]} onPress={() => flip('purposes', p.key)} />)}
            <View style={{ marginTop: 12 }}>
              <Toggle label={t('otherPurpose')} on={s.otherEnabled} onPress={() => setS((o) => ({ ...o, otherEnabled: !o.otherEnabled }))} />
              {s.otherEnabled && <View style={{ marginTop: 8 }}><Field value={s.otherPurpose} onChangeText={(v) => setS((o) => ({ ...o, otherPurpose: v }))} autoCapitalize="sentences" /></View>}
            </View>
          </Card>
          <Card>
            <H>{t('imaging2d')}</H>
            {TWO_D.map((p) => <Toggle key={p.key} label={p.label} on={s.twoD[p.key]} onPress={() => flip('twoD', p.key)} />)}
            <Text style={{ color: C.muted, fontWeight: '600', marginTop: 12, marginBottom: 6 }}>TMJ</Text>
            <Row>{TMJ_VIEWS.map((v) => <Chip key={v.value} label={v.label} active={tmjNow === v.value} onPress={() => setTmj(tmjNow === v.value ? null : v.value)} />)}</Row>
          </Card>
        </>
      )}

      {step === 3 && (
        <Card>
          <H>{t('imaging3d')}</H>
          {QUADRANTS.map((q2) => (
            <View key={q2.code} style={{ marginTop: 12 }}>
              <Row style={{ justifyContent: 'space-between', marginBottom: 6 }}>
                <Text style={{ fontWeight: '700', color: C.dark }}>{q2.label}</Text>
                <TouchableOpacity onPress={() => quadAll(q2.code, !q2.order.every((n) => s.threeD[toothKey(q2.code, n)]))} accessibilityRole="button">
                  <Text style={{ color: C.primary, fontWeight: '700' }}>{q2.order.every((n) => s.threeD[toothKey(q2.code, n)]) ? t('none') : t('all')}</Text>
                </TouchableOpacity>
              </Row>
              <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
                {q2.order.map((n) => {
                  const on = s.threeD[toothKey(q2.code, n)];
                  return (
                    <TouchableOpacity key={n} onPress={() => flip('threeD', toothKey(q2.code, n))} accessibilityRole="checkbox" accessibilityState={{ checked: on }} accessibilityLabel={`${q2.code}${n}`}
                      style={{ width: 38, height: 44, borderRadius: 8, borderWidth: 2, borderColor: on ? C.primary : C.line, backgroundColor: on ? C.primary : '#fff', alignItems: 'center', justifyContent: 'center' }}>
                      <Text style={{ color: on ? '#fff' : C.text, fontWeight: '700' }}>{n}</Text>
                    </TouchableOpacity>
                  );
                })}
              </View>
            </View>
          ))}
        </Card>
      )}

      {step === 4 && (
        <>
          <Card><H>{t('printing')}</H>{PRINTING.map((p) => <Toggle key={p.key} label={p.label} on={s.printing[p.key]} onPress={() => flip('printing', p.key)} />)}</Card>
          <Card><H>{t('photography')}</H>{PHOTOGRAPHY.map((p) => <Toggle key={p.key} label={p.label} on={s.photography[p.key]} onPress={() => flip('photography', p.key)} />)}</Card>
          <Card><H>{t('delivery')}</H>{DELIVERY.map((p) => <Toggle key={p.key} label={p.label} on={s.delivery[p.key]} onPress={() => flip('delivery', p.key)} />)}</Card>
          <Card>
            <H>{t('summary')}</H>
            <P style={{ marginTop: 6 }}>{t('patient')}: <Text style={{ fontWeight: '700' }}>{s.patient && s.patient.name}</Text></P>
            {isAdmin && <P>{t('doctor')}: <Text style={{ fontWeight: '700' }}>{s.doctor && s.doctor.name}</Text></P>}
            <P muted>{totalSelected(s)} ✓</P>
          </Card>
        </>
      )}

      <Row style={{ gap: 10 }}>
        {step > 1 && <Button style={{ flex: 1 }} kind="outline" title={t('back')} onPress={() => { setErr(''); setStep(step - 1); }} />}
        {step < STEPS
          ? <Button style={{ flex: 1 }} title={t('next')} onPress={() => go(step + 1)} />
          : <Button style={{ flex: 1 }} title={t('submit')} icon="send" loading={busy} onPress={submit} />}
      </Row>
    </Screen>
  );
}
