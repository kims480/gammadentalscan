// Strings added in 1.4.0: delete my account. What is removed and kept must match app/Services/AccountDeletion.php
// and the public page resources/views/account/delete.blade.php.
export default {
  en: {
    'del.title': 'Delete account', 'del.hint': 'Permanently delete your account and personal details.',
    'del.removed': 'This deletes your name, email, password, phone numbers, photo, doctor details, clinics and notifications, and signs you out everywhere. It cannot be undone.',
    'del.kept': 'Patient, scan, message, billing and reward records and the file activity log are kept without your name, because the center must keep them. A DCTR number stays on them.',
    'del.go': 'Delete my account', 'del.confirm': 'Delete your account permanently?', 'del.done': 'Your account has been deleted.',
  },
  ar: {
    'del.title': 'حذف الحساب', 'del.hint': 'احذف حسابك وبياناتك الشخصية نهائياً.',
    'del.removed': 'سيتم حذف اسمك وبريدك الإلكتروني وكلمة المرور وأرقام الهاتف والصورة وبيانات الطبيب والعيادات والإشعارات، وتسجيل خروجك من جميع الأجهزة. لا يمكن التراجع عن ذلك.',
    'del.kept': 'يتم الاحتفاظ بسجلات المرضى والأشعة والرسائل والفواتير والنقاط وسجل نشاط الملفات بدون اسمك لأن المركز ملزم بحفظها، ويبقى رقم DCTR عليها.',
    'del.go': 'حذف حسابي', 'del.confirm': 'هل تريد حذف حسابك نهائياً؟', 'del.done': 'تم حذف حسابك.',
  },
};
