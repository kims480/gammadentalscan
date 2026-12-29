// Service packages with one price - the mobile side of Administration > Services > Packages.
import React, { useMemo, useState } from 'react';
import { View, Text, FlatList, RefreshControl } from 'react-native';
import { Checkbox, TouchableRipple } from 'react-native-paper';
import { Card, P, Row, Button, Field, SearchBox, Fab, Loading, ErrorState, Empty, C, confirm, notify } from '../ui';
import { useI18n } from '../i18n';
import { useLoad } from '../hooks';
import { Content } from '../api/client';
import { friendlyError } from '../api/friendlyError';
import { ANY_TEETH, blankPackage, formItems, packageChoices, separately, toForm } from '../packages';
import { Sheet, SwitchRow } from './ContentScreens';

const fill = (s, vars) => String(s).replace(/\{(\w+)\}/g, (_, k) => (vars[k] != null ? vars[k] : ''));
const digits = (v) => v.replace(/\D/g, '').slice(0, 2);

function CheckRow({ label, sub, end, on, onPress }) {
  return (
    <TouchableRipple onPress={onPress} accessibilityRole="checkbox" accessibilityState={{ checked: on }} style={{ borderRadius: 12 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', paddingVertical: 4 }}>
        <Checkbox.Android status={on ? 'checked' : 'unchecked'} onPress={onPress} color={C.primary} />
        <View style={{ flex: 1, marginStart: 6 }}>
          <Text style={{ color: C.text, fontSize: 14 }} numberOfLines={2}>{label}</Text>
          {sub ? <P muted style={{ fontSize: 12 }}>{sub}</P> : null}
        </View>
        {end ? <Text style={{ color: C.muted, fontSize: 13, marginStart: 8 }}>{end}</Text> : null}
      </View>
    </TouchableRipple>
  );
}

export function PackagesScreen() {
  const { t, lang } = useI18n();
  const { data, error, loading, refreshing, refresh, reload } = useLoad(() => Content.packages(), []);
  const [form, setForm] = useState(null);
  const [q, setQ] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const services = useMemo(() => packageChoices((data && data.services) || []), [data]);
  const currency = (data && data.currency) || '';

  if (loading && !data) return <Loading />;
  if (error && !data) return <ErrorState message={error} onRetry={reload} />;

  const money = (v) => `${Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 3 })} ${currency}`;
  const nameOf = (s) => (lang === 'ar' && s.name_ar) || s.name;
  const itemName = (i) => {
    if (i.code !== ANY_TEETH) { const s = services.find((x) => x.code === i.code); return s ? nameOf(s) : fill(t('pkg.gone'), { x: i.code }); }
    if (i.max === i.min) return fill(t('pkg.anyExact'), { n: i.min });
    return i.max ? fill(t('pkg.anyRange'), { a: i.min, b: i.max }) : fill(t('pkg.anyMin'), { n: i.min });
  };
  const note = (items, price) => {
    const { sum, open } = separately(items, services);
    const dear = String(price ?? '').trim() !== '' && Number(price) > sum && !open;
    return { text: fill(t(open ? 'pkg.separatelyFrom' : 'pkg.separately'), { x: money(sum) }), dear };
  };
  const set = (k, v) => setForm((f) => ({ ...f, [k]: v }));
  const edit = (p) => { setErr(''); setQ(''); setForm(p ? toForm(p) : blankPackage()); };
  const send = (p, items) => Content.savePackage(p.id, { name: p.name.trim(), name_ar: (p.name_ar || '').trim() || null, price: Number(p.price), active: !!p.active, allow_offers: !!p.allow_offers, items });

  const save = async () => {
    if (!form.name.trim() || String(form.price).trim() === '' || isNaN(Number(form.price))) return setErr(t('pkg.needName'));
    setBusy(true); setErr('');
    try { await send(form, formItems(form)); setForm(null); notify(t('pkg.saved')); reload(); } catch (e) { setErr(friendlyError(e)); } finally { setBusy(false); }
  };
  const toggle = async (p) => { try { await send({ ...p, active: !p.active }, p.items); } catch (e) { notify(friendlyError(e)); } reload(); };
  const remove = (p) => confirm(t('pkg.delete'), async () => { try { await Content.deletePackage(p.id); setForm(null); reload(); } catch (e) { notify(friendlyError(e)); } }, t);

  const s = q.trim().toLowerCase();
  const shown = services.filter((x) => (form && form.codes.includes(x.code)) || (s && [x.name, x.name_ar, x.category].some((v) => String(v || '').toLowerCase().includes(s))) || (!s && !x.code.startsWith('cbct.tooth.')));
  const formNote = form && formItems(form).length ? note(formItems(form), form.price) : null;

  return (
    <View style={{ flex: 1, backgroundColor: C.bg }}>
      <FlatList data={(data && data.packages) || []} keyExtractor={(p) => String(p.id)} contentContainerStyle={{ padding: 12, gap: 10, paddingBottom: 96 }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} colors={[C.primary]} />}
        ListHeaderComponent={<P muted style={{ fontSize: 13 }}>{t('pkg.hint')}</P>}
        ListEmptyComponent={<Empty icon="cube" text={t('pkg.none')} />}
        renderItem={({ item: p }) => {
          const n = note(p.items, p.price);
          return (
            <Card onPress={() => edit(p)} style={p.active ? null : { opacity: 0.65 }}>
              <Row style={{ justifyContent: 'space-between', alignItems: 'flex-start' }}>
                <View style={{ flex: 1 }}>
                  <Text style={{ fontWeight: '800', color: C.text, fontSize: 16 }}>{nameOf(p)}</Text>
                  {p.name_ar ? <P muted style={{ fontSize: 13 }}>{lang === 'ar' ? p.name : p.name_ar}</P> : null}
                </View>
                <Text style={{ fontWeight: '800', color: C.dark, fontSize: 17, marginStart: 10 }}>{money(p.price)}</Text>
              </Row>
              <P muted style={{ fontSize: 13, marginTop: 4 }}>{(p.items || []).map(itemName).join(' + ')}</P>
              <Text style={{ fontSize: 12, marginTop: 4, color: n.dear ? C.warn : C.muted }}>{n.text}{n.dear ? '\n' + t('pkg.dear') : ''}</Text>
              <View style={{ marginTop: 6, marginBottom: -12 }}><SwitchRow label={p.active ? t('pkg.active') : t('pkg.off')} value={p.active} onValueChange={() => toggle(p)} /></View>
            </Card>
          );
        }} />
      <Fab icon="plus" label={t('pkg.add')} onPress={() => edit(null)} />
      <Sheet visible={!!form} title={form && form.id ? t('pkg.edit') : t('pkg.add')} onClose={() => setForm(null)}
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
            <Field label={`${t('pkg.price')} ${currency}`} value={form.price} onChangeText={(v) => set('price', v)} keyboardType="decimal-pad" />
            {formNote ? <Text style={{ color: formNote.dear ? C.warn : C.muted, marginTop: -6, marginBottom: 12, fontSize: 13 }}>{formNote.text}{formNote.dear ? '\n' + t('pkg.dear') : ''}</Text> : null}
            <SwitchRow label={t('pkg.active')} value={form.active} onValueChange={(v) => set('active', v)} />
            <SwitchRow label={t('pkg.offers')} value={form.allow_offers} onValueChange={(v) => set('allow_offers', v)} />
            <CheckRow label={t('pkg.anyTeeth')} on={form.anyTeeth} onPress={() => set('anyTeeth', !form.anyTeeth)} />
            {form.anyTeeth ? (
              <Row style={{ gap: 10, marginTop: 8 }}>
                <View style={{ flex: 1 }}><Field label={t('pkg.from')} value={form.min} onChangeText={(v) => set('min', digits(v))} keyboardType="number-pad" /></View>
                <View style={{ flex: 1 }}><Field label={t('pkg.to')} value={form.max} onChangeText={(v) => set('max', digits(v))} keyboardType="number-pad" /></View>
              </Row>
            ) : null}
            <Text style={{ color: C.muted, fontWeight: '700', marginTop: 10, marginBottom: 8 }}>{t('pkg.services')} ({form.codes.length})</Text>
            <SearchBox value={q} onChangeText={setQ} placeholder={t('search')} />
            {shown.map((x) => {
              const on = form.codes.includes(x.code);
              return <CheckRow key={x.code} label={nameOf(x)} sub={x.category} end={x.price == null ? t('content.noPrice') : money(x.price)} on={on}
                onPress={() => set('codes', on ? form.codes.filter((c) => c !== x.code) : [...form.codes, x.code])} />;
            })}
          </>
        )}
      </Sheet>
    </View>
  );
}
