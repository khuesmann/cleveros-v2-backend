<?php

namespace Tests\Feature\Settings;

use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseColumn;
use App\Models\WarehouseRow;
use App\Models\WarehouseSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseTest extends TestCase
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

    public function test_can_create_warehouse_structure(): void
    {
        $response = $this->asManager()->postJson('/api/settings/warehouses/update', [
            'warehouses' => [
                [
                    'id'          => null,
                    'slug'        => 'cold-storage',
                    'name'        => 'Cold Storage',
                    'sort_number' => 1,
                    'is_external' => false,
                    'rows'        => [
                        [
                            'id'          => null,
                            'name'        => 'Row 1',
                            'sort_number' => 1,
                            'columns'     => [
                                [
                                    'id'          => null,
                                    'name'        => 'Col 1',
                                    'sort_number' => 1,
                                    'slots'       => [
                                        ['id' => null, 'name' => 'S1'],
                                        ['id' => null, 'name' => 'S2'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.0.name', 'Cold Storage')
            ->assertJsonPath('data.0.rows.0.name', 'Row 1')
            ->assertJsonPath('data.0.rows.0.columns.0.slots.0.name', 'S1');

        $this->tenant->run(function () {
            $this->assertDatabaseHas('warehouses', ['slug' => 'cold-storage']);
            $this->assertEquals(2, WarehouseSlot::count());
        });
    }

    public function test_can_update_warehouse_and_add_slot(): void
    {
        $warehouseId = null;
        $rowId       = null;
        $columnId    = null;

        $this->tenant->run(function () use (&$warehouseId, &$rowId, &$columnId) {
            $w        = Warehouse::create(['slug' => 'wh', 'name' => 'WH', 'sort_number' => 1, 'is_external' => false]);
            $row      = WarehouseRow::create(['warehouse_id' => $w->id, 'name' => 'R1', 'sort_number' => 1]);
            $col      = WarehouseColumn::create(['warehouse_row_id' => $row->id, 'name' => 'C1', 'sort_number' => 1]);
            WarehouseSlot::create(['warehouse_column_id' => $col->id, 'name' => 'S1']);
            $warehouseId = $w->id;
            $rowId       = $row->id;
            $columnId    = $col->id;
        });

        $response = $this->asManager()->postJson('/api/settings/warehouses/update', [
            'warehouses' => [
                [
                    'id'          => $warehouseId,
                    'slug'        => 'wh',
                    'name'        => 'WH Updated',
                    'sort_number' => 1,
                    'is_external' => false,
                    'rows'        => [
                        [
                            'id'          => $rowId,
                            'name'        => 'R1',
                            'sort_number' => 1,
                            'columns'     => [
                                [
                                    'id'          => $columnId,
                                    'name'        => 'C1',
                                    'sort_number' => 1,
                                    'slots'       => [
                                        ['id' => null, 'name' => 'S1'],
                                        ['id' => null, 'name' => 'S2'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.0.name', 'WH Updated');
    }

    public function test_empty_payload_removes_all_warehouses(): void
    {
        $this->tenant->run(function () {
            Warehouse::create(['slug' => 'wh', 'name' => 'WH', 'sort_number' => 1, 'is_external' => false]);
        });

        $this->asManager()->postJson('/api/settings/warehouses/update', ['warehouses' => []])
            ->assertStatus(200)
            ->assertJsonPath('data', []);

        $this->tenant->run(fn () => $this->assertEquals(0, Warehouse::count()));
    }

    public function test_can_read_warehouse_list(): void
    {
        $this->tenant->run(function () {
            Warehouse::create([
                'slug'        => 'wh-a',
                'name'        => 'Main Store',
                'sort_number' => 1,
                'is_external' => false,
                'location'    => '12 Industrial Rd, Berlin',
            ]);
        });

        $response = $this->asManager()->getJson('/api/settings/warehouses');

        $response->assertStatus(200)
            ->assertJsonPath('data.0.name', 'Main Store')
            ->assertJsonPath('data.0.location', '12 Industrial Rd, Berlin');
    }

    public function test_can_save_and_retrieve_spacers(): void
    {
        $response = $this->asManager()->postJson('/api/settings/warehouses/update', [
            'warehouses' => [
                [
                    'id'          => null,
                    'slug'        => 'spacer-wh',
                    'name'        => 'Spacer WH',
                    'sort_number' => 1,
                    'is_external' => false,
                    'location'    => null,
                    'spacers'     => ['rows' => [1, 3], 'cols' => [2]],
                    'rows'        => [],
                ],
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.0.spacers.rows.0', 1)
            ->assertJsonPath('data.0.spacers.rows.1', 3)
            ->assertJsonPath('data.0.spacers.cols.0', 2);

        $this->tenant->run(function () {
            $this->assertDatabaseHas('warehouses', ['slug' => 'spacer-wh']);
            $wh = \App\Models\Warehouse::where('slug', 'spacer-wh')->first();
            $this->assertEquals(['rows' => [1, 3], 'cols' => [2]], $wh->spacers);
        });
    }

    public function test_can_create_warehouse_with_location_and_slot_code(): void
    {
        $response = $this->asManager()->postJson('/api/settings/warehouses/update', [
            'warehouses' => [
                [
                    'id'          => null,
                    'slug'        => 'wh-b',
                    'name'        => 'Cold Store',
                    'sort_number' => 1,
                    'is_external' => false,
                    'location'    => 'Unit 5, Fridge Lane',
                    'rows'        => [
                        [
                            'id'          => null,
                            'name'        => 'Row A',
                            'sort_number' => 1,
                            'columns'     => [
                                [
                                    'id'          => null,
                                    'name'        => 'Col 1',
                                    'sort_number' => 1,
                                    'slots'       => [
                                        ['id' => null, 'name' => 'Slot 1', 'code' => 'A1-01'],
                                        ['id' => null, 'name' => 'Slot 2', 'code' => 'A1-02'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.0.location', 'Unit 5, Fridge Lane')
            ->assertJsonPath('data.0.rows.0.columns.0.slots.0.code', 'A1-01')
            ->assertJsonPath('data.0.rows.0.columns.0.slots.1.code', 'A1-02');
    }
}
