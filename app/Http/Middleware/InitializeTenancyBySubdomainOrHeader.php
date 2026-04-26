<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Exceptions\TenantCouldNotBeIdentifiedOnDomainException;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Stancl\Tenancy\Tenancy;

class InitializeTenancyBySubdomainOrHeader
{
    public function __construct(
        protected Tenancy $tenancy,
        protected DomainTenantResolver $domainResolver,
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        // Try subdomain first
        $host = $request->getHost();
        $subdomain = explode('.', $host)[0];

        try {
            if ($subdomain && $subdomain !== $host) {
                $tenant = $this->domainResolver->resolve($host);
                $this->tenancy->initialize($tenant);
                return $next($request);
            }
        } catch (TenantCouldNotBeIdentifiedOnDomainException) {
            // fall through to header
        }

        // Try X-Tenant header
        $tenantKey = $request->header('X-Tenant');
        if (!$tenantKey) {
            abort(404, 'Tenant not identified.');
        }

        try {
            $tenant = tenancy()->find($tenantKey)
                ?? abort(404, 'Tenant not found.');
            $this->tenancy->initialize($tenant);
        } catch (\Exception) {
            abort(404, 'Tenant not found.');
        }

        return $next($request);
    }
}
