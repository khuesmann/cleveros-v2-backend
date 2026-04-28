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
