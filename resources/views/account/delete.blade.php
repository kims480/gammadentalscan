<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Delete your account - Gamma Dental Scan</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f4f7f5; color: #16331f; font: 16px/1.55 system-ui, "Segoe UI", Tahoma, Arial, sans-serif; }
        header { background: #14281e; padding: 18px 16px; text-align: center; }
        header img { height: 44px; }
        main { max-width: 640px; margin: 24px auto 48px; padding: 0 16px; }
        h1 { font-size: 24px; margin: 0 0 4px; }
        h2 { font-size: 17px; margin: 18px 0 4px; }
        p { margin: 6px 0; }
        ul { margin: 4px 0; padding-inline-start: 22px; }
        section, form { background: #fff; border: 1px solid #e0e9e3; border-radius: 12px; padding: 20px; margin-bottom: 16px; }
        label { display: block; font-weight: 600; margin-top: 14px; }
        input[type=email], input[type=password] { width: 100%; font: inherit; padding: 11px 12px; margin-top: 4px; border: 1px solid #8fa698; border-radius: 8px; }
        label.check { display: flex; gap: 10px; align-items: flex-start; font-weight: 400; }
        label.check input { margin-top: 5px; width: 18px; height: 18px; flex: none; }
        button { width: 100%; margin-top: 18px; padding: 13px; font: inherit; font-weight: 700; color: #fff; background: #b3261e; border: 0; border-radius: 8px; cursor: pointer; }
        :focus-visible { outline: 3px solid #1e6b3c; outline-offset: 2px; }
        .msg { border-radius: 10px; padding: 12px 14px; margin-bottom: 16px; }
        .bad { background: #fdeceb; color: #8c1d18; }
        .good { background: #e8f3ec; color: #14532d; }
        .note { color: #52675a; font-size: 14px; }
        a { color: #1e6b3c; }
    </style>
</head>
<body>
<header><img src="{{ asset('landing/logo-light.svg') }}" alt="Gamma Dental Scan"></header>
<main>
    @if (session('deleted'))
        <div class="msg good" role="status">
            <p><strong>Your account has been deleted.</strong> You have been signed out on every device. Your contact details will be erased in {{ $days }} days. Until then, the center can restore the account if you ask.</p>
            <p dir="rtl" lang="ar"><strong>تم حذف حسابك.</strong> تم تسجيل خروجك من جميع الأجهزة. سيتم محو بيانات الاتصال الخاصة بك بعد {{ $days }} يوماً، ويمكن للمركز استعادة الحساب قبل ذلك إذا طلبت.</p>
        </div>
    @else
    <section>
        <h1>Delete your Gamma Dental Scan account</h1>
        <p>For the Gamma Dental Scan app and website. You are signed out and your account stops working at once. For {{ $days }} days the center can restore it if you ask. After that, the details below are erased permanently. In the app you can also use Profile, then Delete account.</p>
        <h2>What is erased after {{ $days }} days</h2>
        <ul>
            <li>Your email, password, phone, WhatsApp number and photo</li>
            <li>Your doctor details: clinics, addresses, notes and keywords</li>
            <li>Your notifications and roles</li>
        </ul>
        <h2>What is kept</h2>
        <ul>
            <li>Patient records, scan requests, results, messages, billing and reward records, and the file activity log (with IP address and device)</li>
            <li>Your name on those records and, for doctors, your DCTR number, because a medical record must show who referred the patient</li>
        </ul>
        <p>The center keeps these as medical, financial and security records.</p>
    </section>
    <section dir="rtl" lang="ar">
        <h1>حذف حسابك في جاما دنتال سكان</h1>
        <p>لتطبيق وموقع Gamma Dental Scan. يتم تسجيل خروجك ويتوقف حسابك فوراً. يمكن للمركز استعادته خلال {{ $days }} يوماً إذا طلبت، وبعدها تُمحى البيانات التالية نهائياً. يمكنك أيضاً الحذف من التطبيق: حسابي، ثم حذف الحساب.</p>
        <h2>ما يتم محوه بعد {{ $days }} يوماً</h2>
        <ul>
            <li>البريد الإلكتروني وكلمة المرور والهاتف ورقم واتساب والصورة</li>
            <li>بيانات الطبيب: العيادات والعناوين والملاحظات والكلمات الدالة</li>
            <li>الإشعارات والصلاحيات</li>
        </ul>
        <h2>ما يتم الاحتفاظ به</h2>
        <ul>
            <li>سجلات المرضى وطلبات الأشعة والنتائج والرسائل والفواتير والنقاط وسجل نشاط الملفات (مع عنوان IP والجهاز)</li>
            <li>اسمك على هذه السجلات، ورقم DCTR للأطباء، لأن السجل الطبي يجب أن يوضح الطبيب المُحيل</li>
        </ul>
        <p>يحتفظ بها المركز كسجلات طبية ومالية وأمنية.</p>
    </section>
    @if ($errors->any())
        <div class="msg bad" role="alert">@foreach ($errors->all() as $e)<p dir="auto">{{ $e }}</p>@endforeach</div>
    @endif
    <form method="post" action="{{ route('account.deletion') }}">
        @csrf
        <label for="email">Email / <span lang="ar">البريد الإلكتروني</span></label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required>
        <label for="password">Password / <span lang="ar">كلمة المرور</span></label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <label class="check"><input type="checkbox" name="confirm" value="1" required>
            <span>I understand that my account will be deleted.<br><span lang="ar" dir="rtl">أفهم أنه سيتم حذف حسابي.</span></span></label>
        <button type="submit">Delete my account / <span lang="ar">حذف حسابي</span></button>
        <p class="note">Forgot your password? <a href="{{ url('/dashboard/signin') }}">Reset it from the sign-in page</a>, then come back here.</p>
    </form>
    @endif
</main>
</body>
</html>
