<?php

namespace zaengle\phonehome\tests\support;

/**
 * Reads nothing and refuses to store anything.
 */
class RefusingCache extends ArrayCache
{
    public function get($key, $default = null): mixed
    {
        return $default;
    }

    public function set($key, $value, $ttl = null): bool
    {
        return false;
    }
}
