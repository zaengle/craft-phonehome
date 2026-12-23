<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use zaengle\phonehome\models\Settings;
use zaengle\phonehome\services\Report;
use zaengle\phonehome\tests\support\ReportProbe;
use zaengle\phonehome\tests\support\SettingsProbe;

/**
 * Covers the removal of phpinfo() output from the report, and that the old request parameter and
 * config setting are still accepted.
 */
class PhpInfoRemovedTest extends TestCase
{
    /**
     * The `info` key, kept as null through API 1.x, is gone from API 2.0.0.
     */
    public function testThePhpSectionNeverCarriesPhpInfo(): void
    {
        self::assertSame(
            ['name' => 'PHP', 'version' => PHP_VERSION],
            (new ReportProbe())->phpSection(),
        );
        self::assertFalse(method_exists(Report::class, 'phpInfo'));
    }

    /**
     * An older caller that sends `expandPhpInfo` gets the same answer as one that does not. The
     * controller no longer reads the parameter at all, so it cannot matter what the site's config
     * file says about `allowPhpInfo`.
     */
    public function testTheExpandPhpInfoParameterIsIgnored(): void
    {
        $source = file_get_contents(__DIR__ . '/../../src/Http/Controllers/ApiController.php');
        self::assertIsString($source);

        self::assertStringNotContainsString("getBodyParam('expandPhpInfo'", $source);
        self::assertStringContainsString('report->getInfo())', $source);
        self::assertFalse(method_exists(Settings::class, 'getAllowPhpInfo'));
    }

    /**
     * Craft applies a plugin's config file with setAttributes($settings, false), which skips any key
     * that is not a settings attribute. A config file that still sets `allowPhpInfo` therefore loads,
     * and the setting is reported as removed so that the site is told it has no effect.
     */
    public function testAnOldConfigFileWithAllowPhpInfoStillLoads(): void
    {
        $fileConfig = ['token' => '$PHONEHOME_TOKEN', 'allowPhpInfo' => true];
        $settings = new SettingsProbe($fileConfig);

        $settings->setAttributes($fileConfig, false);

        self::assertSame('$PHONEHOME_TOKEN', $settings->token);
        self::assertSame(['allowPhpInfo'], Settings::removedSettingsIn($fileConfig));
        self::assertStringContainsString('allowPhpInfo', Settings::removedSettingsWarning(['allowPhpInfo']));
        self::assertStringNotContainsString('database backups', Settings::removedSettingsWarning(['allowPhpInfo']));
    }

    public function testCraftAppliesPluginSettingsWithoutRequiringEveryKeyToBeAnAttribute(): void
    {
        $source = file_get_contents(__DIR__ . '/../../vendor/craftcms/yii2-adapter/legacy/base/Plugin.php');
        self::assertIsString($source);

        self::assertMatchesRegularExpression('/function setSettings\(.*?->setAttributes\(\$settings, false\)/s', $source);
    }
}
