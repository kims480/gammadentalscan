import 'react-native-gesture-handler';
import React from 'react';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { PaperProvider } from 'react-native-paper';
import { MaterialCommunityIcons } from '@expo/vector-icons';
import { View, Image } from 'react-native';
import { I18nProvider, useI18n } from './src/i18n';
import { AuthProvider } from './src/auth/AuthContext';
import { NotificationsProvider } from './src/hooks';
import { BranchProvider } from './src/branch';
import Navigation from './src/navigation';
import { theme, colors } from './src/theme';
import { ThemeProvider, ThemeBoundary, useThemeMode } from './src/themeContext';
import { iconName } from './src/ui/icons';

// Paper icons are Material Design Icons; accept the app's legacy icon names too.
const settings = { icon: (props) => <MaterialCommunityIcons {...props} name={iconName(props.name)} /> };

const TOOTH = { light: require('./assets/theme/tooth-light.webp'), glass: require('./assets/theme/tooth-light.webp'), dark: require('./assets/theme/tooth-dark.webp') };

// Explicit layout direction for the whole app (follows the in-app language only).
// The tooth sits fixed in the end corner of every screen, like the web dashboard's background artwork.
function DirectionRoot({ children }) {
  const { isRTL } = useI18n();
  const { mode } = useThemeMode();
  return (
    <View style={{ flex: 1, backgroundColor: colors.background, direction: isRTL ? 'rtl' : 'ltr' }}>
      {children}
      {/* Image ignores pointerEvents on Android, so the wrapper is what lets taps reach the buttons underneath. */}
      <View pointerEvents="none" style={{ position: 'absolute', bottom: 70, end: -18 }}>
        <Image source={TOOTH[mode]} resizeMode="contain" style={{ width: 150, height: 190, opacity: mode === 'dark' ? 0.16 : 0.11 }} />
      </View>
    </View>
  );
}

function Themed({ children }) {
  const { mode } = useThemeMode();
  return (
    <PaperProvider theme={{ ...theme, colors: { ...theme.colors } }} settings={settings}>
      <StatusBar style={mode === 'dark' ? 'light' : 'dark'} />
      {children}
    </PaperProvider>
  );
}

export default function App() {
  return (
    <SafeAreaProvider>
      <ThemeProvider>
        <Themed>
          <I18nProvider>
            <AuthProvider>
              <BranchProvider>
                <NotificationsProvider>
                  <ThemeBoundary>
                    <DirectionRoot><Navigation /></DirectionRoot>
                  </ThemeBoundary>
                </NotificationsProvider>
              </BranchProvider>
            </AuthProvider>
          </I18nProvider>
        </Themed>
      </ThemeProvider>
    </SafeAreaProvider>
  );
}
