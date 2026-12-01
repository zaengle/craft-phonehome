<?php

namespace zaengle\phonehome\tests\support;

use RuntimeException;
use yii\caching\ArrayCache;

/**
 * Throws on every operation, as a cache whose server is down can.
 */
class FailingCache extends ArrayCache
{
    public function get($key)
    {
        throw new RuntimeException('The cache is unavailable.');
    }

    public function set($key, $value, $duration = null, $dependency = null)
    {
        throw new RuntimeException('The cache is unavailable.');
    }

    public function delete($key)
    {
        throw new RuntimeException('The cache is unavailable.');
    }
}
