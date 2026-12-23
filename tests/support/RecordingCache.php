<?php

namespace zaengle\phonehome\tests\support;

/**
 * Records the keys, values and durations written to it.
 */
class RecordingCache extends ArrayCache
{
    /** @var list<string> */
    public array $keys = [];

    /** @var list<int|null> */
    public array $durations = [];

    /** @var list<mixed> */
    public array $values = [];

    public function set($key, $value, $ttl = null): bool
    {
        $this->keys[] = $key;
        $this->durations[] = $ttl;
        $this->values[] = $value;

        return parent::set($key, $value, $ttl);
    }
}
