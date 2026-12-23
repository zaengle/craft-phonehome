<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use zaengle\phonehome\models\Settings;
use zaengle\phonehome\services\Report;
use zaengle\phonehome\tests\support\ReportShapeProbe;
use zaengle\phonehome\tests\support\SettingsProbe;

/**
 * Covers the two shapes of the report: the default one, which carries only the fields the dashboard
 * and the verification runner use, and the full one, which a site turns on in its config file.
 */
class ReportShapeTest extends TestCase
{
    private const EXPECTED_SLIM_KEYS = [
        'api_version',
        'build_id',
        'timestamp',
        'php_version',
        'craft_version',
        'craft_edition',
        'ip_address',
        'environment',
        'dev_mode',
        'composer_lock_updated',
        'revision',
        'npm',
        'system',
        'plugins',
        'modules',
        'updates',
        'features',
        'status_checks',
        'verification',
        'verification_coverage',
    ];

    public function testTheDefaultReportCarriesExactlyTheSlimKeys(): void
    {
        $probe = new ReportShapeProbe();
        $report = $probe->getInfo();

        self::assertSame(self::EXPECTED_SLIM_KEYS, array_keys($report));
        self::assertSame(self::EXPECTED_SLIM_KEYS, Report::SLIM_KEYS);
        self::assertArrayNotHasKey('meta', $report);
        self::assertNotContains('meta', $probe->built, 'The default report must not collect the meta section.');
    }

    public function testTheDefaultSystemSectionCarriesOnlyTheOsAndDatabase(): void
    {
        $system = (new ReportShapeProbe())->getInfo()['system'];

        self::assertSame(['os', 'database'], array_keys($system));
        self::assertSame(Report::SLIM_SYSTEM_KEYS, array_keys($system));
        self::assertSame(['name', 'version'], array_keys($system['os']));
        self::assertSame(['name', 'version', 'row_formats'], array_keys($system['database']));
        self::assertArrayNotHasKey('php', $system);
        self::assertArrayNotHasKey('image', $system);
        self::assertArrayNotHasKey('craft', $system);
    }

    public function testTheFullReportAddsMetaAndTheRestOfSystem(): void
    {
        $report = (new ReportShapeProbe(true))->getInfo();

        $expected = self::EXPECTED_SLIM_KEYS;
        array_splice($expected, array_search('status_checks', $expected, true), 0, ['meta']);

        self::assertSame($expected, array_keys($report));
        self::assertSame(array_keys(ReportShapeProbe::fullSystem()), array_keys($report['system']));
    }

    public function testBothShapesAreRedacted(): void
    {
        $slim = (new ReportShapeProbe())->getInfo();
        $full = (new ReportShapeProbe(true))->getInfo();

        self::assertSame('production [redacted]', $slim['environment']);
        self::assertSame('production [redacted]', $full['environment']);
        self::assertSame(['DEPLOY_NOTE' => 'uses [redacted]'], $full['meta']);
        self::assertStringNotContainsString(ReportShapeProbe::SECRET, (string)json_encode($slim));
        self::assertStringNotContainsString(ReportShapeProbe::SECRET, (string)json_encode($full));
    }

    /**
     * The full report is decided by the site's config file alone. getInfo() takes no option that
     * could turn it on, the controller passes it nothing from the request, and a `fullReport` value
     * assigned the way a control panel POST assigns settings is ignored.
     */
    public function testNothingButTheConfigFileTurnsOnTheFullReport(): void
    {
        $parameters = array_map(
            fn($parameter) => $parameter->getName(),
            (new ReflectionMethod(Report::class, 'getInfo'))->getParameters(),
        );
        self::assertSame(['expandPhpInfo'], $parameters);

        $source = file_get_contents(__DIR__ . '/../../src/Http/Controllers/ApiController.php');
        self::assertIsString($source);
        self::assertStringContainsString('report->getInfo())', $source);
        self::assertStringNotContainsString('fullReport', $source);

        $settings = new SettingsProbe([]);
        $settings->setAttributes(['fullReport' => true]);
        self::assertNotContains('fullReport', array_keys($settings->validationData()));
        self::assertFalse($settings->getFullReport());
    }

    public function testTheFullReportSettingIsReadFromTheConfigFile(): void
    {
        self::assertFalse((new SettingsProbe([]))->getFullReport());
        self::assertFalse((new SettingsProbe(['fullReport' => false]))->getFullReport());
        self::assertTrue((new SettingsProbe(['fullReport' => true]))->getFullReport());
        self::assertTrue((new SettingsProbe(['fullReport' => 'true']))->getFullReport());
    }

    public function testAnOldConfigFileStillLoadsAlongsideTheNewSetting(): void
    {
        $fileConfig = ['token' => '$PHONEHOME_TOKEN', 'fullReport' => true, 'additionalEnvKeys' => ['A']];
        $settings = new SettingsProbe($fileConfig);

        $settings->setAttributes($fileConfig, false);

        self::assertSame('$PHONEHOME_TOKEN', $settings->token);
        self::assertSame(['A'], $settings->getFileOnlySetting('additionalEnvKeys'));
        self::assertSame([], Settings::removedSettingsIn($fileConfig));
    }

    public function testTheSlimSystemSectionNeedsNoCraftApplication(): void
    {
        $system = (new ReportShapeProbe())->slimSystem();

        self::assertSame(PHP_OS, $system['os']['name']);
        self::assertSame(php_uname('r'), $system['os']['version']);
    }
}
