# باقة سياسات كلمات المرور لـ Filament 5 وLaravel 13 (`filament-password-policy`)

[![Latest Version on Packagist](https://img.shields.io/packagist/v/majid-shafik/filament-password-policy.svg?style=flat-square)](https://packagist.org/packages/majid-shafik/filament-password-policy)
[![Total Downloads](https://img.shields.io/packagist/dt/majid-shafik/filament-password-policy.svg?style=flat-square)](https://packagist.org/packages/majid-shafik/filament-password-policy)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg?style=flat-square)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?style=flat-square)](https://php.net)
[![Laravel](https://img.shields.io/badge/Laravel-12%20%7C%2013-FF2D20?style=flat-square)](https://laravel.com)
[![Filament](https://img.shields.io/badge/Filament-4.x%20%7C%205.x-F59E0B?style=flat-square)](https://filamentphp.com)

باقة مستقلة وخفيفة وقابلة لإعادة الاستخدام لإدارة **سياسات كلمات المرور** مركزيًا في أنظمة **Filament 4/5** و**Laravel 12/13** من تطوير **Majid Shafik**، مع دعم كامل للغتين **العربية والإنجليزية** واتجاهي **RTL وLTR** وتعدد اللوحات والـ Guards واستثناء حسابات الهوية المركزية (SSO).

> **النسخة الإنجليزية:** [README.md](README.md) | **دليل الربط التفاعلي بالعربية:** [docs/guide-ar.html](docs/guide-ar.html) | **خريطة البداية والنهاية للوظائف:** [docs/system-architecture-ar.md](docs/system-architecture-ar.md)

![Filament Password Policy Banner](https://raw.githubusercontent.com/Majid-Shafik/filament-password-policy/main/art/banner.png)

---

## المميزات الرئيسية

- **صفحة إعدادات مركزية (`PasswordPolicySettingsPage`)**: إدارة 30 إعدادًا في 6 أقسام منظمة مع التخزين في قاعدة البيانات والكاش والتحديث التلقائي، والإظهار الشرطي، وزر استعادة الإعدادات الافتراضية مع رسالة تأكيد.
- **مصدر موحد للتحقق والعمليات (`PasswordPolicy` / `PasswordPolicyService`)**: تطبيق القواعد على مستوى الخادم في واجهات Filament والملف الشخصي واستعادة كلمة المرور وواجهات API دون تكرار.
- **مولد كلمات مرور آمن تشفيريًا (`PasswordGenerator`)**: يعتمد `random_int()` بطول افتراضي 20 حرفًا وينتج كلمات مرور قوية حتى عند تعطيل فرض القوة.
- **مكون حقل موحد (`PasswordInput::make('password')`)**: يدعم الإظهار/الإخفاء، زر التوليد، زر النسخ، مؤشر قوة مرئي من 4 مقاطع مع قائمة الشروط، حقل التأكيد التلقائي، والحفاظ على كلمة المرور الحالية عند ترك الحقل فارغًا أثناء التعديل.
- **آلية التغيير الإجباري (`ForcePasswordChangePage` + `EnsurePasswordIsChanged`)**: توجيه تلقائي بعد الدخول ومنع تجاوز الصفحة عبر الروابط المباشرة أو طلبات Livewire أو API مع منع حلقات إعادة التوجيه.
- **إجراءات جاهزة للمدير (`ResetPasswordAction` و`ForcePasswordChangeAction`)**: دمج مباشر في `UserResource` الموجود مع تحقق خادمي من الصلاحيات.
- **سجل كلمات المرور السابقة (اختياري)**: تخزين القيم المشفرة (Hash) فقط بالعدد المحدد وحذف السجلات الزائدة تلقائيًا.
- **الحماية من محاولات الدخول الخاطئة (Login Lockout)**: تحديد عدد المحاولات الخاطئة المسموح بها ومدة المنع المؤقت (الافتراضي: 5 محاولات / 15 دقيقة) مع إشعار تنبيهي بعدد المحاولات المتبقية وتنبيه واضح عند الحظر، ويعمل مع Filament وLaravel Auth.
- **المصادقة الثنائية الاختيارية والإجبارية (2FA / MFA)**: تفعيل/تعطيل المصادقة الثنائية من الإعدادات (تطبيق المصادقة QR + أكواد الاسترداد أو رمز البريد الإلكتروني)، مع تحديد نطاق التطبيق على **كل الأدوار الوظيفية** أو **أدوار وظيفية محددة فقط**، وجعلها اختيارية من الملف الشخصي أو إجبارية عبر `TwoFactorSetupPage`، وزر للمشرف `ResetTwoFactorAction` لإعادة ضبط 2FA للمستخدمين.
- **إنهاء الجلسات الأخرى**: دعم إنهاء الجلسات على `database` وبقية Drivers عبر Cache Watermark مع الحفاظ على الجلسة الحالية، وإلغاء رموز API Tokens عند توفرها.
- **بدون اتصالات خارجية**: لا تستخدم الباكج `uncompromised()` أو أي خدمات خارجية لفحص كلمات المرور.

---

## متطلبات التشغيل

- PHP `^8.3`
- Laravel `^12.0` أو `^13.0`
- Filament `^4.0` أو `^5.0`

---

## التثبيت

### 1. عبر Composer

```bash
composer require majid-shafik/filament-password-policy
```

### 2. التثبيت المحلي (Path Repository)

أضف في ملف `composer.json` الخاص بالمشروع المستضيف:

```json
"repositories": [
    {
        "type": "path",
        "url": "../../packages/majid-shafik/filament-password-policy"
    }
]
```

ثم نفّذ:

```bash
composer require majid-shafik/filament-password-policy:@dev
```

### 3. تهيئة ملفات الإعداد والـ Migrations

```bash
php artisan password-policy:install
```

الأمر آمن وقابل لإعادة التنفيذ دون الكتابة فوق الإعدادات الموجودة (إلا عند تمرير `--force`) ودون تشغيل Migrations تلقائيًا (إلا عند تمرير `--migrate`). بعد مراجعة `config/filament-password-policy.php` نفّذ:

```bash
php artisan migrate
```

> [شرح الملاحظات التسع والإصلاحات وتعليمات الترقية](https://github.com/Majid-Shafik/filament-password-policy/blob/v1.3.1/docs/security-review-ar.html)
>
> يتوقف أمر التثبيت عند فشل أي خطوة. تحتفظ القوالب الجديدة بالجداول والأعمدة عند التراجع. راجع نسخ الترحيلات المنشورة سابقًا قبل التراجع.
>
> انتهاء الصلاحية معطل افتراضيًا. عند تفعيله يُعتمد تاريخ آخر تغيير معروف. للحسابات التي تفتقده تبدأ المدة من تاريخ تفعيل السياسة وحفظها أو إنشاء الحساب، أيهما أحدث. للسياسات القديمة المفعّلة يُعتمد آخر تحديث للإعدادات عند غياب تاريخ التفعيل. عند الاعتماد على ملف الإعدادات وحده، حدّد تاريخًا ثابتًا بصيغة ISO 8601 في `force_change.expiration_started_at` للحسابات التي تفتقد التاريخ.

---

## تسجيل الباكج في Filament

في `AdminPanelProvider.php` (أو أي `PanelProvider`):

```php
use MajidShafik\FilamentPasswordPolicy\PasswordPolicyPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugins([
            PasswordPolicyPlugin::make()
                ->navigationGroup('الأمان والهوية')
                ->permission('manage_password_policy'),
        ]);
}
```

---

## الربط مع User Model

أضف السمة الاختيارية `HasPasswordPolicy` في `App\Models\User`:

```php
use Illuminate\Foundation\Auth\User as Authenticatable;
use MajidShafik\FilamentPasswordPolicy\Concerns\HasPasswordPolicy;

class User extends Authenticatable
{
    use HasPasswordPolicy;

    protected $fillable = [
        'name',
        'email',
        'password',
        'must_change_password',
        'password_changed_at',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
        ];
    }
}
```

---

## الدمج مع UserResource الموجود

### 1. استخدام `PasswordInput` في النموذج

```php
use MajidShafik\FilamentPasswordPolicy\Forms\Components\PasswordInput;

// يكتشف تلقائيًا وضع الإنشاء أو التعديل
PasswordInput::make('password'),
```

وعند إنشاء مستخدم جديد في `CreateUser`:

```php
use MajidShafik\FilamentPasswordPolicy\Facades\PasswordPolicy;

protected function afterCreate(): void
{
    PasswordPolicy::handleUserCreated($this->record, auth()->user(), filled($this->data['password'] ?? null));
}
```

وعند تعديل كلمة المرور في `EditUser` (إن وُجدت قيمة جديدة غير فارغة)، نفّذ `PasswordPolicy::resetPasswordByAdmin(...)` لتطبيق التاريخ والسجل والتغيير الإجباري وإنهاء الجلسات.

### 2. إضافة إجراءات إعادة التعيين والإجبار وإعادة ضبط 2FA في الجدول

```php
use MajidShafik\FilamentPasswordPolicy\Actions\ForcePasswordChangeAction;
use MajidShafik\FilamentPasswordPolicy\Actions\ResetPasswordAction;
use MajidShafik\FilamentPasswordPolicy\Actions\ResetTwoFactorAction;

->recordActions([
    ResetPasswordAction::make(),
    ForcePasswordChangeAction::make(),
    ResetTwoFactorAction::make(),
])
```

---

## المصادقة الثنائية الاختيارية والإجبارية (2FA / MFA)

### الترقية إلى v1.3.1 والتوافق مع Laravel Fortify

راجع صلاحيات المشرفين قبل الترقية. صلاحية تعديل المستخدم وحدها لم تعد تكفي لإعادة تعيين كلمة المرور أو المصادقة. تأكد من دعم مخزن قفل الدخول للأقفال المشتركة. إذا كنت تستخدم Fortify، احتفظ بالسمة والحقول الخاصة به وأضف حقول Filament بشكل مستقل.

```bash
composer update majid-shafik/filament-password-policy
php artisan vendor:publish --tag=filament-password-policy-migrations
php artisan migrate:status
```

تحقق من ظهور `add_filament_password_policy_two_factor_columns_to_users_table`. اترك ملف `add_two_factor_columns_to_users_table` القديم كما هو ولا تستخدم `--force`. يضيف الملف الجديد أعمدة الحزمة الناقصة فقط ويحافظ على بيانات Fortify. إذا كانت الأعمدة موجودة فلن يكررها.

راجع جميع الترحيلات المعلّقة قبل تنفيذ `php artisan migrate` لأن الأمر يشغّلها جميعًا.

### تهيئة المستخدم

لتفعيل دعم المصادقة الثنائية في مشروعك، أضف واجهات Filament والسمة `HasTwoFactorAuthentication` إلى `App\Models\User` مع التأكد من تفعيل `->profile()` في لوحة Filament وتشغيل الـ Migrations:

```php
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Illuminate\Foundation\Auth\User as Authenticatable;
use MajidShafik\FilamentPasswordPolicy\Concerns\HasPasswordPolicy;
use MajidShafik\FilamentPasswordPolicy\Concerns\HasTwoFactorAuthentication;

class User extends Authenticatable implements HasAppAuthentication, HasAppAuthenticationRecovery, HasEmailAuthentication
{
    use HasPasswordPolicy;
    use HasTwoFactorAuthentication;

    protected $hidden = ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'];
}
```

تخفي السمة حقلي السر والاسترداد تلقائيًا، بما فيهما الأسماء المخصصة. احتفظ بالحقول المخفية الأخرى في نموذجك. عند إدارة المصادقة عبر الحزمة يسري نطاق الأدوار على الإعداد والدخول. يتيح خيار `mfa_challenge_outside_scope` الاستمرار بطلب الرمز ممن فعّلوه ثم خرجوا من النطاق. تحتفظ السياسات القديمة المفعّلة بهذا السلوك عند الترقية. إيقاف الخيار يسمح لهؤلاء بالدخول دون رمز ويحفظ وسائل المصادقة المسجلة.

بعد ذلك يستطيع مدير النظام من صفحة **سياسة كلمات المرور** تفعيل المصادقة الثنائية، واختيار نطاق التطبيق (**كل الأدوار الوظيفية** أو **أدوار وظيفية محددة**)، وتحديد ما إذا كانت اختيارية أم إجبارية، واختيار الطرق المسموحة (تطبيق المصادقة / البريد)، كما يستطيع المشرف إعادة ضبط 2FA لأي مستخدم عبر `ResetTwoFactorAction`.

---

## تطبيق السياسة على الملف الشخصي، استعادة كلمة المرور، وAPI

- **الملف الشخصي (`EditProfile`)**:

```php
PasswordInput::make('password')
    ->forSelfChange($user)
    ->withCurrentPassword()
    ->required(false);

// عند الحفظ:
PasswordPolicy::changePassword($user, $plainPassword, request(), filament()->getAuthGuard());
```

- **استعادة كلمة المرور المنسية (`PasswordBroker`)**:

```php
$request->validate([
    'token' => ['required'],
    'email' => ['required', 'email'],
    'password' => ['required', ...(PasswordPolicy::get('require_password_confirmation') ? ['confirmed'] : []), ...PasswordPolicy::rules()],
]);

$credentials = $request->only('email', 'password', 'password_confirmation', 'token');
Password::broker()->reset($credentials, function ($user, string $password) use ($request): void {
    PasswordPolicy::resetPasswordViaBroker($user, $password, $request);
});
```

بعد التحقق من رمز الاستعادة وتحديد المستخدم، تفحص الخدمة كلمة المرور الحالية والسجل والقوة حسب السياسة قبل الحفظ. عند تفعيل منع إعادة الاستخدام يجب توفر جدول السجل. عالج رسائل التحقق وحالة الاستعادة في التطبيق.

- **واجهات API**:

```php
$rules = ['password' => ['required', 'confirmed', ...PasswordPolicy::rules($user, true, true)]];
$validated = $request->validate($rules);
$result = PasswordPolicy::changePassword($user, $validated['password'], $request);
```

---

## تعدد اللوحات، استثناء SSO، الصلاحيات، وسجل العمليات

- **تعدد اللوحات والـ Guards**: سجّل `PasswordPolicyPlugin::make()` في كل لوحة، ويمكنك تعطيل صفحة الإعدادات في اللوحات الثانوية عبر `->settingsPage(enabled: false)`.
- **استثناء حسابات SSO**: عرّف دالة `usesExternalPassword(): bool` في `User` أو مرّر `->excludeExternalUsersUsing(fn ($user) => filled($user->central_user_id))`.
- **الصلاحيات** تتطلب إدارة الإعدادات `manage_password_policy`. لكل إجراء صلاحية مستقلة، وهي `reset_user_password` و`force_user_password_change` و`reset_user_two_factor`. عند تعريف سياسة لنموذج المستخدم أو بوابة `update` يجب أن تسمح أيضًا بتعديل الحساب المستهدف. يستمر استثناء دور المدير الأعلى المعيّن صراحة.
- **تقييد المحاولات** يبقى حد Filament لعنوان الشبكة فعالًا مع حد الحساب. يتطلب قفل الحساب ذاكرة مؤقتة مشتركة تدعم الأقفال الذرية، مع جدول الأقفال عند استخدام قاعدة البيانات.
- **الجلسات** عند تعدد مصادر الحسابات يطبق الوسيط قرار الإنهاء عند أول طلب محمي، دون حذف صفوف الجلسات بناءً على رقم المستخدم وحده.
- **Activity Log**: استمع لأحداث Laravel الثمانية (`PasswordSetOnUserCreated`, `UserPasswordChanged`, `AdminPasswordReset`, `ForcePasswordChangeEnabled`, `ForcePasswordChangeCompleted`, `PasswordPolicySettingsUpdated`, `LoginLockedOut`, `TwoFactorAuthenticationReset`) — لا تحمل أي منها كلمات مرور أو أسرارًا أو قيمًا مشفرة.

---

## حدود دعم إنهاء الجلسات

- **`database`**: يحذف جلسات المستخدم الأخرى/المستهدفة مباشرة من جدول `sessions` ويحدّث علامة الجلسة الحالية.
- **`file` / `redis` / `array` / `cookie`**: يطبّق علامة زمنية في الكاش يتحقق منها وسيط `EnsurePasswordIsChanged` لإنهاء أي جلسة أقدم عند أول طلب.
- **API Tokens (مثل Sanctum)**: يحذف رموز `$user->tokens()` عند تفعيل `sessions.revoke_api_tokens`.
- **حراس Stateless مخصصون**: تُرجع الدالة `supported: false` بوضوح ولا تدّعي إنهاء جلسات لا يدعمها الحارس.

---

## جدول الإعدادات الـ 30 والقيم الافتراضية

| الإعداد | المفتاح | القيمة الافتراضية |
|---|---|---|
| الحد الأدنى لطول كلمة المرور | `min_length` | `8` |
| فرض كلمة مرور قوية | `require_strong_password` | `لا` (`false`) |
| إظهار زر توليد كلمة المرور | `show_generate_button` | `نعم` (`true`) |
| طول كلمة المرور المولدة | `generated_password_length` | `20` |
| إجبار التغيير عند أول تسجيل دخول | `force_change_on_first_login` | `لا` (`false`) |
| إجبار التغيير بعد إعادة التعيين بواسطة المدير | `force_change_after_admin_reset` | `لا` (`false`) |
| إجبار التغيير بعد عدد أيام محدد | `force_change_after_days` | `لا` (`false`) |
| مدة صلاحية كلمة المرور (بالأيام) | `password_expiration_days` | `90` |
| طلب كلمة المرور الحالية عند التغيير | `require_current_password` | `نعم` (`true`) |
| تأكيد كلمة المرور الجديدة | `require_password_confirmation` | `نعم` (`true`) |
| منع استخدام كلمة المرور الحالية كجديدة | `prevent_current_password_reuse` | `نعم` (`true`) |
| تسجيل تاريخ آخر تغيير لكلمة المرور | `record_password_changed_at` | `نعم` (`true`) |
| إنهاء الجلسات الأخرى عند التغيير | `logout_other_sessions_on_change` | `نعم` (`true`) |
| منع إعادة استخدام كلمات المرور السابقة | `prevent_password_reuse` | `لا` (`false`) |
| عدد كلمات المرور السابقة الممنوع استخدامها | `password_history_count` | `5` |
| إظهار مؤشر قوة كلمة المرور | `show_strength_indicator` | `نعم` (`true`) |
| السماح بإظهار وإخفاء كلمة المرور | `allow_reveal_password` | `نعم` (`true`) |
| السماح بنسخ كلمة المرور المولدة | `allow_copy_generated_password` | `نعم` (`true`) |
| تسجيل عمليات تغيير وإعادة تعيين كلمة المرور | `log_password_events` | `نعم` (`true`) |
| منع تسجيل الدخول عند تكرار إدخال كلمة مرور خاطئة | `lockout_on_failed_logins` | `لا` (`false`) |
| عدد المحاولات الخاطئة المسموح بها | `max_failed_login_attempts` | `5` |
| مدة المنع بعد استنفاد المحاولات (بالدقائق) | `login_lockout_minutes` | `15` |
| تفعيل المصادقة الثنائية (2FA) | `mfa_enabled` | `لا` (`false`) |
| نطاق تطبيق المصادقة الثنائية | `mfa_scope` | `'all'` |
| الأدوار الوظيفية المستهدفة | `mfa_roles` | `[]` |
| طلب الرمز من المسجلين خارج الأدوار المحددة | `mfa_challenge_outside_scope` | `لا` (`false`) |
| إجبار جميع المستخدمين على المصادقة الثنائية | `mfa_required` | `لا` (`false`) |
| السماح بتطبيق المصادقة (TOTP / QR Code) | `mfa_allow_app` | `نعم` (`true`) |
| السماح برمز التحقق عبر البريد الإلكتروني | `mfa_allow_email` | `نعم` (`true`) |
| تفعيل أكواد الاسترداد الاحتياطية | `mfa_app_recoverable` | `نعم` (`true`) |

---

## التحديث والإزالة الآمنة

- **التحديث** راجع الصلاحيات والترحيلات المنشورة، ثم حدّث إعدادات التطبيق المخزنة مؤقتًا واستدعِ `PasswordPolicy::clearCache()` لتحديث سياسة الحزمة فقط. تجنّب مسح مخزن الجلسات وقرارات الإنهاء والحظر.
- **الإزالة الآمنة**: أزل `PasswordPolicyPlugin::make()` ومكونات/إجراءات الباكج من الكود، ثم نفّذ `composer remove majid-shafik/filament-password-policy`. تبقى كلمات المرور الحالية للمستخدمين سليمة تمامًا.
