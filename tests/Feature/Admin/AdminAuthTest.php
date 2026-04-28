<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_model_can_be_created_and_retrieved(): void
    {
        $admin = Admin::create([
            'email'    => 'admin@test.com',
            'password' => 'password',
        ]);

        $this->assertDatabaseHas('admins', ['email' => 'admin@test.com']);
        $this->assertNotNull(Admin::find($admin->id));
    }

    public function test_admin_guard_can_authenticate(): void
    {
        Admin::create(['email' => 'admin@test.com', 'password' => 'password']);

        $result = Auth::guard('admin')->attempt([
            'email'    => 'admin@test.com',
            'password' => 'password',
        ]);

        $this->assertTrue($result);
    }

    public function test_admin_guard_rejects_wrong_password(): void
    {
        Admin::create(['email' => 'admin@test.com', 'password' => 'correct']);

        $result = Auth::guard('admin')->attempt([
            'email'    => 'admin@test.com',
            'password' => 'wrong',
        ]);

        $this->assertFalse($result);
    }

    public function test_login_page_is_accessible(): void
    {
        $this->get('/admin/login')->assertStatus(200);
    }

    public function test_admin_dashboard_redirects_to_admin_login_when_not_authed(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_admin_can_login_via_form(): void
    {
        Admin::create(['email' => 'admin@test.com', 'password' => 'password']);

        $this->post('/admin/login', ['email' => 'admin@test.com', 'password' => 'password'])
             ->assertRedirect('/admin');

        $this->assertAuthenticatedAs(Admin::first(), 'admin');
    }

    public function test_login_fails_with_wrong_credentials(): void
    {
        Admin::create(['email' => 'admin@test.com', 'password' => 'correct']);

        $this->post('/admin/login', ['email' => 'admin@test.com', 'password' => 'wrong'])
             ->assertSessionHasErrors('email');

        $this->assertGuest('admin');
    }

    public function test_admin_can_logout(): void
    {
        $admin = Admin::create(['email' => 'admin@test.com', 'password' => 'password']);

        $this->actingAs($admin, 'admin')
             ->post('/admin/logout')
             ->assertRedirect('/admin/login');

        $this->assertGuest('admin');
    }

    public function test_login_page_redirects_to_dashboard_if_already_authed(): void
    {
        $admin = Admin::create(['email' => 'admin@test.com', 'password' => 'password']);

        $this->actingAs($admin, 'admin')
             ->get('/admin/login')
             ->assertRedirect('/admin');
    }

    public function test_admin_seeder_creates_admin_from_env(): void
    {
        $_ENV['ADMIN_EMAIL'] = 'master@example.com';
        putenv('ADMIN_EMAIL=master@example.com');
        $_ENV['ADMIN_PASSWORD'] = 'masterpass123';
        putenv('ADMIN_PASSWORD=masterpass123');

        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\AdminSeeder']);

        $this->assertDatabaseHas('admins', ['email' => 'master@example.com']);

        unset($_ENV['ADMIN_EMAIL']);
        putenv('ADMIN_EMAIL');
        unset($_ENV['ADMIN_PASSWORD']);
        putenv('ADMIN_PASSWORD');
    }

    public function test_admin_seeder_is_idempotent(): void
    {
        $_ENV['ADMIN_EMAIL'] = 'master@example.com';
        putenv('ADMIN_EMAIL=master@example.com');
        $_ENV['ADMIN_PASSWORD'] = 'masterpass123';
        putenv('ADMIN_PASSWORD=masterpass123');

        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\AdminSeeder']);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\AdminSeeder']);

        $this->assertDatabaseCount('admins', 1);

        unset($_ENV['ADMIN_EMAIL']);
        putenv('ADMIN_EMAIL');
        unset($_ENV['ADMIN_PASSWORD']);
        putenv('ADMIN_PASSWORD');
    }

    public function test_admin_seeder_skips_when_env_not_set(): void
    {
        unset($_ENV['ADMIN_EMAIL']);
        putenv('ADMIN_EMAIL');
        unset($_ENV['ADMIN_PASSWORD']);
        putenv('ADMIN_PASSWORD');

        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\AdminSeeder']);

        $this->assertDatabaseCount('admins', 0);
    }

    public function test_admin_create_command_creates_admin(): void
    {
        $this->artisan('admin:create', ['email' => 'new@test.com', 'password' => 'password123456'])
             ->assertExitCode(0);

        $this->assertDatabaseHas('admins', ['email' => 'new@test.com']);
    }

    public function test_admin_create_command_fails_on_short_password(): void
    {
        $this->artisan('admin:create', ['email' => 'new@test.com', 'password' => 'short'])
             ->assertExitCode(1);

        $this->assertDatabaseMissing('admins', ['email' => 'new@test.com']);
    }

    public function test_admin_create_command_fails_on_duplicate_email(): void
    {
        Admin::create(['email' => 'existing@test.com', 'password' => 'pass']);

        $this->artisan('admin:create', ['email' => 'existing@test.com', 'password' => 'password123456'])
             ->assertExitCode(1);

        $this->assertDatabaseCount('admins', 1);
    }
}
