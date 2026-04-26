<?php

namespace App\Http\Controllers;

use OpenApi\Attributes as OA;

#[OA\Info(
    title: 'Clever OS v2 API',
    version: '2.0.0',
    description: 'Multi-tenant ERP API for food manufacturing'
)]
#[OA\SecurityScheme(
    securityScheme: 'sanctum',
    type: 'http',
    scheme: 'bearer'
)]
#[OA\Parameter(
    parameter: 'X-Tenant',
    name: 'X-Tenant',
    in: 'header',
    required: false,
    description: 'Tenant ID — required when not using subdomain routing',
    schema: new OA\Schema(type: 'string', example: 'acme')
)]
abstract class Controller {}
