import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { Platform } from 'react-native';
import { getItem, setItem } from './storage';
import { applyMode, currentMode, knownMode, MODES } from './theme';

const KEY = 'gds_theme';
const Ctx = createContext({ mode: 'light', dark: false, next: 'dark', setMode: () => {}, toggle: () => {} });
export const useThemeMode = () => useContext(Ctx);

/** Light (green) / dark (red) / liquid glass like the web dashboard. The choice is remembered on the device. */
export function ThemeProvider({ children }) {
  const [mode, setModeState] = useState(null);
  useEffect(() => {
    getItem(KEY).then((m) => {
      const v = knownMode(m);
      applyMode(v);
      setModeState(v);
    });
  }, []);
  const setMode = useCallback((m) => { applyMode(m); setModeState(m); setItem(KEY, m); }, []);
  const value = useMemo(() => ({ mode: mode || 'light', dark: mode === 'dark', setMode, next: MODES[(MODES.indexOf(mode || 'light') + 1) % MODES.length], toggle: () => setMode(MODES[(MODES.indexOf(currentMode()) + 1) % MODES.length]) }), [mode, setMode]);
  useEffect(() => {
    if (Platform.OS === 'web' && typeof document !== 'undefined' && mode) document.documentElement.setAttribute('data-theme', mode);
  }, [mode]);
  if (!mode) return null;
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

/** Re-mounts everything below when the theme flips so screens read the new palette. */
export function ThemeBoundary({ children }) {
  const { mode } = useThemeMode();
  return <React.Fragment key={mode}>{children}</React.Fragment>;
}
