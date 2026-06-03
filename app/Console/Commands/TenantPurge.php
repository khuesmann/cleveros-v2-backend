<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

class TenantPurge extends Command
{
    protected $signature = 'tenant:purge
                            {tenant : Tenant ID (subdomain slug)}
                            {--force : Skip confirmation prompt}';

    protected $description = 'Permanently delete a tenant and drop its database';

    public function handle(): int
    {
        $id = $this->argument('tenant');

        $tenant = Tenant::find($id);

        if ($tenant === null) {
            $this->error("Tenant '{$id}' not found.");
            return self::FAILURE;
        }

        $domain = $tenant->domains()->first()?->domain ?? "{$id} (no domain)";

        if (!$this->option('force')) {
            $this->newLine();
            $this->warn("WARNING! This will permanently delete tenant '{$id}' ({$domain})");
            $this->warn('and drop its database. This cannot be undone.');
            $this->newLine();

            if (!$this->confirm('Do you want to continue?', false)) {
                $this->info('Purge cancelled.');
                return self::SUCCESS;
            }
        }

        try {
            $this->info('Deleting tenant database...');
            $this->info('Deleting tenant record...');
            $tenant->delete();
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'Unknown database') || str_contains($e->getMessage(), "Can't drop database")) {
                $this->warn('Database did not exist — skipping drop.');
                $tenant->domains()->delete();
                $tenant->forceDelete();
            } else {
                throw $e;
            }
        }

        $this->info("Tenant '{$id}' purged successfully.");
        return self::SUCCESS;
    }
}
