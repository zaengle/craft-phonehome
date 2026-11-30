<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use zaengle\phonehome\enums\TokenDecision;
use zaengle\phonehome\helpers\TokenCheck;

/**
 * Covers the request token decision, the normalisation of the configured token, and the settings rule.
 */
class TokenCheckTest extends TestCase
{
    private const TOKEN = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6';

    /**
     * @dataProvider decisionProvider
     */
    public function testDecide(?string $provided, ?string $configured, bool $devMode, TokenDecision $expected): void
    {
        self::assertSame($expected, TokenCheck::decide($provided, $configured, $devMode));
    }

    /**
     * @return array<string, array{string|null, string|null, bool, TokenDecision}>
     */
    public static function decisionProvider(): array
    {
        return [
            'matching token' => [self::TOKEN, self::TOKEN, false, TokenDecision::Accept],
            'matching token in dev mode' => [self::TOKEN, self::TOKEN, true, TokenDecision::Accept],
            'matching short token is still accepted' => ['short', 'short', false, TokenDecision::Accept],
            'wrong token' => ['nope', self::TOKEN, false, TokenDecision::RejectQuietly],
            'wrong token in dev mode' => ['nope', self::TOKEN, true, TokenDecision::RejectLoudly],
            'missing header' => [null, self::TOKEN, false, TokenDecision::RejectQuietly],
            'missing header in dev mode' => [null, self::TOKEN, true, TokenDecision::RejectLoudly],
            'empty header' => ['', self::TOKEN, false, TokenDecision::RejectQuietly],
            'no token configured' => [self::TOKEN, null, false, TokenDecision::RejectQuietly],
            'no token configured in dev mode' => [self::TOKEN, null, true, TokenDecision::RejectLoudly],
            'empty header against no token' => ['', null, false, TokenDecision::RejectQuietly],
            'empty header against empty token' => ['', '', false, TokenDecision::RejectQuietly],
            'missing header against no token' => [null, null, true, TokenDecision::RejectLoudly],
            'prefix of the token' => [substr(self::TOKEN, 0, 10), self::TOKEN, false, TokenDecision::RejectQuietly],
        ];
    }

    public function testFailureReasons(): void
    {
        self::assertSame('No token is configured for this site', TokenCheck::failureReason(self::TOKEN, null));
        self::assertSame('No token is configured for this site', TokenCheck::failureReason(null, ''));
        self::assertSame('A token is required', TokenCheck::failureReason(null, self::TOKEN));
        self::assertSame('A token is required', TokenCheck::failureReason('', self::TOKEN));
        self::assertSame('Invalid token', TokenCheck::failureReason('nope', self::TOKEN));
    }

    /**
     * @dataProvider configuredProvider
     */
    public function testNormaliseConfigured(mixed $resolved, ?string $raw, ?string $expected): void
    {
        self::assertSame($expected, TokenCheck::normaliseConfigured($resolved, $raw));
    }

    /**
     * @return array<string, array{mixed, string|null, string|null}>
     */
    public static function configuredProvider(): array
    {
        return [
            'a resolved token' => [self::TOKEN, '$PHONEHOME_TOKEN', self::TOKEN],
            'a literal token' => [self::TOKEN, self::TOKEN, self::TOKEN],
            'null' => [null, null, null],
            'empty' => ['', '$PHONEHOME_TOKEN', null],
            'whitespace' => ['   ', '   ', null],
            'an unresolved reference' => ['$PHONEHOME_TOKEN', '$PHONEHOME_TOKEN', null],
            'an unresolved reference with surrounding space' => ['$PHONEHOME_TOKEN', ' $PHONEHOME_TOKEN ', null],
            'a boolean from a true/false variable' => [true, '$PHONEHOME_TOKEN', null],
            'a variable whose value starts with a dollar sign' => ['$Abc123', '$PHONEHOME_TOKEN', '$Abc123'],
            'a token that merely contains a dollar sign' => ['abc$def', 'abc$def', 'abc$def'],
        ];
    }

    public function testIsShort(): void
    {
        self::assertTrue(TokenCheck::isShort(str_repeat('x', TokenCheck::MIN_LENGTH - 1)));
        self::assertFalse(TokenCheck::isShort(str_repeat('x', TokenCheck::MIN_LENGTH)));
    }

    /**
     * @dataProvider settingsProvider
     */
    public function testSettingsError(?string $value, bool $valid): void
    {
        self::assertSame($valid, TokenCheck::settingsError($value) === null);
    }

    /**
     * @return array<string, array{string|null, bool}>
     */
    public static function settingsProvider(): array
    {
        return [
            'a long literal' => [self::TOKEN, true],
            'a short literal' => ['abc123', false],
            'one character short' => [str_repeat('x', TokenCheck::MIN_LENGTH - 1), false],
            'an env var reference' => ['$PHONEHOME_TOKEN', true],
            'a malformed env var reference' => ['$PHONEHOME-TOKEN', false],
            'a bare dollar sign' => ['$', false],
            'blank is left to the required rule' => ['', true],
            'null is left to the required rule' => [null, true],
        ];
    }
}
