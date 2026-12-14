<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Services\GarageService;
use Illuminate\Http\Request;

class PartFinderController extends Controller
{
    public function index()
    {
        return view('storefront.find-parts', [
            'vehicle' => app(GarageService::class)->current(),
            'categories' => Category::shopRoots()->take(12),
            'makes' => VehicleMake::orderBy('name')->take(24)->get()
                ->filter(fn ($make) => Product::listed()->original()->forVehicleMake($make)->exists())->values(),
        ]);
    }

    /** The phone garage: shop for a vehicle (or none), like the app. Saved on the account when signed in. */
    public function setGarage(Request $request, GarageService $garage)
    {
        $data = $request->validate(['vehicle_id' => 'nullable|integer']);
        if (empty($data['vehicle_id'])) {
            $garage->clear();

            return response()->json(['vehicle' => null]);
        }

        $vehicle = Vehicle::with('make', 'model', 'engine')->findOrFail($data['vehicle_id']);
        $garage->set($vehicle);

        return response()->json(['vehicle' => ['id' => $vehicle->id, 'label' => $vehicle->label()]]);
    }
}
