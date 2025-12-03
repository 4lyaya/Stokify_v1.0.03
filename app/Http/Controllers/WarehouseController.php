<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class WarehouseController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:manage_warehouses')->except(['index', 'show']);
    }

    public function index(Request $request)
    {
        $query = Warehouse::with(['parent', 'manager', 'creator', 'updater'])
            ->latest();

        if ($request->has('status') && $request->status != '') {
            $query->where('status', $request->status);
        }

        if ($request->has('type') && $request->type != '') {
            $query->where('type', $request->type);
        }

        if ($request->has('search') && $request->search != '') {
            $query->search($request->search);
        }

        $warehouses = $query->paginate(20);

        $types = [
            Warehouse::TYPE_WAREHOUSE => 'Gudang',
            Warehouse::TYPE_STORE => 'Toko',
            Warehouse::TYPE_SHELF => 'Rak',
            Warehouse::TYPE_BIN => 'Bin',
        ];

        $statuses = [
            Warehouse::STATUS_ACTIVE => 'Aktif',
            Warehouse::STATUS_INACTIVE => 'Tidak Aktif',
            Warehouse::STATUS_MAINTENANCE => 'Perawatan',
            Warehouse::STATUS_CLOSED => 'Ditutup',
        ];

        $parentWarehouses = Warehouse::whereNull('parent_id')
            ->orderBy('name')
            ->get();

        $managers = User::where('status', 'active')
            ->whereIn('role', ['admin_gudang', 'supervisor'])
            ->orderBy('name')
            ->get();

        return view('warehouses.index', compact('warehouses', 'types', 'statuses', 'parentWarehouses', 'managers'));
    }

    public function create()
    {
        $parentWarehouses = Warehouse::whereNull('parent_id')
            ->orderBy('name')
            ->get();

        $managers = User::where('status', 'active')
            ->whereIn('role', ['admin_gudang', 'supervisor'])
            ->orderBy('name')
            ->get();

        $types = [
            Warehouse::TYPE_WAREHOUSE => 'Gudang',
            Warehouse::TYPE_STORE => 'Toko',
            Warehouse::TYPE_SHELF => 'Rak',
            Warehouse::TYPE_BIN => 'Bin',
        ];

        $statuses = [
            Warehouse::STATUS_ACTIVE => 'Aktif',
            Warehouse::STATUS_INACTIVE => 'Tidak Aktif',
            Warehouse::STATUS_MAINTENANCE => 'Perawatan',
            Warehouse::STATUS_CLOSED => 'Ditutup',
        ];

        return view('warehouses.create', compact('parentWarehouses', 'managers', 'types', 'statuses'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'type' => 'required|in:' . implode(',', [
                Warehouse::TYPE_WAREHOUSE,
                Warehouse::TYPE_STORE,
                Warehouse::TYPE_SHELF,
                Warehouse::TYPE_BIN,
            ]),
            'parent_id' => 'nullable|exists:warehouses,id',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:10',
            'area' => 'nullable|numeric|min:0',
            'capacity' => 'nullable|numeric|min:0',
            'contact_person' => 'nullable|string|max:100',
            'contact_phone' => 'nullable|string|max:20',
            'contact_email' => 'nullable|email',
            'status' => 'required|in:' . implode(',', [
                Warehouse::STATUS_ACTIVE,
                Warehouse::STATUS_INACTIVE,
                Warehouse::STATUS_MAINTENANCE,
                Warehouse::STATUS_CLOSED,
            ]),
            'is_default' => 'boolean',
            'manager_id' => 'nullable|exists:users,id',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $warehouse = Warehouse::create($request->all());

        return redirect()->route('warehouses.show', $warehouse)
            ->with('success', 'Gudang berhasil ditambahkan');
    }

    public function show(Warehouse $warehouse)
    {
        $warehouse->load(['parent', 'children', 'manager', 'creator', 'updater']);

        // Get items in this warehouse
        $items = $warehouse->items()
            ->with(['category', 'supplier'])
            ->paginate(20);

        // Get recent transactions
        $transactions = $warehouse->transactions()
            ->with(['supplier', 'customer'])
            ->latest()
            ->limit(10)
            ->get();

        return view('warehouses.show', compact('warehouse', 'items', 'transactions'));
    }

    public function edit(Warehouse $warehouse)
    {
        $parentWarehouses = Warehouse::where('id', '!=', $warehouse->id)
            ->whereNull('parent_id')
            ->orderBy('name')
            ->get();

        $managers = User::where('status', 'active')
            ->whereIn('role', ['admin_gudang', 'supervisor'])
            ->orderBy('name')
            ->get();

        $types = [
            Warehouse::TYPE_WAREHOUSE => 'Gudang',
            Warehouse::TYPE_STORE => 'Toko',
            Warehouse::TYPE_SHELF => 'Rak',
            Warehouse::TYPE_BIN => 'Bin',
        ];

        $statuses = [
            Warehouse::STATUS_ACTIVE => 'Aktif',
            Warehouse::STATUS_INACTIVE => 'Tidak Aktif',
            Warehouse::STATUS_MAINTENANCE => 'Perawatan',
            Warehouse::STATUS_CLOSED => 'Ditutup',
        ];

        return view('warehouses.edit', compact('warehouse', 'parentWarehouses', 'managers', 'types', 'statuses'));
    }

    public function update(Request $request, Warehouse $warehouse)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'type' => 'required|in:' . implode(',', [
                Warehouse::TYPE_WAREHOUSE,
                Warehouse::TYPE_STORE,
                Warehouse::TYPE_SHELF,
                Warehouse::TYPE_BIN,
            ]),
            'parent_id' => 'nullable|exists:warehouses,id',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:10',
            'area' => 'nullable|numeric|min:0',
            'capacity' => 'nullable|numeric|min:0',
            'contact_person' => 'nullable|string|max:100',
            'contact_phone' => 'nullable|string|max:20',
            'contact_email' => 'nullable|email',
            'status' => 'required|in:' . implode(',', [
                Warehouse::STATUS_ACTIVE,
                Warehouse::STATUS_INACTIVE,
                Warehouse::STATUS_MAINTENANCE,
                Warehouse::STATUS_CLOSED,
            ]),
            'is_default' => 'boolean',
            'manager_id' => 'nullable|exists:users,id',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $warehouse->update($request->all());

        return redirect()->route('warehouses.show', $warehouse)
            ->with('success', 'Gudang berhasil diperbarui');
    }

    public function destroy(Warehouse $warehouse)
    {
        // Check if warehouse has items
        if ($warehouse->items()->exists()) {
            return back()->with('error', 'Gudang memiliki item dan tidak dapat dihapus');
        }

        // Check if warehouse has transactions
        if (
            $warehouse->transactions()->exists() ||
            $warehouse->sourceTransactions()->exists() ||
            $warehouse->destinationTransactions()->exists()
        ) {
            return back()->with('error', 'Gudang memiliki transaksi dan tidak dapat dihapus');
        }

        // Check if warehouse has children
        if ($warehouse->children()->exists()) {
            return back()->with('error', 'Gudang memiliki sub-gudang dan tidak dapat dihapus');
        }

        $warehouse->delete();

        return redirect()->route('warehouses.index')
            ->with('success', 'Gudang berhasil dihapus');
    }

    public function tree()
    {
        $warehouses = Warehouse::with('children')
            ->whereNull('parent_id')
            ->orderBy('name')
            ->get();

        return view('warehouses.tree', compact('warehouses'));
    }

    public function setDefault(Warehouse $warehouse)
    {
        // Unset other defaults
        Warehouse::where('is_default', true)->update(['is_default' => false]);

        // Set this as default
        $warehouse->update(['is_default' => true]);

        return back()->with('success', 'Gudang berhasil dijadikan default');
    }

    public function statistics()
    {
        $statistics = Warehouse::getStatistics();

        return response()->json($statistics);
    }

    public function getSelectOptions()
    {
        $options = Warehouse::getSelectOptions();

        return response()->json($options);
    }

    public function capacityReport(Warehouse $warehouse)
    {
        $currentStockValue = $warehouse->items()->sum(DB::raw('stock_quantity * unit_price'));
        $capacityUsage = $warehouse->capacity > 0 ? ($currentStockValue / $warehouse->capacity) * 100 : 0;

        // Items taking most space (by value)
        $topItems = $warehouse->items()
            ->select('*', DB::raw('stock_quantity * unit_price as item_value'))
            ->orderByDesc('item_value')
            ->limit(10)
            ->get();

        return view('warehouses.capacity-report', compact('warehouse', 'currentStockValue', 'capacityUsage', 'topItems'));
    }
}
