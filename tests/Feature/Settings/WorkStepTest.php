<?php

namespace Tests\Feature\Settings;

use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkStep;
use App\Models\WorkStepType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkStepTest extends TestCase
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

    public function test_can_create_work_step_type(): void
    {
        $this->asManager()->postJson('/api/settings/work-step-types', ['name' => 'Cutting'])
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'Cutting');
    }

    public function test_can_list_work_step_types(): void
    {
        $this->tenant->run(fn () => WorkStepType::create(['name' => 'Mixing']));

        $this->asManager()->getJson('/api/settings/work-step-types')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_update_work_step_type(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = WorkStepType::create(['name' => 'Old Type'])->id;
        });

        $this->asManager()->putJson("/api/settings/work-step-types/{$id}", ['name' => 'New Type'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'New Type');
    }

    public function test_can_delete_work_step_type(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = WorkStepType::create(['name' => 'Temp'])->id;
        });

        $this->asManager()->deleteJson("/api/settings/work-step-types/{$id}")->assertStatus(204);
    }

    public function test_can_create_work_step(): void
    {
        $typeId = null;
        $this->tenant->run(function () use (&$typeId) {
            $typeId = WorkStepType::create(['name' => 'Processing'])->id;
        });

        $this->asManager()->postJson('/api/settings/work-steps', [
            'name'             => 'Peel',
            'work_step_type_id'=> $typeId,
        ])->assertStatus(201)
          ->assertJsonPath('data.name', 'Peel')
          ->assertJsonPath('data.work_step_type_id', $typeId);
    }

    public function test_can_list_work_steps(): void
    {
        $this->tenant->run(function () {
            $type = WorkStepType::create(['name' => 'Processing']);
            WorkStep::create(['name' => 'Slice', 'work_step_type_id' => $type->id]);
        });

        $this->asManager()->getJson('/api/settings/work-steps')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_update_work_step(): void
    {
        $stepId = null;
        $typeId = null;
        $this->tenant->run(function () use (&$stepId, &$typeId) {
            $type   = WorkStepType::create(['name' => 'Processing']);
            $typeId = $type->id;
            $stepId = WorkStep::create(['name' => 'Old Step', 'work_step_type_id' => $type->id])->id;
        });

        $this->asManager()->putJson("/api/settings/work-steps/{$stepId}", [
            'name'             => 'New Step',
            'work_step_type_id'=> $typeId,
        ])->assertStatus(200)
          ->assertJsonPath('data.name', 'New Step');
    }

    public function test_can_delete_work_step(): void
    {
        $stepId = null;
        $this->tenant->run(function () use (&$stepId) {
            $type   = WorkStepType::create(['name' => 'Processing']);
            $stepId = WorkStep::create(['name' => 'Step', 'work_step_type_id' => $type->id])->id;
        });

        $this->asManager()->deleteJson("/api/settings/work-steps/{$stepId}")->assertStatus(204);
    }
}
