<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use zaengle\phonehome\models\Settings;
use zaengle\phonehome\tests\support\ReportProbe;

/**
 * Covers the gate on expanded phpinfo() output and the sections it never includes.
 */
class PhpInfoTest extends TestCase
{
    public function testDropsTheSectionsThatCarryTheEnvironment(): void
    {
        $fixture = [
            'PHP Configuration' => ['PHP Version' => '8.3.0'],
            'Core' => ['memory_limit' => '512M'],
            'Environment' => ['DB_PASSWORD' => '••••', 'SOME_API_URL' => 'https://key@host'],
            'PHP Variables' => ['$_SERVER[\'HTTP_X_AUTH_TOKEN\']' => 'abc'],
            'Apache Environment' => ['PATH' => '/usr/bin'],
            'HTTP Headers Information' => ['X-Auth-Token' => 'abc'],
            ' environment ' => ['A' => 'b'],
            'pdo_mysql' => ['Client API version' => 'mysqlnd 8.3.0'],
        ];

        self::assertSame([
            'PHP Configuration' => ['PHP Version' => '8.3.0'],
            'Core' => ['memory_limit' => '512M'],
            'pdo_mysql' => ['Client API version' => 'mysqlnd 8.3.0'],
        ], (new ReportProbe())->filterPhpInfoSections($fixture));
    }

    /**
     * @dataProvider configProvider
     * @param array<string, mixed> $fileConfig
     */
    public function testPhpInfoIsAllowedOnlyByAnExplicitTrue(array $fileConfig, bool $expected): void
    {
        self::assertSame($expected, Settings::phpInfoAllowed($fileConfig));
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function configProvider(): array
    {
        return [
            'no config file' => [[], false],
            'not set' => [['token' => '$PHONEHOME_TOKEN'], false],
            'false' => [['allowPhpInfo' => false], false],
            'true' => [['allowPhpInfo' => true], true],
            'a truthy string' => [['allowPhpInfo' => 'true'], false],
            'one' => [['allowPhpInfo' => 1], false],
        ];
    }
}
