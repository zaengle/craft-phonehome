<?php

namespace zaengle\phonehome\tests\support;

use RuntimeException;
use Illuminate\Contracts\Cache\Repository;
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

    protected function cache(): Repository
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
