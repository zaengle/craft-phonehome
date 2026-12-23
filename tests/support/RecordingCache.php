<?php

namespace zaengle\phonehome\tests\support;

use yii\caching\ArrayCache;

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

    public function set($key, $value, $duration = null, $dependency = null)
    {
        $this->keys[] = $key;
        $this->durations[] = $duration;
        $this->values[] = $value;

        return parent::set($key, $value, $duration, $dependency);
    }
}
