# Domain — Admin & Multi-Tenancy

[[00 — Module Overview]]

## Controllers

### AdminLoginController
- `GET/POST /admin/login`
- `POST /admin/logout`

### AdminDashboardController
- `GET /admin`

### AdminApiController
- `GET /admin/api/stats`
- `GET/POST/DELETE /admin/api/tenants`
- `POST /admin/api/tenants/{id}/token`
- `GET /admin/api/tenants/{id}/stats`
- Uses: [[Model — Tenant]], [[Model — Order]], [[Model — ShiftItem]], [[Model — User]]

### Central — RegisterTenantController
- `POST /register`
- Uses: [[Model — Tenant]], [[Model — Domain]]

### Central — TenantController
- `GET/POST/DELETE /central/tenants`
- Uses: [[Model — Tenant]]

## Models

### [[Model — Tenant]]
- Stancl BaseTenant with HasDatabase + HasDomains traits
- Central DB only

### [[Model — Domain]]
- Stancl BaseDomain
- `belongsTo` → [[Model — Tenant]]
- Central DB only

## Architecture

- Admin panel is a separate web UI (blade views), not tenant-scoped
- Central routes run outside tenancy middleware
- All tenant API routes are wrapped in tenancy middleware (domain-based resolution)
