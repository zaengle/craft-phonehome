<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use zaengle\phonehome\services\Verification;

/**
 * A clean Craft 6 install has no category tables. Nothing may query them there, or the failure takes
 * the entry pages down with it. No application is booted, so a query would throw.
 */
class MissingCategoryTablesTest extends TestCase
{
    private Verification $verification;

    protected function setUp(): void
    {
        $this->verification = new class() extends Verification {
            protected function hasCategoryTables(): bool
            {
                return false;
            }

            /** @return array<mixed> */
            public function categoryResults(): array
            {
                return [
                    $this->representativeCategoryUris(),
                    $this->routableTemplates('categorygroups_sites', 'categories', 'groupId'),
                    $this->templatesForUris('categorygroups_sites', 'categories', 'groupId', ['news']),
                    $this->countCategoryUris(),
                ];
            }
        };
    }

    public function testCategoryLookupsAreEmptyWithoutTheTables(): void
    {
        $this->assertSame([[], [], [], 0], $this->verification->categoryResults());
    }
}
