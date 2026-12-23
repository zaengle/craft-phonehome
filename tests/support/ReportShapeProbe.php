<?php

namespace zaengle\phonehome\tests\support;

use zaengle\phonehome\services\Report;

/**
 * Builds the report from stand-in sections, so that which sections each shape carries, and that
 * both shapes are redacted, can be checked without a booted Craft application.
 */
class ReportShapeProbe extends Report
{
    public const SECRET = 'a-known-secret-value';

    /** @var string[] The sections whose builder was called. */
    public array $built = [];

    public function __construct(public bool $fullReport = false, array $config = [])
    {
        parent::__construct($config);
    }

    /**
     * @return array<string, mixed>
     */
    public function slimSystem(): array
    {
        return $this->getSystemInfo(false);
    }

    protected function fullReportEnabled(): bool
    {
        return $this->fullReport;
    }

    protected function knownSecrets(): array
    {
        return [self::SECRET];
    }

    /**
     * Keeps the real section keys and their order, and replaces each builder with a stand-in. The
     * slim `system` section is the real one, with only the database lookup stubbed.
     */
    protected function sectionBuilders(): array
    {
        $builders = [];

        foreach (array_keys(parent::sectionBuilders()) as $key) {
            $builders[$key] = function(bool $full) use ($key) {
                $this->built[] = $key;

                return match ($key) {
                    'system' => $full ? self::fullSystem() : $this->getSystemInfo(false),
                    'meta' => ['DEPLOY_NOTE' => 'uses ' . self::SECRET],
                    'environment' => 'production ' . self::SECRET,
                    'dev_mode' => false,
                    'features' => (new FeaturesProbe())->collect(),
                    'build_id' => null,
                    default => $key . '-value',
                };
            };
        }

        return $builders;
    }

    protected function getDatabaseInfo(): array
    {
        return ['name' => 'MySQL', 'version' => '8.0.42', 'row_formats' => null];
    }

    /**
     * @return array<string, mixed>
     */
    public static function fullSystem(): array
    {
        return [
            'php' => ['name' => 'PHP', 'version' => PHP_VERSION],
            'os' => ['name' => 'Linux', 'version' => '6.1.0'],
            'database' => ['name' => 'MySQL', 'version' => '8.0.42', 'row_formats' => null],
            'image' => ['name' => 'Imagick', 'version' => '3.7.0'],
            'craft' => ['version' => '5.8.6', 'edition' => 'Pro', 'aliases' => []],
            'Yii' => '2.0.52',
        ];
    }
}
