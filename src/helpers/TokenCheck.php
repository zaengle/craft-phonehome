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
     * @var int This is the recommended minimum length of a resolved token. Shorter tokens are still
     * honoured at request time, with a warning, so that existing sites keep reporting.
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
     * @var string The settings error for a token entered as a value rather than a reference.
     */
    public const LITERAL_ERROR = 'Store the token in an environment variable and enter it here as $VARIABLE_NAME, so it is not saved to project config.';

    /**
     * @var string The settings error for a value that starts with `$` but is not a reference Craft can resolve.
     */
    public const REFERENCE_SHAPE_ERROR = 'An environment variable reference must look like $VARIABLE_NAME.';

    /**
     * Whether a value is an environment variable reference in the one form this plugin accepts:
     * `$` followed by a variable name, with nothing before or after it.
     *
     * Craft's `App::parseEnv()` also resolves `$NAME/suffix` and `@alias` values, but neither is
     * accepted for the token. A suffix would be stored as part of the token, and an alias is not a
     * place to keep a secret. Craft does not resolve the `${NAME}` form at all.
     */
    public static function isReference(?string $value): bool
    {
        return preg_match('/^\$[A-Za-z_]\w*$/', trim((string)$value)) === 1;
    }

    /**
     * Whether a stored token is a value rather than a reference, so that it is saved in project
     * config. A blank value is not a literal; it is no token at all.
     */
    public static function isLiteral(?string $value): bool
    {
        return trim((string)$value) !== '' && !self::isReference($value);
    }

    /**
     * Validates the token as entered on the settings page. Only an environment variable reference
     * is accepted, because plugin settings are saved to project config, which sites commit to
     * their repositories. A reference is checked for shape only, because the variable may
     * legitimately be set in some environments and not others.
     *
     * A token already stored as a value keeps working at request time; this only stops a new one
     * from being saved.
     *
     * @return string|null An untranslated error message, or null when the value is acceptable
     */
    public static function settingsError(?string $value): ?string
    {
        $value = trim((string)$value);

        // Left to the required rule
        if ($value === '') {
            return null;
        }

        if (self::isReference($value)) {
            return null;
        }

        return str_starts_with($value, '$') ? self::REFERENCE_SHAPE_ERROR : self::LITERAL_ERROR;
    }
}
