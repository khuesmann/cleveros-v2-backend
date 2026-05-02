<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Tenancy;

abstract class TestCase extends BaseTestCase
{
    protected function tearDown(): void
    {
        if ($this->app && $this->app->bound(Tenancy::class) && tenancy()->initialized) {
            tenancy()->end();
        }

        // Purge the tenant DB connection so any SQLite file handles are released
        // before the next test's setUp unlinks the file.
        if ($this->app) {
            DB::purge('tenant');
        }

        parent::tearDown();
    }
}
