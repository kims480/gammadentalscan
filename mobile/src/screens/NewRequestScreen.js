import React, { useEffect, useMemo, useState } from 'react';
import { View, Text, TouchableOpacity } from 'react-native';
import { Checkbox, TouchableRipple, ProgressBar } from 'react-native-paper';
import { Screen, Card, H, P, Row, Chip, Button, Field, SearchBox, Loading, ErrorState, C, notify } from '../ui';
import { useI18n } from '../i18n';
import { useAuth } from '../auth/AuthContext';
import { Requests } from '../api/client';
import { friendlyError } from '../api/friendlyError';
import { QuoteBox } from './RequestExtras';
import { DoctorForm } from './DoctorScreens';
import { Sheet } from '../ui/Sheet';
import { useBranches } from '../branch';
import {
  PURPOSES, TWO_D, TMJ_VIEWS, PHOTOGRAPHY, PRINTING, DELIVERY, QUADRANTS, toothKey, defaultState, totalSelected, buildPayload, PAYMENT_METHODS,
} from '../requestConfig';
import { matchesPerson, patientName, patientOtherName } from '../people';

const withCode = (name, x) => [name, x && x.code].filter(Boolean).join(' · ');

const STEPS = 4;

function Toggle({ label, on, onPress }) {
  return (
    <TouchableRipple onPress={onPress} rippleColor="rgba(26,107,30,0.12)" accessibilityRole="checkbox" accessibilityState={{ checked: on }} style={{ borderRadius: 12 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', paddingVertical: 4, paddingHorizontal: 4 }}>
        <Checkbox.Android status={on ? 'checked' : 'unchecked'} onPress={onPress} color={C.primary} />
        <Text style={{ color: C.text, fontSize: 15, flex: 1, marginStart: 6 }}>{label}</Text>
      </View>
    </TouchableRipple>
  );
}

export default function NewRequestScreen({ navigation, route }) {
  const { t, lang } = useI18n();
  const { can } = useAuth();
  const branches = useBranches();
  const isAdmin = can('requests.allScope');
  const [payment, setPayment] = useState(null);
  const [branchId, setBranchId] = useState(null);
  const [newDoctor, setNewDoctor] = useState(false);
  const [opts, setOpts] = useState(null);
  const [loadErr, setLoadErr] = useState(null);
  const [s, setS] = useState(() => {
    const d = defaultState();
    if (route && route.params && route.params.patient) d.patient = route.params.patient;
    if (route && route.params && route.params.doctor) d.doctor = route.params.doctor;
    return d;
  });
  const [step, setStep] = useState(1);
  const [q, setQ] = useState('');
  const [qd, setQd] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');

  // the scan branch defaults to the user's own branch (same rule as the web form)
  useEffect(() => { if (branchId == null && branches.loaded) setBranchId(branches.defaultBranchId()); }, [branches.loaded]); // eslint-disable-line

  const load = () => Requests.options().then(setOpts).catch((e) => setLoadErr(friendlyError(e)));
  useEffect(() => { load(); }, []); // eslint-disable-line

  const patients = useMemo(() => ((opts && opts.patients) || []).filter((p) => matchesPerson(p, q)), [opts, q]);
  // the picker searches by name, DCTR- ID or phone number (digits only, any formatting)
  const doctors = useMemo(() => {
    const dg = qd.replace(/\D+/g, '');
    return (opts && Array.isArray(opts.doctors) ? opts.doctors : []).filter((d) => matchesPerson(d, qd) || (dg.length >= 3 && String(d.phone || '').replace(/\D+/g, '').includes(dg)));
  }, [opts, qd]);
  const pickCreatedDoctor = (row) => {
    const d = { id: row.user_id || row.id, code: row.code, name: row.name, name_ar: row.name_ar, phone: row.phone, notes: row.notes };
    setOpts((o) => ({ ...o, doctors: [...(o.doctors || []).filter((x) => x.id !== d.id), d] }));
    setS((o) => ({ ...o, doctor: d }));
    setNewDoctor(false);
  };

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
      const res = await Requests.dispatch({ ...buildPayload(s), ...(payment ? { paymentMethod: payment } : {}), ...(branchId ? { branch_id: branchId } : {}) });
      const made = (res && res.request) || {};
      notify([t('requestSent'), [made.rq_num, patientName(s.patient)].filter(Boolean).join(' · ')].join('\n'));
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
      <ProgressBar progress={step / STEPS} color={C.primary} style={{ height: 6, borderRadius: 3, backgroundColor: C.variant }} />
      {err ? <View style={{ backgroundColor: C.soft, padding: 12, borderRadius: 10 }}><Text style={{ color: C.danger }} accessibilityRole="alert">{err}</Text></View> : null}

      {step === 1 && (
        <>
          {isAdmin && (
            <Card>
              <H>{t('pickDoctor')}</H>
              <View style={{ marginVertical: 10 }}><SearchBox value={qd} onChangeText={setQd} placeholder={t('req.doctorSearch')} /></View>
              <View>
                {doctors.length === 0 ? <P muted>{t('noResults')}</P> : doctors.map((d) => <Toggle key={d.id} label={[withCode(d.name, d), d.phone].filter(Boolean).join(' · ')} on={s.doctor && s.doctor.id === d.id} onPress={() => setS((o) => ({ ...o, doctor: d }))} />)}
              </View>
              {can('doctors.quickCreate') && <Button style={{ marginTop: 8 }} kind="tonal" icon="person-add" title={t('doc.newNoLogin')} onPress={() => setNewDoctor(true)} />}
              {s.doctor && s.doctor.notes ? <P style={{ marginTop: 10 }}><Text style={{ fontWeight: '700' }}>{t('doctorProfileNotes')}: </Text>{s.doctor.notes}</P> : null}
            </Card>
          )}
          <Card>
            <H>{t('pickPatient')}</H>
            <View style={{ marginVertical: 10 }}><SearchBox value={q} onChangeText={setQ} placeholder={t('search')} /></View>
            {patients.length === 0 ? <P muted>{t('noResults')}</P> : patients.map((p) => (
              <Toggle key={p.id} label={withCode([patientName(p), patientOtherName(p)].filter(Boolean).join(' - '), p)} on={s.patient && s.patient.id === p.id} onPress={() => setS((o) => ({ ...o, patient: p }))} />
            ))}
          </Card>
          {branches.active.length > 1 && (
            <Card>
              <H>{t('branch.scan')}</H>
              <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginTop: 10 }}>
                {branches.active.map((b) => <Chip key={b.id} label={(lang === 'ar' && b.name_ar) || b.name} active={Number(branchId) === Number(b.id)} onPress={() => setBranchId(b.id)} />)}
              </View>
            </Card>
          )}
          <Card>
            <H>{t('req.paymentOptional')}</H>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginTop: 10 }}>
              {PAYMENT_METHODS.map((m) => <Chip key={m.value} label={t('pay.' + m.value)} active={payment === m.value} onPress={() => setPayment(payment === m.value ? null : m.value)} />)}
            </View>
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
                      style={{ width: 38, height: 46, borderRadius: 12, borderWidth: 1.5, borderColor: on ? C.primary : C.line, backgroundColor: on ? C.primary : C.solid, alignItems: 'center', justifyContent: 'center' }}>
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
            <H>{t('doctorNotes')}</H>
            <View style={{ marginTop: 8 }}><Field label={t('doctorNotesHint')} value={s.notes} onChangeText={(v) => setS((o) => ({ ...o, notes: v.slice(0, 5000) }))} multiline autoCapitalize="sentences" /></View>
          </Card>
          <Card>
            <H>{t('summary')}</H>
            <P style={{ marginTop: 6 }}>{t('patient')}: <Text style={{ fontWeight: '700' }}>{withCode(patientName(s.patient), s.patient)}</Text></P>
            {isAdmin && <P>{t('doctor')}: <Text style={{ fontWeight: '700' }}>{s.doctor && withCode(s.doctor.name, s.doctor)}</Text></P>}
            {branches.active.length > 1 && branchId ? <P>{t('branch.scan')}: <Text style={{ fontWeight: '700' }}>{branches.nameOf(branchId, lang)}</Text></P> : null}
            {payment ? <P>{t('req.payment')}: <Text style={{ fontWeight: '700' }}>{t('pay.' + payment)}</Text></P> : null}
            <P muted>{totalSelected(s)} ✓</P>
          </Card>
          <QuoteBox state={s} />
        </>
      )}

      <Row style={{ gap: 10 }}>
        {step > 1 && <Button style={{ flex: 1 }} kind="outline" title={t('back')} onPress={() => { setErr(''); setStep(step - 1); }} />}
        {step < STEPS
          ? <Button style={{ flex: 1 }} title={t('next')} onPress={() => go(step + 1)} />
          : <Button style={{ flex: 1 }} title={t('submit')} icon="send" loading={busy} onPress={submit} />}
      </Row>
      <Sheet visible={newDoctor} onClose={() => setNewDoctor(false)} title={t('doc.new')}>
        <DoctorForm source="request" onSaved={pickCreatedDoctor} onUseExisting={pickCreatedDoctor} />
      </Sheet>
    </Screen>
  );
}
