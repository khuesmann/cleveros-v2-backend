<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Central\Domain;
use App\Models\Central\Tenant;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Jobs;
use Stancl\Tenancy\Listeners;

class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Event::listen(Events\TenantCreated::class,
            JobPipeline::make([
                Jobs\CreateDatabase::class,
                Jobs\MigrateDatabase::class,
                Jobs\SeedDatabase::class,
            ])->send(fn (Events\TenantCreated $e) => $e->tenant)->shouldBeQueued(false)->toListener()
        );

        Event::listen(Events\TenantDeleted::class,
            JobPipeline::make([
                Jobs\DeleteDatabase::class,
            ])->send(fn (Events\TenantDeleted $e) => $e->tenant)->shouldBeQueued(false)->toListener()
        );

        Event::listen(Events\TenancyInitialized::class, Listeners\BootstrapTenancy::class);
        Event::listen(Events\TenancyEnded::class, Listeners\RevertToCentralContext::class);

        $this->mapRelations();
    }

    protected function mapRelations(): void
    {
        // HasDomains already defines domains() on the Tenant model;
        // this registration is kept for explicitness.
        Tenant::resolveRelationUsing('domains', function ($tenantModel) {
            return $tenantModel->hasMany(Domain::class, 'tenant_id');
        });
    }
}
