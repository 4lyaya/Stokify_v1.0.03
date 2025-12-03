<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class LocationController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:manage_warehouses')->except(['index', 'show']);
    }

    public function index(Request $request)
    {
        $query = Location::with(['warehouse', 'parent', 'creator', 'updater'])
            ->latest();

        if ($request->has('warehouse_id') && $request->warehouse_id != '') {
            $query->where('warehouse_id', $request->warehouse_id);
        }

        if ($request->has('type') && $request->type != '') {
            $query->where('type', $request->type);
        }

        if ($request->has('status') && $request->status != '') {
            $query->where('status', $request->status);
        }

        if ($request->has('zone') && $request->zone != '') {
            $query->where('zone', $request->zone);
        }

        if ($request->has('search') && $request->search != '') {
            $query->search($request->search);
        }

        $locations = $query->paginate(20);

        $warehouses = Warehouse::active()->orderBy('name')->get();
        $parentLocations = Location::whereNull('parent_id')->orderBy('name')->get();

        $types = [
            Location::TYPE_SHELF => 'Rak',
            Location::TYPE_RACK => 'Gantungan',
            Location::TYPE_BIN => 'Bin',
            Location::TYPE_ROOM => 'Ruangan',
            Location::TYPE_AREA => 'Area',
        ];

        $statuses = [
            Location::STATUS_ACTIVE => 'Aktif',
            Location::STATUS_INACTIVE => 'Tidak Aktif',
            Location::STATUS_MAINTENANCE => 'Perawatan',
            Location::STATUS_FULL => 'Penuh',
        ];

        return view('locations.index', compact('locations', 'warehouses', 'parentLocations', 'types', 'statuses'));
    }

    public function create()
    {
        $warehouses = Warehouse::active()->orderBy('name')->get();
        $parentLocations = Location::whereNull('parent_id')->orderBy('name')->get();

        $types = [
            Location::TYPE_SHELF => 'Rak',
            Location::TYPE_RACK => 'Gantungan',
            Location::TYPE_BIN => 'Bin',
            Location::TYPE_ROOM => 'Ruangan',
            Location::TYPE_AREA => 'Area',
        ];

        $statuses = [
            Location::STATUS_ACTIVE => 'Aktif',
            Location::STATUS_INACTIVE => 'Tidak Aktif',
            Location::STATUS_MAINTENANCE => 'Perawatan',
            Location::STATUS_FULL => 'Penuh',
        ];

        return view('locations.create', compact('warehouses', 'parentLocations', 'types', 'statuses'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'nullable|string|max:255',
            'type' => 'required|in:' . implode(',', [
                Location::TYPE_SHELF,
                Location::TYPE_RACK,
                Location::TYPE_BIN,
                Location::TYPE_ROOM,
                Location::TYPE_AREA,
            ]),
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'parent_id' => 'nullable|exists:locations,id',
            'zone' => 'nullable|string|max:10',
            'row' => 'nullable|string|max:10',
            'column' => 'nullable|string|max:10',
            'level' => 'nullable|string|max:10',
            'capacity' => 'nullable|numeric|min:0',
            'width' => 'nullable|numeric|min:0',
            'height' => 'nullable|numeric|min:0',
            'depth' => 'nullable|numeric|min:0',
            'status' => 'required|in:' . implode(',', [
                Location::STATUS_ACTIVE,
                Location::STATUS_INACTIVE,
                Location::STATUS_MAINTENANCE,
                Location::STATUS_FULL,
            ]),
            'is_pickable' => 'boolean',
            'is_storable' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $location = Location::create($request->all());

        return redirect()->route('locations.show', $location)
            ->with('success', 'Lokasi berhasil ditambahkan');
    }

    public function show(Location $location)
    {
        $location->load(['warehouse', 'parent', 'children', 'creator', 'updater']);

        // Get items in this location
        $items = $location->items()
            ->with(['category', 'supplier'])
            ->paginate(20);

        // Get serial numbers in this location
        $serialNumbers = $location->serialNumbers()
            ->with(['item', 'currentTransaction'])
            ->paginate(20);

        // Get batch numbers in this location
        $batchNumbers = $location->batchNumbers()
            ->with(['item', 'supplier'])
            ->paginate(20);

        return view('locations.show', compact('location', 'items', 'serialNumbers', 'batchNumbers'));
    }

    public function edit(Location $location)
    {
        $warehouses = Warehouse::active()->orderBy('name')->get();
        $parentLocations = Location::where('id', '!=', $location->id)
            ->whereNull('parent_id')
            ->orderBy('name')
            ->get();

        $types = [
            Location::TYPE_SHELF => 'Rak',
            Location::TYPE_RACK => 'Gantungan',
            Location::TYPE_BIN => 'Bin',
            Location::TYPE_ROOM => 'Ruangan',
            Location::TYPE_AREA => 'Area',
        ];

        $statuses = [
            Location::STATUS_ACTIVE => 'Aktif',
            Location::STATUS_INACTIVE => 'Tidak Aktif',
            Location::STATUS_MAINTENANCE => 'Perawatan',
            Location::STATUS_FULL => 'Penuh',
        ];

        return view('locations.edit', compact('location', 'warehouses', 'parentLocations', 'types', 'statuses'));
    }

    public function update(Request $request, Location $location)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'nullable|string|max:255',
            'type' => 'required|in:' . implode(',', [
                Location::TYPE_SHELF,
                Location::TYPE_RACK,
                Location::TYPE_BIN,
                Location::TYPE_ROOM,
                Location::TYPE_AREA,
            ]),
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'parent_id' => 'nullable|exists:locations,id',
            'zone' => 'nullable|string|max:10',
            'row' => 'nullable|string|max:10',
            'column' => 'nullable|string|max:10',
            'level' => 'nullable|string|max:10',
            'capacity' => 'nullable|numeric|min:0',
            'width' => 'nullable|numeric|min:0',
            'height' => 'nullable|numeric|min:0',
            'depth' => 'nullable|numeric|min:0',
            'status' => 'required|in:' . implode(',', [
                Location::STATUS_ACTIVE,
                Location::STATUS_INACTIVE,
                Location::STATUS_MAINTENANCE,
                Location::STATUS_FULL,
            ]),
            'is_pickable' => 'boolean',
            'is_storable' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $location->update($request->all());

        return redirect()->route('locations.show', $location)
            ->with('success', 'Lokasi berhasil diperbarui');
    }

    public function destroy(Location $location)
    {
        // Check if location can be deleted
        $validation = $location->canBeDeleted();

        if (!$validation['can_delete']) {
            return back()->with('error', implode(' ', $validation['errors']));
        }

        $location->delete();

        return redirect()->route('locations.index')
            ->with('success', 'Lokasi berhasil dihapus');
    }

    public function tree()
    {
        $locations = Location::with('children')
            ->whereNull('parent_id')
            ->orderBy('warehouse_id')
            ->orderBy('zone')
            ->orderBy('row')
            ->orderBy('column')
            ->orderBy('level')
            ->get();

        return view('locations.tree', compact('locations'));
    }

    public function updateUtilization(Location $location)
    {
        $location->updateUtilization();

        return back()->with('success', 'Utilisasi lokasi berhasil diperbarui');
    }

    public function statistics()
    {
        $statistics = Location::getStatistics();

        return response()->json($statistics);
    }

    public function getSelectOptions()
    {
        $options = Location::getSelectOptions();

        return response()->json($options);
    }

    public function getNextAvailable(Request $request)
    {
        $warehouseId = $request->get('warehouse_id');
        $zone = $request->get('zone');

        $location = Location::getNextAvailableLocation($warehouseId, $zone);

        if (!$location) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada lokasi tersedia'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'location' => $location->load('warehouse'),
        ]);
    }

    public function capacityReport(Location $location)
    {
        $currentUtilization = $location->current_utilization;
        $availableCapacity = $location->available_capacity;

        // Items in this location (by value)
        $items = $location->items()
            ->select('*', DB::raw('stock_quantity * unit_price as item_value'))
            ->orderByDesc('item_value')
            ->limit(10)
            ->get();

        return view('locations.capacity-report', compact('location', 'currentUtilization', 'availableCapacity', 'items'));
    }
}
