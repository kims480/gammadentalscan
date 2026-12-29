// Home charts that filter each other, like the website dashboard. Every number comes from data.facts (one small row per request).
import React, { useEffect, useMemo, useState } from 'react';
import { View, Text, Pressable } from 'react-native';
import { Card, H, P, Row, Chip, Stat, StatusChip, Avatar, C, Ionicons } from '../ui';
import { colors } from '../theme';
import { useI18n } from '../i18n';
import { Dashboard } from '../api/client';
import { friendlyError } from '../api/friendlyError';
import { STATUS } from '../permissions';
import { countBy, emptyFilter, isFiltered, matching, timeKeys, toggle, top } from '../crossfilter';

const STATUS_ID = { Dispatched: 1, Accepted: 2, Processing: 3, Done: 4, Delivered: 5, Rejected: 9, Canceled: 10 };
const ORDER = Object.keys(STATUS_ID);
const fill = (s, vars) => String(s).replace(/\{(\w+)\}/g, (_, k) => (vars[k] != null ? vars[k] : ''));

/** Six equal boxes in a row, oldest first; the busier the day or month, the stronger the colour. */
function TimeGrid({ keys, counts, chosen, onPick }) {
  const max = Math.max(1, ...keys.map((k) => counts[k] || 0));
  return (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -3, marginTop: 10 }}>
      {keys.map((k) => {
        const n = counts[k] || 0;
        const on = chosen.includes(k);
        const strong = n / max > 0.55;
        return (
          <View key={k} style={{ width: '16.666%', padding: 3, opacity: chosen.length && !on ? 0.5 : 1 }}>
            <Pressable onPress={() => onPick(k)} accessibilityRole="button" accessibilityState={{ selected: on }} accessibilityLabel={`${k}: ${n}`}
              style={{ height: 46, borderRadius: 12, overflow: 'hidden', alignItems: 'center', justifyContent: 'center', backgroundColor: colors.surfaceVariant, borderWidth: 2, borderColor: on ? C.dark : 'transparent' }}>
              <View style={{ position: 'absolute', top: 0, bottom: 0, start: 0, end: 0, backgroundColor: C.primary, opacity: n ? 0.18 + 0.82 * (n / max) : 0 }} />
              <Text style={{ color: strong ? '#fff' : C.text, fontWeight: '800', fontSize: 15 }}>{n}</Text>
              <Text style={{ color: strong ? '#fff' : C.muted, fontSize: 10, writingDirection: 'ltr' }}>{k.slice(k.length > 7 ? 5 : 2)}</Text>
            </Pressable>
          </View>
        );
      })}
    </View>
  );
}

function Bars({ items, chosen, onPick, empty }) {
  const max = Math.max(1, ...items.map((i) => i.value));
  if (!items.length) return <P muted style={{ marginTop: 8 }}>{empty}</P>;
  return (
    <View style={{ marginTop: 6 }}>
      {items.map((i) => {
        const on = chosen.includes(i.key);
        return (
          <Pressable key={i.key} onPress={() => onPick(i.key)} accessibilityRole="button" accessibilityState={{ selected: on }} accessibilityLabel={`${i.label}: ${i.value}`}
            style={{ minHeight: 44, justifyContent: 'center', opacity: chosen.length && !on ? 0.5 : 1 }}>
            <Row style={{ justifyContent: 'space-between' }}>
              <Text style={{ color: on ? C.dark : C.muted, fontWeight: on ? '800' : '600', fontSize: 13, flex: 1 }} numberOfLines={1}>{on ? '✓ ' : ''}{i.label}</Text>
              <Text style={{ fontWeight: '800', color: C.text, marginStart: 8 }}>{i.value}</Text>
            </Row>
            <View style={{ height: 10, backgroundColor: colors.surfaceVariant, borderRadius: 5, overflow: 'hidden', marginTop: 4 }}>
              <View style={{ width: `${i.value ? Math.max(4, (i.value / max) * 100) : 0}%`, height: 10, borderRadius: 5, backgroundColor: i.color || C.primary }} />
            </View>
          </Pressable>
        );
      })}
    </View>
  );
}

/**
 * tiles: the figures to show while nothing is filtered; children: the recent lists, replaced by the matching ones while filtered.
 */
export default function DashboardCharts({ facts, admin, tiles, navigation, canPatients, children }) {
  const { t } = useI18n();
  const [monthly, setMonthly] = useState(false);
  const [filter, setFilter] = useState(emptyFilter());
  const [rows, setRows] = useState(null); // the newest requests behind the filter; null = loading
  const [err, setErr] = useState('');

  // a refresh renumbers the doctors and purposes, so the old choices would point at somebody else
  useEffect(() => { setFilter(emptyFilter()); }, [facts]);

  const times = useMemo(() => timeKeys(facts.today, monthly), [facts, monthly]);
  const inPeriod = useMemo(() => facts.rows.filter((r) => r[1] >= times[0]), [facts, times]);
  const hits = useMemo(() => matching(inPeriod, filter, monthly), [inPeriod, filter, monthly]);
  const counts = useMemo(() => Object.fromEntries(['time', 'status', 'doctor', 'purpose'].map((d) => [d, countBy(matching(inPeriod, filter, monthly, d), d, monthly)])), [inPeriod, filter, monthly]);
  const filtered = isFiltered(filter);
  const ids = filtered ? hits.slice(0, 20).map((r) => r[0]).join(',') : '';

  useEffect(() => {
    let alive = true;
    setErr('');
    if (!ids) { setRows([]); return undefined; }
    setRows(null);
    const timer = setTimeout(() => {
      Dashboard.requests(ids.split(',')).then((r) => alive && setRows(r)).catch((e) => { if (alive) { setRows([]); setErr(friendlyError(e)); } });
    }, 250);
    return () => { alive = false; clearTimeout(timer); };
  }, [ids]);

  const pick = (dim, value) => setFilter((f) => ({ ...f, [dim]: toggle(f[dim], value, true) }));
  const setRange = (m) => { if (m !== monthly) { setMonthly(m); setFilter((f) => ({ ...f, time: [] })); } }; // a day is not a month
  const statusName = (i) => { const id = STATUS_ID[facts.statuses[i]]; return id ? t('status.' + STATUS[id].key) : facts.statuses[i]; };
  const name = { time: (v) => v, status: statusName, doctor: (v) => (facts.doctors[v] || {}).name, purpose: (v) => (facts.purposes[v] || {}).label };
  const chips = Object.keys(name).flatMap((dim) => filter[dim].map((value) => ({ dim, value, label: name[dim](value) })));
  const list = (dim, size) => top(counts[dim], filter[dim], size).map((k) => ({ key: k, label: name[dim](k), value: counts[dim][k] || 0 }));
  const statusItems = ORDER.map((s) => facts.statuses.indexOf(s)).filter((i) => i >= 0)
    .map((i) => ({ key: i, label: statusName(i), value: counts.status[i] || 0, color: STATUS[STATUS_ID[facts.statuses[i]]].color }));

  const by = countBy(hits, 'status');
  const sum = (...names) => names.reduce((n, s) => n + (by[facts.statuses.indexOf(s)] || 0), 0);
  const distinct = (i) => new Set(hits.map((r) => r[i]).filter((v) => v >= 0)).size;
  const seen = {};
  const people = (rows || []).filter((r) => r.patient_id && !seen[r.patient_id] && (seen[r.patient_id] = true));

  return (
    <View style={{ gap: 12 }}>
      {filtered ? (
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12 }}>
          <Stat icon="people" label={t('statPatients')} value={distinct(4)} />
          {admin ? <Stat icon="medkit" label={t('statDoctors')} value={distinct(3)} color="#00897b" /> : null}
          <Stat icon="document-text" label={t('statRequests')} value={hits.length} color="#1e88e5" />
          <Stat icon="hourglass" label={t('statAwaiting')} value={sum('Dispatched')} color="#fb8c00" />
          <Stat icon="time" label={t('dash.progress')} value={sum('Accepted', 'Processing')} color="#43a047" />
          <Stat icon="cube" label={t('dash.ready')} value={sum('Done', 'Delivered')} color="#1b5e20" />
        </View>
      ) : tiles}

      <View accessibilityLiveRegion="polite">
        {filtered ? (
          <>
            <Row style={{ justifyContent: 'space-between' }}>
              <Text style={{ color: C.text, fontWeight: '800' }}>{fill(t('dash.count'), { a: hits.length, b: inPeriod.length })}</Text>
              <Pressable onPress={() => setFilter(emptyFilter())} accessibilityRole="button" style={{ minHeight: 44, justifyContent: 'center', paddingHorizontal: 8 }}>
                <Text style={{ color: C.primary, fontWeight: '800' }}>{t('dash.clear')}</Text>
              </Pressable>
            </Row>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
              {chips.map((c) => (
                <Pressable key={c.dim + c.value} onPress={() => pick(c.dim, c.value)} accessibilityRole="button" accessibilityLabel={fill(t('dash.remove'), { x: c.label })}
                  style={{ flexDirection: 'row', alignItems: 'center', backgroundColor: C.primary, borderRadius: 100, paddingHorizontal: 12, minHeight: 36 }}>
                  <Text style={{ color: '#fff', fontWeight: '700', fontSize: 13, maxWidth: 220 }} numberOfLines={1}>{c.label}</Text>
                  <Ionicons name="close" size={16} color="#fff" style={{ marginStart: 6 }} />
                </Pressable>
              ))}
            </View>
          </>
        ) : <P muted style={{ fontSize: 13 }}>{t('dash.hint')}</P>}
        {facts.truncated ? <P muted style={{ fontSize: 12 }}>{t('dash.truncated')}</P> : null}
      </View>

      <Card>
        <H>{t(admin ? 'dash.time' : 'dash.myTime')}</H>
        <Row style={{ marginTop: 8 }}><Chip label={t('dash.days')} active={!monthly} onPress={() => setRange(false)} /><Chip label={t('dash.months')} active={monthly} onPress={() => setRange(true)} /></Row>
        <TimeGrid keys={times} counts={counts.time} chosen={filter.time} onPick={(k) => pick('time', k)} />
      </Card>
      <Card><H>{t('byStatus')}</H><Bars items={statusItems} chosen={filter.status} onPick={(k) => pick('status', k)} /></Card>
      {admin ? <Card><H>{t('dash.doctors')}</H><Bars items={list('doctor', 6)} chosen={filter.doctor} onPick={(k) => pick('doctor', k)} empty={t('dash.empty')} /></Card> : null}
      {admin ? <Card><H>{t('dash.purposes')}</H><Bars items={list('purpose', 7)} chosen={filter.purpose} onPick={(k) => pick('purpose', k)} empty={t('dash.empty')} /></Card> : null}

      {!filtered ? children : (
        <View style={{ gap: 10 }}>
          <H style={{ marginTop: 4 }}>{t('dash.matching')}</H>
          {err ? <Text style={{ color: C.danger }}>{err}</Text> : null}
          {rows === null ? <P muted>{t('loading')}</P> : !hits.length ? <P muted>{t('dash.noMatch')}</P> : null}
          {(rows || []).map((r) => <RequestRow key={r.id} r={r} admin={admin} navigation={navigation} />)}
          {people.length && canPatients ? <H style={{ marginTop: 4 }}>{t('dash.patients')}</H> : null}
          {canPatients ? people.map((r) => <PatientRow key={r.patient_id} id={r.patient_id} name={r.patient_name} navigation={navigation} />) : null}
        </View>
      )}
    </View>
  );
}

export function RequestRow({ r, admin, navigation }) {
  return (
    <Card onPress={() => navigation.navigate('RequestDetail', { id: r.id })}>
      <Row style={{ justifyContent: 'space-between' }}>
        <Text style={{ color: C.primary, fontWeight: '800', fontSize: 15 }}>{r.rq_num}</Text>
        <StatusChip id={STATUS_ID[r.status] || 1} />
      </Row>
      <Row style={{ marginTop: 8 }}>
        <Ionicons name="person-outline" size={16} color={C.muted} />
        <P muted numberOfLines={1} style={{ marginStart: 6, flex: 1 }}>{r.patient_name}{admin && r.doctor_name ? ' · ' + r.doctor_name : ''}</P>
      </Row>
    </Card>
  );
}

export function PatientRow({ id, name, navigation }) {
  return (
    <Card onPress={() => navigation.navigate('PatientProfile', { id })}>
      <Row><Avatar name={name} size={40} /><Text style={{ marginStart: 12, fontWeight: '700', color: C.text, flex: 1 }} numberOfLines={1}>{name}</Text><Ionicons name="chevron-forward" size={22} color={C.muted} /></Row>
    </Card>
  );
}
