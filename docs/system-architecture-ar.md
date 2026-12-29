# المخطط المعماري وخريطة تتبّع الوظائف (`filament-password-policy`)

هذا الدليل مخصّص للمطوّر والمراجع لفهم **نقطة البداية ونقطة النهاية** لكل وظيفة في الباكج، وكيف تتكامل مع Filament 4/5 وLaravel 12/13 من لحظة الإقلاع (`Boot`) حتى الحفظ في قاعدة البيانات.

---

## 1. المخطط العام لتدفق الطلبات والمصادقة

![المخطط العام لتدفق الطلبات والمصادقة](images/architecture-flow-ar.png)

---

## 2. خريطة تتبّع كل وظيفة (من البداية إلى النهاية)


| الوظيفة                                                                                         | نقطة البداية (Entry Point)                                                                                                                                                                   | القلب والمنطق (Core Logic)                                                                                                                                                         | نقطة النهاية (End / Persistence & Events)                                                                                                                                                                                        |
| -------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **1. الإعدادات المركزية والكاش (30 إعدادًا)** | صفحة `PasswordPolicySettingsPage`<br>(`src/Pages/PasswordPolicySettingsPage.php`) | `PasswordPolicyService::settings()` و`normalizeSettings()` و`saveSettings()` و`validateMfaConfiguration()` و`getAvailableTwoFactorRoles()`<br>(`src/Services/PasswordPolicyService.php`) | جدول `password_policy_settings` (`PasswordPolicySetting`) + الكاش (`filament_password_policy:settings`) + حدث `PasswordPolicySettingsUpdated` |
| **2. منع محاولات الدخول الخاطئة (Lockout)**                                     | إرسال نموذج الدخول في Filament (`Login::authenticate`) أو `Auth::attempt` عبر مستمعي `Attempting` و`Failed` في `FilamentPasswordPolicyServiceProvider::packageBooted()` | `ensureLoginNotLockedOut()` و`handleFailedLoginAttempt()` و`clearLoginLockout()` في `PasswordPolicyService` (مع استمرار حد Filament لعنوان الشبكة وقفل تحديث عداد الحساب)         | الكاش (`filament_password_policy:login_lockout:*`) + تنبيه تحذير/خطر للمستخدم + `ValidationException` + حدث `LoginLockedOut`، ويُصفّر عند `Login` أو `changePassword` أو `resetPasswordByAdmin` |
| **3. المصادقة الثنائية (2FA الاختياري والإجباري — لكل أو أدوار محددة)** | تسجيل المزودين ديناميكيًا في `PasswordPolicyPlugin::register()` + فحص الوسيط `EnsurePasswordIsChanged::handle()` | `resolveActiveMfaProviders()` و`userMatchesMfaScope()` و`userMatchesAnyRole()` و`userHasTwoFactorEnabled()` و`shouldForceTwoFactorSetup()` في `PasswordPolicyService` + صفحة `TwoFactorSetupPage` + سمة `HasTwoFactorAuthentication` | أعمدة `app_authentication_secret` و`app_authentication_recovery_codes` و`has_email_authentication` في جدول `users` + تحدي الدخول في Filament + صفحة `EditProfile` (يفحص المزودان دور صاحب الحساب عند الدخول، ويحفظ `mfa_challenge_outside_scope` طلب الرمز لمن سبق له التسجيل خارج النطاق عند تفعيله) |
| **4. إعادة ضبط 2FA بواسطة المشرف**                                                 | زر `ResetTwoFactorAction` في جدول/صفحة المستخدمين (`src/Actions/ResetTwoFactorAction.php`)                                                                                        | `canResetUserTwoFactor()` و`resetTwoFactorByAdmin()` في `PasswordPolicyService`                                                                                                             | تصفير أعمدة الـ 2FA في جدول `users` + إشعار نجاح + حدث `TwoFactorAuthenticationReset` + سجل `PASSWORD_POLICY_EVENT`                                                                                       |
| **5. إجبار تغيير كلمة المرور (يدوي / أول دخول / بعد 90 يومًا)** | وسيط `EnsurePasswordIsChanged::handle()` + تقييم `shouldForcePasswordChange()` و`isPasswordExpired()`                                                                                         | صفحة `ForcePasswordChangePage` (`src/Pages/ForcePasswordChangePage.php`) + مكون `PasswordInput` + `PasswordPolicyService::changePassword()`                                            | تحديث `password` و`must_change_password = false` و`password_changed_at` + سجل `password_histories` + إنهاء الجلسات الأخرى + حدث `UserPasswordChanged` و`ForcePasswordChangeCompleted`                       |
| **6. التحقق من القوة، التوليد، والتاريخ**                                | مكون `PasswordInput::make('password')` (`src/Forms/Components/PasswordInput.php`) أو `PasswordPolicy::rules()` في API/Profile                                                                   | `PasswordPolicyService::rules()` و`matchesHistory()` و`recordHistory()` + `PasswordGenerator::generate()` + واجهة `password-strength-indicator.blade.php`                               | تحقق خادمي موحّد + مؤشر قوة فوري (`Wire $watch` + حدث `fpp-password-generated`) + حفظ وتقليم `password_histories`                                                                                      |
| **7. إجراءات المشرف لكلمات المرور**                                           | `ResetPasswordAction` و`ForcePasswordChangeAction` (`src/Actions/`)                                                                                                                                    | `resetPasswordByAdmin()` و`forcePasswordChange()` في `PasswordPolicyService` مع تحقق `canResetUserPassword()` / `canForceUserPasswordChange()`                                        | تحديث كلمة المرور أو تفعيل `must_change_password` + إنهاء الجلسات + أحداث `AdminPasswordReset` / `ForcePasswordChangeEnabled`                                                                        |

---

راجع [شرح الإصلاحات التسعة والترقية](security-review-ar.html). يُحتسب الانتهاء من آخر تغيير أو بداية المهلة عند غياب تاريخ التغيير. تقارن `SessionWatermark` مصدر الحساب ورقمه، وتفصل أوقات الدخول بين الحراس. تستخدم إجراءات الإدارة صلاحيات مستقلة وتراعي سياسة تعديل الحساب المستهدف.

## 3. مخطط تدفق المصادقة الثنائية (2FA Flow)

![مخطط تدفق المصادقة الثنائية (2FA Flow)](images/two-factor-flow-ar.png)

---

## 4. جرد الملفات المضافة والمعدّلة حسب الوظيفة

### الإعداد والأمان العام

- `config/filament-password-policy.php`: الإعدادات الافتراضية (30 إعدادًا) + أسماء الأعمدة والصلاحيات ومسارات الاستثناء.
- `src/FilamentPasswordPolicyServiceProvider.php`: تسجيل الأوامر، الـ Migrations، وسيط `password.policy`، ومستمعي `Attempting` / `Failed` / `Login` ومحدد محاولات الدخول.
- `src/PasswordPolicyPlugin.php`: ربط الصفحات (`PasswordPolicySettingsPage`, `ForcePasswordChangePage`, `TwoFactorSetupPage`)، ربط MFA ديناميكيًا، وفرض `EnsurePasswordIsChanged`.

### النماذج والسمات وقواعد البيانات

- `database/migrations/create_password_policy_settings_table.php.stub`
- `database/migrations/add_password_policy_columns_to_users_table.php.stub`
- `database/migrations/add_filament_password_policy_two_factor_columns_to_users_table.php.stub` *(المصادقة الثنائية، باسم مستقل عن Fortify)*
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
