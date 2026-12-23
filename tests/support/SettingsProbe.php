<?php

namespace zaengle\phonehome\tests\support;

use zaengle\phonehome\models\Settings;

/**
 * Settings with the config file supplied by the test, so that no Craft application is needed.
 */
class SettingsProbe extends Settings
{
    /**
     * @param array<string, mixed> $fileConfig
     */
    public function __construct(private array $probeFileConfig = [], array $config = [])
    {
        parent::__construct($config);
    }

    public function getFileConfig(): array
    {
        return $this->probeFileConfig;
    }
}
