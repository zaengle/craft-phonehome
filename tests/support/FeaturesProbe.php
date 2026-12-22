<?php

namespace zaengle\phonehome\tests\support;

use RuntimeException;
use yii\caching\ArrayCache;
use yii\caching\CacheInterface;
use zaengle\phonehome\helpers\FormFeatures;
use zaengle\phonehome\services\Features;

/**
 * Stands in for every method that needs Craft, so the real collect() can be checked.
 */
class FeaturesProbe extends Features
{
    protected function logError(string $message): void
    {
    }

    protected function graphqlEnabled(): bool
    {
        return true;
    }

    protected function publicGraphql(): bool
    {
        throw new RuntimeException('unreadable');
    }

    protected function publicRegistration(): bool
    {
        return false;
    }

    protected function cache(): CacheInterface
    {
        return new ArrayCache();
    }

    protected function formie(): ?array
    {
        return FormFeatures::summarise([
            ['multistep' => false, 'signature' => false, 'uploads' => true, 'third_party' => null, 'creates_users' => false],
        ]);
    }

    protected function freeform(): ?array
    {
        return FormFeatures::summarise([]);
    }
}
