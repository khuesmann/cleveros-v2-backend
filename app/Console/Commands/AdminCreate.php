<?php

namespace App\Console\Commands;

use App\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class AdminCreate extends Command
{
    protected $signature   = 'admin:create {email} {password}';
    protected $description = 'Create a super-admin account';

    public function handle(): int
    {
        $email    = $this->argument('email');
        $password = $this->argument('password');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error("Invalid email address: {$email}");
            return self::FAILURE;
        }

        if (strlen($password) < 12) {
            $this->error('Password must be at least 12 characters.');
            return self::FAILURE;
        }

        if (Admin::where('email', $email)->exists()) {
            $this->error("Admin with email {$email} already exists.");
            return self::FAILURE;
        }

        Admin::create([
            'email'    => $email,
            'password' => Hash::make($password),
        ]);

        $this->info("Admin {$email} created.");
        return self::SUCCESS;
    }
}
