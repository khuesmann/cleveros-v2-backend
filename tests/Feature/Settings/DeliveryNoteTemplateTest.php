<?php

namespace Tests\Feature\Settings;

use App\Models\DeliveryNoteTemplate;
use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeliveryNoteTemplateTest extends TestCase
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

    public function test_can_list_templates(): void
    {
        $this->tenant->run(fn () =>
            DeliveryNoteTemplate::create(['name' => 'Main', 'is_default' => true])
        );

        $this->asManager()->getJson('/api/settings/delivery-note-templates')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links'])
            ->assertJsonPath('data.0.name', 'Main')
            ->assertJsonPath('data.0.is_default', true);
    }

    public function test_can_create_template(): void
    {
        $this->asManager()->postJson('/api/settings/delivery-note-templates', [
            'name'                 => 'Hauptfirma',
            'is_default'           => true,
            'sender_address_line'  => 'Firma GmbH, Musterstr. 1, 12345 Stadt',
            'right_column_content' => "**Firma GmbH**\nMusterstr. 1\n12345 Stadt",
            'info_text'            => 'Die Ware bleibt bis zur vollständigen Bezahlung unser Eigentum.',
        ])->assertStatus(201)
          ->assertJsonPath('data.name', 'Hauptfirma')
          ->assertJsonPath('data.is_default', true)
          ->assertJsonPath('data.logo_url', null);
    }

    public function test_name_is_required(): void
    {
        $this->asManager()->postJson('/api/settings/delivery-note-templates', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_can_create_template_with_logo(): void
    {
        Storage::fake('public');

        $response = $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}")
            ->post('/api/settings/delivery-note-templates', [
                'name'       => 'With Logo',
                'is_default' => '0',
                'logo'       => UploadedFile::fake()->image('logo.png'),
            ]);

        $response->assertStatus(201);

        $this->tenant->run(function () {
            $template = DeliveryNoteTemplate::where('name', 'With Logo')->firstOrFail();
            $this->assertNotNull($template->logo_path);
            Storage::disk('public')->assertExists($template->logo_path);
        });
    }

    public function test_setting_default_unsets_other_templates(): void
    {
        $firstId = null;
        $this->tenant->run(function () use (&$firstId) {
            $firstId = DeliveryNoteTemplate::create(['name' => 'First', 'is_default' => true])->id;
        });

        $this->asManager()->postJson('/api/settings/delivery-note-templates', [
            'name'       => 'Second',
            'is_default' => true,
        ])->assertStatus(201)
          ->assertJsonPath('data.is_default', true);

        $this->tenant->run(function () use ($firstId) {
            $this->assertFalse(DeliveryNoteTemplate::find($firstId)->is_default);
        });
    }

    public function test_can_show_template(): void
    {
        $id = $this->tenant->run(fn () =>
            DeliveryNoteTemplate::create(['name' => 'ShowMe', 'is_default' => false])->id
        );

        $this->asManager()->getJson("/api/settings/delivery-note-templates/{$id}")
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'ShowMe');
    }

    public function test_can_update_template(): void
    {
        $id = $this->tenant->run(fn () =>
            DeliveryNoteTemplate::create(['name' => 'Old', 'is_default' => false])->id
        );

        $this->asManager()->patchJson("/api/settings/delivery-note-templates/{$id}", [
            'name'      => 'Updated',
            'is_default' => false,
        ])->assertStatus(200)
          ->assertJsonPath('data.name', 'Updated');
    }

    public function test_can_delete_template(): void
    {
        $id = $this->tenant->run(fn () =>
            DeliveryNoteTemplate::create(['name' => 'Temp', 'is_default' => false])->id
        );

        $this->asManager()->deleteJson("/api/settings/delivery-note-templates/{$id}")
            ->assertStatus(204);

        $this->tenant->run(fn () =>
            $this->assertNull(DeliveryNoteTemplate::find($id))
        );
    }

    public function test_delete_removes_logo_from_storage(): void
    {
        Storage::fake('public');

        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = DeliveryNoteTemplate::create([
                'name'      => 'With Logo',
                'is_default' => false,
                'logo_path' => 'tenants/test/delivery-note-templates/99/logo.png',
            ])->id;
        });

        Storage::disk('public')->put('tenants/test/delivery-note-templates/99/logo.png', 'fake-image');

        $this->asManager()->deleteJson("/api/settings/delivery-note-templates/{$id}")
            ->assertStatus(204);

        Storage::disk('public')->assertMissing('tenants/test/delivery-note-templates/99/logo.png');
    }

    public function test_preview_returns_pdf(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = \App\Models\DeliveryNoteTemplate::create([
                'name'                 => 'Preview Test',
                'is_default'           => false,
                'sender_address_line'  => 'Musterfirma GmbH, Musterstr. 1, 12345 Stadt',
                'right_column_content' => "**Musterfirma GmbH**\nTel.: {{phone}}",
                'info_text'            => 'Die Ware bleibt unser Eigentum.',
            ])->id;
        });

        $response = $this->asManager()->get("/api/settings/delivery-note-templates/{$id}/preview");

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_preview_returns_404_for_missing_template(): void
    {
        $this->asManager()->get('/api/settings/delivery-note-templates/99999/preview')
            ->assertStatus(404);
    }
}
