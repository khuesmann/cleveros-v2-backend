<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftTypeResource;
use App\Models\ShiftType;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ShiftTypeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ShiftTypeResource::collection(ShiftType::orderBy('id')->get());
    }
}
