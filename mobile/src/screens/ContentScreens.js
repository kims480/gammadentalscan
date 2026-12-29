// Offers and services (with prices) - the mobile side of Administration > Content.
import React, { useMemo, useState } from 'react';
import { View, Text, FlatList, RefreshControl, Modal, ScrollView, Switch, KeyboardAvoidingView, Platform } from 'react-native';
import { Checkbox, TouchableRipple } from 'react-native-paper';
import { Ionicons } from '../ui/icons';
import { Card, H, P, Row, Chip, Button, Field, SearchBox, Fab, Loading, ErrorState, Empty, C, confirm, notify } from '../ui';
import { useI18n } from '../i18n';
import { useLoad } from '../hooks';
import { Content } from '../api/client';
import { friendlyError } from '../api/friendlyError';
import { colors } from '../theme';
import { localToday } from '../dates';

const fill = (s, vars) => String(s).replace(/\{(\w+)\}/g, (_, k) => (vars && vars[k] != null ? vars[k] : ''));
const today = localToday;
const day = (v) => String(v || '').slice(0, 10);
const AUDIENCES = ['all', 'doctors', 'patients', 'selected'];

export function Sheet({ visible, title, onClose, children, footer }) {
  return (
    <Modal visible={visible} animationType="slide" onRequestClose={onClose}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1, backgroundColor: C.sheet }}>
        <Row style={{ justifyContent: 'space-between', padding: 16, paddingTop: 40, backgroundColor: colors.sheetBar }}>
          <Text style={{ color: '#fff', fontSize: 18, fontWeight: '800', flex: 1 }}>{title}</Text>
          <Ionicons name="close" size={26} color="#fff" onPress={onClose} accessibilityLabel="close" />
        </Row>
        <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 24 }} keyboardShouldPersistTaps="handled">{children}</ScrollView>
        <View style={{ padding: 12, backgroundColor: C.solid, borderTopWidth: 1, borderTopColor: C.line }}>{footer}</View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

export function SwitchRow({ label, value, onValueChange }) {
  return (
    <Row style={{ justifyContent: 'space-between', marginBottom: 12 }}>
      <Text style={{ color: C.text, flex: 1, fontSize: 15 }}>{label}</Text>
      <Switch value={!!value} onValueChange={onValueChange} trackColor={{ true: C.accent }} thumbColor={value ? C.primary : '#f4f3f4'} />
    </Row>
  );
}

/* ------------------------------------------------------------------------------------------ offers */

const blankOffer = () => ({ title: '', title_ar: '', description: '', description_ar: '', discount: '', starts_on: today(), ends_on: today(), audience: 'all', doctor_ids: [], patient_ids: [], categories: [], on_website: true });

export function OffersScreen() {
  const { t } = useI18n();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Content.offers(), []);
  const [form, setForm] = useState(null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');

  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  const doctors = (data && data.doctors) || [];
  const state = (o) => {
    if (day(o.ends_on) < today()) return { text: t('content.state.ended'), color: '#757575' };
    if (day(o.starts_on) > today()) return { text: t('content.state.scheduled'), color: '#1e88e5' };
    return { text: t('content.state.running'), color: '#2e7d32' };
  };
  const who = (o) => (o.audience === 'selected'
    ? fill(t('content.selectedCount'), { d: (o.doctor_ids || []).length, p: (o.patient_ids || []).length })
    : t('content.aud.' + o.audience));
  const edit = (o) => { setErr(''); setForm(o ? { ...o, discount: o.discount ? String(o.discount) : '', starts_on: day(o.starts_on), ends_on: day(o.ends_on), doctor_ids: o.doctor_ids || [], patient_ids: o.patient_ids || [], categories: o.categories || [], title_ar: o.title_ar || '', description: o.description || '', description_ar: o.description_ar || '' } : blankOffer()); };
  const set = (k, v) => setForm((f) => ({ ...f, [k]: v }));

  const save = async () => {
    const body = { ...form, discount: form.discount ? parseInt(form.discount, 10) : null, on_website: form.audience === 'all' ? !!form.on_website : false };
    if (body.audience === 'selected' && !body.doctor_ids.length && !body.patient_ids.length) return setErr(t('content.pickDoctorOrPatient'));
    setBusy(true);
    try { await Content.saveOffer(form.id, body); setForm(null); notify(t('content.offerSaved')); reload(); } catch (e) { setErr(friendlyError(e)); } finally { setBusy(false); }
  };
  const announce = (o) => confirm(t('content.announceAsk'), async () => { try { const r = await Content.announceOffer(o.id); notify(r.message || t('saved')); reload(); } catch (e) { notify(friendlyError(e)); } }, t);
  const remove = (o) => confirm(t('content.deleteOffer'), async () => { try { await Content.deleteOffer(o.id); reload(); } catch (e) { notify(friendlyError(e)); } }, t);

  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      <FlatList data={(data && data.offers) || []} keyExtractor={(o) => String(o.id)} contentContainerStyle={{ padding: 12, gap: 10, paddingBottom: 96 }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} colors={[C.primary]} />}
        ListEmptyComponent={<Empty icon="tag-outline" text={t('content.noOffers')} />}
        renderItem={({ item: o }) => {
          const st = state(o);
          return (
            <Card onPress={() => edit(o)}>
              <Row style={{ justifyContent: 'space-between' }}>
                <Text style={{ flex: 1, fontWeight: '800', color: C.text, fontSize: 16 }} numberOfLines={2}>{o.title}</Text>
                <View style={{ paddingHorizontal: 10, paddingVertical: 3, borderRadius: 12, backgroundColor: st.color + '22', marginStart: 8 }}>
                  <Text style={{ color: st.color, fontSize: 12, fontWeight: '800' }}>{st.text}</Text>
                </View>
              </Row>
              <P muted style={{ marginTop: 2 }}>{o.discount ? `${o.discount}${t('content.off')} · ` : ''}{day(o.starts_on)} → {day(o.ends_on)}</P>
              <P muted style={{ fontSize: 13 }}>{who(o)}</P>
              <Row style={{ marginTop: 8, gap: 8 }}>
                <Button style={{ flex: 1 }} kind="tonal" icon="bullhorn-outline" title={t('content.announce')} onPress={() => announce(o)} />
                <Button kind="ghost" icon="trash" title={t('delete')} onPress={() => remove(o)} />
              </Row>
            </Card>
          );
        }} />
      <Fab icon="plus" label={t('content.add')} onPress={() => edit(null)} />
      <Sheet visible={!!form} title={form && form.id ? t('content.offerEdit') : t('content.offerAdd')} onClose={() => setForm(null)}
        footer={<Row style={{ gap: 10 }}><Button style={{ flex: 1 }} kind="outline" title={t('cancel')} onPress={() => setForm(null)} /><Button style={{ flex: 1 }} title={t('save')} loading={busy} onPress={save} /></Row>}>
        {form && (
          <>
            {err ? <Text style={{ color: C.danger, marginBottom: 10 }} accessibilityRole="alert">{err}</Text> : null}
            <Field label={t('content.title')} value={form.title} onChangeText={(v) => set('title', v)} autoCapitalize="sentences" />
            <Field label={t('content.titleAr')} value={form.title_ar} onChangeText={(v) => set('title_ar', v)} autoCapitalize="sentences" />
            <Field label={t('content.description')} value={form.description} onChangeText={(v) => set('description', v)} multiline autoCapitalize="sentences" />
            <Field label={t('content.descriptionAr')} value={form.description_ar} onChangeText={(v) => set('description_ar', v)} multiline autoCapitalize="sentences" />
            <Field label={t('content.discount')} value={String(form.discount)} onChangeText={(v) => set('discount', v.replace(/\D/g, '').slice(0, 3))} keyboardType="number-pad" />
            <Row style={{ gap: 10 }}>
              <View style={{ flex: 1 }}><Field label={t('content.startsOn')} value={form.starts_on} onChangeText={(v) => set('starts_on', v)} /></View>
              <View style={{ flex: 1 }}><Field label={t('content.endsOn')} value={form.ends_on} onChangeText={(v) => set('ends_on', v)} /></View>
            </Row>
            <Text style={{ color: C.muted, fontWeight: '700', marginBottom: 6 }}>{t('content.audience')}</Text>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginBottom: 8 }}>
              {AUDIENCES.map((a) => <Chip key={a} label={t('content.aud.' + a)} active={form.audience === a} onPress={() => set('audience', a)} />)}
            </View>
            {form.audience === 'selected' && (
              <View style={{ marginBottom: 8 }}>
                <Text style={{ color: C.muted, fontWeight: '700', marginBottom: 4 }}>{t('content.pickDoctors')}</Text>
                {doctors.map((d) => {
                  const on = form.doctor_ids.includes(d.id);
                  const flip = () => set('doctor_ids', on ? form.doctor_ids.filter((x) => x !== d.id) : [...form.doctor_ids, d.id]);
                  return (
                    <TouchableRipple key={d.id} onPress={flip} style={{ borderRadius: 12 }}>
                      <View style={{ flexDirection: 'row', alignItems: 'center' }}>
                        <Checkbox.Android status={on ? 'checked' : 'unchecked'} onPress={flip} color={C.primary} />
                        <Text style={{ color: C.text, marginStart: 6, flex: 1 }}>{d.name}</Text>
                      </View>
                    </TouchableRipple>
                  );
                })}
              </View>
            )}
            {form.audience === 'all' && <SwitchRow label={t('content.onWebsite')} value={form.on_website} onValueChange={(v) => set('on_website', v)} />}
          </>
        )}
      </Sheet>
    </View>
  );
}

/* ---------------------------------------------------------------------------------------- services */

const blankService = () => ({ name: '', name_ar: '', category: '', description: '', description_ar: '', price: '', sort: '0', available: true, on_website: true, show_price: true });

export function ServicesScreen({ navigation }) {
  const { t } = useI18n();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Content.services(), []);
  const [q, setQ] = useState('');
  const [cat, setCat] = useState('');
  const [form, setForm] = useState(null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const [bulk, setBulk] = useState('');

  const services = (data && data.services) || [];
  const currency = (data && data.currency) || '';
  const categories = useMemo(() => [...new Set(services.map((s) => s.category).filter(Boolean))], [services]);
  const rows = useMemo(() => services.filter((s) => (!cat || s.category === cat)
    && (!q.trim() || `${s.name} ${s.name_ar || ''} ${s.code || ''}`.toLowerCase().includes(q.trim().toLowerCase()))), [services, q, cat]);

  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;
  const set = (k, v) => setForm((f) => ({ ...f, [k]: v }));
  const edit = (s) => { setErr(''); setForm(s ? { ...s, price: s.price == null ? '' : String(s.price), sort: String(s.sort || 0), name_ar: s.name_ar || '', category: s.category || '', description: s.description || '', description_ar: s.description_ar || '', available: !!s.available, on_website: !!s.on_website, show_price: !!s.show_price } : blankService()); };

  const save = async () => {
    const price = String(form.price).trim();
    if (price !== '' && isNaN(Number(price))) return setErr(t('content.invalidNumber'));
    const body = { name: form.name, name_ar: form.name_ar || null, category: form.category || null, description: form.description || null, description_ar: form.description_ar || null, price: price === '' ? null : Number(price), sort: parseInt(form.sort, 10) || 0, available: !!form.available, on_website: !!form.on_website, show_price: !!form.show_price };
    setBusy(true);
    try { await Content.saveService(form.id, body); setForm(null); notify(t('content.serviceSaved')); reload(); } catch (e) { setErr(friendlyError(e)); } finally { setBusy(false); }
  };
  const remove = (s) => confirm(t('content.deleteService'), async () => { try { await Content.deleteService(s.id); setForm(null); reload(); } catch (e) { notify(friendlyError(e)); } }, t);
  const applyBulk = async () => {
    if (bulk.trim() === '' || isNaN(Number(bulk)) || !rows.length) return notify(t('content.invalidNumber'));
    try { const r = await Content.savePrices({ ids: rows.map((s) => s.id), price: Number(bulk) }); notify(fill(t('content.priceApplied'), { n: r.changed })); setBulk(''); reload(); } catch (e) { notify(friendlyError(e)); }
  };

  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      <View style={{ padding: 12, paddingBottom: 4 }}>
        <SearchBox value={q} onChangeText={setQ} placeholder={t('search')} />
        <Button style={{ marginTop: 8 }} kind="tonal" icon="cube" title={t('pkg.open')} onPress={() => navigation.navigate('Packages')} />
        {categories.length > 0 && (
          <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginTop: 8 }}>
            <Chip label={t('all')} active={!cat} onPress={() => setCat('')} />
            {categories.map((c) => <Chip key={c} label={c} active={cat === c} onPress={() => setCat(cat === c ? '' : c)} />)}
          </ScrollView>
        )}
      </View>
      <FlatList data={rows} keyExtractor={(s) => String(s.id)} contentContainerStyle={{ padding: 12, gap: 8, paddingBottom: 96 }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} colors={[C.primary]} />}
        ListHeaderComponent={rows.length > 1 ? (
          <Card>
            <P muted style={{ fontSize: 13 }}>{t('content.setPrice')} ({rows.length})</P>
            <Row style={{ gap: 10, marginTop: 8 }}>
              <View style={{ flex: 1 }}><Field label={`${t('content.price')} ${currency}`} value={bulk} onChangeText={setBulk} keyboardType="decimal-pad" /></View>
              <Button style={{ marginBottom: 14 }} kind="tonal" title={t('content.setPriceBtn')} onPress={() => confirm(`${t('content.setPriceBtn')}? (${rows.length})`, applyBulk, t)} />
            </Row>
          </Card>
        ) : null}
        ListEmptyComponent={<Empty icon="medical-bag" text={t('content.noServices')} />}
        renderItem={({ item: s }) => (
          <Card onPress={() => edit(s)}>
            <Row style={{ justifyContent: 'space-between' }}>
              <View style={{ flex: 1 }}>
                <Text style={{ fontWeight: '700', color: s.available ? C.text : C.muted, fontSize: 15 }} numberOfLines={2}>{s.name}</Text>
                {s.name_ar ? <P muted style={{ fontSize: 13 }}>{s.name_ar}</P> : null}
                <P muted style={{ fontSize: 12 }}>{[s.category, s.available ? '' : t('content.unavailable')].filter(Boolean).join(' · ')}</P>
              </View>
              <Text style={{ fontWeight: '800', color: s.price == null ? C.muted : C.dark, marginStart: 10 }}>{s.price == null ? t('content.noPrice') : `${Number(s.price).toLocaleString('en-US', { maximumFractionDigits: 3 })} ${currency}`}</Text>
            </Row>
          </Card>
        )} />
      <Fab icon="plus" label={t('content.add')} onPress={() => edit(null)} />
      <Sheet visible={!!form} title={form && form.id ? t('content.serviceEdit') : t('content.serviceAdd')} onClose={() => setForm(null)}
        footer={<Row style={{ gap: 10 }}>
          {form && form.id ? <Button kind="ghost" icon="trash" title={t('delete')} onPress={() => remove(form)} /> : null}
          <Button style={{ flex: 1 }} kind="outline" title={t('cancel')} onPress={() => setForm(null)} />
          <Button style={{ flex: 1 }} title={t('save')} loading={busy} onPress={save} />
        </Row>}>
        {form && (
          <>
            {err ? <Text style={{ color: C.danger, marginBottom: 10 }} accessibilityRole="alert">{err}</Text> : null}
            <Field label={t('content.name')} value={form.name} onChangeText={(v) => set('name', v)} autoCapitalize="sentences" />
            <Field label={t('content.nameAr')} value={form.name_ar} onChangeText={(v) => set('name_ar', v)} autoCapitalize="sentences" />
            <Field label={t('content.category')} value={form.category} onChangeText={(v) => set('category', v)} autoCapitalize="sentences" />
            <Row style={{ gap: 10 }}>
              <View style={{ flex: 1 }}><Field label={`${t('content.price')} ${currency}`} value={form.price} onChangeText={(v) => set('price', v)} keyboardType="decimal-pad" /></View>
              <View style={{ flex: 1 }}><Field label={t('content.order')} value={form.sort} onChangeText={(v) => set('sort', v.replace(/\D/g, ''))} keyboardType="number-pad" /></View>
            </Row>
            <Field label={t('content.description')} value={form.description} onChangeText={(v) => set('description', v)} multiline autoCapitalize="sentences" />
            <Field label={t('content.descriptionAr')} value={form.description_ar} onChangeText={(v) => set('description_ar', v)} multiline autoCapitalize="sentences" />
            <SwitchRow label={t('content.available')} value={form.available} onValueChange={(v) => set('available', v)} />
            <SwitchRow label={t('content.onWebsite')} value={form.on_website} onValueChange={(v) => set('on_website', v)} />
            <SwitchRow label={t('content.showPrice')} value={form.show_price} onValueChange={(v) => set('show_price', v)} />
          </>
        )}
      </Sheet>
    </View>
  );
}
