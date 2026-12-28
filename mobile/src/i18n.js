import React, { createContext, useContext, useEffect, useMemo, useState, useCallback } from 'react';
import { Alert, BackHandler, I18nManager, Platform } from 'react-native';
import { getItem, setItem } from './storage';
import { EXTRA_EN, EXTRA_AR } from './locale';

const EN = {
  appName: 'Gamma Dental Scan',
  tagline: 'Dental & maxillofacial radiology',
  // generic
  save: 'Save', cancel: 'Cancel', delete: 'Delete', edit: 'Edit', retry: 'Try again', search: 'Search',
  loading: 'Loading…', yes: 'Yes', no: 'No', close: 'Close', done: 'Done', all: 'All', none: 'None',
  more: 'More', optional: 'optional', required: 'Required', noResults: 'Nothing found', refresh: 'Refresh',
  confirm: 'Are you sure?', saved: 'Saved', openWeb: 'Open on the web dashboard',
  // auth
  login: 'Sign in', email: 'Email', password: 'Password', showPassword: 'Show password', hidePassword: 'Hide password',
  forgot: 'Forgot password?', register: 'Create a doctor account', haveAccount: 'Already have an account? Sign in',
  welcomeBack: 'Welcome back', logout: 'Sign out', confirmPassword: 'Confirm password', name: 'Full name', phone: 'Phone',
  forgotTitle: 'Reset your password', forgotHint: 'Enter your email and we will send you a reset link.',
  forgotSent: 'If an account exists for this email, a reset link has been sent.', sendLink: 'Send reset link',
  registerTitle: 'Create your account', registered: 'Account created. You can sign in now.',
  // roles
  'role.SUPER_ADMIN': 'Super admin', 'role.DEVELOPER': 'Developer', 'role.ADMIN': 'Admin', 'role.DOCTOR': 'Doctor', 'role.USER': 'User',
  // tabs
  'tab.home': 'Home', 'tab.requests': 'Requests', 'tab.patients': 'Patients', 'tab.notifications': 'Alerts', 'tab.profile': 'Profile', 'tab.more': 'More',
  // more
  'more.newRequest': 'New scan request', 'more.addPatient': 'Add patient', 'more.doctors': 'Doctors', 'more.users': 'Users & access',
  'more.messages': 'Messages', 'more.storage': 'Results storage (web)', 'more.profile': 'My profile',
  language: 'Language', arabic: 'العربية', english: 'English', restartRtl: 'Please close and reopen the app to apply the layout direction.',
  // home
  greeting: 'Hello', quickActions: 'Quick actions', recentRequests: 'Recent requests', recentPatients: 'Recent patients',
  statPatients: 'Patients', statDoctors: 'Doctors', statRequests: 'Requests', statAwaiting: 'Awaiting action', statMonth: 'This month', statDelivered: 'Delivered', statUsers: 'Users',
  byStatus: 'Requests by status', userHome: 'Your account is active. Ask the Gamma team to add you as a doctor to send scan requests.',
  // requests
  'requests.title': 'Requests', 'requests.mine': 'My cases', rqNum: 'Request no.', patient: 'Patient', doctor: 'Doctor', created: 'Created',
  status: 'Status', purposes: 'Purpose', imaging2d: '2D imaging', imaging3d: '3D imaging (teeth)', printing: '3D printing', photography: 'Photography',
  delivery: 'Delivery', history: 'History', results: 'Results', contact: 'Contact', changeStatus: 'Change status', cancelRequest: 'Cancel request',
  statusChanged: 'Status updated', noRequests: 'No requests yet', searchRequests: 'Search by request no., patient or doctor',
  'status.dispatched': 'Dispatched', 'status.accepted': 'Accepted', 'status.processing': 'Processing', 'status.done': 'Done',
  'status.delivered': 'Delivered', 'status.rejected': 'Rejected', 'status.canceled': 'Canceled',
  'action.dispatched': 'Reopen', 'action.accepted': 'Accept', 'action.processing': 'Start processing', 'action.done': 'Mark done',
  'action.delivered': 'Mark delivered', 'action.rejected': 'Reject', 'action.canceled': 'Cancel',
  // new request
  newRequest: 'New scan request', step: 'Step', next: 'Next', back: 'Back', submit: 'Send request', pickPatient: 'Choose a patient', pickDoctor: 'Choose the doctor',
  otherPurpose: 'Other purpose (optional)', requestSent: 'Request sent', needPatient: 'Please choose a patient first.', needDoctor: 'Please choose a doctor.',
  needScan: 'Choose at least one purpose or scan.', teeth: 'Teeth', quadrant: 'Quadrant', summary: 'Summary', softCopy: 'Soft copy', hardCopy: 'Hard copy', cloudLink: 'Cloud link',
  // patients
  'patients.title': 'Patients', addPatient: 'Add patient', editPatient: 'Edit patient', nameEn: 'Name (English)', nameAr: 'Name (Arabic)', gender: 'Gender',
  male: 'Male', female: 'Female', dob: 'Date of birth (YYYY-MM-DD)', whatsapp: 'WhatsApp', documents: 'Documents', addDocument: 'Add document',
  takePhoto: 'Take photo', chooseImage: 'Choose image', chooseFile: 'Choose file', docType: 'Type', noDocuments: 'No documents yet',
  deletePatient: 'Delete patient', needArabicName: 'Write the patient\'s name in Arabic letters. It is required.', noArabicName: 'Arabic name missing. Edit the patient to add it.',
  doctorNotes: 'Doctor\'s notes', doctorNotesHint: 'Anything the scan team should know about this case', doctorProfileNotes: 'Notes kept on this doctor', referredBy: 'Referring doctor', uploading: 'Uploading…', uploaded: 'Document added',
  // doctors / users
  'doctors.title': 'Doctors', 'users.title': 'Users & access', active: 'Active', inactive: 'Inactive', roles: 'Roles', totalRequests: 'Total requests',
  // notifications
  'notifications.title': 'Notifications', markAllRead: 'Mark all as read', deleteRead: 'Delete read', noNotifications: 'You are all caught up',
  // profile
  'profile.title': 'My profile', changePassword: 'Change password', currentPassword: 'Current password', newPassword: 'New password',
  passwordChanged: 'Password changed', account: 'Account', preferences: 'Preferences', roleLabel: 'Role',
  // errors
  'err.generic': 'Something went wrong. Please try again.', 'err.network': "We couldn't reach the server. Check your internet connection and try again.",
  'err.timeout': 'The server took too long to answer. Please try again.', 'err.401': 'Your session has ended. Please sign in again.',
  'err.403': "You don't have permission to do this.", 'err.404': "We couldn't find what you were looking for.",
  'err.422': 'Some of the information is not valid. Please check it and try again.', 'err.429': 'Too many attempts. Please wait a moment and try again.',
  'err.5xx': 'Something went wrong on our side. Please try again in a moment.', 'err.badLogin': 'The email or password is not correct.',
  'err.inactive': 'This account is not active. Please contact the Gamma team.',
};

const AR = {
  appName: 'جاما لأشعة الأسنان', tagline: 'أشعة الوجه والفكين والأسنان',
  save: 'حفظ', cancel: 'إلغاء', delete: 'حذف', edit: 'تعديل', retry: 'إعادة المحاولة', search: 'بحث',
  loading: 'جارٍ التحميل…', yes: 'نعم', no: 'لا', close: 'إغلاق', done: 'تم', all: 'الكل', none: 'لا شيء',
  more: 'المزيد', optional: 'اختياري', required: 'مطلوب', noResults: 'لا توجد نتائج', refresh: 'تحديث',
  confirm: 'هل أنت متأكد؟', saved: 'تم الحفظ', openWeb: 'فتح في لوحة التحكم على الويب',
  login: 'تسجيل الدخول', email: 'البريد الإلكتروني', password: 'كلمة المرور', showPassword: 'إظهار كلمة المرور', hidePassword: 'إخفاء كلمة المرور',
  forgot: 'نسيت كلمة المرور؟', register: 'إنشاء حساب طبيب', haveAccount: 'لديك حساب؟ سجّل الدخول',
  welcomeBack: 'مرحباً بعودتك', logout: 'تسجيل الخروج', confirmPassword: 'تأكيد كلمة المرور', name: 'الاسم الكامل', phone: 'الهاتف',
  forgotTitle: 'استعادة كلمة المرور', forgotHint: 'أدخل بريدك الإلكتروني وسنرسل لك رابط الاستعادة.',
  forgotSent: 'إذا كان هناك حساب بهذا البريد، فقد تم إرسال رابط الاستعادة.', sendLink: 'إرسال الرابط',
  registerTitle: 'إنشاء حسابك', registered: 'تم إنشاء الحساب. يمكنك تسجيل الدخول الآن.',
  'role.SUPER_ADMIN': 'مدير عام', 'role.DEVELOPER': 'مطوّر', 'role.ADMIN': 'مدير', 'role.DOCTOR': 'طبيب', 'role.USER': 'مستخدم',
  'tab.home': 'الرئيسية', 'tab.requests': 'الطلبات', 'tab.patients': 'المرضى', 'tab.notifications': 'التنبيهات', 'tab.profile': 'حسابي', 'tab.more': 'المزيد',
  'more.newRequest': 'طلب أشعة جديد', 'more.addPatient': 'إضافة مريض', 'more.doctors': 'الأطباء', 'more.users': 'المستخدمون والصلاحيات',
  'more.messages': 'الرسائل', 'more.storage': 'تخزين النتائج (ويب)', 'more.profile': 'ملفي الشخصي',
  language: 'اللغة', arabic: 'العربية', english: 'English', restartRtl: 'يرجى إغلاق التطبيق وفتحه مجدداً لتطبيق اتجاه الشاشة.',
  greeting: 'مرحباً', quickActions: 'إجراءات سريعة', recentRequests: 'أحدث الطلبات', recentPatients: 'أحدث المرضى',
  statPatients: 'المرضى', statDoctors: 'الأطباء', statRequests: 'الطلبات', statAwaiting: 'بانتظار إجراء', statMonth: 'هذا الشهر', statDelivered: 'تم التسليم', statUsers: 'المستخدمون',
  byStatus: 'الطلبات حسب الحالة', userHome: 'حسابك مفعّل. اطلب من فريق جاما إضافتك كطبيب لإرسال طلبات الأشعة.',
  'requests.title': 'الطلبات', 'requests.mine': 'حالاتي', rqNum: 'رقم الطلب', patient: 'المريض', doctor: 'الطبيب', created: 'تاريخ الإنشاء',
  status: 'الحالة', purposes: 'الغرض', imaging2d: 'تصوير ثنائي الأبعاد', imaging3d: 'تصوير ثلاثي الأبعاد (الأسنان)', printing: 'طباعة ثلاثية الأبعاد', photography: 'التصوير الفوتوغرافي',
  delivery: 'طريقة التسليم', history: 'السجل', results: 'النتائج', contact: 'التواصل', changeStatus: 'تغيير الحالة', cancelRequest: 'إلغاء الطلب',
  statusChanged: 'تم تحديث الحالة', noRequests: 'لا توجد طلبات بعد', searchRequests: 'ابحث برقم الطلب أو المريض أو الطبيب',
  'status.dispatched': 'تم الإرسال', 'status.accepted': 'مقبول', 'status.processing': 'قيد المعالجة', 'status.done': 'مكتمل',
  'status.delivered': 'تم التسليم', 'status.rejected': 'مرفوض', 'status.canceled': 'ملغي',
  'action.dispatched': 'إعادة فتح', 'action.accepted': 'قبول', 'action.processing': 'بدء المعالجة', 'action.done': 'تحديد كمكتمل',
  'action.delivered': 'تحديد كتم التسليم', 'action.rejected': 'رفض', 'action.canceled': 'إلغاء',
  newRequest: 'طلب أشعة جديد', step: 'الخطوة', next: 'التالي', back: 'السابق', submit: 'إرسال الطلب', pickPatient: 'اختر المريض', pickDoctor: 'اختر الطبيب',
  otherPurpose: 'غرض آخر (اختياري)', requestSent: 'تم إرسال الطلب', needPatient: 'يرجى اختيار المريض أولاً.', needDoctor: 'يرجى اختيار الطبيب.',
  needScan: 'اختر غرضاً أو أشعة واحدة على الأقل.', teeth: 'الأسنان', quadrant: 'الربع', summary: 'الملخص', softCopy: 'نسخة رقمية', hardCopy: 'نسخة مطبوعة', cloudLink: 'رابط سحابي',
  'patients.title': 'المرضى', addPatient: 'إضافة مريض', editPatient: 'تعديل المريض', nameEn: 'الاسم (إنجليزي)', nameAr: 'الاسم (عربي)', gender: 'الجنس',
  male: 'ذكر', female: 'أنثى', dob: 'تاريخ الميلاد (YYYY-MM-DD)', whatsapp: 'واتساب', documents: 'المستندات', addDocument: 'إضافة مستند',
  takePhoto: 'التقاط صورة', chooseImage: 'اختيار صورة', chooseFile: 'اختيار ملف', docType: 'النوع', noDocuments: 'لا توجد مستندات بعد',
  deletePatient: 'حذف المريض', needArabicName: 'اكتب اسم المريض بحروف عربية، فهو مطلوب.', noArabicName: 'الاسم بالعربية غير مسجل. عدّل بيانات المريض لإضافته.',
  doctorNotes: 'ملاحظات الطبيب', doctorNotesHint: 'أي شيء يجب أن يعرفه فريق الأشعة عن هذه الحالة', doctorProfileNotes: 'ملاحظات محفوظة عن الطبيب', referredBy: 'الطبيب المُحيل', uploading: 'جارٍ الرفع…', uploaded: 'تمت إضافة المستند',
  'doctors.title': 'الأطباء', 'users.title': 'المستخدمون والصلاحيات', active: 'نشط', inactive: 'غير نشط', roles: 'الأدوار', totalRequests: 'إجمالي الطلبات',
  'notifications.title': 'الإشعارات', markAllRead: 'تحديد الكل كمقروء', deleteRead: 'حذف المقروءة', noNotifications: 'لا توجد إشعارات جديدة',
  'profile.title': 'ملفي الشخصي', changePassword: 'تغيير كلمة المرور', currentPassword: 'كلمة المرور الحالية', newPassword: 'كلمة المرور الجديدة',
  passwordChanged: 'تم تغيير كلمة المرور', account: 'الحساب', preferences: 'التفضيلات', roleLabel: 'الدور',
  'err.generic': 'حدث خطأ ما. يرجى المحاولة مرة أخرى.', 'err.network': 'تعذر الاتصال بالخادم. تحقق من اتصالك بالإنترنت وحاول مجدداً.',
  'err.timeout': 'استغرق الخادم وقتاً طويلاً للرد. يرجى المحاولة مرة أخرى.', 'err.401': 'انتهت الجلسة. يرجى تسجيل الدخول مرة أخرى.',
  'err.403': 'ليست لديك صلاحية لتنفيذ هذا الإجراء.', 'err.404': 'لم نتمكن من العثور على المطلوب.',
  'err.422': 'بعض البيانات غير صالحة. يرجى مراجعتها والمحاولة مرة أخرى.', 'err.429': 'محاولات كثيرة. يرجى الانتظار قليلاً ثم المحاولة مرة أخرى.',
  'err.5xx': 'حدث خطأ من جانبنا. يرجى المحاولة بعد قليل.', 'err.badLogin': 'البريد الإلكتروني أو كلمة المرور غير صحيحة.',
  'err.inactive': 'هذا الحساب غير مفعّل. يرجى التواصل مع فريق جاما.',
};

const DICT = { en: { ...EN, ...EXTRA_EN }, ar: { ...AR, ...EXTRA_AR } };
const LANG_KEY = 'gds_lang';
let currentLang = 'en';
export const translate = (key, lang = currentLang) => (DICT[lang] && DICT[lang][key]) || DICT.en[key] || key;

const I18nContext = createContext({ t: translate, lang: 'en', setLang: () => {}, isRTL: false });
export const useI18n = () => useContext(I18nContext);

export function I18nProvider({ children }) {
  const [lang, setLangState] = useState('en');
  const [ready, setReady] = useState(false);

  // Direction comes from the language chosen IN the app, never from the phone's system language:
  // system auto-RTL is off (allowRTL(false)) and RTL is forced only for Arabic. Native layout reads
  // this at start-up, so a change asks to reopen the app; the root view also sets `direction` so
  // the switch is visible straight away.
  const applyDirection = useCallback((l, notify) => {
    currentLang = l;
    if (Platform.OS === 'web') {
      if (typeof document !== 'undefined') {
        document.documentElement.dir = l === 'ar' ? 'rtl' : 'ltr';
        document.documentElement.lang = l;
      }
      return;
    }
    try {
      const rtl = l === 'ar';
      I18nManager.allowRTL(false);
      I18nManager.forceRTL(rtl);
      if (notify && I18nManager.isRTL !== rtl) {
        Alert.alert(translate('language', l), translate('restartRtl', l), [
          { text: 'OK', onPress: () => BackHandler.exitApp() },
        ], { cancelable: false });
      }
    } catch (e) { /* ignore */ }
  }, []);

  useEffect(() => {
    getItem(LANG_KEY).then((l) => {
      const v = l === 'ar' ? 'ar' : 'en';
      applyDirection(v);
      setLangState(v);
      setReady(true);
    });
  }, [applyDirection]);

  const setLang = useCallback(
    async (l) => {
      applyDirection(l, true);
      setLangState(l);
      await setItem(LANG_KEY, l);
    },
    [applyDirection]
  );

  const value = useMemo(
    () => ({ lang, setLang, isRTL: lang === 'ar', t: (k) => translate(k, lang) }),
    [lang, setLang]
  );
  if (!ready) return null;
  return <I18nContext.Provider value={value}>{children}</I18nContext.Provider>;
}
