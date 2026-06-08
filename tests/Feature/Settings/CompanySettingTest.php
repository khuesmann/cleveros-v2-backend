<?php

namespace Tests\Feature\Settings;

use App\Models\Central\Tenant;
use App\Models\CompanySetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompanySettingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        collect(glob(database_path('tenant*')))->each(fn ($path) => @unlink($path));

        $this->tenant = Tenant::create(['id' => 'test', 'name' => 'Test']);
        $this->tenant->domains()->create(['domain' => 'test.localhost']);

        $this->tenant->run(function () {
            $role = Role::firstOrCreate(['code' => 'manager'], ['name' => 'Manager']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $this->token = $user->createToken('test')->plainTextToken;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    public function test_show_returns_empty_settings(): void
    {
        $this->asManager()->getJson('/api/settings/company')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'company_name', 'street', 'city', 'zip', 'country',
                    'phone', 'email', 'vat_number', 'website', 'logo_url',
                ],
            ])
            ->assertJsonPath('data.company_name', null)
            ->assertJsonPath('data.logo_url', null);
    }

    public function test_can_update_text_fields(): void
    {
        $this->asManager()->postJson('/api/settings/company', [
            'company_name' => 'Musterfirma GmbH',
            'street'       => 'Musterstraße 1',
            'city'         => 'Musterstadt',
            'zip'          => '12345',
            'country'      => 'Deutschland',
            'phone'        => '+49 123 456789',
            'email'        => 'info@musterfirma.de',
            'vat_number'   => 'DE123456789',
            'website'      => 'https://musterfirma.de',
        ])->assertStatus(200)
          ->assertJsonPath('data.company_name', 'Musterfirma GmbH')
          ->assertJsonPath('data.street', 'Musterstraße 1')
          ->assertJsonPath('data.email', 'info@musterfirma.de')
          ->assertJsonPath('data.logo_url', null);
    }

    public function test_update_is_idempotent(): void
    {
        $this->asManager()->postJson('/api/settings/company', ['company_name' => 'First GmbH']);
        $this->asManager()->postJson('/api/settings/company', ['company_name' => 'Second GmbH'])
            ->assertStatus(200)
            ->assertJsonPath('data.company_name', 'Second GmbH');

        $this->tenant->run(fn () =>
            $this->assertSame(1, CompanySetting::count())
        );
    }

    public function test_can_upload_logo(): void
    {
        Storage::fake('public');

        $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}")
            ->post('/api/settings/company', [
                'logo' => UploadedFile::fake()->image('logo.png'),
            ])->assertStatus(200);

        $this->tenant->run(function () {
            $setting = CompanySetting::getInstance();
            $this->assertNotNull($setting->logo_path);
            Storage::disk('public')->assertExists($setting->logo_path);
        });
    }

    public function test_replaces_old_logo_on_upload(): void
    {
        Storage::fake('public');

        $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}")
            ->post('/api/settings/company', [
                'logo' => UploadedFile::fake()->image('first.png'),
            ]);

        $firstPath = $this->tenant->run(fn () => CompanySetting::getInstance()->logo_path);
        $this->assertNotNull($firstPath);

        $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}")
            ->post('/api/settings/company', [
                'logo' => UploadedFile::fake()->image('second.png'),
            ]);

        Storage::disk('public')->assertMissing($firstPath);

        $this->tenant->run(function () {
            $setting = CompanySetting::getInstance();
            $this->assertNotNull($setting->logo_path);
            Storage::disk('public')->assertExists($setting->logo_path);
        });
    }
}
