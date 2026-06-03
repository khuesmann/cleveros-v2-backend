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

        // Remove SQLite tenant DB files from whichever path phpunit.xml configures
        // (TENANT_DB_PATH=/tmp in CI; database/ locally). Individual setUp methods
        // only glob database_path(), which is wrong when TENANT_DB_PATH differs.
        $tenantDbPath = rtrim((string) env('TENANT_DB_PATH', database_path('')), '/\\');
        collect(glob($tenantDbPath . DIRECTORY_SEPARATOR . 'tenant*'))
            ->filter(fn ($p) => is_file($p))
            ->each(fn ($p) => @unlink($p));
    }
}
