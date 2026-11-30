<?php

namespace zaengle\phonehome\helpers;

use zaengle\phonehome\enums\TokenDecision;

/**
 * Decides whether a request's token is accepted. Kept free of Craft so every branch can be tested
 * without a booted application.
 */
class TokenCheck
{
    /**
     * @var int This is the shortest token the settings will accept as a literal value. Shorter tokens are
     * still honoured at request time, with a warning, so that existing sites keep reporting.
     */
    public const MIN_LENGTH = 32;

    /**
     * Decides how to answer a request.
     *
     * A missing or empty configured token rejects every request, so that a site which has not been
     * given a token can never be read with an empty header. Outside dev mode every failure gets the
     * same answer, so a wrong token cannot be used to confirm that the plugin is installed.
     */
    public static function decide(?string $provided, ?string $configured, bool $devMode): TokenDecision
    {
        $provided ??= '';
        $configured ??= '';

        if ($configured !== '' && $provided !== '' && hash_equals($configured, $provided)) {
            return TokenDecision::Accept;
        }

        return $devMode ? TokenDecision::RejectLoudly : TokenDecision::RejectQuietly;
    }

    /**
     * Explains a rejection. Only ever shown in dev mode.
     */
    public static function failureReason(?string $provided, ?string $configured): string
    {
        if ($configured === null || $configured === '') {
            return 'No token is configured for this site';
        }

        if ($provided === null || $provided === '') {
            return 'A token is required';
        }

        return 'Invalid token';
    }

    /**
     * Normalises the token as resolved from settings into a usable string, or null when there is none.
     *
     * Craft 4 resolves a `$VAR` reference to an unset variable as the reference itself, so an unset
     * `$PHONEHOME_TOKEN` would otherwise make the literal string `$PHONEHOME_TOKEN` the token. That
     * case, a boolean from a `true`/`false` variable, and a blank value all count as no token.
     *
     * The unresolved case is recognised by comparing against the raw setting, so that a variable
     * whose real value happens to start with `$` is still honoured.
     */
    public static function normaliseConfigured(mixed $resolved, ?string $raw = null): ?string
    {
        if (!is_string($resolved) || trim($resolved) === '') {
            return null;
        }

        if ($raw !== null && trim($resolved) === trim($raw) && preg_match('/^\$\w+$/', trim($resolved)) === 1) {
            return null;
        }

        return $resolved;
    }

    /**
     * Whether a resolved token is shorter than the recommended minimum.
     */
    public static function isShort(string $token): bool
    {
        return strlen($token) < self::MIN_LENGTH;
    }

    /**
     * Validates the token as entered in settings. A `$VAR` reference is checked for shape only,
     * because the variable may legitimately be set in some environments and not others.
     *
     * @return string|null An untranslated error message, or null when the value is acceptable
     */
    public static function settingsError(?string $value): ?string
    {
        $value = trim((string)$value);

        if ($value === '') {
            return null;
        }

        if (str_starts_with($value, '$')) {
            return preg_match('/^\$[A-Za-z_]\w*$/', $value) === 1
                ? null
                : 'An environment variable reference must look like $VARIABLE_NAME.';
        }

        if (self::isShort($value)) {
            return 'The token must be at least ' . self::MIN_LENGTH . ' characters long.';
        }

        return null;
    }
}
