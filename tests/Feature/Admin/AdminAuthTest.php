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
            'password' => bcrypt('password'),
        ]);

        $this->assertDatabaseHas('admins', ['email' => 'admin@test.com']);
        $this->assertNotNull(Admin::find($admin->id));
    }

    public function test_admin_guard_can_authenticate(): void
    {
        Admin::create(['email' => 'admin@test.com', 'password' => bcrypt('password')]);

        $result = Auth::guard('admin')->attempt([
            'email'    => 'admin@test.com',
            'password' => 'password',
        ]);

        $this->assertTrue($result);
    }

    public function test_admin_guard_rejects_wrong_password(): void
    {
        Admin::create(['email' => 'admin@test.com', 'password' => bcrypt('correct')]);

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
        Admin::create(['email' => 'admin@test.com', 'password' => bcrypt('password')]);

        $this->post('/admin/login', ['email' => 'admin@test.com', 'password' => 'password'])
             ->assertRedirect('/admin');

        $this->assertAuthenticatedAs(Admin::first(), 'admin');
    }

    public function test_login_fails_with_wrong_credentials(): void
    {
        Admin::create(['email' => 'admin@test.com', 'password' => bcrypt('correct')]);

        $this->post('/admin/login', ['email' => 'admin@test.com', 'password' => 'wrong'])
             ->assertSessionHasErrors('email');

        $this->assertGuest('admin');
    }

    public function test_admin_can_logout(): void
    {
        $admin = Admin::create(['email' => 'admin@test.com', 'password' => bcrypt('password')]);

        $this->actingAs($admin, 'admin')
             ->post('/admin/logout')
             ->assertRedirect('/admin/login');

        $this->assertGuest('admin');
    }

    public function test_login_page_redirects_to_dashboard_if_already_authed(): void
    {
        $admin = Admin::create(['email' => 'admin@test.com', 'password' => bcrypt('password')]);

        $this->actingAs($admin, 'admin')
             ->get('/admin/login')
             ->assertRedirect('/admin');
    }
}
