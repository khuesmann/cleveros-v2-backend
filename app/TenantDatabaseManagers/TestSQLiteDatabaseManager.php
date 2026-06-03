<?php

namespace App\TenantDatabaseManagers;

use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\TenantDatabaseManagers\SQLiteDatabaseManager;

class TestSQLiteDatabaseManager extends SQLiteDatabaseManager
{
    protected function getDatabasePath(string $name): string
    {
        if ($testPath = env('TENANT_DB_PATH')) {
            return $testPath . DIRECTORY_SEPARATOR . $name;
        }
        return database_path($name);
    }

    public function createDatabase(TenantWithDatabase $tenant): bool
    {
        try {
            return file_put_contents($this->getDatabasePath($tenant->database()->getName()), '') !== false;
        } catch (\Throwable $th) {
            return false;
        }
    }

    public function deleteDatabase(TenantWithDatabase $tenant): bool
    {
        try {
            return unlink($this->getDatabasePath($tenant->database()->getName()));
        } catch (\Throwable $th) {
            return false;
        }
    }

    public function databaseExists(string $name): bool
    {
        return file_exists($this->getDatabasePath($name));
    }

    public function makeConnectionConfig(array $baseConfig, string $databaseName): array
    {
        $baseConfig['database'] = $this->getDatabasePath($databaseName);
        return $baseConfig;
    }
}
