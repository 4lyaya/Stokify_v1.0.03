<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;

class PaymentController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:manage_finance')->except(['index', 'show']);
    }

    public function index(Request $request)
    {
        $query = Payment::with(['transaction', 'transaction.customer', 'transaction.supplier', 'approver', 'creator'])
            ->latest();

        if ($request->has('status') && $request->status != '') {
            $query->where('status', $request->status);
        }

        if ($request->has('payment_method') && $request->payment_method != '') {
            $query->where('payment_method', $request->payment_method);
        }

        if ($request->has('start_date') && $request->start_date != '') {
            $query->whereDate('payment_date', '>=', $request->start_date);
        }

        if ($request->has('end_date') && $request->end_date != '') {
            $query->whereDate('payment_date', '<=', $request->end_date);
        }

        if ($request->has('search') && $request->search != '') {
            $query->search($request->search);
        }

        $payments = $query->paginate(20);

        $statuses = [
            Payment::STATUS_PENDING => 'Menunggu',
            Payment::STATUS_COMPLETED => 'Selesai',
            Payment::STATUS_CANCELLED => 'Dibatalkan',
            Payment::STATUS_REJECTED => 'Ditolak',
            Payment::STATUS_REFUNDED => 'Dikembalikan',
        ];

        $paymentMethods = [
            Payment::PAYMENT_CASH => 'Tunai',
            Payment::PAYMENT_BANK_TRANSFER => 'Transfer Bank',
            Payment::PAYMENT_CREDIT_CARD => 'Kartu Kredit',
            Payment::PAYMENT_DEBIT_CARD => 'Kartu Debit',
            Payment::PAYMENT_CHECK => 'Cek',
            Payment::PAYMENT_ONLINE => 'Online',
            Payment::PAYMENT_CREDIT => 'Kredit',
        ];

        return view('payments.index', compact('payments', 'statuses', 'paymentMethods'));
    }

    public function create(Request $request)
    {
        $transactionId = $request->get('transaction_id');
        $transaction = null;

        if ($transactionId) {
            $transaction = Transaction::findOrFail($transactionId);
        }

        $transactions = Transaction::whereIn('status', [
            Transaction::STATUS_APPROVED,
            Transaction::STATUS_COMPLETED,
            Transaction::STATUS_PARTIALLY_COMPLETED
        ])
            ->whereColumn('total_amount', '>', 'paid_amount')
            ->orderBy('transaction_number')
            ->get();

        $paymentMethods = [
            Payment::PAYMENT_CASH => 'Tunai',
            Payment::PAYMENT_BANK_TRANSFER => 'Transfer Bank',
            Payment::PAYMENT_CREDIT_CARD => 'Kartu Kredit',
            Payment::PAYMENT_DEBIT_CARD => 'Kartu Debit',
            Payment::PAYMENT_CHECK => 'Cek',
            Payment::PAYMENT_ONLINE => 'Online',
            Payment::PAYMENT_CREDIT => 'Kredit',
        ];

        return view('payments.create', compact('transactions', 'transaction', 'paymentMethods'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'transaction_id' => 'required|exists:transactions,id',
            'amount' => 'required|numeric|min:1',
            'payment_date' => 'required|date',
            'payment_method' => 'required|in:' . implode(',', [
                Payment::PAYMENT_CASH,
                Payment::PAYMENT_BANK_TRANSFER,
                Payment::PAYMENT_CREDIT_CARD,
                Payment::PAYMENT_DEBIT_CARD,
                Payment::PAYMENT_CHECK,
                Payment::PAYMENT_ONLINE,
                Payment::PAYMENT_CREDIT,
            ]),
            'reference_number' => 'nullable|string|max:100',
            'bank_name' => 'required_if:payment_method,bank_transfer|nullable|string|max:100',
            'account_number' => 'required_if:payment_method,bank_transfer|nullable|string|max:50',
            'account_holder' => 'required_if:payment_method,bank_transfer|nullable|string|max:100',
            'check_number' => 'required_if:payment_method,check|nullable|string|max:50',
            'check_date' => 'required_if:payment_method,check|nullable|date',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'attachments.*' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $transaction = Transaction::findOrFail($request->transaction_id);

        // Check if amount exceeds balance due
        $balanceDue = $transaction->total_amount - $transaction->paid_amount;
        if ($request->amount > $balanceDue) {
            return back()->with('error', 'Jumlah pembayaran melebihi sisa hutang. Sisa: ' . number_format($balanceDue, 0, ',', '.'));
        }

        $data = $request->except('attachments');

        // Upload attachments
        $attachments = [];
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('payments', 'public');
                $attachments[] = basename($path);
            }
            $data['attachments'] = $attachments;
        }

        $payment = Payment::create($data);

        // Auto-complete if user has permission
        if (auth()->user()->can('approve_payments')) {
            $payment->complete(auth()->user());
        }

        return redirect()->route('payments.show', $payment)
            ->with('success', 'Pembayaran berhasil dicatat');
    }

    public function show(Payment $payment)
    {
        $payment->load(['transaction', 'transaction.customer', 'transaction.supplier', 'approver', 'creator']);

        return view('payments.show', compact('payment'));
    }

    public function edit(Payment $payment)
    {
        // Only pending payments can be edited
        if (!$payment->isPending()) {
            return redirect()->route('payments.show', $payment)
                ->with('error', 'Hanya pembayaran yang menunggu dapat diedit');
        }

        $paymentMethods = [
            Payment::PAYMENT_CASH => 'Tunai',
            Payment::PAYMENT_BANK_TRANSFER => 'Transfer Bank',
            Payment::PAYMENT_CREDIT_CARD => 'Kartu Kredit',
            Payment::PAYMENT_DEBIT_CARD => 'Kartu Debit',
            Payment::PAYMENT_CHECK => 'Cek',
            Payment::PAYMENT_ONLINE => 'Online',
            Payment::PAYMENT_CREDIT => 'Kredit',
        ];

        return view('payments.edit', compact('payment', 'paymentMethods'));
    }

    public function update(Request $request, Payment $payment)
    {
        // Only pending payments can be updated
        if (!$payment->isPending()) {
            return redirect()->route('payments.show', $payment)
                ->with('error', 'Hanya pembayaran yang menunggu dapat diperbarui');
        }

        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:1',
            'payment_date' => 'required|date',
            'payment_method' => 'required|in:' . implode(',', [
                Payment::PAYMENT_CASH,
                Payment::PAYMENT_BANK_TRANSFER,
                Payment::PAYMENT_CREDIT_CARD,
                Payment::PAYMENT_DEBIT_CARD,
                Payment::PAYMENT_CHECK,
                Payment::PAYMENT_ONLINE,
                Payment::PAYMENT_CREDIT,
            ]),
            'reference_number' => 'nullable|string|max:100',
            'bank_name' => 'required_if:payment_method,bank_transfer|nullable|string|max:100',
            'account_number' => 'required_if:payment_method,bank_transfer|nullable|string|max:50',
            'account_holder' => 'required_if:payment_method,bank_transfer|nullable|string|max:100',
            'check_number' => 'required_if:payment_method,check|nullable|string|max:50',
            'check_date' => 'required_if:payment_method,check|nullable|date',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'attachments.*' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        // Check if amount exceeds balance due
        $transaction = $payment->transaction;
        $currentPaidAmount = $transaction->paid_amount - $payment->amount; // Remove old payment amount
        $balanceDue = $transaction->total_amount - $currentPaidAmount;

        if ($request->amount > $balanceDue) {
            return back()->with('error', 'Jumlah pembayaran melebihi sisa hutang. Sisa: ' . number_format($balanceDue, 0, ',', '.'));
        }

        $data = $request->except('attachments');

        // Handle attachments
        $attachments = $payment->attachments ?? [];
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('payments', 'public');
                $attachments[] = basename($path);
            }
            $data['attachments'] = $attachments;
        }

        // Update transaction paid amount (remove old, add new)
        $transaction->paid_amount = $currentPaidAmount;
        $payment->update($data);
        $transaction->paid_amount += $payment->amount;
        $transaction->updatePaymentStatus();
        $transaction->save();

        return redirect()->route('payments.show', $payment)
            ->with('success', 'Pembayaran berhasil diperbarui');
    }

    public function destroy(Payment $payment)
    {
        // Only pending payments can be deleted
        if (!$payment->isPending()) {
            return back()->with('error', 'Hanya pembayaran yang menunggu dapat dihapus');
        }

        $payment->delete();

        return redirect()->route('payments.index')
            ->with('success', 'Pembayaran berhasil dihapus');
    }

    public function complete(Payment $payment)
    {
        if (!$payment->isPending()) {
            return back()->with('error', 'Hanya pembayaran yang menunggu dapat diselesaikan');
        }

        $payment->complete(auth()->user());

        return back()->with('success', 'Pembayaran berhasil diselesaikan');
    }

    public function cancel(Request $request, Payment $payment)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $payment->cancel($request->reason);

        return back()->with('success', 'Pembayaran berhasil dibatalkan');
    }

    public function removeAttachment(Payment $payment, $attachmentIndex)
    {
        $attachments = $payment->attachments ?? [];

        if (isset($attachments[$attachmentIndex])) {
            // Delete file from storage
            Storage::disk('public')->delete('payments/' . $attachments[$attachmentIndex]);

            // Remove from array
            unset($attachments[$attachmentIndex]);
            $attachments = array_values($attachments);

            $payment->update(['attachments' => $attachments]);

            return back()->with('success', 'Bukti pembayaran berhasil dihapus');
        }

        return back()->with('error', 'Bukti pembayaran tidak ditemukan');
    }

    public function statistics(Request $request)
    {
        $startDate = $request->get('start_date', now()->subMonth()->format('Y-m-d'));
        $endDate = $request->get('end_date', now()->format('Y-m-d'));

        $statistics = Payment::getStatistics($startDate, $endDate);

        if ($request->expectsJson()) {
            return response()->json($statistics);
        }

        return view('payments.statistics', compact('statistics', 'startDate', $endDate));
    }

    public function overdueChecks()
    {
        $overdueChecks = Payment::where('payment_method', Payment::PAYMENT_CHECK)
            ->where('status', Payment::STATUS_PENDING)
            ->where('due_date', '<', now())
            ->with(['transaction', 'transaction.customer', 'transaction.supplier'])
            ->orderBy('due_date')
            ->paginate(20);

        return view('payments.overdue-checks', compact('overdueChecks'));
    }
}
