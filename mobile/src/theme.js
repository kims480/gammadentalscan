import { MD3LightTheme } from 'react-native-paper';

// Material Design 3 colour roles generated around the brand green (#138012).
export const colors = {
  primary: '#1a6b1e', onPrimary: '#ffffff', primaryContainer: '#a8f59d', onPrimaryContainer: '#002204',
  secondary: '#526350', onSecondary: '#ffffff', secondaryContainer: '#d5e8d0', onSecondaryContainer: '#101f10',
  tertiary: '#38656a', onTertiary: '#ffffff', tertiaryContainer: '#bcebf0', onTertiaryContainer: '#002023',
  error: '#ba1a1a', onError: '#ffffff', errorContainer: '#ffdad6', onErrorContainer: '#410002',
  background: '#f7fbf2', onBackground: '#191d17', surface: '#f7fbf2', onSurface: '#191d17',
  surfaceVariant: '#dde5d9', onSurfaceVariant: '#414941', outline: '#717970', outlineVariant: '#c1c9be',
  inverseSurface: '#2e312c', inverseOnSurface: '#eff2ea', inversePrimary: '#8dd883',
  elevation: { level0: 'transparent', level1: '#f0f6ec', level2: '#eaf2e6', level3: '#e4eee0', level4: '#e2ecde', level5: '#dde8d9' },
};

export const theme = { ...MD3LightTheme, roundness: 4, colors: { ...MD3LightTheme.colors, ...colors } };

// shared tones used by the status chips / stat tiles
export const tone = {
  blue: ['#d6e6ff', '#00315f'], teal: ['#c2ece6', '#00201d'], orange: ['#ffdcc0', '#2e1500'], green: ['#c9f0c1', '#002204'],
  indigo: ['#dfe0ff', '#00105c'], dark: ['#d0e8cc', '#0a200c'], red: ['#ffdad6', '#410002'], grey: ['#e1e3dd', '#191d17'],
};
