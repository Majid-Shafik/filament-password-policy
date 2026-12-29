# Changelog

All notable changes to `majid-shafik/filament-password-policy` will be documented in this file.

## v1.3.0 - 2026-12-29

### Added
- **Role-Scoped Two-Factor Authentication**:
  - Added `mfa_scope` (`all` or `roles`) and `mfa_roles` settings in `PasswordPolicySettingsPage`, `config/filament-password-policy.php`, and `PasswordPolicyService`, revealed conditionally once `mfa_enabled` is toggled on.
  - Auto-discovers roles from Spatie Permission (`roles` table) or `users.role` in `PasswordPolicySettingsPage` (falling back to `TagsInput`), validates non-empty roles when `mfa_scope === 'roles'`, and supports programmatic scoping via `PasswordPolicyPlugin::requireTwoFactorUsing(...)` or `User::requiresTwoFactorAuthentication()`.

## v1.2.0 - 2026-12-29

### Added
- **Optional & Enforced Two-Factor Authentication (2FA / MFA)**:
  - Added 5 policy settings in `PasswordPolicySettingsPage`, `config/filament-password-policy.php`, and `PasswordPolicyService`: `mfa_enabled` (default `false`), `mfa_required` (default `false`), `mfa_allow_app`, `mfa_allow_email`, and `mfa_app_recoverable`.
  - Added `HasTwoFactorAuthentication` trait and idempotent `add_two_factor_columns_to_users_table` migration stub supporting encrypted secrets/recovery codes and email OTP flags.
  - Added `TwoFactorSetupPage` and runtime enforcement inside `EnsurePasswordIsChanged` so mandatory 2FA works dynamically from the database even with `route:cache`, while preserving forced-password-change priority and external SSO exemption.
  - Added `ResetTwoFactorAction` for admins to clear a user's 2FA credentials, plus `TwoFactorAuthenticationReset` event and `reset_user_two_factor` permission.
  - Added architecture & trace diagram documentation in `docs/system-architecture-ar.md`.

## v1.1.2 - 2026-12-27

### Fixed
- Guarded `isPasswordExpired()`, `shouldForcePasswordChange()`, `persistAttributes()`, and `ForcePasswordChangeAction` against missing `must_change_password` / `password_changed_at` columns on `users` when migrations have not been executed yet, preventing `SQLSTATE[42S22] Column not found` errors and premature expiration lockouts.

## v1.1.1 - 2026-12-27

### Fixed
- Fixed an infinite redirect loop (`ERR_TOO_MANY_REDIRECTS`) in `EnsurePasswordIsChanged` when the Laravel application is hosted in a subdirectory (e.g. `/subfolder/public/admin/force-password-change`), by matching the route controller/route name and stripping base/APP_URL prefixes before comparing request paths.

## v1.1.0 - 2026-12-17

### Added
- **Login Lockout & Brute-Force Protection**:
  - Added 3 configurable policy settings (`lockout_on_failed_logins`, `max_failed_login_attempts` default `5`, `login_lockout_minutes` default `15`) in `PasswordPolicySettingsPage`, `config/filament-password-policy.php`, and `PasswordPolicyService`.
  - Automatically tracks failed login attempts across both Filament Login pages (overriding Filament's hardcoded 5-attempt/60s rate limit when enabled) and standard Laravel Auth (`Attempting`, `Failed`, `Login` events).
  - Sends clear bilingual (Arabic/English) Filament warning notifications with remaining attempts, danger lockout notifications + form validation errors with remaining block time, dispatches the `LoginLockedOut` event, and clears lockouts on successful login or admin password reset.

## v1.0.2 - 2026-12-15

### Fixed
- Synced the live `PasswordInput` strength indicator immediately when clicking the Generate password action (`wire:model` `$watch`, Livewire `commit` hook, and `fpp-password-generated` event) and ensured the indicator spans full field width cleanly in modals and RTL layouts.

## v1.0.1 - 2026-12-15

### Added
- Support for both **Filament 4** (Livewire 3) and **Filament 5** (Livewire 4) via `"filament/filament": "^4.0|^5.0"` and dual Livewire component resolution (`livewire.finder` / `ComponentRegistry`) in `EnsurePasswordIsChanged`.

## v1.0.0 - 2026-12-13

### Added
- **Centralized Settings Page (`PasswordPolicySettingsPage`)**: Manage 19 password policy settings across 4 logical groups with conditional field visibility, database persistence, configurable caching, automatic cache invalidation, and a confirmation-guarded Restore Defaults action.
- **Periodic Password Expiration**: Optional `force_change_after_days` enforcement with configurable `password_expiration_days` (default: 90 days) in `PasswordPolicyService` and `EnsurePasswordIsChanged`.
- **Unified Validation & Lifecycle Service (`PasswordPolicyService` & `PasswordPolicy` Facade)**:
  - Native Laravel `Password::min()` rule integration with full Arabic/English localization (falling back to `.env` `APP_LOCALE` when runtime translator locale is unset).
  - Strong password enforcement (uppercase, lowercase, digit, symbol) and hash algorithm byte-limit protection (72 bytes for bcrypt, 128 bytes for others) without silent truncation.
  - Current password reuse prevention and configurable hashed password history tracking with automatic pruning.
  - Unified lifecycle handlers for user creation, self-service password change, admin password reset, forgot-password broker reset, and manual force password change.
  - Cross-driver session termination (`database`, `file`, `redis`, `array`) and optional API token revocation (`$user->tokens()`), returning an explicit capability report when stateless guards are active.
- **CSPRNG Password Generator (`PasswordGenerator`)**: Cryptographically secure `random_int()` generator defaulting to 20 characters and always producing strong characters.
- **Reusable Filament Form Component (`PasswordInput`)**: Fluent `PasswordInput::make('password')` supporting `forCreate()`, `forEdit()`, `forReset()`, `forSelfChange()`, `withCurrentPassword()`, reveal toggle, generate & copy suffix actions, auto-filled confirmation, and an embedded light/dark RTL/LTR strength & rule-checklist indicator.
- **Force Password Change Enforcement**: Dedicated `ForcePasswordChangePage` and `EnsurePasswordIsChanged` middleware blocking direct URLs, unauthorized Livewire updates, and JSON/API calls without redirect loops, while exempting externally managed SSO accounts.
- **Reusable Admin Actions**: `ResetPasswordAction` and `ForcePasswordChangeAction` ready for existing `UserResource` tables/pages.
- **Events & Audit Logging**: Dispatches 6 non-sensitive Laravel events (`PasswordSetOnUserCreated`, `UserPasswordChanged`, `AdminPasswordReset`, `ForcePasswordChangeEnabled`, `ForcePasswordChangeCompleted`, `PasswordPolicySettingsUpdated`) and writes sanitized logs without ever recording plaintext passwords or hashes.
- **Safe Installation**: `php artisan password-policy:install` command, `bigint`/`uuid`/`ulid`/`string` user primary key support in migrations, and multi-panel / multi-guard `PasswordPolicyPlugin`.
