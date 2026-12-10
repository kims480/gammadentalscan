import { MD3LightTheme, MD3DarkTheme } from 'react-native-paper';

// Same two themes as the web dashboard: light = green, dark = red on charcoal.
// `colors`, `tone`, `theme` are mutable singletons: applyMode() rewrites them in place and the app
// is remounted (key = mode in App.js), so screens that read them while rendering pick up the change.
const LIGHT = {
  primary: '#10762f', onPrimary: '#ffffff', primaryContainer: '#c9f0c1', onPrimaryContainer: '#002204',
  secondary: '#526350', onSecondary: '#ffffff', secondaryContainer: '#d5e8d0', onSecondaryContainer: '#101f10',
  tertiary: '#38656a', onTertiary: '#ffffff', tertiaryContainer: '#bcebf0', onTertiaryContainer: '#002023',
  error: '#ba1a1a', onError: '#ffffff', errorContainer: '#ffdad6', onErrorContainer: '#410002',
  background: '#f6faf8', onBackground: '#0f1c15', surface: '#ffffff', onSurface: '#0f1c15',
  surfaceVariant: '#e1e9e4', onSurfaceVariant: '#55655b', outline: '#717970', outlineVariant: '#e1e9e4',
  inverseSurface: '#2e312c', inverseOnSurface: '#eff2ea', inversePrimary: '#8dd883',
  elevation: { level0: 'transparent', level1: '#f0f6ec', level2: '#eaf2e6', level3: '#e4eee0', level4: '#e2ecde', level5: '#dde8d9' },
  // extras used by the app
  heading: '#0b3d12', accent: '#27a53f', soft: '#e9f6ec', card: '#ffffff', field: '#f5f8f7', warn: '#b25e00', info: '#1565c0',
  bar: ['#0a4a27', '#0d6a35'], hero: ['#042d17', '#0a4a27', '#2f9a35'], onBar: '#ffffff',
};
const DARK = {
  primary: '#c71f2d', onPrimary: '#ffffff', primaryContainer: '#451a23', onPrimaryContainer: '#ffd9dc',
  secondary: '#a4a9b6', onSecondary: '#101116', secondaryContainer: '#2c151b', onSecondaryContainer: '#ffd9dc',
  tertiary: '#e8404c', onTertiary: '#ffffff', tertiaryContainer: '#3a1a20', onTertiaryContainer: '#ffd9dc',
  error: '#ff6b6b', onError: '#3b0000', errorContainer: '#5c1a1a', onErrorContainer: '#ffdad6',
  background: '#101116', onBackground: '#eef0f4', surface: '#191b22', onSurface: '#eef0f4',
  surfaceVariant: '#20232c', onSurfaceVariant: '#a4a9b6', outline: '#3a3e4a', outlineVariant: '#2d303a',
  inverseSurface: '#eef0f4', inverseOnSurface: '#191b22', inversePrimary: '#e8404c',
  elevation: { level0: 'transparent', level1: '#1d1f27', level2: '#20232c', level3: '#252832', level4: '#272a34', level5: '#2b2e39' },
  heading: '#eef0f4', accent: '#e8404c', soft: '#2c151b', card: '#191b22', field: '#1d1f27', warn: '#ffb35c', info: '#7ab8ff',
  bar: ['#121217', '#121217'], hero: ['#17090d', '#4a0d16', '#b51c2a'], onBar: '#ffffff',
};
const TONES = {
  light: {
    blue: ['#d6e6ff', '#00315f'], teal: ['#c2ece6', '#00201d'], orange: ['#ffdcc0', '#2e1500'], green: ['#c9f0c1', '#002204'],
    indigo: ['#dfe0ff', '#00105c'], dark: ['#d0e8cc', '#0a200c'], red: ['#ffdad6', '#410002'], grey: ['#e1e3dd', '#191d17'],
  },
  dark: {
    blue: ['#16304f', '#cfe3ff'], teal: ['#12373a', '#c2ece6'], orange: ['#4a2c10', '#ffdcc0'], green: ['#16361d', '#c9f0c1'],
    indigo: ['#25274d', '#dfe0ff'], dark: ['#2c151b', '#ffd9dc'], red: ['#4a1a1f', '#ffdad6'], grey: ['#2a2d36', '#e1e3dd'],
  },
};

export const colors = { ...LIGHT };
export const tone = { ...TONES.light };
export const theme = { ...MD3LightTheme, roundness: 4, colors: { ...MD3LightTheme.colors, ...LIGHT } };

let mode = 'light';
const listeners = [];
export const onModeApplied = (fn) => listeners.push(fn);
export const currentMode = () => mode;
export const isDark = () => mode === 'dark';

/** Rewrites the palette singletons in place. Call before rendering with the new mode. */
export function applyMode(next) {
  mode = next === 'dark' ? 'dark' : 'light';
  const pal = mode === 'dark' ? DARK : LIGHT;
  const base = mode === 'dark' ? MD3DarkTheme : MD3LightTheme;
  Object.assign(colors, pal);
  Object.assign(tone, TONES[mode]);
  theme.dark = mode === 'dark';
  Object.keys(theme).forEach((k) => { if (k !== 'colors' && k !== 'dark' && k !== 'roundness' && base[k] !== undefined) theme[k] = base[k]; });
  theme.colors = { ...base.colors, ...pal };
  listeners.forEach((fn) => fn());
}
