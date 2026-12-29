# Filament Password Policy

[![Latest Version on Packagist](https://img.shields.io/packagist/v/majid-shafik/filament-password-policy.svg?style=flat-square)](https://packagist.org/packages/majid-shafik/filament-password-policy)
[![Total Downloads](https://img.shields.io/packagist/dt/majid-shafik/filament-password-policy.svg?style=flat-square)](https://packagist.org/packages/majid-shafik/filament-password-policy)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg?style=flat-square)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?style=flat-square)](https://php.net)
[![Laravel](https://img.shields.io/badge/Laravel-12%20%7C%2013-FF2D20?style=flat-square)](https://laravel.com)
[![Filament](https://img.shields.io/badge/Filament-4.x%20%7C%205.x-F59E0B?style=flat-square)](https://filamentphp.com)

A unified, lightweight, and extensible **Password Policy Management** plugin for **Filament 4/5** and **Laravel 12/13** by **Majid Shafik** — supporting **Arabic & English**, **RTL & LTR**, multi-panel / multi-guard architectures, external SSO account exclusion, and zero-bloat integration into existing `UserResource` implementations.

> **Read this guide in Arabic:** [README.ar.md](README.ar.md) | [Interactive Arabic HTML Guide](docs/guide-ar.html) | [Arabic Architecture & Trace Map](docs/system-architecture-ar.md)

![Filament Password Policy Banner](https://raw.githubusercontent.com/Majid-Shafik/filament-password-policy/main/art/banner.png)

---

## Key Features

- **Centralized Settings Page (`PasswordPolicySettingsPage`)**: Configure 29 policy rules in 6 organized sections with cached reads, automatic cache invalidation, conditional controls, and a confirmation-guarded **Restore Defaults** action.
- **Single Source of Truth (`PasswordPolicy` / `PasswordPolicyService`)**: Reuse identical server-side validation rules and lifecycle operations across Filament forms, custom profile pages, forgot-password controllers, and REST APIs.
- **CSPRNG `PasswordGenerator`**: Generates cryptographically secure random passwords (`random_int`), defaulting to 20 characters, always satisfying complexity rules even when strong-password enforcement is turned off.
- **Drop-In `PasswordInput` Component**: `PasswordInput::make('password')` with reveal toggle, generate button, copy-to-clipboard button, live 4-segment strength meter, rule checklist, auto-filled confirmation, and blank-password preservation on edit.
- **Mandatory Password Change Enforcement**: Dedicated `ForcePasswordChangePage` + `EnsurePasswordIsChanged` middleware covering direct URLs, Livewire updates, and JSON/API endpoints without redirect loops.
- **Admin Table/Page Actions**: Drop-in `ResetPasswordAction` and `ForcePasswordChangeAction` with server-side permission checks.
- **Hashed Password History**: Optional non-reusable hashed password history with configurable retention count and automatic pruning.
- **Login Lockout & Brute-Force Protection**: Configurable failed password attempt limit and lockout duration (default: 5 attempts / 15 minutes) with remaining-attempts warning notifications, danger lockout alerts, automatic unlock on expiry or admin reset, and full Filament & Laravel Auth support.
- **Optional & Enforced Two-Factor Authentication (2FA / MFA)**: Admin-toggleable Authenticator App (TOTP + recovery codes) and Email OTP via Filament's native MFA engine, scoped globally to **all job roles** or **specific roles only**, with optional enrollment or mandatory setup (`TwoFactorSetupPage`), external SSO exemption, and `ResetTwoFactorAction` for admins.
- **Cross-Driver Session Termination**: Terminates other sessions on password change/reset while keeping the user's active session intact, plus optional Sanctum/API token revocation.
- **No Leaked Password External Calls**: Does **not** call Have I Been Pwned or any external API (`uncompromised()` is intentionally omitted).
- **Full Bilingual Parity**: Out-of-the-box Arabic & English translations + automatic fallback to `.env` `APP_LOCALE`.

---

## Screenshots

| Password Policy Settings (English LTR) | Password Policy Settings (Arabic RTL) |
| --- | --- |
| ![English Settings](https://raw.githubusercontent.com/Majid-Shafik/filament-password-policy/main/art/01-en-settings-light.png) | ![Arabic Settings](https://raw.githubusercontent.com/Majid-Shafik/filament-password-policy/main/art/02-ar-settings-light.png) |

| `PasswordInput` & Strength Meter (Dark) | Mandatory Password Change Screen |
| --- | --- |
| ![PasswordInput Dark](https://raw.githubusercontent.com/Majid-Shafik/filament-password-policy/main/art/03-password-input-strength-dark.png) | ![Force Password Change](https://raw.githubusercontent.com/Majid-Shafik/filament-password-policy/main/art/04-forced-password-change.png) |

---

## Requirements

- PHP `^8.3`
- Laravel `^12.0` or `^13.0`
- Filament `^4.0` or `^5.0`

---

## Installation

### 1. Via Composer (Packagist)

```bash
composer require majid-shafik/filament-password-policy
```

### 2. Local Path Repository (Development / Monorepo)

In your host `composer.json`:

```json
"repositories": [
    {
        "type": "path",
        "url": "../../packages/majid-shafik/filament-password-policy"
    }
]
```

Then require it:

```bash
composer require majid-shafik/filament-password-policy:@dev
```

### 3. Publish Config & Migrations

Run the idempotent install command (safe to re-run; does not overwrite config unless `--force` is passed and does not run migrations unless `--migrate` is passed):

```bash
php artisan password-policy:install
```

Review `config/filament-password-policy.php` (especially `user_key_type` if your users table uses `uuid` or `ulid`), then run:

```bash
php artisan migrate
```

> **Note:** Existing users keep `must_change_password = false` by default and are never forced to change passwords retroactively upon installation or policy updates.

---

## Registering the Plugin in Filament

Register `PasswordPolicyPlugin` in your `PanelProvider` (e.g. `app/Providers/Filament/AdminPanelProvider.php`):

```php
use MajidShafik\FilamentPasswordPolicy\PasswordPolicyPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugins([
            PasswordPolicyPlugin::make()
                ->navigationGroup('Security')
                ->permission('manage_password_policy'),
        ]);
}
```

---

## User Model Integration

Add the optional `HasPasswordPolicy` trait to your `App\Models\User` model:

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

## Integrating with Existing `UserResource`

### Using `PasswordInput` in Forms

`PasswordInput` automatically adapts to `create` vs `edit` operations and preserves existing passwords when left blank on edit:

```php
use MajidShafik\FilamentPasswordPolicy\Forms\Components\PasswordInput;

// Auto-detects create vs edit from Filament Schema operation & record
PasswordInput::make('password'),

// Or specify explicitly:
PasswordInput::make('password')->forCreate(),
PasswordInput::make('password')->forEdit($record),
```

In your `CreateUser` page (`afterCreate()`), apply initial flags (`force_change_on_first_login`, `password_changed_at`, initial history, and audit event):

```php
use MajidShafik\FilamentPasswordPolicy\Facades\PasswordPolicy;

protected function afterCreate(): void
{
    PasswordPolicy::handleUserCreated($this->record, auth()->user(), filled($this->data['password'] ?? null));
}
```

In your `EditUser` page, when a new password is entered, run it through `PasswordPolicy::resetPasswordByAdmin(...)` so history, `password_changed_at`, `force_change_after_admin_reset`, session termination, and events are applied consistently.

### Adding `ResetPasswordAction`, `ForcePasswordChangeAction` & `ResetTwoFactorAction`

Drop the pre-built actions directly into your `UsersTable`:

```php
use MajidShafik\FilamentPasswordPolicy\Actions\ForcePasswordChangeAction;
use MajidShafik\FilamentPasswordPolicy\Actions\ResetPasswordAction;
use MajidShafik\FilamentPasswordPolicy\Actions\ResetTwoFactorAction;

->recordActions([
    ResetPasswordAction::make(),
    ForcePasswordChangeAction::make(),
    ResetTwoFactorAction::make(),
    // ...
])
```

---

## Optional & Enforced Two-Factor Authentication (2FA / MFA)

`PasswordPolicyPlugin` integrates dynamically with Filament 4 & 5's built-in MFA (`AppAuthentication` + `EmailAuthentication`), controlled live from `PasswordPolicySettingsPage` (even with `route:cache` enabled).

1. Implement Filament's MFA contracts on your `User` model and add the `HasTwoFactorAuthentication` trait (alongside `HasPasswordPolicy`):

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

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'has_email_authentication' => 'boolean',
        ];
    }
}
```

2. Ensure the published migrations (including `add_two_factor_columns_to_users_table`) are migrated (`php artisan migrate`) and enable `->profile()` on your Filament panel so users can manage optional 2FA in their profile.
3. In **Password Policy** settings, enable `mfa_enabled`, choose `mfa_scope` (**All job roles** or **Specific job roles only** with `mfa_roles`), and optionally enable `mfa_required` (redirects scoped users without 2FA to `TwoFactorSetupPage`). External SSO accounts (`usesExternalPassword()`) are automatically exempt, and you can also customize scope via `PasswordPolicyPlugin::make()->requireTwoFactorUsing(...)`.
4. Use `ResetTwoFactorAction::make()` on `UsersTable` so admins can reset a user's 2FA if they lose access to their authenticator device.

---

## Profile Page Integration

Inside a custom Filament `EditProfile` page (or Livewire form):

```php
use MajidShafik\FilamentPasswordPolicy\Forms\Components\PasswordInput;
use MajidShafik\FilamentPasswordPolicy\Facades\PasswordPolicy;

// In form():
PasswordInput::make('password')
    ->forSelfChange($user)
    ->withCurrentPassword()
    ->required(false),

// When saving a non-empty password:
PasswordPolicy::changePassword($user, $plainPassword, request(), filament()->getAuthGuard());
```

---

## Forgot Password Integration

Inside your `ResetPasswordController` / password broker callback:

```php
use Illuminate\Support\Facades\Password;
use MajidShafik\FilamentPasswordPolicy\Facades\PasswordPolicy;

$request->validate([
    'token' => ['required'],
    'email' => ['required', 'email'],
    'password' => ['required', ...(PasswordPolicy::get('require_password_confirmation') ? ['confirmed'] : []), ...PasswordPolicy::rules()],
]);

Password::broker()->reset(
    $request->only('email', 'password', 'password_confirmation', 'token'),
    function ($user, string $password) use ($request): void {
        PasswordPolicy::resetPasswordViaBroker($user, $password, $request);
    }
);
```

---

## API Integration

Use `PasswordPolicy::rules()` in any `FormRequest` or controller, and execute changes through `PasswordPolicy::changePassword(...)`:

```php
use Illuminate\Http\Request;
use MajidShafik\FilamentPasswordPolicy\Facades\PasswordPolicy;

public function updatePassword(Request $request)
{
    $user = $request->user();

    $rules = [
        'password' => ['required', ...PasswordPolicy::rules($user, checkCurrentPasswordReuse: true, checkPasswordHistory: true)],
    ];

    if (PasswordPolicy::get('require_current_password', true)) {
        $rules['current_password'] = ['required', 'current_password'];
    }

    if (PasswordPolicy::get('require_password_confirmation', true)) {
        $rules['password'][] = 'confirmed';
    }

    $validated = $request->validate($rules);

    $result = PasswordPolicy::changePassword($user, $validated['password'], $request);

    return response()->json([
        'message' => 'Password updated successfully.',
        'sessions' => $result['sessions'],
    ]);
}
```

---

## Multi-Panel & Multi-Guard Support

Attach `PasswordPolicyPlugin` to each panel independently. You can disable the settings page on secondary portals while keeping `ForcePasswordChangePage` and middleware enforcement active:

```php
// Staff Panel (using 'staff' guard)
PasswordPolicyPlugin::make()
    ->settingsPage(enabled: false)
    ->enforceForcePasswordChange(true);
```

---

## Excluding External / SSO Accounts

Accounts managed by an external IdP (OIDC / SAML / LDAP) should never be forced to change a local password. Choose either:

1. Override `usesExternalPassword()` on your `User` model:

```php
public function usesExternalPassword(): bool
{
    return filled($this->central_user_id) && ! $this->emergency_login_allowed;
}
```

2. Or configure a closure on the plugin or in `config/filament-password-policy.php`:

```php
PasswordPolicyPlugin::make()
    ->excludeExternalUsersUsing(fn ($user, $request): bool => filled($user->sso_id));
```

---

## Filament Shield & Authorization Integration

The package checks permissions without hardcoding role names:

- Settings page: `manage_password_policy` (or custom via `->permission(...)` or `->canAccessSettings(...)`).
- Admin password reset: `reset_user_password` (falls back to `Gate::allows('update', $targetUser)`).
- Manual force change: `force_user_password_change` (falls back to `reset_user_password` / `update` policy).
- Admin 2FA reset: `reset_user_two_factor` (falls back to `reset_user_password` / `update` policy).

With **Filament Shield**, simply publish or create those permissions and assign them to the desired roles, or map `->permission('View:PasswordPolicySettingsPage')` on the plugin.

---

## Activity Log Integration (Events)

All events dispatch standard Laravel events containing **zero** plaintext passwords or password hashes:

- `MajidShafik\FilamentPasswordPolicy\Events\PasswordSetOnUserCreated`
- `MajidShafik\FilamentPasswordPolicy\Events\UserPasswordChanged`
- `MajidShafik\FilamentPasswordPolicy\Events\AdminPasswordReset`
- `MajidShafik\FilamentPasswordPolicy\Events\ForcePasswordChangeEnabled`
- `MajidShafik\FilamentPasswordPolicy\Events\ForcePasswordChangeCompleted`
- `MajidShafik\FilamentPasswordPolicy\Events\PasswordPolicySettingsUpdated`
- `MajidShafik\FilamentPasswordPolicy\Events\LoginLockedOut`
- `MajidShafik\FilamentPasswordPolicy\Events\TwoFactorAuthenticationReset`

Listen to any event in `EventServiceProvider` / `AppServiceProvider` to record entries in `spatie/laravel-activitylog` or your custom audit table.

---

## Session Termination Support & Limits

| Authentication Mechanism | Behavior on Password Change / Admin Reset |
| --- | --- |
| `database` Session Driver | Deletes other/all user rows from `sessions` table + writes cache watermark + preserves/regenerates current session (`password_hash_{guard}`). |
| `file` / `redis` / `array` / `cookie` Session Drivers | Writes cache watermark (`force_logout_at`) checked by `EnsurePasswordIsChanged` middleware + rotates `remember_token`. |
| API Tokens (e.g. Sanctum `HasApiTokens`) | Revokes `$user->tokens()->delete()` when `sessions.revoke_api_tokens` is enabled. |
| Custom Stateless Guards (JWT without blocklist) | Returns `['supported' => false, 'terminated' => false, 'notes' => '...']` — never falsely claims termination. |

---

## All 29 Settings & Defaults

| Setting | Key | Default |
| --- | --- | --- |
| Minimum password length | `min_length` | `8` |
| Enforce strong password | `require_strong_password` | `false` |
| Show password generate button | `show_generate_button` | `true` |
| Generated password length | `generated_password_length` | `20` |
| Force password change on first login | `force_change_on_first_login` | `false` |
| Force password change after admin reset | `force_change_after_admin_reset` | `false` |
| Force password change after specific days | `force_change_after_days` | `false` |
| Password expiration period (days) | `password_expiration_days` | `90` |
| Require current password on change | `require_current_password` | `true` |
| Confirm new password | `require_password_confirmation` | `true` |
| Prevent reusing current password | `prevent_current_password_reuse` | `true` |
| Record last password change timestamp | `record_password_changed_at` | `true` |
| Terminate other sessions on change | `logout_other_sessions_on_change` | `true` |
| Prevent reuse of previous passwords | `prevent_password_reuse` | `false` |
| Number of previous passwords remembered | `password_history_count` | `5` |
| Show password strength indicator | `show_strength_indicator` | `true` |
| Allow showing and hiding password | `allow_reveal_password` | `true` |
| Allow copying generated password | `allow_copy_generated_password` | `true` |
| Log password change and reset events | `log_password_events` | `true` |
| Lock login after failed password attempts | `lockout_on_failed_logins` | `false` |
| Maximum failed login attempts | `max_failed_login_attempts` | `5` |
| Lockout duration (minutes) | `login_lockout_minutes` | `15` |
| Enable two-factor authentication (2FA) | `mfa_enabled` | `false` |
| Apply 2FA to (`all` / `roles`) | `mfa_scope` | `'all'` |
| Target job roles | `mfa_roles` | `[]` |
| Require two-factor authentication for all users | `mfa_required` | `false` |
| Allow Authenticator App (TOTP / QR Code) | `mfa_allow_app` | `true` |
| Allow Email verification code (OTP) | `mfa_allow_email` | `true` |
| Enable 2FA recovery codes | `mfa_app_recoverable` | `true` |

---

## Upgrading & Safe Removal

- **Upgrading**: Run `composer update majid-shafik/filament-password-policy`, clear cache (`php artisan optimize:clear`), and check `CHANGELOG.md` for any new migrations.
- **Safe Removal**:
  1. Remove `PasswordPolicyPlugin::make()` from your `PanelProvider` and remove `PasswordInput` / action usages from your resources.
  2. Run `composer remove majid-shafik/filament-password-policy`.
  3. Optionally roll back the published migrations if you no longer need `password_policy_settings`, `password_histories`, or the two columns on `users`. Existing hashed user passwords remain intact.

---

## Testing & Code Quality

```bash
composer test
composer test:lint
```

## License

MIT License — see [LICENSE](LICENSE).
