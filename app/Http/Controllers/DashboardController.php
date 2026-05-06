<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\GoodsIn;
use App\Models\GoodsOut;
use App\Models\Order;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'warehouses' => Warehouse::count(),
            'goods_in'   => GoodsIn::count(),
            'goods_out'  => GoodsOut::count(),
            'orders'     => Order::count(),
            'employees'  => Employee::count(),
        ]);
    }
}
