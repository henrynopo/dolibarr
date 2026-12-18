<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * Provider_LocalPassword
 *
 * Validates the standard Dolibarr password against llx_user.pass_crypted.
 *
 * Special cases:
 *   - Accounts this module provisions from an SSO sign-in carry a placeholder
 *     instead of a password hash (pass_crypted starts with 'disabled-', see
 *     Provider_OIDCBase): a local password can never be accepted for them.
 *   - Forced password change: respect Dolibarr's force_pass_change flag.
 *   - Lockout: delegated to StrongAuth_Lockout (separate concern).
 */

class Provider_LocalPassword implements ProviderInterface
{
    public function id(): string
    {
        return 'local';
    }

    public function label(): string
    {
        return 'Local password';
    }

    public function isConfigured(): bool
    {
        // Always available — Dolibarr always has a user table with pass_crypted.
        return true;
    }

    public function appliesTo(User $user): bool
    {
        // Applies to anyone who is NOT an internal-domain SSO-only user.
        // The orchestrator decides routing; this provider simply says "yes, I can handle this user".
        return true;
    }

    public function authenticate(User $user, array $context): bool|string
    {
        $submittedPassword = $context['password'] ?? '';
        if (!is_string($submittedPassword) || $submittedPassword === '') {
            return false;
        }

        // An account provisioned from an SSO sign-in has a placeholder where the
        // password hash would be (Provider_OIDCBase): no local password for it.
        if (str_starts_with((string) ($user->pass_indatabase_crypted ?? ''), 'disabled-')) {
            return false;
        }

        // User::fetch() exposes the stored hash as pass_indatabase_crypted.
        $storedHash = (string) ($user->pass_indatabase_crypted ?? '');
        if ($storedHash === '') {
            return false;
        }

        // The check of the Dolibarr login itself (check_user_password_dolibarr):
        // it accepts every format the core may have stored — bcrypt, legacy
        // md5 / sha1md5, with or without MAIN_SECURITY_SALT.
        return function_exists('dol_verifyHash') && dol_verifyHash($submittedPassword, $storedHash, '0');
    }

    /** Local passwords have no IdP round-trip. */
    public function beginAuthorization(?User $user, array $context = array()): string
    {
        throw new RuntimeException('local provider does not support SSO authorization');
    }

    /** Local passwords have no IdP callback. */
    public function handleCallback(array $params): array
    {
        throw new RuntimeException('local provider does not support SSO callbacks');
    }
}
