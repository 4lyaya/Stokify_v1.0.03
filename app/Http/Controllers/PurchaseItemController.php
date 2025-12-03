<?php

namespace App\Http\Controllers;

use App\Models\PurchaseItem;
use App\Models\Purchase;
use App\Models\Item;
use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PurchaseItemController extends Controller
{
    /**
     * Middleware
     */
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:manage_purchases')->except(['index', 'show']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = PurchaseItem::with(['purchase', 'item', 'location'])
            ->latest();

        if ($request->has('purchase_id') && $request->purchase_id != '') {
            $query->where('purchase_id', $request->purchase_id);
        }

        if ($request->has('item_id') && $request->item_id != '') {
            $query->where('item_id', $request->item_id);
        }

        if ($request->has('status') && $request->status != '') {
            $query->where('status', $request->status);
        }

        if ($request->has('start_date') && $request->start_date != '') {
            $query->whereDate('expected_delivery_date', '>=', $request->start_date);
        }

        if ($request->has('end_date') && $request->end_date != '') {
            $query->whereDate('expected_delivery_date', '<=', $request->end_date);
        }

        if ($request->has('overdue') && $request->overdue == 'true') {
            $query->overdue();
        }

        if ($request->has('search') && $request->search != '') {
            $query->whereHas('item', function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('code', 'like', "%{$request->search}%");
            });
        }

        $purchaseItems = $query->paginate(20);

        $purchases = Purchase::whereIn('status', [
            Purchase::STATUS_PENDING,
            Purchase::STATUS_APPROVED,
            Purchase::STATUS_PARTIALLY_RECEIVED
        ])->orderBy('purchase_number')->get();

        $items = Item::active()->orderBy('name')->get();

        $statuses = [
            PurchaseItem::STATUS_PENDING => 'Menunggu',
            PurchaseItem::STATUS_ORDERED => 'Dipesan',
            PurchaseItem::STATUS_PARTIALLY_RECEIVED => 'Sebagian Diterima',
            PurchaseItem::STATUS_RECEIVED => 'Diterima',
            PurchaseItem::STATUS_CANCELLED => 'Dibatalkan',
            PurchaseItem::STATUS_RETURNED => 'Dikembalikan',
        ];

        return view('purchase-items.index', compact('purchaseItems', 'purchases', 'items', 'statuses'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        $purchaseId = $request->get('purchase_id');
        $purchase = $purchaseId ? Purchase::findOrFail($purchaseId) : null;

        $purchases = Purchase::whereIn('status', [
            Purchase::STATUS_PENDING,
            Purchase::STATUS_APPROVED
        ])->orderBy('purchase_number')->get();

        $items = Item::active()->orderBy('name')->get();
        $locations = Location::active()->storable()->orderBy('name')->get();

        return view('purchase-items.create', compact('purchase', 'purchases', 'items', 'locations'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'purchase_id' => 'required|exists:purchases,id',
            'item_id' => 'required|exists:items,id',
            'quantity' => 'required|numeric|min:0.01',
            'unit_price' => 'required|numeric|min:0',
            'discount_percentage' => 'nullable|numeric|min:0|max:100',
            'tax_percentage' => 'nullable|numeric|min:0|max:100',
            'expected_delivery_date' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
            'batch_number' => 'nullable|string|max:100',
            'expiry_date' => 'nullable|date',
            'location_id' => 'nullable|exists:locations,id',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $purchaseItem = PurchaseItem::create($request->all());

        // Update purchase totals
        $purchase = $purchaseItem->purchase;
        $purchase->calculateTotals();
        $purchase->save();

        return redirect()->route('purchase-items.show', $purchaseItem)
            ->with('success', 'Item pembelian berhasil ditambahkan');
    }

    /**
     * Display the specified resource.
     */
    public function show(PurchaseItem $purchaseItem)
    {
        $purchaseItem->load(['purchase', 'item', 'location', 'purchase.supplier']);

        return view('purchase-items.show', compact('purchaseItem'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(PurchaseItem $purchaseItem)
    {
        if (!$purchaseItem->isPending() && !$purchaseItem->isOrdered()) {
            return redirect()->route('purchase-items.show', $purchaseItem)
                ->with('error', 'Hanya item dengan status menunggu atau dipesan yang dapat diedit');
        }

        $items = Item::active()->orderBy('name')->get();
        $locations = Location::active()->storable()->orderBy('name')->get();

        return view('purchase-items.edit', compact('purchaseItem', 'items', 'locations'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, PurchaseItem $purchaseItem)
    {
        if (!$purchaseItem->isPending() && !$purchaseItem->isOrdered()) {
            return redirect()->route('purchase-items.show', $purchaseItem)
                ->with('error', 'Hanya item dengan status menunggu atau dipesan yang dapat diperbarui');
        }

        $validator = Validator::make($request->all(), [
            'item_id' => 'required|exists:items,id',
            'quantity' => 'required|numeric|min:0.01',
            'unit_price' => 'required|numeric|min:0',
            'discount_percentage' => 'nullable|numeric|min:0|max:100',
            'tax_percentage' => 'nullable|numeric|min:0|max:100',
            'expected_delivery_date' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
            'batch_number' => 'nullable|string|max:100',
            'expiry_date' => 'nullable|date',
            'location_id' => 'nullable|exists:locations,id',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $purchaseItem->update($request->all());

        // Update purchase totals
        $purchase = $purchaseItem->purchase;
        $purchase->calculateTotals();
        $purchase->save();

        return redirect()->route('purchase-items.show', $purchaseItem)
            ->with('success', 'Item pembelian berhasil diperbarui');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(PurchaseItem $purchaseItem)
    {
        if (!$purchaseItem->isPending() && !$purchaseItem->isOrdered()) {
            return back()->with('error', 'Hanya item dengan status menunggu atau dipesan yang dapat dihapus');
        }

        $purchase = $purchaseItem->purchase;
        $purchaseItem->delete();

        // Update purchase totals
        $purchase->calculateTotals();
        $purchase->save();

        return redirect()->route('purchases.show', $purchase)
            ->with('success', 'Item pembelian berhasil dihapus');
    }

    /**
     * Receive quantity
     */
    public function receiveQuantity(Request $request, PurchaseItem $purchaseItem)
    {
        $validator = Validator::make($request->all(), [
            'quantity' => 'required|numeric|min:0.01|max:' . $purchaseItem->remaining_quantity,
            'batch_number' => 'nullable|string|max:100',
            'expiry_date' => 'nullable|date',
            'location_id' => 'nullable|exists:locations,id',
            'notes' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $received = $purchaseItem->receiveQuantity(
            $request->quantity,
            $request->batch_number,
            $request->expiry_date,
            $request->location_id
        );

        if ($received) {
            // Update purchase status
            $purchase = $purchaseItem->purchase;
            $purchase->updateStatus();
            $purchase->save();

            return back()->with('success', 'Barang berhasil diterima');
        }

        return back()->with('error', 'Gagal menerima barang');
    }

    /**
     * Return quantity
     */
    public function returnQuantity(Request $request, PurchaseItem $purchaseItem)
    {
        $validator = Validator::make($request->all(), [
            'quantity' => 'required|numeric|min:0.01|max:' . $purchaseItem->received_quantity,
            'reason' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $returned = $purchaseItem->returnQuantity($request->quantity, $request->reason);

        if ($returned) {
            // Update purchase status
            $purchase = $purchaseItem->purchase;
            $purchase->updateStatus();
            $purchase->save();

            return back()->with('success', 'Barang berhasil dikembalikan');
        }

        return back()->with('error', 'Gagal mengembalikan barang');
    }

    /**
     * Cancel item
     */
    public function cancel(Request $request, PurchaseItem $purchaseItem)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $cancelled = $purchaseItem->cancel($request->reason);

        if ($cancelled) {
            // Update purchase totals
            $purchase = $purchaseItem->purchase;
            $purchase->calculateTotals();
            $purchase->updateStatus();
            $purchase->save();

            return back()->with('success', 'Item berhasil dibatalkan');
        }

        return back()->with('error', 'Gagal membatalkan item');
    }

    /**
     * Get overdue items
     */
    public function overdueItems()
    {
        $overdueItems = PurchaseItem::overdue()
            ->with(['purchase', 'item', 'purchase.supplier'])
            ->orderBy('expected_delivery_date')
            ->paginate(20);

        return view('purchase-items.overdue', compact('overdueItems'));
    }

    /**
     * Get expiring soon items
     */
    public function expiringSoon()
    {
        $expiringSoonItems = PurchaseItem::expiringSoon()
            ->with(['purchase', 'item', 'location'])
            ->orderBy('expiry_date')
            ->paginate(20);

        return view('purchase-items.expiring-soon', compact('expiringSoonItems'));
    }

    /**
     * Get statistics
     */
    public function statistics(Request $request)
    {
        $startDate = $request->get('start_date', now()->subMonth()->format('Y-m-d'));
        $endDate = $request->get('end_date', now()->format('Y-m-d'));

        $statistics = PurchaseItem::getStatistics($startDate, $endDate);

        if ($request->expectsJson()) {
            return response()->json($statistics);
        }

        return view('purchase-items.statistics', compact('statistics', 'startDate', 'endDate'));
    }
}
