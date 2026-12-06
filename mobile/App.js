import 'react-native-gesture-handler';
import React from 'react';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { PaperProvider } from 'react-native-paper';
import { MaterialCommunityIcons } from '@expo/vector-icons';
import { View } from 'react-native';
import { I18nProvider, useI18n } from './src/i18n';
import { AuthProvider } from './src/auth/AuthContext';
import { NotificationsProvider } from './src/hooks';
import Navigation from './src/navigation';
import { theme } from './src/theme';
import { iconName } from './src/ui/icons';

// Paper icons are Material Design Icons; accept the app's legacy icon names too.
const settings = { icon: (props) => <MaterialCommunityIcons {...props} name={iconName(props.name)} /> };

// Explicit layout direction for the whole app (follows the in-app language only).
function DirectionRoot({ children }) {
  const { isRTL } = useI18n();
  return <View style={{ flex: 1, direction: isRTL ? 'rtl' : 'ltr' }}>{children}</View>;
}

export default function App() {
  return (
    <SafeAreaProvider>
      <PaperProvider theme={theme} settings={settings}>
        <I18nProvider>
          <AuthProvider>
            <NotificationsProvider>
              <StatusBar style="dark" />
              <DirectionRoot><Navigation /></DirectionRoot>
            </NotificationsProvider>
          </AuthProvider>
        </I18nProvider>
      </PaperProvider>
    </SafeAreaProvider>
  );
}
