<?php

namespace zaengle\phonehome\tests\unit;

use CraftCms\Aliases\Aliases;
use CraftCms\Cms\Update\Data\Updates as UpdatesData;
use CraftCms\Cms\Update\Updates;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;
use zaengle\phonehome\services\Report;

/**
 * Covers the parts of the report that read from Craft 6 and Laravel.
 */
class CraftSixReportTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function testSecretsAreCollectedFromLaravelConfig(): void
    {
        $secrets = $this->report()->secretsIn([
            'app' => ['key' => 'base64:appkeyappkey', 'previous_keys' => ['oldkeyoldkey'], 'name' => 'Public name'],
            'database' => ['connections' => ['mysql' => ['password' => 'dbpassword1', 'username' => 'dbuser']]],
            'mail' => ['mailers' => ['smtp' => ['password' => 'mailpassword1', 'host' => 'mail.example.test']]],
            'cache' => ['url' => 'redis://user:p%40ssword123@cache.example.test'],
        ]);

        foreach (['base64:appkeyappkey', 'appkeyappkey', 'oldkeyoldkey', 'dbpassword1', 'mailpassword1', 'p@ssword123'] as $secret) {
            self::assertContains($secret, $secrets);
        }

        self::assertNotContains('Public name', $secrets);
        self::assertNotContains('dbuser', $secrets);
        self::assertNotContains('mail.example.test', $secrets);
    }

    public function testUpdatesAreReportedForCraftAndPlugins(): void
    {
        $report = $this->report(UpdatesData::fromArray([
            'cms' => ['releases' => [['version' => '6.0.1', 'date' => '2027-01-02T00:00:00+00:00', 'critical' => false]]],
            'plugins' => ['example' => ['packageName' => 'vendor/example', 'releases' => [['version' => '2.0.0']]]],
        ], new \DateTimeImmutable()));

        self::assertSame([
            [
                'name' => 'Craft CMS',
                'version' => '6.0.1',
                'package' => 'craftcms/cms',
                'critical' => false,
                'release_date' => '2027-01-02T00:00:00+00:00',
            ],
            [
                'name' => 'example',
                'abandoned' => false,
                'status' => 'eligible',
                'version' => '2.0.0',
                'package' => 'vendor/example',
                'critical' => false,
                'release_date' => null,
            ],
        ], $report->getUpdatesInfo());
        self::assertSame([], $report->errors);
    }

    public function testAFailedUpdateCheckIsLogged(): void
    {
        $report = $this->report(new UpdatesData());

        self::assertSame([], $report->getUpdatesInfo());
        self::assertCount(1, $report->errors);
    }

    public function testAliasesFromCraftsStoreAreReported(): void
    {
        Aliases::set('@root', '/srv/site');
        Aliases::set('@storage', '/srv/site/storage');

        $aliases = $this->report()->aliases();

        self::assertSame('.', $aliases['@root']);
        self::assertSame('storage', $aliases['@storage']);

        Aliases::remove('@root');
        Aliases::remove('@storage');
    }

    private function report(?UpdatesData $data = null): Report
    {
        $service = Mockery::mock(Updates::class);
        $service->allows('getUpdates')->andReturn($data ?? new UpdatesData());

        return new class($service) extends Report {
            public array $errors = [];

            public function __construct(private Updates $service)
            {
                parent::__construct();
            }

            public function secretsIn(array $config): array
            {
                return $this->configSecrets($config);
            }

            public function aliases(): array
            {
                return $this->getAliases();
            }

            protected function updatesService(): Updates
            {
                return $this->service;
            }

            protected function logInfo(string $message): void
            {
            }

            protected function logError(string $message): void
            {
                $this->errors[] = $message;
            }
        };
    }
}
