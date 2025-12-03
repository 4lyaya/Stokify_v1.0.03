<?php

namespace App\Http\Controllers;

use App\Models\BatchTransaction;
use App\Models\BatchNumber;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BatchTransactionController extends Controller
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
        $query = BatchTransaction::with(['batchNumber', 'batchNumber.item', 'transaction', 'creator', 'relatedBatch'])
            ->latest();

        // Filter berdasarkan tipe
        if ($request->has('type') && $request->type != '') {
            $query->type($request->type);
        }

        // Filter berdasarkan batch
        if ($request->has('batch_number_id') && $request->batch_number_id != '') {
            $query->byBatch($request->batch_number_id);
        }

        // Filter berdasarkan transaksi
        if ($request->has('transaction_id') && $request->transaction_id != '') {
            $query->byTransaction($request->transaction_id);
        }

        // Filter berdasarkan tanggal
        if ($request->has('start_date') && $request->start_date != '') {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->has('end_date') && $request->end_date != '') {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        // Pencarian
        if ($request->has('search') && $request->search != '') {
            $query->search($request->search);
        }

        $transactions = $query->paginate(20);

        $batchNumbers = BatchNumber::with('item')
            ->where('status', BatchNumber::STATUS_ACTIVE)
            ->orderBy('batch_number')
            ->get();

        $types = [
            BatchTransaction::TYPE_ADDITION => 'Penambahan',
            BatchTransaction::TYPE_CONSUMPTION => 'Penggunaan',
            BatchTransaction::TYPE_TRANSFER_IN => 'Transfer Masuk',
            BatchTransaction::TYPE_TRANSFER_OUT => 'Transfer Keluar',
            BatchTransaction::TYPE_ADJUSTMENT => 'Penyesuaian',
            BatchTransaction::TYPE_EXPIRY => 'Kadaluarsa',
            BatchTransaction::TYPE_DAMAGE => 'Kerusakan',
            BatchTransaction::TYPE_RETURN => 'Retur',
        ];

        return view('batch-transactions.index', compact('transactions', 'batchNumbers', 'types'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        $type = $request->get('type', BatchTransaction::TYPE_ADDITION);

        $batchNumbers = BatchNumber::with('item')
            ->where('status', BatchNumber::STATUS_ACTIVE)
            ->orderBy('batch_number')
            ->get();

        $transactions = Transaction::whereIn('status', [
            Transaction::STATUS_APPROVED,
            Transaction::STATUS_COMPLETED
        ])
            ->orderBy('transaction_number')
            ->get();

        $types = [
            BatchTransaction::TYPE_ADDITION => 'Penambahan',
            BatchTransaction::TYPE_CONSUMPTION => 'Penggunaan',
            BatchTransaction::TYPE_TRANSFER_IN => 'Transfer Masuk',
            BatchTransaction::TYPE_TRANSFER_OUT => 'Transfer Keluar',
            BatchTransaction::TYPE_ADJUSTMENT => 'Penyesuaian',
            BatchTransaction::TYPE_EXPIRY => 'Kadaluarsa',
            BatchTransaction::TYPE_DAMAGE => 'Kerusakan',
            BatchTransaction::TYPE_RETURN => 'Retur',
        ];

        return view('batch-transactions.create', compact('type', 'batchNumbers', 'transactions', 'types'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $type = $request->get('type', BatchTransaction::TYPE_ADDITION);

        $rules = [
            'type' => 'required|in:' . implode(',', [
                BatchTransaction::TYPE_ADDITION,
                BatchTransaction::TYPE_CONSUMPTION,
                BatchTransaction::TYPE_TRANSFER_IN,
                BatchTransaction::TYPE_TRANSFER_OUT,
                BatchTransaction::TYPE_ADJUSTMENT,
                BatchTransaction::TYPE_EXPIRY,
                BatchTransaction::TYPE_DAMAGE,
                BatchTransaction::TYPE_RETURN,
            ]),
            'notes' => 'nullable|string|max:500',
            'transaction_id' => 'nullable|exists:transactions,id',
        ];

        switch ($type) {
            case BatchTransaction::TYPE_ADDITION:
                $rules['batch_number_id'] = 'required|exists:batch_numbers,id';
                $rules['quantity'] = 'required|numeric|min:0.01';
                break;

            case BatchTransaction::TYPE_CONSUMPTION:
                $rules['batch_number_id'] = 'required|exists:batch_numbers,id';
                $rules['quantity'] = 'required|numeric|min:0.01';
                break;

            case BatchTransaction::TYPE_TRANSFER_IN:
            case BatchTransaction::TYPE_TRANSFER_OUT:
                $rules['batch_number_id'] = 'required|exists:batch_numbers,id';
                $rules['related_batch_id'] = 'required|exists:batch_numbers,id';
                $rules['quantity'] = 'required|numeric|min:0.01';
                break;

            case BatchTransaction::TYPE_ADJUSTMENT:
                $rules['batch_number_id'] = 'required|exists:batch_numbers,id';
                $rules['new_quantity'] = 'required|numeric|min:0';
                break;

            case BatchTransaction::TYPE_EXPIRY:
            case BatchTransaction::TYPE_DAMAGE:
            case BatchTransaction::TYPE_RETURN:
                $rules['batch_number_id'] = 'required|exists:batch_numbers,id';
                $rules['quantity'] = 'required|numeric|min:0.01';
                break;
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        try {
            switch ($type) {
                case BatchTransaction::TYPE_ADDITION:
                    $transaction = BatchTransaction::createAddition($request->all());
                    break;

                case BatchTransaction::TYPE_CONSUMPTION:
                    $transaction = BatchTransaction::createConsumption($request->all());
                    break;

                case BatchTransaction::TYPE_TRANSFER_IN:
                case BatchTransaction::TYPE_TRANSFER_OUT:
                    // For transfers, we need both in and out
                    $transactions = BatchTransaction::createTransfer([
                        'source_batch_id' => $request->type === BatchTransaction::TYPE_TRANSFER_OUT ?
                            $request->batch_number_id : $request->related_batch_id,
                        'destination_batch_id' => $request->type === BatchTransaction::TYPE_TRANSFER_IN ?
                            $request->batch_number_id : $request->related_batch_id,
                        'quantity' => $request->quantity,
                        'notes' => $request->notes,
                        'transaction_id' => $request->transaction_id,
                    ]);
                    $transaction = $transactions['transfer_out']; // Return one for redirect
                    break;

                case BatchTransaction::TYPE_ADJUSTMENT:
                    $transaction = BatchTransaction::createAdjustment([
                        'batch_number_id' => $request->batch_number_id,
                        'new_quantity' => $request->new_quantity,
                        'notes' => $request->notes,
                        'transaction_id' => $request->transaction_id,
                    ]);
                    break;

                case BatchTransaction::TYPE_EXPIRY:
                    $transaction = BatchTransaction::createExpiry($request->all());
                    break;

                case BatchTransaction::TYPE_DAMAGE:
                    $transaction = BatchTransaction::createDamage($request->all());
                    break;

                case BatchTransaction::TYPE_RETURN:
                    $transaction = BatchTransaction::createReturn($request->all());
                    break;

                default:
                    return back()->with('error', 'Tipe transaksi tidak valid');
            }

            return redirect()->route('batch-transactions.show', $transaction)
                ->with('success', 'Transaksi batch berhasil dicatat');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(BatchTransaction $batchTransaction)
    {
        $batchTransaction->load([
            'batchNumber',
            'batchNumber.item',
            'transaction',
            'creator',
            'relatedBatch',
            'relatedBatch.item'
        ]);

        return view('batch-transactions.show', compact('batchTransaction'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(BatchTransaction $batchTransaction)
    {
        // Only certain types can be edited
        if (!in_array($batchTransaction->type, [
            BatchTransaction::TYPE_ADDITION,
            BatchTransaction::TYPE_CONSUMPTION,
            BatchTransaction::TYPE_ADJUSTMENT,
        ])) {
            return redirect()->route('batch-transactions.show', $batchTransaction)
                ->with('error', 'Tipe transaksi ini tidak dapat diedit');
        }

        $batchNumbers = BatchNumber::with('item')
            ->where('status', BatchNumber::STATUS_ACTIVE)
            ->orderBy('batch_number')
            ->get();

        $transactions = Transaction::whereIn('status', [
            Transaction::STATUS_APPROVED,
            Transaction::STATUS_COMPLETED
        ])
            ->orderBy('transaction_number')
            ->get();

        return view('batch-transactions.edit', compact('batchTransaction', 'batchNumbers', 'transactions'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, BatchTransaction $batchTransaction)
    {
        // Only certain types can be edited
        if (!in_array($batchTransaction->type, [
            BatchTransaction::TYPE_ADDITION,
            BatchTransaction::TYPE_CONSUMPTION,
            BatchTransaction::TYPE_ADJUSTMENT,
        ])) {
            return redirect()->route('batch-transactions.show', $batchTransaction)
                ->with('error', 'Tipe transaksi ini tidak dapat diedit');
        }

        $rules = [
            'notes' => 'nullable|string|max:500',
            'transaction_id' => 'nullable|exists:transactions,id',
        ];

        switch ($batchTransaction->type) {
            case BatchTransaction::TYPE_ADDITION:
            case BatchTransaction::TYPE_CONSUMPTION:
                $rules['quantity'] = 'required|numeric|min:0.01';
                break;

            case BatchTransaction::TYPE_ADJUSTMENT:
                $rules['new_quantity'] = 'required|numeric|min:0';
                break;
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        try {
            // First, reverse the old transaction
            $oldQuantity = $batchTransaction->quantity;
            $oldQuantityAfter = $batchTransaction->quantity_after;

            // Update transaction data
            $updateData = [
                'notes' => $request->notes,
                'transaction_id' => $request->transaction_id,
            ];

            switch ($batchTransaction->type) {
                case BatchTransaction::TYPE_ADDITION:
                    $batch = $batchTransaction->batchNumber;
                    $newQuantity = $request->quantity;

                    // Calculate new quantity after
                    $quantityBefore = $batch->quantity - $oldQuantity; // Remove old addition
                    $newQuantityAfter = $quantityBefore + $newQuantity;

                    $updateData['quantity'] = $newQuantity;
                    $updateData['quantity_before'] = $quantityBefore;
                    $updateData['quantity_after'] = $newQuantityAfter;
                    break;

                case BatchTransaction::TYPE_CONSUMPTION:
                    $batch = $batchTransaction->batchNumber;
                    $newQuantity = $request->quantity;

                    // Check availability
                    $availableBefore = $batch->available_quantity + $oldQuantity; // Add back old consumption
                    if ($newQuantity > $availableBefore) {
                        throw new \Exception('Quantity tidak mencukupi. Tersedia: ' . $availableBefore);
                    }

                    $newQuantityAfter = $availableBefore - $newQuantity;

                    $updateData['quantity'] = $newQuantity;
                    $updateData['quantity_before'] = $availableBefore;
                    $updateData['quantity_after'] = $newQuantityAfter;
                    break;

                case BatchTransaction::TYPE_ADJUSTMENT:
                    $updateData['quantity'] = abs($request->new_quantity - $batchTransaction->quantity_before);
                    $updateData['quantity_after'] = $request->new_quantity;
                    break;
            }

            $batchTransaction->update($updateData);

            return redirect()->route('batch-transactions.show', $batchTransaction)
                ->with('success', 'Transaksi batch berhasil diperbarui');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(BatchTransaction $batchTransaction)
    {
        // Only certain types can be deleted
        if (!in_array($batchTransaction->type, [
            BatchTransaction::TYPE_ADDITION,
            BatchTransaction::TYPE_CONSUMPTION,
            BatchTransaction::TYPE_ADJUSTMENT,
            BatchTransaction::TYPE_EXPIRY,
            BatchTransaction::TYPE_DAMAGE,
            BatchTransaction::TYPE_RETURN,
        ])) {
            return back()->with('error', 'Tipe transaksi ini tidak dapat dihapus');
        }

        // For transfers, delete both sides
        if (in_array($batchTransaction->type, [
            BatchTransaction::TYPE_TRANSFER_IN,
            BatchTransaction::TYPE_TRANSFER_OUT,
        ])) {
            $relatedTransaction = BatchTransaction::where(function ($query) use ($batchTransaction) {
                $query->where('batch_number_id', $batchTransaction->related_batch_id)
                    ->where('related_batch_id', $batchTransaction->batch_number_id)
                    ->where('created_at', $batchTransaction->created_at);
            })->first();

            if ($relatedTransaction) {
                $relatedTransaction->delete();
            }
        }

        $batchTransaction->delete();

        return redirect()->route('batch-transactions.index')
            ->with('success', 'Transaksi batch berhasil dihapus');
    }

    /**
     * Get batch history
     */
    public function batchHistory(Request $request, BatchNumber $batchNumber)
    {
        $transactions = BatchTransaction::with(['transaction', 'creator', 'relatedBatch'])
            ->where('batch_number_id', $batchNumber->id)
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('batch-transactions.batch-history', compact('batchNumber', 'transactions'));
    }

    /**
     * Quick addition form
     */
    public function quickAddition()
    {
        $batchNumbers = BatchNumber::with('item')
            ->where('status', BatchNumber::STATUS_ACTIVE)
            ->orderBy('batch_number')
            ->get();

        return view('batch-transactions.quick-addition', compact('batchNumbers'));
    }

    /**
     * Process quick addition
     */
    public function processQuickAddition(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'batch_number_id' => 'required|exists:batch_numbers,id',
            'quantity' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        try {
            $transaction = BatchTransaction::createAddition($request->all());

            return redirect()->route('batch-transactions.show', $transaction)
                ->with('success', 'Penambahan batch berhasil dicatat');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    /**
     * Quick consumption form
     */
    public function quickConsumption()
    {
        $batchNumbers = BatchNumber::with('item')
            ->where('status', BatchNumber::STATUS_ACTIVE)
            ->where('available_quantity', '>', 0)
            ->orderBy('batch_number')
            ->get();

        return view('batch-transactions.quick-consumption', compact('batchNumbers'));
    }

    /**
     * Process quick consumption
     */
    public function processQuickConsumption(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'batch_number_id' => 'required|exists:batch_numbers,id',
            'quantity' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        try {
            $transaction = BatchTransaction::createConsumption($request->all());

            return redirect()->route('batch-transactions.show', $transaction)
                ->with('success', 'Penggunaan batch berhasil dicatat');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    /**
     * Transfer form
     */
    public function transfer()
    {
        $batchNumbers = BatchNumber::with(['item', 'location'])
            ->where('status', BatchNumber::STATUS_ACTIVE)
            ->where('available_quantity', '>', 0)
            ->orderBy('batch_number')
            ->get();

        return view('batch-transactions.transfer', compact('batchNumbers'));
    }

    /**
     * Process transfer
     */
    public function processTransfer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'source_batch_id' => 'required|exists:batch_numbers,id',
            'destination_batch_id' => 'required|exists:batch_numbers,id',
            'quantity' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        try {
            $transactions = BatchTransaction::createTransfer($request->all());

            return redirect()->route('batch-transactions.show', $transactions['transfer_out'])
                ->with('success', 'Transfer batch berhasil dicatat');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    /**
     * Get statistics
     */
    public function statistics(Request $request)
    {
        $startDate = $request->get('start_date', now()->subMonth()->format('Y-m-d'));
        $endDate = $request->get('end_date', now()->format('Y-m-d'));

        $statistics = BatchTransaction::getStatistics($startDate, $endDate);

        if ($request->expectsJson()) {
            return response()->json($statistics);
        }

        return view('batch-transactions.statistics', compact('statistics', 'startDate', 'endDate'));
    }

    /**
     * Export batch transactions
     */
    public function export(Request $request)
    {
        $query = BatchTransaction::with(['batchNumber', 'batchNumber.item', 'transaction', 'creator'])
            ->latest();

        // Apply filters
        if ($request->has('start_date') && $request->start_date != '') {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->has('end_date') && $request->end_date != '') {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        if ($request->has('type') && $request->type != '') {
            $query->type($request->type);
        }

        $transactions = $query->get();

        // TODO: Implement export logic (Excel, PDF, etc.)

        return response()->json([
            'message' => 'Export feature to be implemented',
            'count' => $transactions->count(),
        ]);
    }

    /**
     * Get batch transaction by serial number
     */
    public function findByBatchNumber(Request $request)
    {
        $request->validate([
            'batch_number' => 'required|string'
        ]);

        $batch = BatchNumber::where('batch_number', $request->batch_number)
            ->orWhere('supplier_batch_number', $request->batch_number)
            ->first();

        if (!$batch) {
            return response()->json([
                'success' => false,
                'message' => 'Batch number tidak ditemukan'
            ], 404);
        }

        $transactions = $batch->transactions()
            ->with(['transaction', 'creator'])
            ->latest()
            ->limit(20)
            ->get();

        return response()->json([
            'success' => true,
            'batch' => $batch->load('item'),
            'transactions' => $transactions,
            'summary' => [
                'total_transactions' => $batch->transactions()->count(),
                'total_additions' => $batch->transactions()->where('type', BatchTransaction::TYPE_ADDITION)->count(),
                'total_consumptions' => $batch->transactions()->where('type', BatchTransaction::TYPE_CONSUMPTION)->count(),
                'total_transfers' => $batch->transactions()->whereIn('type', [BatchTransaction::TYPE_TRANSFER_IN, BatchTransaction::TYPE_TRANSFER_OUT])->count(),
            ]
        ]);
    }
}
