// Branches: the list from GET /branches, the branch an owner / main-branch admin is looking at, and the
// switcher shown in the top bar. Mirrors resources/js/utils/branches.js + BranchSwitcher.vue of the web dashboard.
//  - owners and main-branch admins (can_switch) choose one branch or "All branches"; the choice is sent as the
//    X-Branch header on every API call (the server ignores it for everybody else);
//  - branch staff (restricted) are locked to their own branch and only see its label.
import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { View, Text, Modal, ScrollView } from 'react-native';
import { TouchableRipple } from 'react-native-paper';
import { useI18n } from './i18n';
import { useAuth } from './auth/AuthContext';
import { Branches, setBranchHeader } from './api/client';
import { getItem, setItem, removeItem } from './storage';
import { C, Ionicons, Button } from './ui';
import { colors } from './theme';

const KEY = 'gds_branch';
const EMPTY = { loaded: false, branches: [], mine: null, main: null, canSwitch: false, restricted: false, canManage: false };
const Ctx = createContext({ ...EMPTY, selected: '', select: () => {}, active: [], defaultBranchId: () => null, nameOf: () => '' });
export const useBranches = () => useContext(Ctx);

export function BranchProvider({ children }) {
  const { booting, user } = useAuth();
  const [ready, setReady] = useState(false);
  const [selected, setSelected] = useState('');
  const [state, setState] = useState(EMPTY);

  // the remembered choice is applied before any screen asks the API for data
  useEffect(() => {
    getItem(KEY).then((v) => {
      if (/^\d+$/.test(v || '')) { setBranchHeader(v); setSelected(v); }
      setReady(true);
    });
  }, []);

  const clear = useCallback(() => { setBranchHeader(null); setSelected(''); removeItem(KEY); }, []);

  useEffect(() => {
    if (!ready || booting) return;
    if (!user) { setState(EMPTY); clear(); return; }
    let alive = true;
    Branches.list().then((d) => {
      if (!alive) return;
      const list = d.branches || [];
      const next = { loaded: true, branches: list, mine: d.mine, main: d.main, canSwitch: !!d.can_switch, restricted: !!d.restricted, canManage: !!d.can_manage };
      setState(next);
      // a remembered branch that no longer exists (or a user who cannot switch) must not hide anything
      setSelected((cur) => {
        if (cur && (!next.canSwitch || !list.some((b) => String(b.id) === String(cur)))) { setBranchHeader(null); removeItem(KEY); return ''; }
        return cur;
      });
    }).catch(() => { /* the app works without branches (old server): no switcher */ });
    return () => { alive = false; };
  }, [ready, booting, user, clear]);

  const select = useCallback((id) => {
    const v = id ? String(id) : '';
    setBranchHeader(v);
    setSelected(v);
    if (v) setItem(KEY, v); else removeItem(KEY);
  }, []);

  const value = useMemo(() => {
    const active = state.branches.filter((b) => b.active);
    return {
      ...state, selected, select, active,
      // the branch new work goes to when nobody chooses: own, else the one being viewed, else main (same rule as the web)
      defaultBranchId: () => Number(state.mine) || Number(selected) || Number(state.main) || null,
      nameOf: (id, lang) => { const b = state.branches.find((x) => Number(x.id) === Number(id)); return b ? ((lang === 'ar' && b.name_ar) || b.name) : ''; },
    };
  }, [state, selected, select]);

  if (!ready) return null;
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

/** Top-bar control: a picker for owners / main admins, a plain label for staff locked to their branch. */
export function BranchButton() {
  const { t, lang } = useI18n();
  const b = useBranches();
  const [open, setOpen] = useState(false);
  if (!b.loaded || b.active.length < 2 || !(b.canSwitch || b.restricted)) return null;
  const cur = b.canSwitch ? b.active.find((x) => String(x.id) === String(b.selected)) : b.active.find((x) => Number(x.id) === Number(b.mine));
  const full = cur ? ((lang === 'ar' && cur.name_ar) || cur.name) : t('branch.all');
  const short = cur ? (cur.code || full) : t('branch.allShort');
  const pill = (
    <View style={{ flexDirection: 'row', alignItems: 'center', backgroundColor: colors.barPill, borderRadius: 100, paddingHorizontal: 10, paddingVertical: 6, maxWidth: 110 }}>
      <Ionicons name="source-branch" size={16} color={colors.onBar} />
      <Text numberOfLines={1} style={{ color: colors.onBar, fontWeight: '800', fontSize: 12, marginStart: 4 }}>{short}</Text>
      {b.canSwitch ? <Ionicons name="menu-down" size={16} color={colors.onBar} /> : null}
    </View>
  );
  if (!b.canSwitch) return <View accessibilityLabel={`${t('branch.yours')}: ${full}`}>{pill}</View>;
  return (
    <>
      <TouchableRipple onPress={() => setOpen(true)} borderless style={{ borderRadius: 100 }} accessibilityRole="button" accessibilityLabel={`${t('branch.title')}: ${full}`}>{pill}</TouchableRipple>
      <Modal visible={open} transparent animationType="fade" onRequestClose={() => setOpen(false)}>
        <View style={{ flex: 1, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'flex-end' }}>
          <View style={{ backgroundColor: C.sheet, borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 16, maxHeight: '80%' }}>
            <Text style={{ fontSize: 18, fontWeight: '800', color: C.dark, marginBottom: 8 }}>{t('branch.title')}</Text>
            <ScrollView>
              {[{ id: '', name: t('branch.all') }, ...b.active].map((x) => {
                const on = String(x.id) === String(b.selected);
                const label = x.id === '' ? x.name : ((lang === 'ar' && x.name_ar) || x.name) + (x.is_main ? ` (${t('branch.main')})` : '');
                return (
                  <TouchableRipple key={String(x.id)} onPress={() => { setOpen(false); if (!on) b.select(x.id); }} style={{ borderRadius: 14 }} accessibilityRole="radio" accessibilityState={{ selected: on }}>
                    <View style={{ flexDirection: 'row', alignItems: 'center', paddingVertical: 14, paddingHorizontal: 8 }}>
                      <Ionicons name={on ? 'radiobox-marked' : 'radiobox-blank'} size={22} color={on ? C.primary : C.muted} />
                      <Text style={{ marginStart: 12, color: C.text, fontSize: 16, fontWeight: on ? '800' : '500', flex: 1 }}>{label}</Text>
                    </View>
                  </TouchableRipple>
                );
              })}
            </ScrollView>
            <Button kind="ghost" title={t('close')} onPress={() => setOpen(false)} />
          </View>
        </View>
      </Modal>
    </>
  );
}
