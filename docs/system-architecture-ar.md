# المخطط المعماري وخريطة تتبّع الوظائف (`filament-password-policy`)

هذا الدليل مخصّص للمطوّر والمراجع لفهم **نقطة البداية ونقطة النهاية** لكل وظيفة في الباكج، وكيف تتكامل مع Filament 4/5 وLaravel 12/13 من لحظة الإقلاع (`Boot`) حتى الحفظ في قاعدة البيانات.

---

## 1. المخطط العام لتدفق الطلبات والمصادقة

```mermaid
flowchart TD
    Boot["1. ServiceProvider & Plugin Boot<br/>FilamentPasswordPolicyServiceProvider + PasswordPolicyPlugin"] --> LoginAttempt["2. محاولة تسجيل الدخول<br/>Filament Login / Laravel Auth"]

    LoginAttempt -->|Event: Attempting / Livewire call| LockCheck{"هل الحساب محظور مؤقتًا؟<br/>PasswordPolicyService::ensureLoginNotLockedOut"}
    LockCheck -->|نعم| LockBlock["منع الدخول + تنبيه خطر + ValidationException<br/>Event: LoginLockedOut"]
    LockCheck -->|لا| CredCheck{"صحة البريد وكلمة المرور؟"}

    CredCheck -->|خطأ: Event Failed| FailCount["زيادة العداد + تنبيه بالمحاولات المتبقية<br/>PasswordPolicyService::handleFailedLoginAttempt"]
    FailCount -->|وصل للحد الأقصى| LockBlock

    CredCheck -->|صحيح| MfaChallenge{"هل 2FA مفعلة للنظام والمستخدم؟<br/>Filament MultiFactorChallenge + resolveActiveMfaProviders"}
    MfaChallenge -->|نعم| VerifyOtp["طلب رمز التطبيق TOTP / رمز البريد OTP"]
    VerifyOtp -->|ناجح| LoginSuccess["Event: Login<br/>تصفير قفل الدخول + تسجيل login_at في الجلسة"]
    MfaChallenge -->|لا| LoginSuccess

    LoginSuccess --> ReqMiddleware["3. كل طلب داخل لوحة Filament<br/>Middleware: EnsurePasswordIsChanged"]
    ReqMiddleware --> Watermark{"هل الجلسة أقدم من watermark؟<br/>shouldTerminateSessionByWatermark"}
    Watermark -->|نعم| ForceLogout["تسجيل خروج وإلغاء الجلسة"]
    Watermark -->|لا| CheckPwd{"هل يجب تغيير كلمة المرور؟<br/>shouldForcePasswordChange"}

    CheckPwd -->|نعم| ForcePwdPage["توجيه إلى ForcePasswordChangePage<br/>تحديث password + مسح flag + إنهاء الجلسات الأخرى"]
    CheckPwd -->|لا| Check2FA{"هل 2FA إجباري ولم يُعد للمستخدم؟<br/>shouldForceTwoFactorSetup"}

    Check2FA -->|نعم| Setup2FAPage["توجيه إلى TwoFactorSetupPage<br/>إعداد App TOTP أو Email OTP ثم متابعة"]
    Check2FA -->|لا| AllowPanel["السماح بدخول لوحة التحكم"]
```

---

## 2. خريطة تتبّع كل وظيفة (من البداية إلى النهاية)


| الوظيفة                                                                                         | نقطة البداية (Entry Point)                                                                                                                                                                   | القلب والمنطق (Core Logic)                                                                                                                                                         | نقطة النهاية (End / Persistence & Events)                                                                                                                                                                                        |
| -------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **1. الإعدادات المركزية والكاش (29 إعدادًا)** | صفحة `PasswordPolicySettingsPage`<br>(`src/Pages/PasswordPolicySettingsPage.php`) | `PasswordPolicyService::settings()` و`normalizeSettings()` و`saveSettings()` و`validateMfaConfiguration()` و`getAvailableTwoFactorRoles()`<br>(`src/Services/PasswordPolicyService.php`) | جدول `password_policy_settings` (`PasswordPolicySetting`) + الكاش (`filament_password_policy:settings`) + حدث `PasswordPolicySettingsUpdated` |
| **2. منع محاولات الدخول الخاطئة (Lockout)**                                     | إرسال نموذج الدخول في Filament (`Login::authenticate`) أو `Auth::attempt` عبر مستمعي `Attempting` و`Failed` في `FilamentPasswordPolicyServiceProvider::packageBooted()` | `ensureLoginNotLockedOut()` و`handleFailedLoginAttempt()` و`clearLoginLockout()` في `PasswordPolicyService` (مع تصفير محدد Filament الثابت عند التفعيل)         | الكاش (`filament_password_policy:login_lockout:*`) + تنبيه تحذير/خطر للمستخدم + `ValidationException` + حدث `LoginLockedOut`، ويُصفّر عند `Login` أو `changePassword` أو `resetPasswordByAdmin` |
| **3. المصادقة الثنائية (2FA الاختياري والإجباري — لكل أو أدوار محددة)** | تسجيل المزودين ديناميكيًا في `PasswordPolicyPlugin::register()` + فحص الوسيط `EnsurePasswordIsChanged::handle()` | `resolveActiveMfaProviders()` و`userMatchesMfaScope()` و`userMatchesAnyRole()` و`userHasTwoFactorEnabled()` و`shouldForceTwoFactorSetup()` في `PasswordPolicyService` + صفحة `TwoFactorSetupPage` + سمة `HasTwoFactorAuthentication` | أعمدة `app_authentication_secret` و`app_authentication_recovery_codes` و`has_email_authentication` في جدول `users` + تحدي الدخول في Filament + صفحة `EditProfile` (مع حصر الإتاحة والإلزام على الأدوار المحددة عند `mfa_scope = roles`) |
| **4. إعادة ضبط 2FA بواسطة المشرف**                                                 | زر `ResetTwoFactorAction` في جدول/صفحة المستخدمين (`src/Actions/ResetTwoFactorAction.php`)                                                                                        | `canResetUserTwoFactor()` و`resetTwoFactorByAdmin()` في `PasswordPolicyService`                                                                                                             | تصفير أعمدة الـ 2FA في جدول `users` + إشعار نجاح + حدث `TwoFactorAuthenticationReset` + سجل `PASSWORD_POLICY_EVENT`                                                                                       |
| **5. إجبار تغيير كلمة المرور (يدوي / أول دخول / بعد 90 يومًا)** | وسيط `EnsurePasswordIsChanged::handle()` + تقييم `shouldForcePasswordChange()` و`isPasswordExpired()`                                                                                         | صفحة `ForcePasswordChangePage` (`src/Pages/ForcePasswordChangePage.php`) + مكون `PasswordInput` + `PasswordPolicyService::changePassword()`                                            | تحديث `password` و`must_change_password = false` و`password_changed_at` + سجل `password_histories` + إنهاء الجلسات الأخرى + حدث `UserPasswordChanged` و`ForcePasswordChangeCompleted`                       |
| **6. التحقق من القوة، التوليد، والتاريخ**                                | مكون `PasswordInput::make('password')` (`src/Forms/Components/PasswordInput.php`) أو `PasswordPolicy::rules()` في API/Profile                                                                   | `PasswordPolicyService::rules()` و`matchesHistory()` و`recordHistory()` + `PasswordGenerator::generate()` + واجهة `password-strength-indicator.blade.php`                               | تحقق خادمي موحّد + مؤشر قوة فوري (`Wire $watch` + حدث `fpp-password-generated`) + حفظ وتقليم `password_histories`                                                                                      |
| **7. إجراءات المشرف لكلمات المرور**                                           | `ResetPasswordAction` و`ForcePasswordChangeAction` (`src/Actions/`)                                                                                                                                    | `resetPasswordByAdmin()` و`forcePasswordChange()` في `PasswordPolicyService` مع تحقق `canResetUserPassword()` / `canForceUserPasswordChange()`                                        | تحديث كلمة المرور أو تفعيل `must_change_password` + إنهاء الجلسات + أحداث `AdminPasswordReset` / `ForcePasswordChangeEnabled`                                                                        |

---

## 3. مخطط تدفق المصادقة الثنائية (2FA Flow)

```mermaid
sequenceDiagram
    actor Admin as مدير النظام
    actor User as المستخدم
    participant Settings as PasswordPolicySettingsPage
    participant Plugin as PasswordPolicyPlugin
    participant MW as EnsurePasswordIsChanged
    participant Setup as TwoFactorSetupPage
    participant Action as ResetTwoFactorAction

    Admin->>Settings: تفعيل mfa_enabled (اختياري أو mfa_required إجباري)
    Settings->>Settings: validateMfaConfiguration() (التأكد من Trait والأعمدة)
    Plugin-->>User: تمرير resolveActiveMfaProviders() للوحة ديناميكيًا

    User->>MW: طلب أي صفحة داخل اللوحة
    MW->>MW: 1) فحص shouldForcePasswordChange() أولاً
    MW->>MW: 2) فحص shouldForceTwoFactorSetup() ثانيًا
    alt mfa_required = true ولم يفعّل المستخدم 2FA
        MW-->>User: إعادة توجيه إلى TwoFactorSetupPage
        User->>Setup: تفعيل App TOTP أو Email OTP
        Setup-->>User: ظهور زر المتابعة -> الدخول للوحة
    else اختياري أو مفعّل مسبقًا
        MW-->>User: السماح بالوصول + التحدي عند تسجيل الدخول القادم
    end

    opt فقدان المستخدم لهاتفه
        Admin->>Action: الضغط على Reset 2FA
        Action->>Action: resetTwoFactorByAdmin() -> تصفير الأسرار والأكواد
    end
```

---

## 4. جرد الملفات المضافة والمعدّلة حسب الوظيفة

### الإعداد والأمان العام

- `config/filament-password-policy.php`: الإعدادات الافتراضية (29 إعدادًا) + أسماء الأعمدة والصلاحيات ومسارات الاستثناء.
- `src/FilamentPasswordPolicyServiceProvider.php`: تسجيل الأوامر، الـ Migrations، وسيط `password.policy`، ومستمعي `Attempting` / `Failed` / `Login` ومحدد محاولات الدخول.
- `src/PasswordPolicyPlugin.php`: ربط الصفحات (`PasswordPolicySettingsPage`, `ForcePasswordChangePage`, `TwoFactorSetupPage`)، ربط MFA ديناميكيًا، وفرض `EnsurePasswordIsChanged`.

### النماذج والسمات وقواعد البيانات

- `database/migrations/create_password_policy_settings_table.php.stub`
- `database/migrations/add_password_policy_columns_to_users_table.php.stub`
- `database/migrations/add_two_factor_columns_to_users_table.php.stub` *(المصادقة الثنائية)*
- `database/migrations/create_password_histories_table.php.stub`
- `src/Concerns/HasPasswordPolicy.php`
- `src/Concerns/HasTwoFactorAuthentication.php` *(المصادقة الثنائية)*

### الخدمات والأحداث والواجهات

- `src/Services/PasswordPolicyService.php` و`src/Facades/PasswordPolicy.php`: المصدر الموحد للتحقق، الحظر، انتهاء الصلاحية، التغيير، التاريخ، الجلسات، والمصادقة الثنائية.
- `src/Http/Middleware/EnsurePasswordIsChanged.php`: حماية الطلبات وLivewire وAPI وروابط المجلدات الفرعية.
- `src/Pages/PasswordPolicySettingsPage.php`، `src/Pages/ForcePasswordChangePage.php`، `src/Pages/TwoFactorSetupPage.php`.
- `src/Actions/ResetPasswordAction.php`، `src/Actions/ForcePasswordChangeAction.php`، `src/Actions/ResetTwoFactorAction.php`.
- `src/Events/*`: `PasswordSetOnUserCreated`, `UserPasswordChanged`, `AdminPasswordReset`, `ForcePasswordChangeEnabled`, `ForcePasswordChangeCompleted`, `PasswordPolicySettingsUpdated`, `LoginLockedOut`, `TwoFactorAuthenticationReset`.

### الاختبارات (`tests/Feature/`)

- `PasswordValidationAndGeneratorTest.php`
- `PasswordPolicySettingsTest.php`
- `PasswordOperationsAndHistoryTest.php`
- `ForcePasswordChangeAndSessionsTest.php`
- `LoginLockoutTest.php`
- `TwoFactorAuthenticationTest.php`
