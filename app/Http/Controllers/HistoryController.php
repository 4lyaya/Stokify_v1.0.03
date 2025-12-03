<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\User;
use App\Models\History;
use Illuminate\Http\Request;
use App\Exports\HistoriesExport;
use App\Imports\HistoriesImport;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Requests\HistoryRequest;
use Illuminate\Support\Facades\Validator;

class HistoryController extends Controller
{
    /**
     * Middleware
     */
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:view_reports')->only(['index', 'show', 'export']);
        $this->middleware('can:manage_inventory')->except(['index', 'show', 'export']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = History::with(['item', 'user', 'sourceLocation', 'destinationLocation', 'approver'])
            ->latest();

        // Filter berdasarkan jenis
        if ($request->has('type') && $request->type != '') {
            $query->type($request->type);
        }

        // Filter berdasarkan status
        if ($request->has('status') && $request->status != '') {
            $query->status($request->status);
        }

        // Filter berdasarkan item
        if ($request->has('item_id') && $request->item_id != '') {
            $query->byItem($request->item_id);
        }

        // Filter berdasarkan user
        if ($request->has('user_id') && $request->user_id != '') {
            $query->byUser($request->user_id);
        }

        // Filter berdasarkan tanggal
        if ($request->has('start_date') && $request->start_date != '') {
            $query->whereDate('effective_date', '>=', $request->start_date);
        }

        if ($request->has('end_date') && $request->end_date != '') {
            $query->whereDate('effective_date', '<=', $request->end_date);
        }

        // Pencarian
        if ($request->has('search') && $request->search != '') {
            $query->search($request->search);
        }

        $histories = $query->paginate(20);

        $items = Item::active()->orderBy('name')->get();
        $users = User::active()->orderBy('name')->get();

        $types = [
            History::TYPE_STOCK_IN => 'Stok Masuk',
            History::TYPE_STOCK_OUT => 'Stok Keluar',
            History::TYPE_ADJUSTMENT => 'Penyesuaian',
            History::TYPE_TRANSFER => 'Transfer',
            History::TYPE_RETURN => 'Retur',
            History::TYPE_DAMAGE => 'Kerusakan',
            History::TYPE_EXPIRED => 'Kadaluarsa',
            History::TYPE_AUDIT => 'Audit',
            History::TYPE_INITIAL => 'Stok Awal',
            History::TYPE_CORRECTION => 'Koreksi',
        ];

        $statuses = [
            History::STATUS_PENDING => 'Menunggu',
            History::STATUS_COMPLETED => 'Selesai',
            History::STATUS_CANCELLED => 'Dibatalkan',
            History::STATUS_REJECTED => 'Ditolak',
        ];

        return view('histories.index', compact('histories', 'items', 'users', 'types', 'statuses'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $items = Item::active()->orderBy('name')->get();
        $types = [
            History::TYPE_STOCK_IN => 'Stok Masuk',
            History::TYPE_STOCK_OUT => 'Stok Keluar',
            History::TYPE_ADJUSTMENT => 'Penyesuaian',
        ];

        return view('histories.create', compact('items', 'types'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(HistoryRequest $request)
    {
        $user = auth()->user();

        switch ($request->type) {
            case History::TYPE_STOCK_IN:
                $history = History::createStockIn($request->validated(), $user);
                break;

            case History::TYPE_STOCK_OUT:
                $history = History::createStockOut($request->validated(), $user);
                break;

            case History::TYPE_ADJUSTMENT:
                $history = History::createAdjustment($request->validated(), $user);
                break;

            default:
                return back()->with('error', 'Jenis transaksi tidak valid');
        }

        return redirect()->route('histories.show', $history)
            ->with('success', 'Transaksi berhasil dicatat');
    }

    /**
     * Display the specified resource.
     */
    public function show(History $history)
    {
        $history->load(['item', 'user', 'sourceLocation', 'destinationLocation', 'approver', 'related']);

        return view('histories.show', compact('history'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(History $history)
    {
        // Only pending histories can be edited
        if (!$history->isPending()) {
            return redirect()->route('histories.show', $history)
                ->with('error', 'Hanya transaksi yang menunggu dapat diedit');
        }

        $items = Item::active()->orderBy('name')->get();
        $types = [
            History::TYPE_STOCK_IN => 'Stok Masuk',
            History::TYPE_STOCK_OUT => 'Stok Keluar',
            History::TYPE_ADJUSTMENT => 'Penyesuaian',
        ];

        return view('histories.edit', compact('history', 'items', 'types'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(HistoryRequest $request, History $history)
    {
        // Only pending histories can be updated
        if (!$history->isPending()) {
            return redirect()->route('histories.show', $history)
                ->with('error', 'Hanya transaksi yang menunggu dapat diperbarui');
        }

        $history->update($request->validated());

        return redirect()->route('histories.show', $history)
            ->with('success', 'Transaksi berhasil diperbarui');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(History $history)
    {
        // Only pending histories can be deleted
        if (!$history->isPending()) {
            return back()->with('error', 'Hanya transaksi yang menunggu dapat dihapus');
        }

        $history->delete();

        return redirect()->route('histories.index')
            ->with('success', 'Transaksi berhasil dihapus');
    }

    /**
     * Approve the specified history
     */
    public function approve(History $history)
    {
        if (!$history->isPending()) {
            return back()->with('error', 'Hanya transaksi yang menunggu dapat disetujui');
        }

        $history->complete(auth()->user());

        return back()->with('success', 'Transaksi berhasil disetujui');
    }

    /**
     * Cancel the specified history
     */
    public function cancel(Request $request, History $history)
    {
        $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $history->cancel($request->reason);

        return back()->with('success', 'Transaksi berhasil dibatalkan');
    }

    /**
     * Reject the specified history
     */
    public function reject(Request $request, History $history)
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $history->reject($request->reason);

        return back()->with('success', 'Transaksi berhasil ditolak');
    }

    /**
     * Export histories
     */
    public function export(Request $request)
    {
        $type = $request->get('type', 'xlsx');
        $filename = 'histories-' . now()->format('Y-m-d-H-i-s');

        // Apply filters if provided
        $export = new HistoriesExport();

        if ($request->has('start_date')) {
            $export->setStartDate($request->start_date);
        }

        if ($request->has('end_date')) {
            $export->setEndDate($request->end_date);
        }

        if ($request->has('type_filter')) {
            $export->setType($request->type_filter);
        }

        if ($type === 'csv') {
            return Excel::download($export, $filename . '.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return Excel::download($export, $filename . '.xlsx');
    }

    /**
     * Import histories
     */
    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,xls,csv|max:5120'
        ]);

        try {
            Excel::import(new HistoriesImport, $request->file('file'));

            return redirect()->route('histories.index')
                ->with('success', 'Data transaksi berhasil diimport');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Error importing file: ' . $e->getMessage());
        }
    }

    /**
     * Get statistics
     */
    public function statistics(Request $request)
    {
        $startDate = $request->get('start_date', now()->subMonth()->format('Y-m-d'));
        $endDate = $request->get('end_date', now()->format('Y-m-d'));

        $statistics = History::getStatistics($startDate, $endDate);

        if ($request->expectsJson()) {
            return response()->json($statistics);
        }

        return view('histories.statistics', compact('statistics', 'startDate', 'endDate'));
    }

    /**
     * Get item history
     */
    public function itemHistory(Item $item)
    {
        $histories = $item->histories()
            ->with(['user', 'sourceLocation', 'destinationLocation'])
            ->latest()
            ->paginate(20);

        return view('histories.item-history', compact('item', 'histories'));
    }

    /**
     * Quick stock in
     */
    public function quickStockIn()
    {
        $items = Item::active()->orderBy('name')->get();

        return view('histories.quick-stock-in', compact('items'));
    }

    /**
     * Process quick stock in
     */
    public function processQuickStockIn(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'item_id' => 'required|exists:items,id',
            'quantity' => 'required|integer|min:1',
            'unit_price' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $data = [
            'item_id' => $request->item_id,
            'quantity' => $request->quantity,
            'unit_price' => $request->unit_price,
            'notes' => $request->notes,
        ];

        $history = History::createStockIn($data, auth()->user());

        return redirect()->route('histories.show', $history)
            ->with('success', 'Stok masuk berhasil dicatat');
    }

    /**
     * Quick stock out
     */
    public function quickStockOut()
    {
        $items = Item::active()->orderBy('name')->get();

        return view('histories.quick-stock-out', compact('items'));
    }

    /**
     * Process quick stock out
     */
    public function processQuickStockOut(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'item_id' => 'required|exists:items,id',
            'quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $item = Item::findOrFail($request->item_id);

        if ($item->stock_quantity < $request->quantity) {
            return back()->with('error', 'Stok tidak mencukupi. Stok tersedia: ' . $item->stock_quantity);
        }

        $data = [
            'item_id' => $request->item_id,
            'quantity' => $request->quantity,
            'notes' => $request->notes,
        ];

        $history = History::createStockOut($data, auth()->user());

        return redirect()->route('histories.show', $history)
            ->with('success', 'Stok keluar berhasil dicatat');
    }
}
