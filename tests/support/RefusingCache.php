<?php

namespace zaengle\phonehome\tests\support;

use yii\caching\ArrayCache;

/**
 * Reads nothing and refuses to store anything.
 */
class RefusingCache extends ArrayCache
{
    public function get($key)
    {
        return false;
    }

    public function set($key, $value, $duration = null, $dependency = null)
    {
        return false;
    }
}
