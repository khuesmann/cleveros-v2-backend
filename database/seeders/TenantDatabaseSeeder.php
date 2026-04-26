<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class TenantDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedRoles();
        $this->seedLookups();
        $this->seedAdminUser();
    }

    private function seedRoles(): void
    {
        $roles = [
            ['code' => 'admin',   'name' => 'Administrator', 'description' => 'Full system access'],
            ['code' => 'manager', 'name' => 'Manager',       'description' => 'All modules including evaluation and settings'],
            ['code' => 'pro',     'name' => 'Professional',  'description' => 'Production, goods, warehouse operations'],
            ['code' => 'worker',  'name' => 'Worker',        'description' => 'Shift operations, tablet interface'],
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate(['code' => $role['code']], $role);
        }
    }

    private function seedLookups(): void
    {
        $now = now();

        foreach ([
            ['code' => 'early', 'name' => 'Early', 'start_time' => '06:00', 'end_time' => '13:00', 'break_minutes' => 90],
            ['code' => 'late',  'name' => 'Late',  'start_time' => '13:00', 'end_time' => '20:00', 'break_minutes' => 90],
            ['code' => 'night', 'name' => 'Night', 'start_time' => '20:00', 'end_time' => '05:00', 'break_minutes' => 90],
        ] as $row) {
            DB::table('shift_types')->updateOrInsert(['code' => $row['code']], array_merge($row, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'scheduled',  'name' => 'Scheduled'],
            ['code' => 'production', 'name' => 'In Production'],
            ['code' => 'prove',      'name' => 'Prove'],
            ['code' => 'completed',  'name' => 'Completed'],
        ] as $row) {
            DB::table('shift_states')->updateOrInsert(['code' => $row['code']], array_merge($row, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'open',       'name' => 'Open'],
            ['code' => 'warehoused', 'name' => 'Warehoused'],
            ['code' => 'completed',  'name' => 'Completed'],
        ] as $row) {
            DB::table('goods_in_statuses')->updateOrInsert(['code' => $row['code']], array_merge($row, ['created_at' => $now, 'updated_at' => $now]));
        }

        foreach ([
            ['code' => 'open',      'name' => 'Open'],
            ['code' => 'packed',    'name' => 'Packed'],
            ['code' => 'completed', 'name' => 'Completed'],
        ] as $row) {
            DB::table('goods_out_statuses')->updateOrInsert(['code' => $row['code']], array_merge($row, ['created_at' => $now, 'updated_at' => $now]));
        }
    }

    private function seedAdminUser(): void
    {
        $tenantData = tenant('data') ?? [];
        $email      = $tenantData['admin_email']    ?? 'admin@example.com';
        $password   = $tenantData['admin_password'] ?? 'password';

        $admin = User::firstOrCreate(
            ['email' => $email],
            ['name' => 'Admin', 'password' => Hash::make($password), 'is_active' => true]
        );

        $adminRole = Role::where('code', 'admin')->first();
        if ($adminRole && !$admin->roles->contains($adminRole)) {
            $admin->roles()->attach($adminRole);
        }
    }
}
