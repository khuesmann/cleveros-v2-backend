<?php

namespace App\Http\Controllers;

use App\Models\ShiftItem;
use App\Services\EvaluationCostService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EvaluationController extends Controller
{
    public function __construct(private EvaluationCostService $service) {}

    public function shifts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to'   => 'required|date_format:Y-m-d|after_or_equal:from',
        ]);

        // Max 1-year span to prevent unbounded memory usage
        if (Carbon::parse($validated['from'])->diffInDays(Carbon::parse($validated['to'])) > 366) {
            return response()->json(['message' => 'Date range cannot exceed 1 year.'], 422);
        }

        $shifts = $this->loadCompletedShifts($validated['from'], $validated['to']);

        $result = $this->service->computeShiftCosts($shifts)->map(function ($row) {
            return [
                'shift_id'        => $row['shift_id'],
                'charge'          => $row['charge'],
                'shift_date'      => $row['shift_date'],
                'product_name'    => $row['product_name'],
                'ingredient_cost' => $row['ingredient_cost'],
                'labor_cost'      => $row['labor_cost'],
                'packaging_cost'  => $row['packaging_cost'],
                'total_cost'      => $row['total_cost'],
                'produced_kg'     => $row['produced_kg'],
            ];
        });

        return response()->json(['data' => $result]);
    }

    public function products(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to'   => 'required|date_format:Y-m-d|after_or_equal:from',
        ]);

        // Max 1-year span to prevent unbounded memory usage
        if (Carbon::parse($validated['from'])->diffInDays(Carbon::parse($validated['to'])) > 366) {
            return response()->json(['message' => 'Date range cannot exceed 1 year.'], 422);
        }

        $shifts = $this->loadCompletedShifts($validated['from'], $validated['to']);

        $shiftCosts = $this->service->computeShiftCosts($shifts);
        $result     = $this->service->aggregateByProduct($shiftCosts);

        return response()->json(['data' => $result]);
    }

    /**
     * Load completed shift items with all required relations for a date range.
     *
     * Note: sfMixtures are intentionally omitted — out of scope for v1; add here when EvaluationCostService supports it.
     */
    private function loadCompletedShifts(string $from, string $to): \Illuminate\Support\Collection
    {
        return ShiftItem::with([
            'order.product',
            'mixtures.entries',
            'fruits.entries',
            'brines',
            'packagings',
            'employees.employee.position',
        ])
            ->whereHas('order')
            ->whereHas('shiftState', fn ($q) => $q->where('code', 'completed'))
            ->whereBetween('shift_date', [$from, $to])
            ->get();
    }
}
