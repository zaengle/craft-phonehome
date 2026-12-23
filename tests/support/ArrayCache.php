<?php

namespace zaengle\phonehome\tests\support;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;

/**
 * An in-memory Laravel cache.
 */
class ArrayCache extends Repository
{
    public function __construct()
    {
        parent::__construct(new ArrayStore());
    }
}
