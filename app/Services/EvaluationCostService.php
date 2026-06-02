<?php

namespace App\Services;

use App\Models\Article;
use App\Models\ArticlePrice;
use App\Models\ShiftItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class EvaluationCostService
{
    /**
     * Compute per-shift cost breakdown for a collection of ShiftItem models.
     *
     * Returns a Collection of arrays with keys:
     *   shift_id, charge, shift_date, product_id, product_name,
     *   ingredient_cost, labor_cost, packaging_cost, total_cost, produced_kg
     *
     * All monetary values are in cents (integers).
     */
    public function computeShiftCosts(Collection $shifts): Collection
    {
        [$articleMap, $priceMap] = $this->buildIngredientLookupMaps($shifts);

        return $shifts->map(function ($shift) use ($articleMap, $priceMap) {
            $shiftDate = $shift->shift_date->toDateString();

            $ingredientCost = $this->computeIngredientCost($shift, $shiftDate, $articleMap, $priceMap);
            $laborCost      = $shift->labor_cost ?? $this->computeLaborCost($shift);
            $packagingCost  = $this->computePackagingCost($shift);

            $product = optional($shift->order)->product;

            return [
                'shift_id'         => $shift->id,
                'charge'           => $shift->charge,
                'shift_date'       => $shiftDate,
                'product_id'       => optional($product)->id,
                'product_name'     => optional($product)->name,
                'ingredient_cost'  => $ingredientCost,
                'labor_cost'       => $laborCost,
                'packaging_cost'   => $packagingCost,
                'total_cost'       => $ingredientCost + $laborCost + $packagingCost,
                'produced_kg'      => $this->computeProducedKg($shift, $product),
            ];
        });
    }

    /**
     * Aggregate per-shift cost data by product.
     *
     * Takes the output of computeShiftCosts() and groups by product_id.
     * Returns a Collection of arrays with keys:
     *   product_id, product_name, shift_count,
     *   total_ingredient_cost, total_labor_cost, total_packaging_cost,
     *   total_cost, total_produced_kg, cost_per_kg
     */
    public function aggregateByProduct(Collection $shiftCosts): Collection
    {
        return $shiftCosts
            ->groupBy('product_id')
            ->map(function (Collection $group) {
                $totalProducedKg = $group->sum(fn ($s) => (float) ($s['produced_kg'] ?? 0));
                $totalCost       = $group->sum('total_cost');

                return [
                    'product_id'            => $group->first()['product_id'],
                    'product_name'          => $group->first()['product_name'],
                    'shift_count'           => $group->count(),
                    'total_ingredient_cost' => $group->sum('ingredient_cost'),
                    'total_labor_cost'      => $group->sum('labor_cost'),
                    'total_packaging_cost'  => $group->sum('packaging_cost'),
                    'total_cost'            => $totalCost,
                    'total_produced_kg'     => $totalProducedKg,
                    'cost_per_kg'           => $totalProducedKg > 0
                        ? (int) round($totalCost / $totalProducedKg)
                        : null,
                ];
            })
            ->values();
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Bulk-load all Article and ArticlePrice records needed for the given shifts
     * in two queries total, then build in-memory lookup maps.
     *
     * Returns a two-element array:
     *   [0] articleMap  — keyed by "{article_name_id}:{supplier_id}" → article_id (int)
     *   [1] priceMap    — keyed by article_id → ['valid_from_date' => price_in_cent, ...]
     *
     * @param  Collection<ShiftItem>  $shifts
     * @return array{0: array<string, int>, 1: array<int, array<string, int>>}
     */
    private function buildIngredientLookupMaps(Collection $shifts): array
    {
        // Step 1: Collect all unique (article_name_id, supplier_id) pairs and all shift dates.
        $pairs      = [];
        $shiftDates = [];

        foreach ($shifts as $shift) {
            $shiftDates[] = $shift->shift_date->toDateString();

            foreach ($shift->mixtures as $mixture) {
                foreach ($mixture->entries as $entry) {
                    $pairs[] = [$entry->article_name_id, $entry->supplier_id];
                }
            }

            foreach ($shift->fruits as $fruit) {
                foreach ($fruit->entries as $entry) {
                    $pairs[] = [$entry->article_name_id, $entry->supplier_id];
                }
            }

            foreach ($shift->brines as $brine) {
                $pairs[] = [$brine->article_name_id, $brine->supplier_id];
            }
        }

        if (empty($pairs)) {
            return [[], []];
        }

        // Step 2: Bulk-load matching articles in one query by article_name_id,
        // then filter in PHP by supplier_id.  Use the lowest article ID when
        // multiple articles match the same (article_name_id, supplier_id) pair
        // to keep results deterministic (Fix 7).
        $articleNameIds = array_unique(array_column($pairs, 0));

        $articles = Article::whereIn('article_name_id', $articleNameIds)
            ->orderBy('id')
            ->get(['id', 'article_name_id', 'supplier_id']);

        // Build articleMap: "{article_name_id}:{supplier_id}" → article_id
        // The collection is already ordered by id asc, so the first match wins (lowest id).
        // Also add a "{article_name_id}:null" fallback so that ingredient entries with no
        // supplier specified can still resolve to a price.
        $articleMap = [];
        foreach ($articles as $article) {
            $key = $article->article_name_id . ':' . ($article->supplier_id ?? 'null');
            if (!isset($articleMap[$key])) {
                $articleMap[$key] = $article->id;
            }
            $fallback = $article->article_name_id . ':null';
            if (!isset($articleMap[$fallback])) {
                $articleMap[$fallback] = $article->id;
            }
        }

        // Filter to only the article IDs that actually matched our pairs.
        $neededArticleIds = [];
        foreach ($pairs as [$nameId, $suppId]) {
            $key = $nameId . ':' . ($suppId ?? 'null');
            if (isset($articleMap[$key])) {
                $neededArticleIds[] = $articleMap[$key];
            }
        }
        $neededArticleIds = array_unique($neededArticleIds);

        if (empty($neededArticleIds)) {
            return [$articleMap, []];
        }

        // Step 3: Bulk-load all relevant ArticlePrice rows in one query.
        // We load all prices for the matched articles; the shift date filtering
        // happens in PHP during lookup (Fix 1, step 4).
        $prices = ArticlePrice::whereIn('article_id', $neededArticleIds)
            ->orderBy('valid_from')
            ->get(['article_id', 'valid_from', 'price_in_cent']);

        // Build priceMap: article_id → ['YYYY-MM-DD' => price_in_cent, ...]
        $priceMap = [];
        foreach ($prices as $price) {
            $validFrom                         = $price->valid_from->toDateString();
            $priceMap[$price->article_id][$validFrom] = $price->price_in_cent;
        }

        return [$articleMap, $priceMap];
    }

    /**
     * Look up the best price for a given article on or before the given date,
     * using the pre-built in-memory price map.
     *
     * @param  array<int, array<string, int>>  $priceMap
     */
    private function resolvePriceFromMap(int $articleId, string $shiftDate, array $priceMap): int
    {
        $prices = $priceMap[$articleId] ?? [];

        // Find all valid_from dates that are <= shiftDate, pick the maximum (most recent).
        $best = null;
        foreach (array_keys($prices) as $validFrom) {
            if ($validFrom <= $shiftDate) {
                if ($best === null || $validFrom > $best) {
                    $best = $validFrom;
                }
            }
        }

        return $best !== null ? $prices[$best] : 0;
    }

    /**
     * @param  array<string, int>              $articleMap
     * @param  array<int, array<string, int>>  $priceMap
     */
    private function computeIngredientCost(ShiftItem $shift, string $shiftDate, array $articleMap, array $priceMap): int
    {
        $cost = 0;

        // --- Mixtures (each ShiftItemMixture record = 1 batch) ---
        foreach ($shift->mixtures as $mixture) {
            foreach ($mixture->entries as $entry) {
                $cost += $this->entryCostInCents(
                    $entry->article_name_id,
                    $entry->supplier_id,
                    $entry->planned_amount_per_mixture,
                    $shiftDate,
                    $articleMap,
                    $priceMap,
                );
            }
        }

        // --- Fruits (each ShiftItemFruit record = 1 batch) ---
        foreach ($shift->fruits as $fruit) {
            foreach ($fruit->entries as $entry) {
                $cost += $this->entryCostInCents(
                    $entry->article_name_id,
                    $entry->supplier_id,
                    $entry->planned_amount_per_mixture,
                    $shiftDate,
                    $articleMap,
                    $priceMap,
                );
            }
        }

        // --- sfMixtures (semi-finished product mixtures) are intentionally out of scope for v1.
        //     See spec "Out of Scope" section. They will be added in a future iteration.

        // --- Brines (direct records, no sub-entries; amount in grams) ---
        foreach ($shift->brines as $brine) {
            $cost += $this->entryCostInCents(
                $brine->article_name_id,
                $brine->supplier_id,
                $brine->amount,
                $shiftDate,
                $articleMap,
                $priceMap,
            );
        }

        return $cost;
    }

    /**
     * Cost for a single ingredient entry:
     *   amount_in_grams / 1000 * price_per_kg_in_cent
     * Result is rounded to the nearest cent (integer).
     *
     * @param  array<string, int>              $articleMap
     * @param  array<int, array<string, int>>  $priceMap
     */
    private function entryCostInCents(
        int $articleNameId,
        ?int $supplierId,
        float $amountGrams,
        string $shiftDate,
        array $articleMap,
        array $priceMap,
    ): int {
        $key       = $articleNameId . ':' . ($supplierId ?? 'null');
        $articleId = $articleMap[$key] ?? null;

        if ($articleId === null) {
            return 0;
        }

        $pricePerKgInCent = $this->resolvePriceFromMap($articleId, $shiftDate, $priceMap);

        return (int) round($amountGrams / 1000 * $pricePerKgInCent);
    }

    public function computeLaborCost(ShiftItem $shift): int
    {
        $cost = 0;

        // Fall back to the shift type's defined hours when an employee has no individual times.
        $typeStart       = optional($shift->shiftType)->start_time;
        $typeEnd         = optional($shift->shiftType)->end_time;
        $typeBreak       = (int) (optional($shift->shiftType)->break_minutes ?? 0);

        foreach ($shift->employees as $shiftEmployee) {
            $startStr = $shiftEmployee->start_time ?? $typeStart;
            $endStr   = $shiftEmployee->end_time   ?? $typeEnd;

            if ($startStr === null || $endStr === null) {
                continue;
            }

            $start = Carbon::createFromTimeString($startStr);
            $end   = Carbon::createFromTimeString($endStr);

            if ($end->lessThanOrEqualTo($start)) {
                $end->addDay();
            }

            $break       = $shiftEmployee->start_time !== null
                ? (int) ($shiftEmployee->break_minutes ?? 0)
                : $typeBreak;
            $workMinutes = max(0, $start->diffInMinutes($end) - $break);

            $hourlyRate = optional(optional($shiftEmployee->employee)->position)->hourly_rate ?? 0;

            $cost += (int) round($workMinutes / 60 * $hourlyRate);
        }

        return $cost;
    }

    private function computeProducedKg(ShiftItem $shift, mixed $product): float
    {
        // v2-native shifts use shift_item_stored_products with explicit units + kg_per_unit
        if ($shift->storedProducts->isNotEmpty()) {
            return (float) $shift->storedProducts->sum(fn ($sp) => $sp->units * (float) $sp->kg_per_unit);
        }

        // Historical (v1-imported) shifts use order_products with unit count + product weight
        $weightPerUnit = (float) (optional($product)->weight_primary ?? 0);
        return $shift->orderProducts->sum('amount') * $weightPerUnit;
    }

    private function computePackagingCost(ShiftItem $shift): int
    {
        // ShiftItemPackaging has no quantity column — packaging cost cannot be computed
        // from quantity alone. Return 0 for now; quantity tracking is not yet in the schema.
        return 0;
    }
}
