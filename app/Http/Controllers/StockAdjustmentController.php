<?php

namespace App\Http\Controllers;

use App\Models\StockAdjustment;
use App\Models\Item;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;

class StockAdjustmentController extends Controller
{
    /**
     * Middleware
     */
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:manage_inventory')->except(['index', 'show', 'create', 'store']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = StockAdjustment::with(['item', 'adjuster', 'approver'])
            ->latest();

        // Filter berdasarkan status
        if ($request->has('status') && $request->status != '') {
            $query->status($request->status);
        }

        // Filter berdasarkan tipe
        if ($request->has('type') && $request->type != '') {
            $query->type($request->type);
        }

        // Filter berdasarkan alasan
        if ($request->has('reason') && $request->reason != '') {
            $query->reason($request->reason);
        }

        // Filter berdasarkan tanggal
        if ($request->has('start_date') && $request->start_date != '') {
            $query->whereDate('adjustment_date', '>=', $request->start_date);
        }

        if ($request->has('end_date') && $request->end_date != '') {
            $query->whereDate('adjustment_date', '<=', $request->end_date);
        }

        // Pencarian
        if ($request->has('search') && $request->search != '') {
            $query->search($request->search);
        }

        // Filter berdasarkan item (jika ada parameter item_id)
        if ($request->has('item_id') && $request->item_id != '') {
            $query->byItem($request->item_id);
        }

        $adjustments = $query->paginate(20);

        $statuses = [
            StockAdjustment::STATUS_PENDING => 'Menunggu',
            StockAdjustment::STATUS_APPROVED => 'Disetujui',
            StockAdjustment::STATUS_REJECTED => 'Ditolak',
            StockAdjustment::STATUS_COMPLETED => 'Selesai',
        ];

        $types = [
            StockAdjustment::TYPE_INCREASE => 'Penambahan',
            StockAdjustment::TYPE_DECREASE => 'Pengurangan',
            StockAdjustment::TYPE_CORRECTION => 'Koreksi',
            StockAdjustment::TYPE_OPNAME => 'Stok Opname',
        ];

        $reasons = [
            StockAdjustment::REASON_STOCK_OPNAME => 'Stok Opname',
            StockAdjustment::REASON_DAMAGED => 'Barang Rusak',
            StockAdjustment::REASON_EXPIRED => 'Kadaluarsa',
            StockAdjustment::REASON_LOST => 'Barang Hilang',
            StockAdjustment::REASON_THEFT => 'Pencurian',
            StockAdjustment::REASON_SYSTEM_CORRECTION => 'Koreksi Sistem',
            StockAdjustment::REASON_RETURN_SUPPLIER => 'Retur ke Supplier',
            StockAdjustment::REASON_SAMPLE => 'Sampel',
            StockAdjustment::REASON_DONATION => 'Donasi',
            StockAdjustment::REASON_OTHER => 'Lainnya',
        ];

        return view('stock-adjustments.index', compact('adjustments', 'statuses', 'types', 'reasons'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $items = Item::where('status', 'active')->orderBy('name')->get();

        $types = [
            StockAdjustment::TYPE_INCREASE => 'Penambahan',
            StockAdjustment::TYPE_DECREASE => 'Pengurangan',
            StockAdjustment::TYPE_CORRECTION => 'Koreksi',
            StockAdjustment::TYPE_OPNAME => 'Stok Opname',
        ];

        $reasons = [
            StockAdjustment::REASON_STOCK_OPNAME => 'Stok Opname',
            StockAdjustment::REASON_DAMAGED => 'Barang Rusak',
            StockAdjustment::REASON_EXPIRED => 'Kadaluarsa',
            StockAdjustment::REASON_LOST => 'Barang Hilang',
            StockAdjustment::REASON_THEFT => 'Pencurian',
            StockAdjustment::REASON_SYSTEM_CORRECTION => 'Koreksi Sistem',
            StockAdjustment::REASON_RETURN_SUPPLIER => 'Retur ke Supplier',
            StockAdjustment::REASON_SAMPLE => 'Sampel',
            StockAdjustment::REASON_DONATION => 'Donasi',
            StockAdjustment::REASON_OTHER => 'Lainnya',
        ];

        return view('stock-adjustments.create', compact('items', 'types', 'reasons'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'item_id' => 'required|exists:items,id',
            'type' => 'required|in:' . implode(',', [
                StockAdjustment::TYPE_INCREASE,
                StockAdjustment::TYPE_DECREASE,
                StockAdjustment::TYPE_CORRECTION,
                StockAdjustment::TYPE_OPNAME,
            ]),
            'old_quantity' => 'required|integer|min:0',
            'new_quantity' => 'required|integer|min:0',
            'reason' => 'required|in:' . implode(',', [
                StockAdjustment::REASON_STOCK_OPNAME,
                StockAdjustment::REASON_DAMAGED,
                StockAdjustment::REASON_EXPIRED,
                StockAdjustment::REASON_LOST,
                StockAdjustment::REASON_THEFT,
                StockAdjustment::REASON_SYSTEM_CORRECTION,
                StockAdjustment::REASON_RETURN_SUPPLIER,
                StockAdjustment::REASON_SAMPLE,
                StockAdjustment::REASON_DONATION,
                StockAdjustment::REASON_OTHER,
            ]),
            'adjustment_date' => 'required|date',
            'note' => 'nullable|string|max:1000',
            'attachments.*' => 'nullable|file|mimes:jpg,jpeg,png,pdf,doc,docx|max:5120',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        // Upload attachments
        $attachments = [];
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('attachments/stock-adjustments', 'public');
                $attachments[] = basename($path);
            }
        }

        $data = $request->only([
            'item_id',
            'type',
            'old_quantity',
            'new_quantity',
            'reason',
            'adjustment_date',
            'note'
        ]);

        $data['attachments'] = $attachments;

        // Jika user bisa manage inventory, langsung approved
        if (Auth::user()->canManageInventory()) {
            $data['status'] = StockAdjustment::STATUS_APPROVED;
            $data['approved_by'] = Auth::id();
            $data['approved_at'] = now();
        }

        $adjustment = StockAdjustment::createAdjustment($data, Auth::user());

        return redirect()->route('stock-adjustments.index')
            ->with('success', 'Penyesuaian stok berhasil dibuat.');
    }

    /**
     * Display the specified resource.
     */
    public function show(StockAdjustment $stockAdjustment)
    {
        $stockAdjustment->load(['item', 'adjuster', 'approver', 'warehouse']);

        return view('stock-adjustments.show', compact('stockAdjustment'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(StockAdjustment $stockAdjustment)
    {
        // Hanya bisa edit yang pending
        if (!$stockAdjustment->isPending()) {
            return redirect()->route('stock-adjustments.show', $stockAdjustment)
                ->with('error', 'Hanya penyesuaian yang menunggu persetujuan yang dapat diedit.');
        }

        $items = Item::where('status', 'active')->orderBy('name')->get();

        $types = [
            StockAdjustment::TYPE_INCREASE => 'Penambahan',
            StockAdjustment::TYPE_DECREASE => 'Pengurangan',
            StockAdjustment::TYPE_CORRECTION => 'Koreksi',
            StockAdjustment::TYPE_OPNAME => 'Stok Opname',
        ];

        $reasons = [
            StockAdjustment::REASON_STOCK_OPNAME => 'Stok Opname',
            StockAdjustment::REASON_DAMAGED => 'Barang Rusak',
            StockAdjustment::REASON_EXPIRED => 'Kadaluarsa',
            StockAdjustment::REASON_LOST => 'Barang Hilang',
            StockAdjustment::REASON_THEFT => 'Pencurian',
            StockAdjustment::REASON_SYSTEM_CORRECTION => 'Koreksi Sistem',
            StockAdjustment::REASON_RETURN_SUPPLIER => 'Retur ke Supplier',
            StockAdjustment::REASON_SAMPLE => 'Sampel',
            StockAdjustment::REASON_DONATION => 'Donasi',
            StockAdjustment::REASON_OTHER => 'Lainnya',
        ];

        return view('stock-adjustments.edit', compact('stockAdjustment', 'items', 'types', 'reasons'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, StockAdjustment $stockAdjustment)
    {
        // Hanya bisa update yang pending
        if (!$stockAdjustment->isPending()) {
            return redirect()->route('stock-adjustments.show', $stockAdjustment)
                ->with('error', 'Hanya penyesuaian yang menunggu persetujuan yang dapat diupdate.');
        }

        $validator = Validator::make($request->all(), [
            'item_id' => 'required|exists:items,id',
            'type' => 'required|in:' . implode(',', [
                StockAdjustment::TYPE_INCREASE,
                StockAdjustment::TYPE_DECREASE,
                StockAdjustment::TYPE_CORRECTION,
                StockAdjustment::TYPE_OPNAME,
            ]),
            'old_quantity' => 'required|integer|min:0',
            'new_quantity' => 'required|integer|min:0',
            'reason' => 'required|in:' . implode(',', [
                StockAdjustment::REASON_STOCK_OPNAME,
                StockAdjustment::REASON_DAMAGED,
                StockAdjustment::REASON_EXPIRED,
                StockAdjustment::REASON_LOST,
                StockAdjustment::REASON_THEFT,
                StockAdjustment::REASON_SYSTEM_CORRECTION,
                StockAdjustment::REASON_RETURN_SUPPLIER,
                StockAdjustment::REASON_SAMPLE,
                StockAdjustment::REASON_DONATION,
                StockAdjustment::REASON_OTHER,
            ]),
            'adjustment_date' => 'required|date',
            'note' => 'nullable|string|max:1000',
            'attachments.*' => 'nullable|file|mimes:jpg,jpeg,png,pdf,doc,docx|max:5120',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        // Upload attachments baru
        $attachments = $stockAdjustment->attachments ?? [];
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('attachments/stock-adjustments', 'public');
                $attachments[] = basename($path);
            }
        }

        $data = $request->only([
            'item_id',
            'type',
            'old_quantity',
            'new_quantity',
            'reason',
            'adjustment_date',
            'note'
        ]);

        $data['attachments'] = $attachments;

        $stockAdjustment->update($data);

        return redirect()->route('stock-adjustments.show', $stockAdjustment)
            ->with('success', 'Penyesuaian stok berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(StockAdjustment $stockAdjustment)
    {
        // Hanya bisa delete yang pending
        if (!$stockAdjustment->isPending()) {
            return redirect()->route('stock-adjustments.show', $stockAdjustment)
                ->with('error', 'Hanya penyesuaian yang menunggu persetujuan yang dapat dihapus.');
        }

        // Hapus attachments
        if (!empty($stockAdjustment->attachments)) {
            foreach ($stockAdjustment->attachments as $attachment) {
                Storage::disk('public')->delete('attachments/stock-adjustments/' . $attachment);
            }
        }

        $stockAdjustment->delete();

        return redirect()->route('stock-adjustments.index')
            ->with('success', 'Penyesuaian stok berhasil dihapus.');
    }

    /**
     * Approve the specified stock adjustment.
     */
    public function approve(Request $request, StockAdjustment $stockAdjustment)
    {
        if (!$stockAdjustment->canApprove(Auth::user())) {
            return back()->with('error', 'Anda tidak dapat menyetujui penyesuaian ini.');
        }

        $validated = $request->validate([
            'approval_note' => 'nullable|string|max:500',
        ]);

        $approved = $stockAdjustment->approve(Auth::user(), $validated['approval_note'] ?? null);

        if ($approved) {
            return back()->with('success', 'Penyesuaian stok berhasil disetujui.');
        }

        return back()->with('error', 'Gagal menyetujui penyesuaian stok.');
    }

    /**
     * Reject the specified stock adjustment.
     */
    public function reject(Request $request, StockAdjustment $stockAdjustment)
    {
        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        $rejected = $stockAdjustment->reject(Auth::user(), $validated['rejection_reason']);

        if ($rejected) {
            return back()->with('success', 'Penyesuaian stok berhasil ditolak.');
        }

        return back()->with('error', 'Gagal menolak penyesuaian stok.');
    }

    /**
     * Complete the specified stock adjustment.
     */
    public function complete(StockAdjustment $stockAdjustment)
    {
        $completed = $stockAdjustment->complete(Auth::user());

        if ($completed) {
            return back()->with('success', 'Penyesuaian stok berhasil diselesaikan.');
        }

        return back()->with('error', 'Gagal menyelesaikan penyesuaian stok.');
    }

    /**
     * Remove attachment from stock adjustment.
     */
    public function removeAttachment(StockAdjustment $stockAdjustment, $attachmentIndex)
    {
        if (!$stockAdjustment->isPending()) {
            return back()->with('error', 'Hanya bisa menghapus lampiran dari penyesuaian yang menunggu.');
        }

        $attachments = $stockAdjustment->attachments ?? [];

        if (isset($attachments[$attachmentIndex])) {
            // Hapus file dari storage
            Storage::disk('public')->delete('attachments/stock-adjustments/' . $attachments[$attachmentIndex]);

            // Hapus dari array
            unset($attachments[$attachmentIndex]);
            $attachments = array_values($attachments); // Reset index

            $stockAdjustment->update(['attachments' => $attachments]);

            return back()->with('success', 'Lampiran berhasil dihapus.');
        }

        return back()->with('error', 'Lampiran tidak ditemukan.');
    }

    /**
     * Get stock adjustment statistics.
     */
    public function statistics(Request $request)
    {
        $startDate = $request->get('start_date', now()->subMonth()->format('Y-m-d'));
        $endDate = $request->get('end_date', now()->format('Y-m-d'));

        $statistics = StockAdjustment::getStatistics($startDate, $endDate);

        if ($request->expectsJson()) {
            return response()->json($statistics);
        }

        return view('stock-adjustments.statistics', compact('statistics', 'startDate', 'endDate'));
    }

    /**
     * Export stock adjustments.
     */
    public function export(Request $request)
    {
        $query = StockAdjustment::with(['item', 'adjuster', 'approver'])
            ->latest();

        // Apply filters
        if ($request->has('status') && $request->status != '') {
            $query->status($request->status);
        }

        if ($request->has('start_date') && $request->start_date != '') {
            $query->whereDate('adjustment_date', '>=', $request->start_date);
        }

        if ($request->has('end_date') && $request->end_date != '') {
            $query->whereDate('adjustment_date', '<=', $request->end_date);
        }

        $adjustments = $query->get();

        // TODO: Implement export logic (Excel, PDF, etc.)
        // Contoh menggunakan Laravel Excel

        return response()->json([
            'message' => 'Export feature to be implemented',
            'count' => $adjustments->count(),
        ]);
    }

    /**
     * Quick adjustment form.
     */
    public function quickAdjustment(Request $request)
    {
        $item = Item::findOrFail($request->item_id);

        return view('stock-adjustments.quick', compact('item'));
    }

    /**
     * Process quick adjustment.
     */
    public function processQuickAdjustment(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'item_id' => 'required|exists:items,id',
            'adjustment_type' => 'required|in:increase,decrease',
            'quantity' => 'required|integer|min:1',
            'reason' => 'required|in:' . implode(',', [
                StockAdjustment::REASON_DAMAGED,
                StockAdjustment::REASON_EXPIRED,
                StockAdjustment::REASON_LOST,
                StockAdjustment::REASON_THEFT,
                StockAdjustment::REASON_SYSTEM_CORRECTION,
                StockAdjustment::REASON_RETURN_SUPPLIER,
                StockAdjustment::REASON_SAMPLE,
                StockAdjustment::REASON_DONATION,
                StockAdjustment::REASON_OTHER,
            ]),
            'note' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $item = Item::findOrFail($request->item_id);

        $oldQuantity = $item->stock_quantity;
        $newQuantity = $request->adjustment_type === 'increase'
            ? $oldQuantity + $request->quantity
            : $oldQuantity - $request->quantity;

        if ($newQuantity < 0) {
            return back()->with('error', 'Stok tidak boleh negatif.');
        }

        $data = [
            'item_id' => $item->id,
            'type' => $request->adjustment_type === 'increase'
                ? StockAdjustment::TYPE_INCREASE
                : StockAdjustment::TYPE_DECREASE,
            'old_quantity' => $oldQuantity,
            'new_quantity' => $newQuantity,
            'reason' => $request->reason,
            'adjustment_date' => now(),
            'note' => $request->note,
        ];

        $adjustment = StockAdjustment::createAdjustment($data, Auth::user());

        return redirect()->route('stock-adjustments.show', $adjustment)
            ->with('success', 'Penyesuaian stok cepat berhasil dibuat.');
    }
}
