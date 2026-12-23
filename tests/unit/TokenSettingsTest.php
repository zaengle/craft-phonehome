<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use zaengle\phonehome\helpers\TokenCheck;
use zaengle\phonehome\tests\support\SettingsProbe;

/**
 * Covers how a token stored on the settings page is detected and displayed.
 */
class TokenSettingsTest extends TestCase
{
    private const TOKEN = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6';

    public function testALiteralStoredInProjectConfigIsDetected(): void
    {
        self::assertTrue((new SettingsProbe([], ['token' => self::TOKEN]))->getTokenStoredAsLiteral());
    }

    public function testAReferenceIsNotALiteral(): void
    {
        self::assertFalse((new SettingsProbe([], ['token' => '$PHONEHOME_TOKEN']))->getTokenStoredAsLiteral());
    }

    public function testNoTokenIsNotALiteral(): void
    {
        self::assertFalse((new SettingsProbe([], ['token' => null]))->getTokenStoredAsLiteral());
    }

    public function testATokenFromTheConfigFileIsNeverTreatedAsStoredInProjectConfig(): void
    {
        $settings = new SettingsProbe(['token' => self::TOKEN], ['token' => self::TOKEN]);

        self::assertTrue($settings->tokenSetInConfigFile());
        self::assertFalse($settings->getTokenStoredAsLiteral());
    }

    public function testTheSettingsPageNeverEchoesAStoredLiteral(): void
    {
        $settings = new SettingsProbe([], ['token' => self::TOKEN]);

        self::assertSame('', $settings->getTokenFieldValue());
        self::assertStringContainsString('environment variable', implode(' ', $settings->getTokenWarnings()));
        self::assertStringNotContainsString(self::TOKEN, implode(' ', $settings->getTokenWarnings()));
    }

    public function testTheSettingsPageShowsAReference(): void
    {
        $settings = new SettingsProbe([], ['token' => '$PHONEHOME_TOKEN']);

        self::assertSame('$PHONEHOME_TOKEN', $settings->getTokenFieldValue());
        self::assertSame([], $settings->getTokenWarnings());
    }

    public function testTheSettingsPageNeverEchoesATokenFromTheConfigFile(): void
    {
        $settings = new SettingsProbe(['token' => self::TOKEN], ['token' => self::TOKEN]);

        self::assertSame('', $settings->getTokenFieldValue());
    }

    public function testTheSettingsPageWarnsAboutAShortTokenFromTheConfigFile(): void
    {
        $settings = new SettingsProbe(['token' => 'tooShort42'], ['token' => 'tooShort42']);

        self::assertTrue($settings->getTokenTooShort());
        self::assertSame([TokenCheck::SHORT_TOKEN_REASON], $settings->getTokenWarnings());
        self::assertSame('', $settings->getTokenFieldValue());
    }

    public function testTheSettingsPageWarnsAboutAShortTokenSavedAsAValue(): void
    {
        $warnings = (new SettingsProbe([], ['token' => 'abc123']))->getTokenWarnings();

        self::assertCount(2, $warnings);
        self::assertContains(TokenCheck::SHORT_TOKEN_REASON, $warnings);
    }

    public function testTheModelIsMaskedOnlyWhileThePageIsBuilt(): void
    {
        $settings = new SettingsProbe([], ['token' => self::TOKEN]);

        [$values, $warnings] = $settings->withMaskedToken(
            fn() => [$settings->validationData(), $settings->getTokenWarnings()],
        );

        self::assertStringNotContainsString(self::TOKEN, json_encode($values, JSON_THROW_ON_ERROR));
        self::assertStringContainsString('environment variable', implode(' ', $warnings));
        self::assertSame(self::TOKEN, $settings->token);
    }

    public function testALongTokenIsNotTooShort(): void
    {
        self::assertFalse((new SettingsProbe([], ['token' => self::TOKEN]))->getTokenTooShort());
        self::assertFalse((new SettingsProbe([], ['token' => null]))->getTokenTooShort());
    }
}
