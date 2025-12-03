<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Payment extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'transaction_id',
        'payment_number',
        'amount',
        'payment_date',
        'payment_method',
        'reference_number',
        'bank_name',
        'account_number',
        'account_holder',
        'check_number',
        'check_date',
        'due_date',
        'status',
        'notes',
        'attachments',
        'approved_by',
        'approved_at',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'date',
        'check_date' => 'date',
        'due_date' => 'date',
        'attachments' => 'array',
        'approved_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Status constants
     */
    public const STATUS_PENDING = 'pending';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_REFUNDED = 'refunded';

    /**
     * Payment method constants
     */
    public const PAYMENT_CASH = 'cash';
    public const PAYMENT_BANK_TRANSFER = 'bank_transfer';
    public const PAYMENT_CREDIT_CARD = 'credit_card';
    public const PAYMENT_DEBIT_CARD = 'debit_card';
    public const PAYMENT_CHECK = 'check';
    public const PAYMENT_ONLINE = 'online';
    public const PAYMENT_CREDIT = 'credit';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($payment) {
            // Generate payment number if not provided
            if (empty($payment->payment_number)) {
                $payment->payment_number = self::generatePaymentNumber();
            }

            // Set created_by if not set
            if (empty($payment->created_by) && auth()->check()) {
                $payment->created_by = auth()->id();
            }

            // Set payment date if not set
            if (empty($payment->payment_date)) {
                $payment->payment_date = now();
            }
        });

        static::created(function ($payment) {
            // Update transaction paid amount
            $transaction = $payment->transaction;
            $transaction->paid_amount += $payment->amount;
            $transaction->updatePaymentStatus();
            $transaction->save();

            // Log activity
            AuditLog::logModelChange('create', $payment, [], $payment->toArray(), 'Payment created');
        });

        static::updated(function ($payment) {
            // Log activity
            $oldData = $payment->getOriginal();
            $newData = $payment->toArray();
            AuditLog::logModelChange('update', $payment, $oldData, $newData, 'Payment updated');
        });

        static::deleted(function ($payment) {
            // Update transaction paid amount
            $transaction = $payment->transaction;
            $transaction->paid_amount -= $payment->amount;
            $transaction->updatePaymentStatus();
            $transaction->save();

            // Log activity
            AuditLog::logModelChange('delete', $payment, $payment->toArray(), [], 'Payment deleted');
        });
    }

    /**
     * Generate unique payment number
     */
    public static function generatePaymentNumber(): string
    {
        $prefix = 'PAY';
        $date = now()->format('Ymd');

        $latest = self::where('payment_number', 'like', "{$prefix}{$date}-%")
            ->latest('id')
            ->first();

        $sequence = $latest ? (int) substr($latest->payment_number, -4) + 1 : 1;

        return sprintf('%s%s-%04d', $prefix, $date, $sequence);
    }

    /**
     * Relationships
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Scopes
     */
    public function scopeStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeDateRange($query, $startDate, $endDate = null)
    {
        if (!$endDate) {
            $endDate = now();
        }

        return $query->whereBetween('payment_date', [$startDate, $endDate]);
    }

    public function scopeByPaymentMethod($query, $method)
    {
        return $query->where('payment_method', $method);
    }

    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('payment_number', 'like', "%{$searchTerm}%")
                ->orWhere('reference_number', 'like', "%{$searchTerm}%")
                ->orWhere('check_number', 'like', "%{$searchTerm}%")
                ->orWhere('notes', 'like', "%{$searchTerm}%");
        });
    }

    /**
     * Helper Methods
     */

    /**
     * Get status label
     */
    public function getStatusLabelAttribute(): string
    {
        $statuses = [
            self::STATUS_PENDING => 'Menunggu',
            self::STATUS_COMPLETED => 'Selesai',
            self::STATUS_CANCELLED => 'Dibatalkan',
            self::STATUS_REJECTED => 'Ditolak',
            self::STATUS_REFUNDED => 'Dikembalikan',
        ];

        return $statuses[$this->status] ?? ucfirst($this->status);
    }

    /**
     * Get payment method label
     */
    public function getPaymentMethodLabelAttribute(): string
    {
        $methods = [
            self::PAYMENT_CASH => 'Tunai',
            self::PAYMENT_BANK_TRANSFER => 'Transfer Bank',
            self::PAYMENT_CREDIT_CARD => 'Kartu Kredit',
            self::PAYMENT_DEBIT_CARD => 'Kartu Debit',
            self::PAYMENT_CHECK => 'Cek',
            self::PAYMENT_ONLINE => 'Online',
            self::PAYMENT_CREDIT => 'Kredit',
        ];

        return $methods[$this->payment_method] ?? ucfirst(str_replace('_', ' ', $this->payment_method));
    }

    /**
     * Check if payment is completed
     */
    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    /**
     * Check if payment is pending
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Check if payment is check
     */
    public function isCheck(): bool
    {
        return $this->payment_method === self::PAYMENT_CHECK;
    }

    /**
     * Check if check is overdue
     */
    public function isCheckOverdue(): bool
    {
        if (!$this->isCheck() || !$this->due_date) {
            return false;
        }

        return now()->gt($this->due_date);
    }

    /**
     * Complete payment
     */
    public function complete(User $approver = null): bool
    {
        $this->update([
            'status' => self::STATUS_COMPLETED,
            'approved_by' => $approver ? $approver->id : auth()->id(),
            'approved_at' => now(),
        ]);

        return true;
    }

    /**
     * Cancel payment
     */
    public function cancel(string $reason = null): bool
    {
        $this->update([
            'status' => self::STATUS_CANCELLED,
            'notes' => $this->notes . "\n[Dibatalkan: " . ($reason ?? 'Tidak ada alasan') . "]",
        ]);

        // Update transaction paid amount
        $transaction = $this->transaction;
        $transaction->paid_amount -= $this->amount;
        $transaction->updatePaymentStatus();
        $transaction->save();

        return true;
    }

    /**
     * Get formatted amount
     */
    public function getFormattedAmountAttribute(): string
    {
        return 'Rp ' . number_format($this->amount, 0, ',', '.');
    }

    /**
     * Get attachments URLs
     */
    public function getAttachmentUrlsAttribute(): array
    {
        if (empty($this->attachments)) {
            return [];
        }

        return array_map(function ($attachment) {
            return asset('storage/payments/' . $attachment);
        }, $this->attachments);
    }

    /**
     * Get statistics
     */
    public static function getStatistics($startDate = null, $endDate = null): array
    {
        $query = self::completed();

        if ($startDate && $endDate) {
            $query->dateRange($startDate, $endDate);
        }

        $totalPayments = $query->count();
        $totalAmount = $query->sum('amount');

        // Payments by method
        $paymentsByMethod = self::select('payment_method', DB::raw('COUNT(*) as count'), DB::raw('SUM(amount) as total'))
            ->where('status', self::STATUS_COMPLETED)
            ->groupBy('payment_method')
            ->get();

        // Pending payments
        $pendingPayments = self::pending()->count();
        $pendingAmount = self::pending()->sum('amount');

        // Overdue checks
        $overdueChecks = self::where('payment_method', self::PAYMENT_CHECK)
            ->where('status', self::STATUS_PENDING)
            ->where('due_date', '<', now())
            ->count();

        $overdueCheckAmount = self::where('payment_method', self::PAYMENT_CHECK)
            ->where('status', self::STATUS_PENDING)
            ->where('due_date', '<', now())
            ->sum('amount');

        return [
            'total_payments' => $totalPayments,
            'total_amount' => $totalAmount,
            'payments_by_method' => $paymentsByMethod,
            'pending_payments' => $pendingPayments,
            'pending_amount' => $pendingAmount,
            'overdue_checks' => $overdueChecks,
            'overdue_check_amount' => $overdueCheckAmount,
            'average_payment' => $totalPayments > 0 ? $totalAmount / $totalPayments : 0,
        ];
    }
}
