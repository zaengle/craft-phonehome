<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use zaengle\phonehome\models\Settings;
use zaengle\phonehome\tests\support\ReportProbe;

/**
 * Covers the settings that are honoured only from the config file, and the redaction of the
 * environment values one of them reports.
 */
class FileOnlySettingsTest extends TestCase
{
    public function testReadsAnArrayFromTheConfigFile(): void
    {
        self::assertSame(['DEPLOY_ID'], Settings::fileOnlyValue(['additionalEnvKeys' => ['DEPLOY_ID']], 'additionalEnvKeys'));
    }

    public function testAMissingOrMalformedValueIsEmpty(): void
    {
        self::assertSame([], Settings::fileOnlyValue([], 'additionalEnvKeys'));
        self::assertSame([], Settings::fileOnlyValue(['additionalEnvKeys' => 'DEPLOY_ID'], 'additionalEnvKeys'));
        self::assertSame([], Settings::fileOnlyValue(['additionalEnvKeys' => null], 'additionalEnvKeys'));
    }

    public function testEveryArraySettingIsFileOnly(): void
    {
        self::assertSame(
            ['additionalEnvKeys', 'verification'],
            Settings::FILE_ONLY_SETTINGS,
        );
    }

    public function testAKeyNamedLikeASecretIsRedacted(): void
    {
        $report = new ReportProbe();
        $meta = $report->redactMeta(['STRIPE_SECRET_KEY' => 'sk_live_abc']);

        self::assertSame(str_repeat('•', strlen('sk_live_abc')), $meta['STRIPE_SECRET_KEY']);
    }

    /**
     * Which names count as sensitive is Craft's decision. What the plugin owns is handing Craft
     * every reported value under its own name, before credentials are stripped from it.
     */
    public function testEveryValueIsHandedToCraftUnderItsOwnName(): void
    {
        $report = new ReportProbe();
        $report->redactMeta([
            'DEPLOY_ID' => '2026-11-30.1',
            'DATABASE_URL' => 'mysql://craft:hunter2@db/craft',
            'FEATURE_ON' => true,
        ]);

        self::assertSame([
            ['DEPLOY_ID', '2026-11-30.1'],
            ['DATABASE_URL', 'mysql://craft:hunter2@db/craft'],
            ['FEATURE_ON', true],
        ], $report->redactCalls);
    }

    public function testADsnLosesItsCredentials(): void
    {
        $meta = (new ReportProbe())->redactMeta([
            'DATABASE_URL' => 'mysql://craft:hunter2@db:3306/craft',
            'CACHE_URL' => 'redis://default:pw@cache:6379?timeout=5',
        ]);

        self::assertSame('mysql://db:3306/craft', $meta['DATABASE_URL']);
        self::assertSame('redis://cache:6379', $meta['CACHE_URL']);
    }

    public function testAnOrdinaryValuePassesThrough(): void
    {
        $meta = (new ReportProbe())->redactMeta(['DEPLOY_ID' => '2026-11-30.1', 'FEATURE_ON' => true]);

        self::assertSame(['DEPLOY_ID' => '2026-11-30.1', 'FEATURE_ON' => true], $meta);
    }
}
