<?php

namespace zaengle\phonehome\tests\support;

use RuntimeException;

/**
 * Throws on every operation, as a cache whose server is down can.
 */
class FailingCache extends ArrayCache
{
    public function get($key, $default = null): mixed
    {
        throw new RuntimeException('The cache is unavailable.');
    }

    public function set($key, $value, $ttl = null): bool
    {
        throw new RuntimeException('The cache is unavailable.');
    }
}
