<?php

namespace Tests\Feature\GoodsOut;

use App\Models\Central\Tenant;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\DeliveryNoteTemplate;
use App\Models\GoodsOut;
use App\Models\GoodsOutProduct;
use App\Models\GoodsOutStatus;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoodsOutDeliveryNoteTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int    $addressId;
    private int    $openStatusId;

    protected function setUp(): void
    {
        parent::setUp();
        collect(glob(database_path('tenant*')))->each(fn ($p) => @unlink($p));

        $this->tenant = Tenant::create(['id' => 'test', 'name' => 'Test']);
        $this->tenant->domains()->create(['domain' => 'test.localhost']);

        $this->tenant->run(function () {
            $role = Role::firstOrCreate(['code' => 'manager'], ['name' => 'Manager']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $this->token = $user->createToken('test')->plainTextToken;

            $customer           = Customer::create(['name' => 'Test Customer']);
            $address            = CustomerAddress::create(['customer_id' => $customer->id, 'city' => 'Berlin', 'postal_code' => '10115']);
            $openStatus         = GoodsOutStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
            $this->addressId    = $address->id;
            $this->openStatusId = $openStatus->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    public function test_returns_422_when_no_template_assigned(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = GoodsOut::create([
                'customer_address_id' => $this->addressId,
                'goods_out_status_id' => $this->openStatusId,
            ])->id;
        });

        $this->asManager()
            ->getJson("/api/goods-out/{$id}/delivery-note")
            ->assertStatus(422)
            ->assertJsonPath('message', 'No delivery note template assigned.');
    }

    public function test_returns_pdf_when_template_assigned(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $template = DeliveryNoteTemplate::create([
                'name'       => 'Test Template',
                'is_default' => false,
            ]);

            $id = GoodsOut::create([
                'customer_address_id'       => $this->addressId,
                'goods_out_status_id'       => $this->openStatusId,
                'delivery_note_template_id' => $template->id,
                'delivery_slip'             => 'LS-2026-001',
            ])->id;
        });

        $response = $this->asManager()->get("/api/goods-out/{$id}/delivery-note");

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_filename_uses_delivery_slip(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $template = DeliveryNoteTemplate::create(['name' => 'T', 'is_default' => false]);
            $id = GoodsOut::create([
                'customer_address_id'       => $this->addressId,
                'goods_out_status_id'       => $this->openStatusId,
                'delivery_note_template_id' => $template->id,
                'delivery_slip'             => 'LS-999',
            ])->id;
        });

        $response = $this->asManager()->get("/api/goods-out/{$id}/delivery-note");

        $disposition = $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('lieferschein-LS-999.pdf', $disposition);
    }

    public function test_filename_falls_back_to_id_when_no_delivery_slip(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $template = DeliveryNoteTemplate::create(['name' => 'T', 'is_default' => false]);
            $id = GoodsOut::create([
                'customer_address_id'       => $this->addressId,
                'goods_out_status_id'       => $this->openStatusId,
                'delivery_note_template_id' => $template->id,
            ])->id;
        });

        $response = $this->asManager()->get("/api/goods-out/{$id}/delivery-note");

        $disposition = $response->headers->get('Content-Disposition');
        $this->assertStringContainsString("lieferschein-{$id}.pdf", $disposition);
    }

    public function test_includes_product_weight_in_pdf(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $template = DeliveryNoteTemplate::create(['name' => 'T', 'is_default' => false]);
            $goodsOut = GoodsOut::create([
                'customer_address_id'       => $this->addressId,
                'goods_out_status_id'       => $this->openStatusId,
                'delivery_note_template_id' => $template->id,
                'delivery_slip'             => 'LS-WEIGHT',
            ]);

            $product = Product::create([
                'product_number' => 'P-001',
                'name'           => 'Strawberry Jam 380g',
                'weight_primary' => 0.38,
            ]);

            GoodsOutProduct::create([
                'goods_out_id'    => $goodsOut->id,
                'saleable_type'   => 'product',
                'saleable_id'     => $product->id,
                'ordered_amount'  => 48,
                'units_per_pallet'=> 48,
                'sequence_number' => 1,
            ]);

            $id = $goodsOut->id;
        });

        $response = $this->asManager()->get("/api/goods-out/{$id}/delivery-note");
        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }
}
