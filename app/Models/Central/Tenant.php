<?php

declare(strict_types=1);

namespace App\Models\Central;

use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

class Tenant extends BaseTenant
{
    use HasDomains;

    // Task 4 will add ERP-specific fields, relationships, and scopes here.
}
