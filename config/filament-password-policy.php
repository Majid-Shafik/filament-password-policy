<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Authenticatable User Model & Guard
    |--------------------------------------------------------------------------
    |
    | Leave null to automatically resolve from the active Filament panel guard
    | or Laravel's default auth configuration.
    |
    */
    'user_model' => null,

    'guard' => null,

    /*
    |--------------------------------------------------------------------------
    | User Primary Key Type
    |--------------------------------------------------------------------------
    |
    | Supported: 'bigint', 'uuid', 'ulid', 'string'
    | Used by the password_histories migration when creating user_id.
    |
    */
    'user_key_type' => 'bigint',

    /*
    |--------------------------------------------------------------------------
    | Database Table Names
    |--------------------------------------------------------------------------
    */
    'table_names' => [
        'settings' => 'password_policy_settings',
        'histories' => 'password_histories',
    ],

    /*
    |--------------------------------------------------------------------------
    | User Table Columns
    |--------------------------------------------------------------------------
    */
    'user_columns' => [
        'must_change_password' => 'must_change_password',
        'password_changed_at' => 'password_changed_at',
        'app_authentication_secret' => 'app_authentication_secret',
        'app_authentication_recovery_codes' => 'app_authentication_recovery_codes',
        'has_email_authentication' => 'has_email_authentication',
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache Settings
    |--------------------------------------------------------------------------
    */
    'cache' => [
        'key' => 'filament_password_policy:settings',
        'ttl_minutes' => 10,
        'store' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    |
    | Permissions checked via Gate / Spatie Permission / Filament Shield.
    | Set 'super_admin_role' (e.g. 'super_admin') only if you want that role
    | to bypass permission checks explicitly.
    |
    */
    'authorization' => [
        'manage_settings_permission' => 'manage_password_policy',
        'reset_password_permission' => 'reset_user_password',
        'force_change_permission' => 'force_user_password_change',
        'reset_two_factor_permission' => 'reset_user_two_factor',
        'super_admin_role' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Filament Navigation
    |--------------------------------------------------------------------------
    */
    'navigation' => [
        'group' => null,
        'label' => null,
        'sort' => 50,
        'slug' => 'password-policy',
    ],

    /*
    |--------------------------------------------------------------------------
    | Force Password Change Enforcement
    |--------------------------------------------------------------------------
    */
    'force_change' => [
        'enabled' => true,
        // ISO 8601 start date for config-only expiration, before any policy is saved.
        'expiration_started_at' => null,
        'slug' => 'force-password-change',
        'except_routes' => [
            'logout',
            'filament.*.auth.logout',
            'filament.*.auth.login',
            'up',
        ],
        'except_paths' => [
            'up',
        ],
        'allowed_livewire_components' => [],
        'intended_session_key' => 'filament_password_policy.intended_url',
    ],

    /*
    |--------------------------------------------------------------------------
    | External / SSO Account Exclusion
    |--------------------------------------------------------------------------
    |
    | Optional callable(Authenticatable $user, ?Request $request): bool
    | returning true when a user's password is managed externally.
    |
    */
    'external_auth' => [
        'exclude_callback' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Session & Token Termination
    |--------------------------------------------------------------------------
    */
    'sessions' => [
        'revoke_api_tokens' => true,
        'terminate_other_sessions_using' => null,
        'force_logout_cache_prefix' => 'filament_password_policy:force_logout_at:',
        'session_login_at_key' => 'filament_password_policy.login_at',
    ],

    /*
    |--------------------------------------------------------------------------
    | Login Lockout & Brute-Force Protection
    |--------------------------------------------------------------------------
    */
    'login_lockout' => [
        'enabled' => true,
        'cache_prefix' => 'filament_password_policy:login_lockout:',
        'show_remaining_attempts_warning' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Two-Factor Authentication (2FA / MFA)
    |--------------------------------------------------------------------------
    */
    'two_factor' => [
        'enabled' => true,
        'setup_slug' => 'two-factor-setup',
        'guide_enabled' => true,
        'guide_url' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Password Policy Settings
    |--------------------------------------------------------------------------
    */
    'defaults' => [
        'min_length' => 8,
        'require_strong_password' => false,
        'show_generate_button' => true,
        'generated_password_length' => 20,
        'force_change_on_first_login' => false,
        'force_change_after_admin_reset' => false,
        'force_change_after_days' => false,
        'password_expiration_days' => 90,
        'require_current_password' => true,
        'require_password_confirmation' => true,
        'prevent_current_password_reuse' => true,
        'record_password_changed_at' => true,
        'logout_other_sessions_on_change' => true,
        'prevent_password_reuse' => false,
        'password_history_count' => 5,
        'show_strength_indicator' => true,
        'allow_reveal_password' => true,
        'allow_copy_generated_password' => true,
        'log_password_events' => true,
        'lockout_on_failed_logins' => false,
        'max_failed_login_attempts' => 5,
        'login_lockout_minutes' => 15,
        'mfa_enabled' => false,
        'mfa_scope' => 'all',
        'mfa_roles' => [],
        'mfa_challenge_outside_scope' => false,
        'mfa_required' => false,
        'mfa_allow_app' => true,
        'mfa_allow_email' => true,
        'mfa_app_recoverable' => true,
    ],
];
