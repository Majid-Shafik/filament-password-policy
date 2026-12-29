<?php

return [
    'settings' => [
        'title' => 'Password Policy',
        'description' => 'Centralized configuration for password complexity, generation, forced changes, history reuse, and session termination.',
        'save_button' => 'Save Password Policy Settings',
        'save_success' => 'Password policy settings saved successfully.',
        'reset_defaults' => 'Restore Defaults',
        'reset_confirm_heading' => 'Restore Password Policy Defaults',
        'reset_confirm_description' => 'All password policy settings will be reset to their default values without affecting existing user passwords.',
        'reset_success' => 'Password policy default settings restored successfully.',
        'groups' => [
            'complexity' => [
                'title' => 'Complexity & Length Rules',
                'description' => 'Define minimum length and complexity requirements for passwords.',
            ],
            'generation_ui' => [
                'title' => 'Generation & Input UX',
                'description' => 'Controls for password generation, copy button, visibility toggle, and strength meter.',
            ],
            'change_enforcement' => [
                'title' => 'Forced Change & Verification',
                'description' => 'Controls for mandatory password changes, current password checks, and timestamp tracking.',
            ],
            'history_sessions_audit' => [
                'title' => 'History, Sessions & Auditing',
                'description' => 'Prevent password reuse, terminate other sessions, and audit password events.',
            ],
            'login_protection' => [
                'title' => 'Login Lockout & Brute-Force Protection',
                'description' => 'Limit consecutive wrong password attempts and temporarily block login with clear user alerts.',
            ],
            'two_factor' => [
                'title' => 'Two-Factor Authentication (2FA / MFA)',
                'description' => 'Optionally enable system-wide two-factor authentication, require setup for users, and choose allowed verification methods.',
            ],
        ],
        'fields' => [
            'min_length' => [
                'label' => 'Minimum password length',
                'helper' => 'Minimum number of characters required for any new password (default: 8).',
            ],
            'require_strong_password' => [
                'label' => 'Enforce strong password',
                'helper' => 'Requires at least one uppercase English letter, one lowercase English letter, one digit, and one special symbol.',
            ],
            'show_generate_button' => [
                'label' => 'Show password generate button',
                'helper' => 'Displays a button inside password inputs to generate a cryptographically secure random password.',
            ],
            'generated_password_length' => [
                'label' => 'Generated password length',
                'helper' => 'Length used when generating passwords; cannot be less than minimum length (default: 20).',
            ],
            'force_change_on_first_login' => [
                'label' => 'Force password change on first login',
                'helper' => 'Automatically require newly created local-password users to change their password on first login.',
            ],
            'force_change_after_admin_reset' => [
                'label' => 'Force password change after admin reset',
                'helper' => 'Automatically require the user to change their password after an admin resets or updates it.',
            ],
            'force_change_after_days' => [
                'label' => 'Force password change after specific days',
                'helper' => 'Count from the last recorded change. If unknown, the grace period starts when expiration is enabled and saved.',
            ],
            'password_expiration_days' => [
                'label' => 'Password expiration period (days)',
                'helper' => 'Number of days before a user is forced to change their password (default: 90).',
            ],
            'require_current_password' => [
                'label' => 'Require current password on change',
                'helper' => 'Verify the user\'s current password when they change their own password.',
            ],
            'require_password_confirmation' => [
                'label' => 'Confirm new password',
                'helper' => 'Display and validate a password confirmation field before saving.',
            ],
            'prevent_current_password_reuse' => [
                'label' => 'Prevent reusing current password',
                'helper' => 'Reject new passwords that match the user\'s current password.',
            ],
            'record_password_changed_at' => [
                'label' => 'Record last password change timestamp',
                'helper' => 'Store the timestamp of the last password change or reset on the user account.',
            ],
            'logout_other_sessions_on_change' => [
                'label' => 'Terminate other sessions on password change',
                'helper' => 'Invalidate all other active sessions on change or admin reset while keeping the user\'s current session.',
            ],
            'prevent_password_reuse' => [
                'label' => 'Prevent reuse of previous passwords',
                'helper' => 'Keep hashed history of previous passwords and prevent reusing them (tracks passwords recorded after enabling).',
            ],
            'password_history_count' => [
                'label' => 'Number of previous passwords remembered',
                'helper' => 'How many previous hashed passwords to compare against (default: 5).',
            ],
            'show_strength_indicator' => [
                'label' => 'Show password strength indicator',
                'helper' => 'Display a live strength bar and policy rule checklist below password fields.',
            ],
            'allow_reveal_password' => [
                'label' => 'Allow showing and hiding password',
                'helper' => 'Enable the reveal toggle button on password fields.',
            ],
            'allow_copy_generated_password' => [
                'label' => 'Allow copying generated password',
                'helper' => 'Display a copy-to-clipboard button on password fields.',
            ],
            'log_password_events' => [
                'label' => 'Log password change and reset events',
                'helper' => 'Record password policy actions and dispatch Laravel events without ever storing plaintext passwords or hashes.',
            ],
            'lockout_on_failed_logins' => [
                'label' => 'Lock login after failed password attempts',
                'helper' => 'Temporarily block login attempts for a configured duration once a user exceeds the allowed wrong password attempts.',
            ],
            'max_failed_login_attempts' => [
                'label' => 'Maximum failed login attempts',
                'helper' => 'Number of wrong password attempts allowed before temporary lockout (default: 5).',
            ],
            'login_lockout_minutes' => [
                'label' => 'Lockout duration (minutes)',
                'helper' => 'How many minutes the user is blocked from trying to log in again after exhausting allowed attempts (default: 15).',
            ],
            'mfa_enabled' => [
                'label' => 'Enable two-factor authentication (2FA)',
                'helper' => 'Allow users to protect their accounts with an authenticator app or email verification code.',
            ],
            'mfa_scope' => [
                'label' => 'Apply 2FA to',
                'helper' => 'Choose whether two-factor authentication applies to all job roles or specific roles only.',
                'options' => [
                    'all' => 'All job roles (all users)',
                    'roles' => 'Specific job roles only',
                ],
            ],
            'mfa_roles' => [
                'label' => 'Target job roles',
                'helper' => 'Select or enter the role names to which two-factor authentication applies.',
                'placeholder' => 'Add role name (e.g. super_admin, finance)',
            ],
            'mfa_challenge_outside_scope' => [
                'label' => 'Challenge enrolled users outside the selected roles',
                'helper' => 'When disabled, users who leave the selected roles can sign in without a code. Their enrolled methods are retained.',
            ],
            'mfa_required' => [
                'label' => 'Require two-factor authentication for all users',
                'helper' => 'Force local-account users to set up at least one 2FA method before accessing the system (external SSO accounts are exempt).',
            ],
            'mfa_allow_app' => [
                'label' => 'Allow Authenticator App (TOTP / QR Code)',
                'helper' => 'Allow users to pair authenticator apps such as Google Authenticator or Authy.',
            ],
            'mfa_app_recoverable' => [
                'label' => 'Enable 2FA recovery codes',
                'helper' => 'Generate one-time recovery codes when a user sets up an authenticator app.',
            ],
            'mfa_allow_email' => [
                'label' => 'Allow Email verification code (OTP)',
                'helper' => 'Allow users to receive a one-time verification code via email on sign-in.',
            ],
        ],
    ],
    'fields' => [
        'password' => 'New password',
        'password_confirmation' => 'Confirm new password',
        'current_password' => 'Current password',
        'generate' => 'Generate password',
        'copy' => 'Copy password',
        'copied' => 'Password copied to clipboard',
        'copy_empty' => 'No password to copy',
        'edit_helper' => 'Leave blank to keep the current password unchanged.',
    ],
    'strength' => [
        'label' => 'Password strength:',
        'levels' => [
            'empty' => 'Not entered',
            'weak' => 'Weak',
            'medium' => 'Medium',
            'strong' => 'Strong',
            'very_strong' => 'Very strong',
        ],
        'rules' => [
            'min_length' => 'Minimum length (at least :min characters)',
            'uppercase' => 'At least one uppercase English letter (A-Z)',
            'lowercase' => 'At least one lowercase English letter (a-z)',
            'number' => 'At least one number (0-9)',
            'symbol' => 'At least one special symbol (!@#$...)',
        ],
    ],
    'validation' => [
        'min_length' => 'The password must be at least :min characters.',
        'password_mismatch' => 'The password confirmation does not match.',
        'current_password_invalid' => 'The current password is incorrect.',
        'required' => 'This field is required.',
        'generated_length_lt_min' => 'Generated password length cannot be less than minimum password length.',
        'uppercase_required' => 'The password must contain at least one uppercase English letter.',
        'lowercase_required' => 'The password must contain at least one lowercase English letter.',
        'number_required' => 'The password must contain at least one number.',
        'symbol_required' => 'The password must contain at least one special symbol.',
        'max_bytes_exceeded' => 'The password exceeds the maximum supported length of :max bytes for the hashing algorithm.',
        'cannot_reuse_current' => 'You cannot reuse your current password as the new password.',
        'cannot_reuse_history' => 'You cannot reuse any of your last :count previous passwords.',
        'history_unavailable' => 'Password history is unavailable. Contact your administrator.',
        'external_account_blocked' => 'This account is managed by an external identity provider and cannot be forced to change a local password.',
        'unauthorized' => 'You are not authorized to perform this action.',
        'mfa_no_method_selected' => 'At least one two-factor authentication method (Authenticator App or Email) must be enabled.',
        'mfa_roles_required' => 'Please specify at least one job role when applying two-factor authentication to specific roles.',
        'mfa_user_model_not_ready' => 'The User model (:model) is not configured for two-factor authentication yet. Implement Filament\'s HasAppAuthentication / HasEmailAuthentication interfaces (or add the HasTwoFactorAuthentication trait) and run the 2FA migration.',
        'mfa_columns_missing' => 'Two-factor authentication database columns are missing on the users table. Run `php artisan vendor:publish --tag=filament-password-policy-migrations` and `php artisan migrate` first.',
    ],
    'force_change' => [
        'title' => 'Mandatory Password Change',
        'heading' => 'Password Change Required to Continue',
        'subheading' => 'Your account requires a password change. Please set a new password compliant with the password policy before accessing the rest of the system.',
        'submit' => 'Save New Password & Continue',
        'logout' => 'Log Out',
        'success' => 'Password updated and mandatory change requirement cleared successfully.',
        'api_blocked' => 'You must change your password before accessing this resource.',
    ],
    'admin_actions' => [
        'reset_password' => 'Reset Password',
        'reset_password_heading' => 'Reset User Password',
        'reset_password_description' => 'Set a new local password for this user following the active password policy without exposing the current password.',
        'reset_password_success' => 'User password reset successfully.',
        'force_change' => 'Force Password Change',
        'force_change_heading' => 'Force User to Change Password',
        'force_change_description' => 'The user will be required to change their password on next login or request without modifying their current password.',
        'force_change_success' => 'Mandatory password change flag enabled for this user.',
        'reset_two_factor' => 'Reset 2FA',
        'reset_two_factor_heading' => 'Reset User Two-Factor Authentication',
        'reset_two_factor_description' => 'Disable and clear all two-factor authentication secrets, recovery codes, and email 2FA settings for this user so they can regain access and re-enroll.',
        'reset_two_factor_success' => 'Two-factor authentication has been reset for this user.',
    ],
    'two_factor' => [
        'title' => 'Two-Factor Authentication Setup',
        'heading' => 'Two-Factor Authentication Required',
        'subheading' => 'Your organization requires two-factor authentication. Set up at least one verification method below before accessing the rest of the system.',
        'continue' => 'Continue to Dashboard',
        'logout' => 'Log Out',
        'guide_button' => 'Need help? Open Step-by-Step 2FA Guide',
        'api_blocked' => 'You must complete two-factor authentication setup before accessing this resource.',
    ],
    'login_lockout' => [
        'warning_title' => 'Invalid password attempt',
        'remaining_attempts' => '{1} Incorrect password. :count attempt remaining before login is locked for :minutes minute(s).|[2,*] Incorrect password. :count attempts remaining before login is locked for :minutes minute(s).',
        'locked_title' => 'Login temporarily blocked',
        'locked_body_minutes' => '{1} Too many failed password attempts. Please try again in :minutes minute.|[2,*] Too many failed password attempts. Please try again in :minutes minutes.',
        'locked_body_seconds' => '{1} Too many failed password attempts. Please try again in :seconds second.|[2,*] Too many failed password attempts. Please try again in :seconds seconds.',
    ],
];
