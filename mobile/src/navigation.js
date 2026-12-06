import React from 'react';
import { View, Text } from 'react-native';
import { NavigationContainer, DefaultTheme } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import { Ionicons } from '@expo/vector-icons';
import { useI18n } from './i18n';
import { useAuth } from './auth/AuthContext';
import { useUnread } from './hooks';
import { tabsFor, can } from './permissions';
import { C, Loading } from './ui';
import { LoginScreen, ForgotScreen, RegisterScreen } from './screens/AuthScreens';
import HomeScreen from './screens/HomeScreen';
import { RequestListScreen, RequestDetailScreen } from './screens/RequestScreens';
import NewRequestScreen from './screens/NewRequestScreen';
import { PatientListScreen, PatientProfileScreen, PatientFormScreen } from './screens/PatientScreens';
import { DoctorListScreen, DoctorDetailScreen, UserListScreen, MessagesScreen } from './screens/AdminScreens';
import { NotificationsScreen, ProfileScreen, MoreScreen } from './screens/AccountScreens';

const Stack = createNativeStackNavigator();
const Tab = createBottomTabNavigator();

const theme = { ...DefaultTheme, colors: { ...DefaultTheme.colors, primary: C.primary, background: C.bg, card: '#fff', text: C.text, border: C.line } };
const headerOpts = { headerStyle: { backgroundColor: C.dark }, headerTintColor: '#fff', headerTitleStyle: { fontWeight: '800' } };

const TAB_ICON = {
  home: ['home', 'home-outline'], requests: ['document-text', 'document-text-outline'], patients: ['people', 'people-outline'],
  notifications: ['notifications', 'notifications-outline'], profile: ['person', 'person-outline'], more: ['menu', 'menu-outline'],
};
const TAB_SCREEN = { home: HomeScreen, requests: RequestListScreen, patients: PatientListScreen, notifications: NotificationsScreen, profile: ProfileScreen, more: MoreScreen };

/** The tab bar is built from the role: each role only gets the tabs its privileges allow. */
function Tabs() {
  const { t } = useI18n();
  const { roles } = useAuth();
  const { unread } = useUnread();
  const tabs = tabsFor(roles);
  return (
    <Tab.Navigator screenOptions={({ route }) => ({
      ...headerOpts,
      tabBarActiveTintColor: C.primary,
      tabBarInactiveTintColor: '#8a9a8a',
      tabBarLabelStyle: { fontSize: 11, fontWeight: '700' },
      tabBarStyle: { height: 62, paddingBottom: 6, paddingTop: 4 },
      tabBarIcon: ({ focused, color, size }) => <Ionicons name={TAB_ICON[route.name][focused ? 0 : 1]} size={size} color={color} />,
    })}>
      {tabs.map((name) => (
        <Tab.Screen key={name} name={name} component={TAB_SCREEN[name]}
          options={{
            title: name === 'requests' && !can(roles, 'requests.allScope') ? t('requests.mine') : t('tab.' + name),
            tabBarBadge: name === 'notifications' && unread > 0 ? (unread > 99 ? '99+' : unread) : undefined,
            headerTitle: name === 'home' ? t('appName') : undefined,
          }} />
      ))}
    </Tab.Navigator>
  );
}

function Guard({ ok, children }) {
  const { t } = useI18n();
  if (ok) return children;
  return <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 24 }}><Text style={{ color: C.muted, textAlign: 'center' }}>{t('err.403')}</Text></View>;
}

export default function Navigation() {
  const { t } = useI18n();
  const { booting, user, roles } = useAuth();
  if (booting) return <Loading />;
  // Every screen is also guarded, so a deep link or stale navigation state cannot show a forbidden view.
  const g = (cap, Comp) => (props) => <Guard ok={can(roles, cap)}><Comp {...props} /></Guard>;
  return (
    <NavigationContainer theme={theme}>
      {!user ? (
        <Stack.Navigator screenOptions={{ headerShown: false }}>
          <Stack.Screen name="Login" component={LoginScreen} />
          <Stack.Screen name="Forgot" component={ForgotScreen} />
          <Stack.Screen name="Register" component={RegisterScreen} />
        </Stack.Navigator>
      ) : (
        <Stack.Navigator screenOptions={headerOpts}>
          <Stack.Screen name="Main" component={Tabs} options={{ headerShown: false }} />
          <Stack.Screen name="RequestDetail" component={g('requests.view', RequestDetailScreen)} options={{ title: t('requests.title') }} />
          <Stack.Screen name="NewRequest" component={g('requests.create', NewRequestScreen)} options={{ title: t('newRequest') }} />
          <Stack.Screen name="PatientProfile" component={g('patients.view', PatientProfileScreen)} options={{ title: t('patients.title') }} />
          <Stack.Screen name="PatientForm" component={g('patients.edit', PatientFormScreen)} options={{ title: t('addPatient') }} />
          <Stack.Screen name="Doctors" component={g('doctors.view', DoctorListScreen)} options={{ title: t('doctors.title') }} />
          <Stack.Screen name="DoctorDetail" component={g('doctors.view', DoctorDetailScreen)} options={{ title: t('doctors.title') }} />
          <Stack.Screen name="Users" component={g('users.view', UserListScreen)} options={{ title: t('users.title') }} />
          <Stack.Screen name="Messages" component={g('messages', MessagesScreen)} options={{ title: t('more.messages') }} />
          <Stack.Screen name="Profile" component={ProfileScreen} options={{ title: t('profile.title') }} />
        </Stack.Navigator>
      )}
    </NavigationContainer>
  );
}
