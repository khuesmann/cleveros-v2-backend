<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportV1Data extends Command
{
    protected $signature   = 'tenant:import-v1 {tenant : Tenant ID (subdomain slug)}';
    protected $description = 'Import master data from v1 staging DB (configure V1_DB_* in .env)';

    private \Illuminate\Database\Connection $v1;

    public function handle(): int
    {
        $tenantId = $this->argument('tenant');
        $tenant   = Tenant::find($tenantId);

        if (!$tenant) {
            $this->error("Tenant '{$tenantId}' not found.");
            return self::FAILURE;
        }

        $this->v1 = DB::connection('v1_staging');

        tenancy()->initialize($tenant);

        $this->info("Importing into tenant: {$tenant->name}");
        $this->newLine();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            $this->import('customers',                                      fn() => $this->customers());
            $this->import('customer_addresses',                             fn() => $this->customerAddresses());
            $this->import('ht_sender_names',                                fn() => $this->htSenderNames());
            $this->import('legal_forms',                                    fn() => $this->legalForms());
            $this->import('article_base_types',                             fn() => $this->articleBaseTypes());
            $this->import('article_types',                                  fn() => $this->articleTypes());
            $this->import('article_sub_types',                              fn() => $this->articleSubTypes());
            $this->import('article_packaging_names',                        fn() => $this->articlePackagingNames());
            $this->import('suppliers',                                      fn() => $this->suppliers());
            $this->import('article_names',                                  fn() => $this->articleNames());
            $this->import('articles',                                       fn() => $this->articles());
            $this->import('article_prices',                                 fn() => $this->articlePrices());
            $this->import('article_nutritions',                             fn() => $this->articleNutritions());
            $this->import('forwarders',                                     fn() => $this->forwarders());
            $this->import('employee_positions',                             fn() => $this->employeePositions());
            $this->import('employees',                                      fn() => $this->employees());
            $this->import('work_step_types',                                fn() => $this->workStepTypes());
            $this->import('work_steps',                                     fn() => $this->workSteps());
            $this->import('warehouses',                                     fn() => $this->warehouses());
            $this->import('warehouse_rows',                                 fn() => $this->warehouseRows());
            $this->import('warehouse_columns',                              fn() => $this->warehouseColumns());
            $this->import('warehouse_slots',                                fn() => $this->warehouseSlots());
            $this->import('goods_ins',                                      fn() => $this->goodsIns());
            $this->import('goods_in_articles',                              fn() => $this->goodsInArticles());
            $this->import('goods_in_logs',                                  fn() => $this->goodsInLogs());
            $this->import('goods_outs',                                     fn() => $this->goodsOuts());
            $this->import('goods_out_products',                             fn() => $this->goodsOutProducts());
            $this->import('goods_out_logs',                                 fn() => $this->goodsOutLogs());
            $this->import('collective_pickups',                             fn() => $this->collectivePickups());
            $this->import('collective_pickup_items',                        fn() => $this->collectivePickupItems());
            // ── Production / Shifts ──────────────────────────────────────────
            $this->import('shift_types',                                    fn() => $this->shiftTypes());
            $this->import('shift_states',                                   fn() => $this->shiftStates());
            $this->import('shift_item_weighting_types',                     fn() => $this->shiftItemWeightingTypes());
            $this->import('shift_item_documentation_comment_types',         fn() => $this->shiftItemDocumentationCommentTypes());
            $this->import('shift_item_documentation_employee_types',        fn() => $this->shiftItemDocumentationEmployeeTypes());
            $this->import('production_lines',                               fn() => $this->productionLines());
            $this->import('pallet_types',                                   fn() => $this->palletTypes());
            $this->import('recipes',                                        fn() => $this->recipes());
            $this->import('recipe_articles',                                fn() => $this->recipeArticles());
            $this->import('products',                                       fn() => $this->products());
            $this->import('recipe_products',                                fn() => $this->recipeProducts());
            $this->import('orders',                                         fn() => $this->orders());
            $this->import('shift_items',                                    fn() => $this->shiftItems());
            $this->import('shift_employees',                                fn() => $this->shiftEmployees());
            $this->import('order_products',                                 fn() => $this->orderProducts());
            $this->import('shift_item_mixtures',                            fn() => $this->shiftItemMixtures());
            $this->import('shift_item_mixture_entries',                     fn() => $this->shiftItemMixtureEntries());
            $this->import('shift_item_fruits',                              fn() => $this->shiftItemFruits());
            $this->import('shift_item_fruit_entries',                       fn() => $this->shiftItemFruitEntries());
            $this->import('shift_item_brines',                              fn() => $this->shiftItemBrines());
            $this->import('shift_item_packagings',                          fn() => $this->shiftItemPackagings());
            $this->import('shift_item_weightings',                          fn() => $this->shiftItemWeightings());
            $this->import('shift_item_semi_finished_product_mixtures',      fn() => $this->shiftItemSemiFinishedProductMixtures());
            $this->import('shift_item_semi_finished_product_mixture_entries', fn() => $this->shiftItemSemiFinishedProductMixtureEntries());
            $this->import('production_reworks',                             fn() => $this->productionReworks());
            $this->import('warehouse_items',                                fn() => $this->warehouseItems());
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $this->newLine();
        $this->info('Done.');
        return self::SUCCESS;
    }

    private function import(string $table, callable $fn): void
    {
        $count = $fn();
        $this->line(sprintf('  %-35s %d rows', $table, $count));
    }

    // -------------------------------------------------------------------------

    private function legalForms(): int
    {
        $rows = $this->v1->table('legal_forms')->get(['id', 'name', 'created_at', 'updated_at']);
        DB::table('legal_forms')->insertOrIgnore(
            $rows->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at])->all()
        );
        return $rows->count();
    }

    private function articleBaseTypes(): int
    {
        $rows = $this->v1->table('article_base_types')->get(['id', 'name', 'created_at', 'updated_at']);
        DB::table('article_base_types')->insertOrIgnore(
            $rows->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at])->all()
        );
        return $rows->count();
    }

    private function articleTypes(): int
    {
        $rows = $this->v1->table('article_types')->get(['id', 'base_type_id', 'name', 'created_at', 'updated_at']);
        DB::table('article_types')->insertOrIgnore(
            $rows->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'base_type_id' => $r->base_type_id, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at])->all()
        );
        return $rows->count();
    }

    private function articleSubTypes(): int
    {
        $rows = $this->v1->table('article_sub_types')->get(['id', 'type_id', 'name', 'is_brine', 'color', 'created_at', 'updated_at']);
        DB::table('article_sub_types')->insertOrIgnore(
            $rows->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'type_id' => $r->type_id, 'is_brine' => $r->is_brine, 'color' => $r->color ? trim($r->color) : null, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at])->all()
        );
        return $rows->count();
    }

    private function articlePackagingNames(): int
    {
        $rows = $this->v1->table('article_packaging_names')->get(['id', 'name', 'created_at', 'updated_at']);
        DB::table('article_packaging_names')->insertOrIgnore(
            $rows->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at])->all()
        );
        return $rows->count();
    }

    private function suppliers(): int
    {
        $rows = $this->v1->table('suppliers')->get(['id', 'name', 'order_email', 'legal_form_id']);
        DB::table('suppliers')->insertOrIgnore(
            $rows->map(fn($r) => [
                'id'             => $r->id,
                'name'           => $r->name,
                'order_email'    => $r->order_email ?: null,
                'legal_form_id'  => $r->legal_form_id,
            ])->all()
        );
        return $rows->count();
    }

    private function articleNames(): int
    {
        // v1 weight_unit is a tinyint with no known string mapping — store as 'kg'
        // v2 requires sub_type_id NOT NULL, skip records without one
        $rows = $this->v1->table('article_names')
            ->whereNotNull('sub_type_id')
            ->get(['id', 'name', 'is_rework', 'sub_type_id', 'created_at', 'updated_at']);

        DB::table('article_names')->insertOrIgnore(
            $rows->map(fn($r) => [
                'id'          => $r->id,
                'name'        => $r->name,
                'weight_unit' => 'kg',
                'is_rework'   => $r->is_rework,
                'sub_type_id' => $r->sub_type_id,
                'created_at'  => $r->created_at,
                'updated_at'  => $r->updated_at,
            ])->all()
        );
        return $rows->count();
    }

    private function articles(): int
    {
        // sub_type_id lives on article_names in v1, not on articles — join to get it
        $importedNameIds = DB::table('article_names')->pluck('sub_type_id', 'id'); // id → sub_type_id

        $rows = $this->v1->table('articles')
            ->whereNotNull('ht_article_id')
            ->where('ht_article_id', '!=', '')
            ->get(['id', 'article_name_id', 'supplier_id', 'packaging_name_id',
                   'weight_primary', 'allergenics', 'ht_article_id', 'created_at', 'updated_at']);

        $data = [];
        foreach ($rows as $r) {
            $subTypeId = $importedNameIds[$r->article_name_id] ?? null;
            if (!$subTypeId) {
                continue; // article_name not imported or has no sub_type_id
            }
            $data[] = [
                'id'                => $r->id,
                'article_number'    => $r->ht_article_id,
                'supplier_id'       => $r->supplier_id,
                'article_name_id'   => $r->article_name_id,
                'packaging_name_id' => $r->packaging_name_id,
                'sub_type_id'       => $subTypeId,
                'weight_primary'    => $r->weight_primary,
                'weight_unit'       => 'kg',
                'weight_conversion' => 1,
                'allergenics'       => $this->parseAllergenics($r->allergenics),
                'created_at'        => $r->created_at,
                'updated_at'        => $r->updated_at,
            ];
        }

        foreach (array_chunk($data, 200) as $chunk) {
            DB::table('articles')->insertOrIgnore($chunk);
        }

        return count($data);
    }

    private function articlePrices(): int
    {
        // v1 stores last known price per kg in euros on articles.last_price.
        // Import as a single price_in_cent entry valid from the beginning of time
        // so it applies to all historical shifts.
        $importedArticleIds = DB::table('articles')->pluck('id')->flip();

        $rows = $this->v1->table('articles')
            ->where('last_price', '>', 0)
            ->get(['id', 'last_price', 'created_at', 'updated_at']);

        $data = $rows
            ->filter(fn($r) => isset($importedArticleIds[$r->id]))
            ->map(fn($r) => [
                'article_id'    => $r->id,
                'price_in_cent' => (int) round($r->last_price * 100),
                'valid_from'    => '2000-01-01',
                'created_at'    => $r->created_at,
                'updated_at'    => $r->updated_at,
            ])->all();

        DB::table('article_prices')->insertOrIgnore($data);
        return count($data);
    }

    private function articleNutritions(): int
    {
        $importedArticleIds = DB::table('articles')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('article_nutritions')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedArticleIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedArticleIds[$r->article_id]))
                ->map(fn($r) => [
                    'id'            => $r->id,
                    'article_id'    => $r->article_id,
                    'energy_kj'     => $r->energiewert_kj,
                    'energy_kcal'   => $r->energiewert_kcal,
                    'fat'           => $r->fett,
                    'saturated_fat' => $r->gesaettigt_fett,
                    'carbohydrates' => $r->kohlenhydrate,
                    'sugar'         => $r->zucker,
                    'fiber'         => $r->ballaststoffe,
                    'protein'       => $r->eiweiss,
                    'salt'          => $r->salz,
                    'created_at'    => $r->created_at,
                    'updated_at'    => $r->updated_at,
                ])->values()->all();

            DB::table('article_nutritions')->insertOrIgnore($data);
            $total += count($data);
        });

        return $total;
    }

    private function forwarders(): int
    {
        $rows = $this->v1->table('forwarders')->get(['id', 'name', 'created_at', 'updated_at']);
        DB::table('forwarders')->insertOrIgnore(
            $rows->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at])->all()
        );
        return $rows->count();
    }

    private function employeePositions(): int
    {
        // v1 stores hourly_rate as a float in euros; v2 stores as integer cents
        $rows = $this->v1->table('employee_positions')->get(['id', 'name', 'hourly_rate', 'created_at', 'updated_at']);
        DB::table('employee_positions')->insertOrIgnore(
            $rows->map(fn($r) => [
                'id'          => $r->id,
                'name'        => $r->name,
                'hourly_rate' => (int) round($r->hourly_rate * 100),
                'created_at'  => $r->created_at,
                'updated_at'  => $r->updated_at,
            ])->all()
        );
        return $rows->count();
    }

    private function employees(): int
    {
        // v1 has firstname/lastname separate; v2 has a single name column
        $rows = $this->v1->table('employees')->get(['id', 'shift_position_id', 'firstname', 'lastname', 'created_at', 'updated_at']);
        DB::table('employees')->insertOrIgnore(
            $rows->map(fn($r) => [
                'id'                => $r->id,
                'name'              => trim($r->firstname . ' ' . $r->lastname),
                'shift_position_id' => $r->shift_position_id,
                'user_id'           => null,
                'created_at'        => $r->created_at,
                'updated_at'        => $r->updated_at,
            ])->all()
        );
        return $rows->count();
    }

    private function workStepTypes(): int
    {
        $rows = $this->v1->table('work_step_types')->get(['id', 'name', 'created_at', 'updated_at']);
        DB::table('work_step_types')->insertOrIgnore(
            $rows->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at])->all()
        );
        return $rows->count();
    }

    private function workSteps(): int
    {
        $rows = $this->v1->table('work_steps')->get(['id', 'work_step_type_id', 'name', 'created_at', 'updated_at']);
        DB::table('work_steps')->insertOrIgnore(
            $rows->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'work_step_type_id' => $r->work_step_type_id, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at])->all()
        );
        return $rows->count();
    }

    private function warehouses(): int
    {
        $rows = $this->v1->table('warehouses')->get(['id', 'name', 'slug', 'sort_number', 'is_external', 'created_at', 'updated_at']);
        DB::table('warehouses')->insertOrIgnore(
            $rows->map(fn($r) => [
                'id'          => $r->id,
                'slug'        => $r->slug,
                'name'        => $r->name,
                'sort_number' => $r->sort_number,
                'is_external' => $r->is_external,
                'created_at'  => $r->created_at,
                'updated_at'  => $r->updated_at,
            ])->all()
        );
        return $rows->count();
    }

    private function warehouseRows(): int
    {
        // v1 has `label` (e.g. "28") instead of `name`; no sort_number — derive from order within warehouse
        $rows = $this->v1->table('warehouse_rows')->orderBy('warehouse_id')->orderBy('id')->get(['id', 'warehouse_id', 'label', 'created_at', 'updated_at']);

        $sortByWarehouse = [];
        $data = $rows->map(function ($r) use (&$sortByWarehouse) {
            $sortByWarehouse[$r->warehouse_id] = ($sortByWarehouse[$r->warehouse_id] ?? 0) + 1;
            return [
                'id'           => $r->id,
                'warehouse_id' => $r->warehouse_id,
                'name'         => $r->label ?? (string) $r->id,
                'sort_number'  => $sortByWarehouse[$r->warehouse_id],
                'created_at'   => $r->created_at,
                'updated_at'   => $r->updated_at,
            ];
        })->all();

        DB::table('warehouse_rows')->insertOrIgnore($data);
        return count($data);
    }

    private function warehouseColumns(): int
    {
        // v2 encodes 2D grid position in sort_number as (ri * 1000 + ci) where
        // ri = 0-based row index (parent row's sort_number - 1)
        // ci = 0-based column index within that row (v1 sort_number - 1)
        $rowSortNumbers = DB::table('warehouse_rows')->pluck('sort_number', 'id');

        $total = 0;
        $this->v1->table('warehouse_columns')->orderBy('id')->chunk(500, function ($rows) use (&$total, $rowSortNumbers) {
            $data = $rows->map(fn($r) => [
                'id'               => $r->id,
                'warehouse_row_id' => $r->warehouse_row_id,
                'name'             => (string) $r->sort_number,
                'sort_number'      => ($rowSortNumbers[$r->warehouse_row_id] - 1) * 1000 + ($r->sort_number - 1),
                'created_at'       => $r->created_at,
                'updated_at'       => $r->updated_at,
            ])->all();
            DB::table('warehouse_columns')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function warehouseSlots(): int
    {
        $total = 0;
        $this->v1->table('warehouse_slots')->orderBy('id')->chunk(500, function ($rows) use (&$total) {
            $data = $rows->map(fn($r) => [
                'id'                  => $r->id,
                'warehouse_column_id' => $r->warehouse_column_id,
                'name'                => $r->name,
                'code'                => null,
                'created_at'          => $r->created_at,
                'updated_at'          => $r->updated_at,
            ])->all();
            DB::table('warehouse_slots')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    // ── Production reference data ─────────────────────────────────────────────

    private function shiftTypes(): int
    {
        // v1 has slug but no start_time/end_time/break_minutes — derive from slug
        $defaults = [
            'early' => ['06:00:00', '14:00:00', 30],
            'late'  => ['14:00:00', '22:00:00', 30],
            'night' => ['22:00:00', '06:00:00', 30],
        ];
        $rows = $this->v1->table('shift_types')->get(['id', 'slug', 'name', 'created_at', 'updated_at']);
        DB::table('shift_types')->insertOrIgnore(
            $rows->map(function ($r) use ($defaults) {
                [$start, $end, $brk] = $defaults[$r->slug] ?? ['06:00:00', '14:00:00', 30];
                return [
                    'id'            => $r->id,
                    'code'          => $r->slug,
                    'name'          => $r->name,
                    'start_time'    => $start,
                    'end_time'      => $end,
                    'break_minutes' => $brk,
                    'created_at'    => $r->created_at,
                    'updated_at'    => $r->updated_at,
                ];
            })->all()
        );
        return $rows->count();
    }

    private function shiftStates(): int
    {
        $rows = $this->v1->table('shift_states')->get(['id', 'slug', 'name', 'created_at', 'updated_at']);
        DB::table('shift_states')->insertOrIgnore(
            $rows->map(fn($r) => [
                'id'         => $r->id,
                'code'       => $r->slug,
                'name'       => $r->name,
                'created_at' => $r->created_at,
                'updated_at' => $r->updated_at,
            ])->all()
        );
        return $rows->count();
    }

    private function shiftItemWeightingTypes(): int
    {
        $rows = $this->v1->table('shift_item_weighting_types')->get(['id', 'name', 'created_at', 'updated_at']);
        DB::table('shift_item_weighting_types')->insertOrIgnore(
            $rows->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at])->all()
        );
        return $rows->count();
    }

    private function shiftItemDocumentationCommentTypes(): int
    {
        $rows = $this->v1->table('shift_item_documentation_comment_types')->get(['id', 'name', 'created_at', 'updated_at']);
        DB::table('shift_item_documentation_comment_types')->insertOrIgnore(
            $rows->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at])->all()
        );
        return $rows->count();
    }

    private function shiftItemDocumentationEmployeeTypes(): int
    {
        // v1 has slug column that v2 doesn't
        $rows = $this->v1->table('shift_item_documentation_employee_types')->get(['id', 'name', 'created_at', 'updated_at']);
        DB::table('shift_item_documentation_employee_types')->insertOrIgnore(
            $rows->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at])->all()
        );
        return $rows->count();
    }

    private function productionLines(): int
    {
        $rows = $this->v1->table('production_lines')->get(['id', 'name', 'created_at', 'updated_at']);
        DB::table('production_lines')->insertOrIgnore(
            $rows->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at])->all()
        );
        return $rows->count();
    }

    private function palletTypes(): int
    {
        $rows = $this->v1->table('pallet_types')->get(['id', 'name', 'is_mixable', 'color', 'created_at', 'updated_at']);
        DB::table('pallet_types')->insertOrIgnore(
            $rows->map(fn($r) => [
                'id'         => $r->id,
                'name'       => $r->name,
                'is_mixable' => $r->is_mixable,
                'color'      => $r->color ?: null,
                'created_at' => $r->created_at,
                'updated_at' => $r->updated_at,
            ])->all()
        );
        return $rows->count();
    }

    // ── Recipes ───────────────────────────────────────────────────────────────

    private function recipes(): int
    {
        // v1 unit_type is a tinyint; v2 is a string — 1=kg, 2=g
        $unitMap = [1 => 'kg', 2 => 'g'];
        $rows = $this->v1->table('recipes')->get(['id', 'recipe_number', 'name', 'unit_type', 'comment', 'created_at', 'updated_at']);
        DB::table('recipes')->insertOrIgnore(
            $rows->map(fn($r) => [
                'id'            => $r->id,
                'recipe_number' => $r->recipe_number,
                'name'          => $r->name,
                'unit_type'     => $unitMap[$r->unit_type] ?? 'kg',
                'comment'       => $r->comment ?: null,
                'created_at'    => $r->created_at,
                'updated_at'    => $r->updated_at,
            ])->all()
        );
        return $rows->count();
    }

    private function recipeArticles(): int
    {
        // v1 usage_type is tinyint: 1=mixture, 2=fruit, 3=brine
        $usageMap      = [1 => 'mixture', 2 => 'fruit', 3 => 'brine'];
        $importedNameIds = DB::table('article_names')->pluck('id')->flip();
        $importedRecipeIds = DB::table('recipes')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('recipe_articles')->orderBy('id')->chunk(500, function ($rows) use (&$total, $usageMap, $importedNameIds, $importedRecipeIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedRecipeIds[$r->recipe_id]) && isset($importedNameIds[$r->article_name_id]))
                ->map(fn($r) => [
                    'id'                  => $r->id,
                    'recipe_id'           => $r->recipe_id,
                    'article_name_id'     => $r->article_name_id,
                    'supplier_id'         => $r->supplier_id ?: null,
                    'usage_type'          => $usageMap[$r->usage_type] ?? 'mixture',
                    'sort_number'         => $r->sort ?? 0,
                    'planned_amount_units'=> $r->quantity,
                    'created_at'          => $r->created_at,
                    'updated_at'          => $r->updated_at,
                ])->values()->all();
            DB::table('recipe_articles')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    // ── Products ──────────────────────────────────────────────────────────────

    private function products(): int
    {
        $importedRecipeIds   = DB::table('recipes')->pluck('id')->flip();
        $importedSubTypeIds  = DB::table('article_sub_types')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('products')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedRecipeIds, $importedSubTypeIds) {
            $data = [];
            foreach ($rows as $r) {
                if (!isset($importedRecipeIds[$r->recipe_id])) continue;
                if (!isset($importedSubTypeIds[$r->article_sub_type_id])) continue;
                $data[] = [
                    'id'                    => $r->id,
                    'product_number'        => $r->product_number,
                    'name'                  => $r->name,
                    'recipe_id'             => $r->recipe_id,
                    'production_line_id'    => $r->production_line_id ?: null,
                    'pallet_type_id'        => $r->pallet_type_id ?: null,
                    'article_sub_type_id'   => $r->article_sub_type_id,
                    'mhd_days'              => $r->mhd_days ?? 0,
                    'work_shift_capacity'   => (int) round($r->work_shift_capacity ?? 100),
                    'weight_primary'        => (float) ($r->packaging_weight_netto ?? 0),
                    'price_per_kg_in_cent'  => $r->price_per_kg_in_cent ?? 0,
                    'is_archived'           => $r->is_archived,
                    'default_loss_mixture'  => $r->average_loss_cheese ?? 0,
                    'default_loss_fruits'   => $r->average_loss_fruits ?? 0,
                    'default_loss_packaging'=> 0,
                    'created_at'            => $r->created_at,
                    'updated_at'            => $r->updated_at,
                ];
            }
            DB::table('products')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function recipeProducts(): int
    {
        $importedRecipeIds  = DB::table('recipes')->pluck('id')->flip();
        $importedProductIds = DB::table('products')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('recipe_products')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedRecipeIds, $importedProductIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedRecipeIds[$r->recipe_id]) && isset($importedProductIds[$r->product_id]))
                ->map(fn($r) => [
                    'id'                   => $r->id,
                    'recipe_id'            => $r->recipe_id,
                    'product_id'           => $r->product_id,
                    'planned_amount_units' => $r->quantity ?? 0,
                    'created_at'           => $r->created_at,
                    'updated_at'           => $r->updated_at,
                ])->values()->all();
            DB::table('recipe_products')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    // ── Orders ────────────────────────────────────────────────────────────────

    private function orders(): int
    {
        // Build a remap from V1-staging product_id → V2 product_id via product_number,
        // because V1-staging may use different auto-increment IDs for the same products.
        $v2ProductByNumber = DB::table('products')->pluck('id', 'product_number');
        $v1ProductNumberById = $this->v1->table('products')->pluck('product_number', 'id');
        $productIdRemap = $v1ProductNumberById->mapWithKeys(function ($pn, $v1Id) use ($v2ProductByNumber) {
            $v2Id = $v2ProductByNumber->get($pn);
            return $v2Id ? [$v1Id => $v2Id] : [];
        });

        $importedProductIds = DB::table('products')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('orders')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedProductIds, $productIdRemap) {
            $data = [];
            foreach ($rows as $r) {
                // Prefer direct ID match, fall back to remap via product_number
                $productId = isset($importedProductIds[$r->product_id])
                    ? $r->product_id
                    : ($productIdRemap->get($r->product_id) ?? null);
                if (!$productId) continue;
                $data[] = [
                    'id'                    => $r->id,
                    'order_number'          => $r->order_number,
                    'product_id'            => $productId,
                    'production_line_id'    => $r->production_line_id ?: null,
                    'pallet_type_id'        => $r->pallet_type_id ?: null,
                    'planned_quantity_units'=> (int) round($r->planned_quantity_units),
                    'planned_quantity_kg'   => $r->planned_quantity_kg,
                    'completion_date'       => $r->completion_date ?: null,
                    'confirmed'             => $r->confirmed,
                    'customer_order_number' => $r->customer_order_number ?: null,
                    'current_order_state'   => (int) ($r->current_order_state ?: 1),
                    'sort_number'           => $r->sort_number ?? 0,
                    'created_at'            => $r->created_at,
                    'updated_at'            => $r->updated_at,
                ];
            }
            DB::table('orders')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    // ── Shift items ───────────────────────────────────────────────────────────

    private function shiftItems(): int
    {
        $importedOrderIds = DB::table('orders')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('shift_items')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedOrderIds) {
            $data = [];
            foreach ($rows as $r) {
                if (!isset($importedOrderIds[$r->order_id])) continue;
                $totalCosts = null;
                if ($r->total_costs) {
                    $decoded = json_decode($r->total_costs, true);
                    $totalCosts = json_last_error() === JSON_ERROR_NONE ? json_encode($decoded) : null;
                }
                $data[] = [
                    'id'                    => $r->id,
                    'order_id'              => $r->order_id,
                    'shift_type_id'         => $r->shift_type_id ?: null,
                    'shift_state_id'        => $r->shift_state_id ?: null,
                    'shift_date'            => $r->shift_date,
                    'mhd'                   => $r->mhd ?: null,
                    'charge'                => $r->charge ?: null,
                    'amount'                => $r->amount ?? 0,
                    'planned_quantity_units'=> (int) round($r->planned_quantity_units ?? 0),
                    'planned_quantity_kg'   => $r->planned_quantity_kg ?? 0,
                    'waste_mixture'         => $r->waste_mixture ?? 0,
                    'waste_fruits'          => $r->waste_fruits ?? 0,
                    'gas'                   => $r->gas_overall ?? 0,
                    'start_time'            => null,
                    'total_costs'           => $totalCosts,
                    'created_at'            => $r->created_at,
                    'updated_at'            => $r->updated_at,
                ];
            }
            DB::table('shift_items')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function shiftEmployees(): int
    {
        $importedShiftItemIds = DB::table('shift_items')->pluck('id')->flip();
        $importedEmployeeIds  = DB::table('employees')->pluck('id')->flip();
        $importedWorkStepIds  = DB::table('work_steps')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('shift_employees')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedShiftItemIds, $importedEmployeeIds, $importedWorkStepIds) {
            $data = $rows
                ->filter(fn($r) =>
                    isset($importedShiftItemIds[$r->shift_item_id]) &&
                    isset($importedEmployeeIds[$r->employee_id]) &&
                    isset($importedWorkStepIds[$r->work_step_id])
                )
                ->map(fn($r) => [
                    'id'            => $r->id,
                    'shift_item_id' => $r->shift_item_id,
                    'employee_id'   => $r->employee_id,
                    'work_step_id'  => $r->work_step_id,
                    'start_time'    => $r->start_time ?: null,
                    'end_time'      => $r->end_time ?: null,
                    'break_minutes' => $r->break_time ?? 0,
                    'created_at'    => $r->created_at,
                    'updated_at'    => $r->updated_at,
                ])->values()->all();
            DB::table('shift_employees')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function orderProducts(): int
    {
        $importedShiftItemIds = DB::table('shift_items')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('order_products')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedShiftItemIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedShiftItemIds[$r->shift_item_id]))
                ->map(fn($r) => [
                    'id'            => $r->id,
                    'shift_item_id' => $r->shift_item_id,
                    'pallet_type_id'=> $r->pallet_type_id ?: null,
                    'amount'        => $r->init_amount ?? 0,
                    'creator_id'    => null,
                    'created_at'    => $r->created_at,
                    'updated_at'    => $r->updated_at,
                ])->values()->all();
            DB::table('order_products')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    // ── Shift item details ────────────────────────────────────────────────────

    private function shiftItemMixtures(): int
    {
        $importedShiftItemIds = DB::table('shift_items')->pluck('id')->flip();
        $total = 0;
        $this->v1->table('shift_item_mixtures')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedShiftItemIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedShiftItemIds[$r->shift_item_id]))
                ->map(fn($r) => [
                    'id'            => $r->id,
                    'shift_item_id' => $r->shift_item_id,
                    'user_id'       => null,
                    'amount'        => $r->amount ?? 0,
                    'created_at'    => $r->created_at,
                    'updated_at'    => $r->updated_at,
                ])->values()->all();
            DB::table('shift_item_mixtures')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function shiftItemMixtureEntries(): int
    {
        $importedMixtureIds  = DB::table('shift_item_mixtures')->pluck('id')->flip();
        $importedNameIds     = DB::table('article_names')->pluck('id')->flip();
        $total = 0;
        $this->v1->table('shift_item_mixture_entries')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedMixtureIds, $importedNameIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedMixtureIds[$r->shift_item_mixture_id]) && isset($importedNameIds[$r->article_name_id]))
                ->map(fn($r) => [
                    'id'                        => $r->id,
                    'shift_item_mixture_id'     => $r->shift_item_mixture_id,
                    'article_name_id'           => $r->article_name_id,
                    'supplier_id'               => $r->supplier_id ?: null,
                    'planned_amount_per_mixture'=> $r->planned_amount_per_mixture ?? 0,
                    'is_auto_generated'         => $r->is_auto_generated,
                    'created_at'                => $r->created_at,
                    'updated_at'                => $r->updated_at,
                ])->values()->all();
            DB::table('shift_item_mixture_entries')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function shiftItemFruits(): int
    {
        $importedShiftItemIds = DB::table('shift_items')->pluck('id')->flip();
        $total = 0;
        $this->v1->table('shift_item_fruits')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedShiftItemIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedShiftItemIds[$r->shift_item_id]))
                ->map(fn($r) => [
                    'id'            => $r->id,
                    'shift_item_id' => $r->shift_item_id,
                    'user_id'       => null,
                    'amount'        => $r->amount ?? 0,
                    'created_at'    => $r->created_at,
                    'updated_at'    => $r->updated_at,
                ])->values()->all();
            DB::table('shift_item_fruits')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function shiftItemFruitEntries(): int
    {
        $importedFruitIds = DB::table('shift_item_fruits')->pluck('id')->flip();
        $importedNameIds  = DB::table('article_names')->pluck('id')->flip();
        $total = 0;
        $this->v1->table('shift_item_fruit_entries')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedFruitIds, $importedNameIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedFruitIds[$r->shift_item_fruit_id]) && isset($importedNameIds[$r->article_name_id]))
                ->map(fn($r) => [
                    'id'                        => $r->id,
                    'shift_item_fruit_id'       => $r->shift_item_fruit_id,
                    'article_name_id'           => $r->article_name_id,
                    'supplier_id'               => $r->supplier_id ?: null,
                    'planned_amount_per_mixture'=> $r->planned_amount_per_mixture ?? 0,
                    'created_at'                => $r->created_at,
                    'updated_at'                => $r->updated_at,
                ])->values()->all();
            DB::table('shift_item_fruit_entries')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function shiftItemBrines(): int
    {
        $importedShiftItemIds = DB::table('shift_items')->pluck('id')->flip();
        $importedNameIds      = DB::table('article_names')->pluck('id')->flip();
        $total = 0;
        $this->v1->table('shift_item_brines')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedShiftItemIds, $importedNameIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedShiftItemIds[$r->shift_item_id]) && isset($importedNameIds[$r->article_name_id]))
                ->map(fn($r) => [
                    'id'              => $r->id,
                    'shift_item_id'   => $r->shift_item_id,
                    'article_name_id' => $r->article_name_id,
                    'supplier_id'     => $r->supplier_id ?: null,
                    'amount'          => $r->planned_amount ?? 0,
                    'created_at'      => $r->created_at,
                    'updated_at'      => $r->updated_at,
                ])->values()->all();
            DB::table('shift_item_brines')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function shiftItemPackagings(): int
    {
        $importedShiftItemIds = DB::table('shift_items')->pluck('id')->flip();
        $importedNameIds      = DB::table('article_names')->pluck('id')->flip();
        $total = 0;
        $this->v1->table('shift_item_packagings')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedShiftItemIds, $importedNameIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedShiftItemIds[$r->shift_item_id]) && isset($importedNameIds[$r->article_name_id]))
                ->map(fn($r) => [
                    'id'              => $r->id,
                    'shift_item_id'   => $r->shift_item_id,
                    'article_name_id' => $r->article_name_id,
                    'supplier_id'     => $r->supplier_id ?: null,
                    'article_id'      => $r->article_id ?: null,
                    'created_at'      => $r->created_at,
                    'updated_at'      => $r->updated_at,
                ])->values()->all();
            DB::table('shift_item_packagings')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function shiftItemWeightings(): int
    {
        $importedShiftItemIds     = DB::table('shift_items')->pluck('id')->flip();
        $importedWeightingTypeIds = DB::table('shift_item_weighting_types')->pluck('id')->flip();
        $total = 0;
        $this->v1->table('shift_item_weightings')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedShiftItemIds, $importedWeightingTypeIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedShiftItemIds[$r->shift_item_id]) && isset($importedWeightingTypeIds[$r->shift_item_weighting_type_id]))
                ->map(fn($r) => [
                    'id'                          => $r->id,
                    'shift_item_id'               => $r->shift_item_id,
                    'shift_item_weighting_type_id'=> $r->shift_item_weighting_type_id,
                    'user_id'                     => null,
                    'value'                       => $r->value,
                    'measured_at'                 => null,
                    'created_at'                  => $r->created_at,
                    'updated_at'                  => $r->updated_at,
                ])->values()->all();
            DB::table('shift_item_weightings')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function shiftItemSemiFinishedProductMixtures(): int
    {
        $importedShiftItemIds = DB::table('shift_items')->pluck('id')->flip();
        $total = 0;
        $this->v1->table('shift_item_semi_finished_product_mixtures')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedShiftItemIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedShiftItemIds[$r->shift_item_id]))
                ->map(fn($r) => [
                    'id'            => $r->id,
                    'shift_item_id' => $r->shift_item_id,
                    'user_id'       => null,
                    'amount'        => $r->amount ?? 0,
                    'created_at'    => $r->created_at,
                    'updated_at'    => $r->updated_at,
                ])->values()->all();
            DB::table('shift_item_semi_finished_product_mixtures')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function shiftItemSemiFinishedProductMixtureEntries(): int
    {
        $importedMixtureIds = DB::table('shift_item_semi_finished_product_mixtures')->pluck('id')->flip();
        $importedProductIds = DB::table('products')->pluck('id')->flip();
        $total = 0;
        $this->v1->table('shift_item_semi_finished_product_mixture_entries')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedMixtureIds, $importedProductIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedMixtureIds[$r->shift_item_semi_finished_product_mixture_id]) && isset($importedProductIds[$r->product_id]))
                ->map(fn($r) => [
                    'id'                                          => $r->id,
                    'shift_item_semi_finished_product_mixture_id' => $r->shift_item_semi_finished_product_mixture_id,
                    'product_id'                                  => $r->product_id,
                    'amount'                                      => $r->planned_amount_per_mixture ?? 0,
                    'created_at'                                  => $r->created_at,
                    'updated_at'                                  => $r->updated_at,
                ])->values()->all();
            DB::table('shift_item_semi_finished_product_mixture_entries')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    // ── Customers & delivery master data ─────────────────────────────────────

    private function customers(): int
    {
        $rows = $this->v1->table('customers')->get(['id', 'name', 'contact_name', 'legal_form_id', 'created_at', 'updated_at']);
        DB::table('customers')->insertOrIgnore(
            $rows->map(fn($r) => [
                'id'            => $r->id,
                'name'          => $r->name,
                'contact_name'  => $r->contact_name ?: null,
                'legal_form_id' => $r->legal_form_id ?: null,
                'created_at'    => $r->created_at,
                'updated_at'    => $r->updated_at,
            ])->all()
        );
        return $rows->count();
    }

    private function customerAddresses(): int
    {
        $importedCustomerIds = DB::table('customers')->pluck('id')->flip();

        $rows = $this->v1->table('customer_addresses')
            ->get(['id', 'customer_id', 'name', 'street', 'zip_code', 'city', 'country', 'created_at', 'updated_at']);

        $data = $rows
            ->filter(fn($r) => isset($importedCustomerIds[$r->customer_id]))
            ->map(fn($r) => [
                'id'          => $r->id,
                'customer_id' => $r->customer_id,
                'name'        => $r->name ?: null,
                'street'      => $r->street ?: null,
                'city'        => $r->city ?: null,
                'postal_code' => $r->zip_code ?: null,
                'country'     => $r->country ?: null,
                'created_at'  => $r->created_at,
                'updated_at'  => $r->updated_at,
            ])->all();

        DB::table('customer_addresses')->insertOrIgnore($data);
        return count($data);
    }

    private function htSenderNames(): int
    {
        $importedCustomerIds = DB::table('customers')->pluck('id')->flip();

        $rows = $this->v1->table('ht_sender_names')
            ->whereNotNull('customer_id')
            ->get(['id', 'customer_id', 'name', 'created_at', 'updated_at']);

        $data = $rows
            ->filter(fn($r) => isset($importedCustomerIds[$r->customer_id]))
            ->map(fn($r) => [
                'id'          => $r->id,
                'customer_id' => $r->customer_id,
                'name'        => $r->name,
                'created_at'  => $r->created_at,
                'updated_at'  => $r->updated_at,
            ])->all();

        DB::table('ht_sender_names')->insertOrIgnore($data);
        return count($data);
    }

    // ── Production reworks ────────────────────────────────────────────────────

    private function productionReworks(): int
    {
        $importedShiftItemIds  = DB::table('shift_items')->pluck('id')->flip();
        $importedProductIds    = DB::table('products')->pluck('id')->flip();
        $importedArticleNameIds = DB::table('article_names')->pluck('id')->flip();

        // Derive product_id via shift_items → orders
        $productByShift = $this->v1->table('shift_items')
            ->join('orders', 'orders.id', '=', 'shift_items.order_id')
            ->pluck('orders.product_id', 'shift_items.id');

        $total = 0;
        $this->v1->table('production_reworks')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedShiftItemIds, $importedProductIds, $importedArticleNameIds, $productByShift) {
            $data = [];
            foreach ($rows as $r) {
                if (!isset($importedShiftItemIds[$r->shift_id])) continue;
                if (!isset($importedArticleNameIds[$r->article_name_id])) continue;
                $productId = $productByShift[$r->shift_id] ?? null;
                if (!$productId || !isset($importedProductIds[$productId])) continue;
                $data[] = [
                    'id'              => $r->id,
                    'shift_id'        => $r->shift_id,
                    'product_id'      => $productId,
                    'article_name_id' => $r->article_name_id,
                    'user_id'         => null,
                    'original_weight' => $r->original_weight ?? 0,
                    'new_weight'      => 0,
                    'amount'          => $r->weight ?? 0,
                    'created_at'      => $r->created_at,
                    'updated_at'      => $r->updated_at,
                ];
            }
            DB::table('production_reworks')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    // ── Goods out ─────────────────────────────────────────────────────────────

    private function goodsOuts(): int
    {
        $importedAddressIds   = DB::table('customer_addresses')->pluck('id')->flip();
        $importedForwarderIds = DB::table('forwarders')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('goods_outs')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedAddressIds, $importedForwarderIds) {
            $data = [];
            foreach ($rows as $r) {
                if (!isset($importedAddressIds[$r->customer_address_id])) continue;
                $data[] = [
                    'id'                       => $r->id,
                    'customer_address_id'      => $r->customer_address_id,
                    'forwarder_id'             => isset($importedForwarderIds[$r->forwarder_id]) ? $r->forwarder_id : null,
                    'goods_out_status_id'      => $r->goods_out_status_id,
                    'delivery_note_template_id'=> null,
                    'delivery_slip'            => $r->delivery_slip ?: null,
                    'customer_order_number'    => $r->customer_order_number ?: null,
                    'collection_at'            => $r->collection_at ?: null,
                    'delivery_at'              => $r->delivery_at ? $r->delivery_at . ' 00:00:00' : null,
                    'created_at'               => $r->created_at,
                    'updated_at'               => $r->updated_at,
                ];
            }
            DB::table('goods_outs')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function goodsOutProducts(): int
    {
        $importedGoodsOutIds = DB::table('goods_outs')->pluck('id')->flip();
        $importedPalletIds   = DB::table('pallet_types')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('goods_out_products')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedGoodsOutIds, $importedPalletIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedGoodsOutIds[$r->goods_out_id]))
                ->map(fn($r) => [
                    'id'              => $r->id,
                    'goods_out_id'    => $r->goods_out_id,
                    'saleable_id'     => $r->saleable_id,
                    'saleable_type'   => $r->saleable_type,
                    'pallet_type_id'  => isset($importedPalletIds[$r->pallet_type_id]) ? $r->pallet_type_id : null,
                    'ordered_amount'  => $r->ordered_amount ?? 0,
                    'units_per_pallet'=> (int) ($r->units_per_pallet ?? 0),
                    'is_external'     => $r->is_external,
                    'sequence_number' => (int) ($r->sequence_number ?? 0),
                    'created_at'      => $r->created_at,
                    'updated_at'      => $r->updated_at,
                ])->values()->all();
            DB::table('goods_out_products')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function goodsOutLogs(): int
    {
        $importedGoodsOutIds = DB::table('goods_outs')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('goods_out_logs')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedGoodsOutIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedGoodsOutIds[$r->goods_out_id]))
                ->map(fn($r) => [
                    'id'           => $r->id,
                    'goods_out_id' => $r->goods_out_id,
                    'user_id'      => null,
                    'action'       => $r->action,
                    'description'  => $r->description ?: $r->text ?: null,
                    'created_at'   => $r->created_at,
                    'updated_at'   => $r->updated_at,
                ])->values()->all();
            DB::table('goods_out_logs')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    // ── Warehouse items ───────────────────────────────────────────────────────

    private function warehouseItems(): int
    {
        $importedSlotIds          = DB::table('warehouse_slots')->pluck('id')->flip();
        $importedGoodsInArticleIds = DB::table('goods_in_articles')->pluck('id')->flip();
        $importedOrderProductIds  = DB::table('order_products')->pluck('id')->flip();
        $importedReworkIds        = DB::table('production_reworks')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('warehouse_items')
            ->where('amount', '>', 0)
            ->orderBy('id')
            ->chunk(500, function ($rows) use (&$total, $importedSlotIds, $importedGoodsInArticleIds, $importedOrderProductIds, $importedReworkIds) {
                $data = [];
                foreach ($rows as $r) {
                    $exists = match ($r->item_type) {
                        'App\\Models\\GoodsInArticle'   => isset($importedGoodsInArticleIds[$r->item_id]),
                        'App\\Models\\OrderProduct'     => isset($importedOrderProductIds[$r->item_id]),
                        'App\\Models\\ProductionRework' => isset($importedReworkIds[$r->item_id]),
                        default                         => false,
                    };
                    if (!$exists) continue;

                    $data[] = [
                        'id'               => $r->id,
                        'warehouse_slot_id' => isset($importedSlotIds[$r->warehouse_slot_id]) ? $r->warehouse_slot_id : null,
                        'item_id'          => $r->item_id,
                        'item_type'        => $r->item_type,
                        'amount'           => $r->amount,
                        'reserved'         => $r->reserved ? $r->amount : 0,
                        'blocked'          => $r->blocked ? $r->amount : 0,
                        'created_at'       => $r->created_at,
                        'updated_at'       => $r->updated_at,
                    ];
                }
                DB::table('warehouse_items')->insertOrIgnore($data);
                $total += count($data);
            });
        return $total;
    }

    // -------------------------------------------------------------------------

    private function parseAllergenics(?string $raw): ?string
    {
        if ($raw === null || $raw === 'null') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return json_encode($decoded);
        }

        return json_encode(['note' => $raw]);
    }

    private function collectivePickups(): int
    {
        $importedForwarderIds = DB::table('forwarders')->pluck('id')->flip();

        $rows = $this->v1->table('collective_pickups')
            ->get(['id', 'forwarder_id', 'is_completed', 'created_at', 'updated_at']);

        $data = $rows
            ->filter(fn($r) => isset($importedForwarderIds[$r->forwarder_id]))
            ->map(fn($r) => [
                'id'            => $r->id,
                'forwarder_id'  => $r->forwarder_id,
                'status'        => $r->is_completed ? 'completed' : 'open',
                'collection_at' => null,
                'created_at'    => $r->created_at,
                'updated_at'    => $r->updated_at,
            ])->all();

        DB::table('collective_pickups')->insertOrIgnore($data);
        return count($data);
    }

    private function collectivePickupItems(): int
    {
        $importedPickupIds   = DB::table('collective_pickups')->pluck('id')->flip();
        $importedGoodsOutIds = DB::table('goods_outs')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('collective_pickup_items')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedPickupIds, $importedGoodsOutIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedPickupIds[$r->collective_pickup_id]) && isset($importedGoodsOutIds[$r->goods_out_id]))
                ->map(fn($r) => [
                    'id'                   => $r->id,
                    'collective_pickup_id' => $r->collective_pickup_id,
                    'goods_out_id'         => $r->goods_out_id,
                    'created_at'           => $r->created_at,
                    'updated_at'           => $r->updated_at,
                ])->values()->all();
            DB::table('collective_pickup_items')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function goodsIns(): int
    {
        // v1 status IDs: 1=open, 2=received→warehoused, 3=complete→completed
        // v2 status IDs: 1=open, 2=warehoused, 3=completed — same positions, map directly
        $statusMap = [1 => 1, 2 => 2, 3 => 3];

        $total = 0;
        $this->v1->table('goods_ins')->orderBy('id')->chunk(500, function ($rows) use (&$total, $statusMap) {
            $data = $rows->map(fn($r) => [
                'id'                    => $r->id,
                'supplier_id'           => $r->supplier_id,
                'status_id'             => $statusMap[$r->status_id] ?? 1,
                'delivery_date'         => $r->delivery_date ? date('Y-m-d', strtotime($r->delivery_date)) : null,
                'planned_delivery_date' => $r->planned_delivery_date ?: null,
                'delivery_slip'         => $r->delivery_slip ?: null,
                'comment'               => $r->comment ?: null,
                'order_id'              => null,
                'created_at'            => $r->created_at,
                'updated_at'            => $r->updated_at,
            ])->all();
            DB::table('goods_ins')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function goodsInArticles(): int
    {
        // Only import lines where the article was imported into v2
        $importedArticleIds = DB::table('articles')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('goods_in_articles')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedArticleIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedArticleIds[$r->article_id]))
                ->map(fn($r) => [
                    'id'                   => $r->id,
                    'goods_in_id'          => $r->goods_in_id,
                    'article_id'           => $r->article_id,
                    'lot_number'           => null,
                    'delivered_quantity'   => $r->delivered_quantity,
                    'amount_of_units'      => (int) $r->amount_of_units,
                    'mhd'                  => $r->mhd ?: null,
                    'units_per_storage_area' => max(1, (int) $r->units_per_storage_area),
                    'is_warehoused'        => $r->is_warehoused,
                    'created_at'           => $r->created_at,
                    'updated_at'           => $r->updated_at,
                ])->values()->all();
            DB::table('goods_in_articles')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }

    private function goodsInLogs(): int
    {
        $importedGoodsInIds = DB::table('goods_ins')->pluck('id')->flip();

        $total = 0;
        $this->v1->table('goods_in_logs')->orderBy('id')->chunk(500, function ($rows) use (&$total, $importedGoodsInIds) {
            $data = $rows
                ->filter(fn($r) => isset($importedGoodsInIds[$r->goods_in_id]))
                ->map(fn($r) => [
                    'id'          => $r->id,
                    'goods_in_id' => $r->goods_in_id,
                    'action'      => $r->action,
                    'description' => $r->description ?: $r->text ?: null,
                    'created_at'  => $r->created_at,
                    'updated_at'  => $r->updated_at,
                ])->values()->all();
            DB::table('goods_in_logs')->insertOrIgnore($data);
            $total += count($data);
        });
        return $total;
    }
}
