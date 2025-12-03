<?php

namespace App\Http\Controllers;

use App\Exports\ItemsExport;
use App\Http\Requests\ItemRequest;
use App\Imports\ItemsImport;
use App\Models\Item;
use App\Models\Category;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ItemController extends Controller
{
    /**
     * Middleware
     */
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:manage_inventory')->except(['index', 'show']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Item::with(['category', 'supplier', 'creator'])
            ->latest();

        // Filter berdasarkan status
        if ($request->has('status') && $request->status != '') {
            $query->where('status', $request->status);
        }

        // Filter berdasarkan kategori
        if ($request->has('category_id') && $request->category_id != '') {
            $query->where('category_id', $request->category_id);
        }

        // Filter berdasarkan supplier
        if ($request->has('supplier_id') && $request->supplier_id != '') {
            $query->where('supplier_id', $request->supplier_id);
        }

        // Filter stok rendah
        if ($request->has('low_stock') && $request->low_stock == 'true') {
            $query->whereColumn('stock_quantity', '<=', 'min_stock');
        }

        // Filter stok habis
        if ($request->has('out_of_stock') && $request->out_of_stock == 'true') {
            $query->where('stock_quantity', '<=', 0);
        }

        // Filter berdasarkan lokasi
        if ($request->has('location') && $request->location != '') {
            $query->where('location', 'like', "%{$request->location}%");
        }

        // Pencarian
        if ($request->has('search') && $request->search != '') {
            $query->search($request->search);
        }

        $items = $query->paginate(20);

        $categories = Category::where('status', 'active')->orderBy('name')->get();
        $suppliers = Supplier::where('status', 'active')->orderBy('name')->get();

        $statuses = [
            Item::STATUS_ACTIVE => 'Aktif',
            Item::STATUS_INACTIVE => 'Tidak Aktif',
            Item::STATUS_DISCONTINUED => 'Dihentikan',
        ];

        $unitTypes = [
            Item::UNIT_PCS => 'Pcs',
            Item::UNIT_KG => 'Kg',
            Item::UNIT_GRAM => 'Gram',
            Item::UNIT_LITER => 'Liter',
            Item::UNIT_METER => 'Meter',
            Item::UNIT_BOX => 'Box',
            Item::UNIT_PACK => 'Pack',
            Item::UNIT_ROLL => 'Roll',
            Item::UNIT_SET => 'Set',
        ];

        return view('items.index', compact('items', 'categories', 'suppliers', 'statuses', 'unitTypes'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $categories = Category::where('status', 'active')->orderBy('name')->get();
        $suppliers = Supplier::where('status', 'active')->orderBy('name')->get();

        $unitTypes = [
            Item::UNIT_PCS => 'Pcs',
            Item::UNIT_KG => 'Kg',
            Item::UNIT_GRAM => 'Gram',
            Item::UNIT_LITER => 'Liter',
            Item::UNIT_METER => 'Meter',
            Item::UNIT_BOX => 'Box',
            Item::UNIT_PACK => 'Pack',
            Item::UNIT_ROLL => 'Roll',
            Item::UNIT_SET => 'Set',
        ];

        return view('items.create', compact('categories', 'suppliers', 'unitTypes'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ItemRequest $request)
    {
        $data = $request->validated();

        // Upload gambar jika ada
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('items', 'public');
            $data['image'] = basename($imagePath);
        }

        // Konversi spesifikasi ke JSON jika ada
        if (isset($data['specifications'])) {
            $specs = [];
            foreach ($data['specifications'] as $key => $value) {
                if (!empty($key) && !empty($value)) {
                    $specs[$key] = $value;
                }
            }
            $data['specifications'] = !empty($specs) ? json_encode($specs) : null;
        }

        $item = Item::create($data);

        return redirect()->route('items.show', $item)
            ->with('success', 'Item berhasil ditambahkan');
    }

    /**
     * Display the specified resource.
     */
    public function show(Item $item)
    {
        $item->load([
            'category',
            'supplier',
            'creator',
            'updater',
            'stockAdjustments' => function ($q) {
                $q->latest()->limit(10);
            },
            'histories' => function ($q) {
                $q->latest()->limit(10);
            }
        ]);

        return view('items.show', compact('item'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Item $item)
    {
        $categories = Category::where('status', 'active')->orderBy('name')->get();
        $suppliers = Supplier::where('status', 'active')->orderBy('name')->get();

        $unitTypes = [
            Item::UNIT_PCS => 'Pcs',
            Item::UNIT_KG => 'Kg',
            Item::UNIT_GRAM => 'Gram',
            Item::UNIT_LITER => 'Liter',
            Item::UNIT_METER => 'Meter',
            Item::UNIT_BOX => 'Box',
            Item::UNIT_PACK => 'Pack',
            Item::UNIT_ROLL => 'Roll',
            Item::UNIT_SET => 'Set',
        ];

        // Parse spesifikasi untuk form
        $specifications = [];
        if ($item->specifications) {
            $specs = json_decode($item->specifications, true);
            if ($specs) {
                $specifications = $specs;
            }
        }

        return view('items.edit', compact('item', 'categories', 'suppliers', 'unitTypes', 'specifications'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(ItemRequest $request, Item $item)
    {
        $data = $request->validated();

        // Upload gambar baru jika ada
        if ($request->hasFile('image')) {
            // Hapus gambar lama jika ada
            if ($item->image && Storage::disk('public')->exists('items/' . $item->image)) {
                Storage::disk('public')->delete('items/' . $item->image);
            }

            $imagePath = $request->file('image')->store('items', 'public');
            $data['image'] = basename($imagePath);
        }

        // Konversi spesifikasi ke JSON jika ada
        if (isset($data['specifications'])) {
            $specs = [];
            foreach ($data['specifications'] as $key => $value) {
                if (!empty($key) && !empty($value)) {
                    $specs[$key] = $value;
                }
            }
            $data['specifications'] = !empty($specs) ? json_encode($specs) : null;
        }

        $item->update($data);

        return redirect()->route('items.show', $item)
            ->with('success', 'Item berhasil diperbarui');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Item $item)
    {
        // Hapus gambar jika ada
        if ($item->image && Storage::disk('public')->exists('items/' . $item->image)) {
            Storage::disk('public')->delete('items/' . $item->image);
        }

        $item->delete();

        return redirect()->route('items.index')
            ->with('success', 'Item berhasil dihapus');
    }

    /**
     * Import items from Excel
     */
    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,xls,csv|max:5120'
        ]);

        try {
            Excel::import(new ItemsImport, $request->file('file'));

            return redirect()->route('items.index')
                ->with('success', 'Data items berhasil diimport');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Error importing file: ' . $e->getMessage());
        }
    }

    /**
     * Export items to Excel
     */
    public function export(Request $request)
    {
        $type = $request->get('type', 'xlsx');
        $filename = 'items-' . now()->format('Y-m-d-H-i-s');

        if ($type === 'csv') {
            return Excel::download(new ItemsExport, $filename . '.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return Excel::download(new ItemsExport, $filename . '.xlsx');
    }

    /**
     * Quick stock update
     */
    public function quickStockUpdate(Request $request, Item $item)
    {
        $request->validate([
            'adjustment_type' => 'required|in:increase,decrease,set',
            'quantity' => 'required|integer|min:1',
            'note' => 'nullable|string|max:500',
        ]);

        $oldQuantity = $item->stock_quantity;

        switch ($request->adjustment_type) {
            case 'increase':
                $newQuantity = $oldQuantity + $request->quantity;
                break;
            case 'decrease':
                $newQuantity = $oldQuantity - $request->quantity;
                if ($newQuantity < 0) {
                    return back()->with('error', 'Stok tidak boleh negatif');
                }
                break;
            case 'set':
                $newQuantity = $request->quantity;
                break;
        }

        $item->update(['stock_quantity' => $newQuantity]);

        // Create stock adjustment record
        $adjustmentData = [
            'item_id' => $item->id,
            'type' => $request->adjustment_type === 'increase' ? 'increase' : 'decrease',
            'old_quantity' => $oldQuantity,
            'new_quantity' => $newQuantity,
            'reason' => 'quick_adjustment',
            'adjustment_date' => now(),
            'note' => $request->note,
        ];

        \App\Models\StockAdjustment::createAdjustment($adjustmentData, auth()->user());

        return back()->with('success', 'Stok berhasil diperbarui');
    }

    /**
     * Get item statistics
     */
    public function statistics()
    {
        $statistics = Item::getStatistics();

        return response()->json($statistics);
    }

    /**
     * Get low stock items
     */
    public function lowStock()
    {
        $items = Item::active()
            ->lowStock()
            ->with(['category', 'supplier'])
            ->orderBy('stock_quantity')
            ->paginate(20);

        return view('items.low-stock', compact('items'));
    }

    /**
     * Get out of stock items
     */
    public function outOfStock()
    {
        $items = Item::active()
            ->outOfStock()
            ->with(['category', 'supplier'])
            ->orderBy('name')
            ->paginate(20);

        return view('items.out-of-stock', compact('items'));
    }

    /**
     * Get expiring soon items
     */
    public function expiringSoon()
    {
        $items = Item::active()
            ->expiringSoon()
            ->with(['category', 'supplier'])
            ->orderBy('expiry_date')
            ->paginate(20);

        return view('items.expiring-soon', compact('items'));
    }

    /**
     * Search items by barcode
     */
    public function searchByBarcode(Request $request)
    {
        $request->validate([
            'barcode' => 'required|string'
        ]);

        $item = Item::where('barcode', $request->barcode)
            ->orWhere('code', $request->barcode)
            ->first();

        if (!$item) {
            return response()->json([
                'success' => false,
                'message' => 'Item tidak ditemukan'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'item' => $item->load(['category', 'supplier'])
        ]);
    }

    /**
     * Bulk update items
     */
    public function bulkUpdate(Request $request)
    {
        $request->validate([
            'item_ids' => 'required|array',
            'item_ids.*' => 'exists:items,id',
            'field' => 'required|in:category_id,supplier_id,location,status,unit_price',
            'value' => 'required',
        ]);

        $count = Item::whereIn('id', $request->item_ids)
            ->update([$request->field => $request->value]);

        return response()->json([
            'success' => true,
            'message' => "Berhasil mengupdate {$count} item",
            'count' => $count
        ]);
    }

    /**
     * Get item history
     */
    public function history(Item $item)
    {
        $histories = $item->histories()
            ->with('user')
            ->latest()
            ->paginate(20);

        return view('items.history', compact('item', 'histories'));
    }

    /**
     * Get item adjustments
     */
    public function adjustments(Item $item)
    {
        $adjustments = $item->stockAdjustments()
            ->with(['adjuster', 'approver'])
            ->latest()
            ->paginate(20);

        return view('items.adjustments', compact('item', 'adjustments'));
    }

    /**
     * Print barcode for item
     */
    public function printBarcode(Item $item, Request $request)
    {
        $quantity = $request->get('quantity', 1);
        $quantity = min(max($quantity, 1), 100); // Limit 1-100

        return view('items.print-barcode', compact('item', 'quantity'));
    }

    /**
     * Upload item image
     */
    public function uploadImage(Request $request, Item $item)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048'
        ]);

        // Hapus gambar lama jika ada
        if ($item->image && Storage::disk('public')->exists('items/' . $item->image)) {
            Storage::disk('public')->delete('items/' . $item->image);
        }

        $imagePath = $request->file('image')->store('items', 'public');
        $item->update(['image' => basename($imagePath)]);

        return response()->json([
            'success' => true,
            'image_url' => $item->image_url,
            'message' => 'Gambar berhasil diupload'
        ]);
    }
}
