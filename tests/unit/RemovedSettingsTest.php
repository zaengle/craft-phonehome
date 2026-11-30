<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use zaengle\phonehome\models\Settings;

/**
 * Covers the detection of settings that a config file still sets after they were removed.
 */
class RemovedSettingsTest extends TestCase
{
    public function testNothingIsReportedForACurrentConfigFile(): void
    {
        self::assertSame([], Settings::removedSettingsIn(['token' => '$PHONEHOME_TOKEN']));
    }

    public function testFindsRemovedSettingsStillInTheConfigFile(): void
    {
        self::assertSame(
            ['backupExcludeTables', 'backupExcludePatterns'],
            Settings::removedSettingsIn(['backupExcludePatterns' => ['x*'], 'backupExcludeTables' => []]),
        );
    }
}
