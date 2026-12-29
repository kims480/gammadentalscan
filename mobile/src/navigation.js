import React from 'react';
import { View, Text, Image } from 'react-native';
import { NavigationContainer, DefaultTheme } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import { Appbar, BottomNavigation } from 'react-native-paper';
import { CommonActions } from '@react-navigation/native';
import { useI18n } from './i18n';
import { useAuth } from './auth/AuthContext';
import { useUnread } from './hooks';
import { tabsFor, can } from './permissions';
import { C, Loading, IconBadge, AnimatedLogo, Page, withPage, EdgeTop, EdgeBottom } from './ui';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons, iconName } from './ui/icons';
import { colors, isDark, isGlass } from './theme';
import { LoginScreen, ForgotScreen, RegisterScreen } from './screens/AuthScreens';
import HomeScreen from './screens/HomeScreen';
import { RequestListScreen, RequestDetailScreen } from './screens/RequestScreens';
import NewRequestScreen from './screens/NewRequestScreen';
import { PatientListScreen, PatientProfileScreen, PatientFormScreen } from './screens/PatientScreens';
import { UserListScreen, MessagesScreen } from './screens/AdminScreens';
import { DoctorListScreen, DoctorDetailScreen, DoctorFormScreen } from './screens/DoctorScreens';
import ScanRoomScreen from './screens/ScanRoomScreen';
import { BranchButton, useBranches } from './branch';
import { BillingListScreen, BillingDetailScreen } from './screens/BillingScreens';
import { InsuranceListScreen, InsuranceDetailScreen, InsuranceFormScreen, ClaimDetailScreen } from './screens/InsuranceScreens';
import { QueueScreen } from './screens/QueueScreens';
import { LoyaltyScreen } from './screens/LoyaltyScreens';
import { OffersScreen, ServicesScreen } from './screens/ContentScreens';
import { PackagesScreen } from './screens/PackagesScreen';
import { NotificationsScreen, ProfileScreen, MoreScreen } from './screens/AccountScreens';

const Stack = createNativeStackNavigator();
const Tab = createBottomTabNavigator();

const makeNavTheme = () => ({ ...DefaultTheme, dark: isDark(), colors: { ...DefaultTheme.colors, primary: C.primary, background: colors.background, card: colors.surface, text: C.text, border: 'transparent' } });

const TAB_ICON = {
  home: ['home', 'home-outline'], requests: ['document-text', 'document-text-outline'], patients: ['people', 'people-outline'],
  notifications: ['notifications', 'notifications-outline'], scanroom: ['scan', 'scan'], billing: ['receipt', 'receipt-outline'], profile: ['person', 'person-outline'], more: ['menu', 'menu-outline'],
};
const TAB_SCREEN = { home: withPage(HomeScreen), requests: withPage(RequestListScreen), patients: withPage(PatientListScreen), notifications: withPage(NotificationsScreen), scanroom: withPage(ScanRoomScreen), billing: withPage(BillingListScreen), profile: withPage(ProfileScreen), more: withPage(MoreScreen) };
const LoyaltyPage = withPage(LoyaltyScreen);

/** The bar itself: full width colour, or a clear panel floating over the page colour in the glass theme. */
function BarShell({ children }) {
  const insets = useSafeAreaInsets();
  if (!isGlass()) return <LinearGradient colors={colors.bar} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>{children}</LinearGradient>;
  return (
    <EdgeTop style={{ paddingTop: insets.top + 6, paddingHorizontal: 8, paddingBottom: 6 }}>
      <LinearGradient colors={colors.glassFill} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={{ borderRadius: 22, borderWidth: 1, borderColor: colors.glassLine, overflow: 'hidden' }}>{children}</LinearGradient>
    </EdgeTop>
  );
}

/** Material 3 top app bar: logo on Home, titles elsewhere, back arrow on pushed screens. */
function TopBar({ navigation, route, options, back }) {
  const logo = route.name === 'home';
  const on = colors.onBar;
  // the branch switcher / label sits in the bar of the main tabs and of the branch-aware screens
  const branchBar = !!TAB_SCREEN[route.name] || route.name === 'Queue' || route.name === 'ScanRoom';
  return (
    <BarShell>
      <Appbar.Header mode="center-aligned" elevated={false} style={{ backgroundColor: 'transparent' }} statusBarHeight={isGlass() ? 0 : undefined}>
        {back ? <Appbar.BackAction onPress={navigation.goBack} color={on} /> : branchBar ? <View style={{ width: 88 }} /> : null}
        {logo ? (
          <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center' }}>
            <AnimatedLogo width={112} tone={isGlass() ? 'dark' : 'light'} />
          </View>
        ) : <Appbar.Content title={options.title || route.name} titleStyle={{ fontWeight: '800', color: on, fontSize: 20 }} />}
        {branchBar ? <View style={{ width: 88, alignItems: 'flex-end', paddingEnd: 8 }}><BranchButton /></View> : back ? <View style={{ width: 48 }} /> : null}
      </Appbar.Header>
    </BarShell>
  );
}

function TabShell({ children, bottom }) {
  if (!isGlass()) return children;
  return (
    <EdgeBottom style={{ paddingHorizontal: 8, paddingTop: 4, paddingBottom: bottom + 8 }}>
      <LinearGradient colors={colors.glassFill} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={{ borderRadius: 26, borderWidth: 1, borderColor: colors.glassLine, overflow: 'hidden' }}>{children}</LinearGradient>
    </EdgeBottom>
  );
}

/** The tab bar is built from the role: each role only gets the tabs its privileges allow. */
function Tabs() {
  const { t } = useI18n();
  const { roles } = useAuth();
  const { unread } = useUnread();
  const tabs = tabsFor(roles);
  return (
    <Tab.Navigator
      screenOptions={{ header: (p) => <TopBar {...p} />, lazy: true }}
      tabBar={({ navigation, state, descriptors, insets }) => <TabShell bottom={insets.bottom}>{(
        <BottomNavigation.Bar
          navigationState={state}
          safeAreaInsets={isGlass() ? { ...insets, bottom: 0 } : insets}
          style={{ backgroundColor: isGlass() ? 'transparent' : colors.elevation.level2 }}
          activeIndicatorStyle={{ backgroundColor: colors.secondaryContainer }}
          onTabPress={({ route, preventDefault }) => {
            const e = navigation.emit({ type: 'tabPress', target: route.key, canPreventDefault: true });
            if (e.defaultPrevented) preventDefault();
            else navigation.dispatch({ ...CommonActions.navigate(route.name, route.params), target: state.key });
          }}
          renderIcon={({ route, focused, color }) => {
            const badge = route.name === 'notifications' && unread > 0;
            return <Ionicons name={TAB_ICON[route.name][focused ? 0 : 1]} size={24} color={color} />;
          }}
          getBadge={({ route }) => (route.name === 'notifications' && unread > 0 ? unread : false)}
          getLabelText={({ route }) => descriptors[route.key].options.tabBarLabel}
        />
      )}</TabShell>}
    >
      {tabs.map((name) => (
        <Tab.Screen key={name} name={name} component={TAB_SCREEN[name]}
          options={{ title: name === 'requests' && !can(roles, 'requests.allScope') ? t('requests.mine') : t('tab.' + name),
            tabBarLabel: name === 'requests' && !can(roles, 'requests.allScope') ? t('requests.mine') : t('tab.' + name) }} />
      ))}
    </Tab.Navigator>
  );
}

function Guard({ ok, children }) {
  const { t } = useI18n();
  if (ok) return children;
  return <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 24, gap: 12, backgroundColor: C.bg }}>
    <IconBadge icon="close-circle" size={80} bg={colors.errorContainer} fg={colors.onErrorContainer} />
    <Text style={{ color: C.muted, textAlign: 'center' }}>{t('err.403')}</Text>
  </View>;
}

export default function Navigation() {
  const { t } = useI18n();
  const { booting, user, roles } = useAuth();
  const { selected: branchKey } = useBranches();
  if (booting) return <Loading />;
  // Every screen is also guarded, so a deep link or stale navigation state cannot show a forbidden view.
  const g = (cap, Comp) => (props) => <Page><Guard ok={can(roles, cap)}><Comp {...props} /></Guard></Page>;
  return (
    // changing the branch starts the screens afresh (every list is limited by the branch), like the web reload
    <NavigationContainer key={'branch-' + branchKey} theme={makeNavTheme()}>
      {!user ? (
        <Stack.Navigator screenOptions={{ headerShown: false, animation: 'fade_from_bottom' }}>
          <Stack.Screen name="Login" component={LoginScreen} />
          <Stack.Screen name="Forgot" component={ForgotScreen} />
          <Stack.Screen name="Register" component={RegisterScreen} />
        </Stack.Navigator>
      ) : (
        <Stack.Navigator screenOptions={{ header: (p) => <TopBar {...p} />, animation: 'slide_from_right' }}>
          <Stack.Screen name="Main" component={Tabs} options={{ headerShown: false }} />
          <Stack.Screen name="RequestDetail" component={g('requests.view', RequestDetailScreen)} options={{ title: t('requests.title') }} />
          <Stack.Screen name="NewRequest" component={g('requests.create', NewRequestScreen)} options={{ title: t('newRequest') }} />
          <Stack.Screen name="PatientProfile" component={g('patients.view', PatientProfileScreen)} options={{ title: t('patients.title') }} />
          <Stack.Screen name="PatientForm" component={g('patients.edit', PatientFormScreen)} options={{ title: t('addPatient') }} />
          <Stack.Screen name="Doctors" component={g('doctors.view', DoctorListScreen)} options={{ title: t('doctors.title') }} />
          <Stack.Screen name="DoctorDetail" component={g('doctors.view', DoctorDetailScreen)} options={{ title: t('doctors.title') }} />
          <Stack.Screen name="DoctorForm" component={g('doctors.manage', DoctorFormScreen)} options={{ title: t('doc.new') }} />
          <Stack.Screen name="ScanRoom" component={g('scanroom', ScanRoomScreen)} options={{ title: t('title.scanroom') }} />
          <Stack.Screen name="Users" component={g('users.view', UserListScreen)} options={{ title: t('users.title') }} />
          <Stack.Screen name="Messages" component={g('messages', MessagesScreen)} options={{ title: t('more.messages') }} />
          <Stack.Screen name="Billing" component={g('billing', BillingListScreen)} options={{ title: t('title.billing') }} />
          <Stack.Screen name="BillingDetail" component={g('billing', BillingDetailScreen)} options={{ title: t('title.billing') }} />
          <Stack.Screen name="Insurance" component={g('billing', InsuranceListScreen)} options={{ title: t('title.insurance') }} />
          <Stack.Screen name="InsuranceDetail" component={g('billing', InsuranceDetailScreen)} options={{ title: t('title.insurance') }} />
          <Stack.Screen name="InsuranceForm" component={g('billing.manage', InsuranceFormScreen)} options={{ title: t('title.insurance') }} />
          <Stack.Screen name="ClaimDetail" component={g('billing', ClaimDetailScreen)} options={{ title: t('title.insurance') }} />
          <Stack.Screen name="Queue" component={g('queue', QueueScreen)} options={{ title: t('title.queue') }} />
          <Stack.Screen name="Loyalty" component={LoyaltyPage} options={{ title: t('title.loyalty') }} />
          <Stack.Screen name="Offers" component={g('content', OffersScreen)} options={{ title: t('title.offers') }} />
          <Stack.Screen name="Services" component={g('content', ServicesScreen)} options={{ title: t('title.services') }} />
          <Stack.Screen name="Packages" component={g('content', PackagesScreen)} options={{ title: t('pkg.title') }} />
          <Stack.Screen name="Profile" component={TAB_SCREEN.profile} options={{ title: t('profile.title') }} />
        </Stack.Navigator>
      )}
    </NavigationContainer>
  );
}
