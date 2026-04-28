<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email    = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (!$email || !$password) {
            $this->command?->warn('ADMIN_EMAIL or ADMIN_PASSWORD not set — skipping admin seeder.');
            return;
        }

        Admin::updateOrCreate(
            ['email' => $email],
            ['password' => Hash::make($password)],
        );
    }
}
