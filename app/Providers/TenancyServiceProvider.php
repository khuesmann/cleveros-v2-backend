<?php

namespace App\Providers;

use App\Models\Central\Tenant;
use App\Models\Central\Domain;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Jobs;

class TenancyServiceProvider extends ServiceProvider
{
    public array $events = [
        Events\TenantCreated::class => [
            Jobs\CreateDatabase::class,
            Jobs\MigrateDatabase::class,
            Jobs\SeedDatabase::class,
        ],
        Events\TenantDeleted::class => [
            Jobs\DeleteDatabase::class,
        ],
    ];

    public function register(): void {}

    public function boot(): void
    {
        $this->bootEvents();
        $this->mapRelations();
    }

    protected function bootEvents(): void
    {
        foreach ($this->events as $event => $listeners) {
            foreach ($listeners as $listener) {
                Event::listen($event, $listener);
            }
        }
    }

    protected function mapRelations(): void
    {
        Tenant::resolveRelationUsing('domains', function ($tenantModel) {
            return $tenantModel->hasMany(Domain::class, 'tenant_id');
        });
    }
}
