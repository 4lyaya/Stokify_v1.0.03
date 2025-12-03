<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Transaction extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'transaction_number',
        'type',
        'status',
        'supplier_id',
        'customer_id',
        'warehouse_id',
        'source_warehouse_id',
        'destination_warehouse_id',
        'transaction_date',
        'due_date',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'shipping_cost',
        'total_amount',
        'paid_amount',
        'balance_due',
        'payment_status',
        'payment_method',
        'invoice_number',
        'reference_number',
        'notes',
        'terms_and_conditions',
        'attachments',
        'approved_by',
        'approved_at',
        'created_by',
        'updated_by',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'transaction_date' => 'date',
        'due_date' => 'date',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'balance_due' => 'decimal:2',
        'terms_and_conditions' => 'array',
        'attachments' => 'array',
        'approved_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Type constants
     */
    public const TYPE_PURCHASE = 'purchase';
    public const TYPE_SALE = 'sale';
    public const TYPE_RETURN_SALE = 'return_sale';
    public const TYPE_RETURN_PURCHASE = 'return_purchase';
    public const TYPE_TRANSFER = 'transfer';
    public const TYPE_ADJUSTMENT = 'adjustment';
    public const TYPE_AUDIT = 'audit';
    public const TYPE_PRODUCTION = 'production';
    public const TYPE_CONSUMPTION = 'consumption';

    /**
     * Status constants
     */
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_PARTIALLY_COMPLETED = 'partially_completed';

    /**
     * Payment status constants
     */
    public const PAYMENT_PENDING = 'pending';
    public const PAYMENT_PARTIAL = 'partial';
    public const PAYMENT_PAID = 'paid';
    public const PAYMENT_OVERDUE = 'overdue';
    public const PAYMENT_REFUNDED = 'refunded';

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

        static::creating(function ($transaction) {
            // Generate transaction number if not provided
            if (empty($transaction->transaction_number)) {
                $transaction->transaction_number = self::generateTransactionNumber($transaction->type);
            }

            // Set created_by if not set
            if (empty($transaction->created_by) && auth()->check()) {
                $transaction->created_by = auth()->id();
            }

            // Set default dates
            if (empty($transaction->transaction_date)) {
                $transaction->transaction_date = now();
            }

            // Calculate totals if not set
            if (empty($transaction->total_amount)) {
                $transaction->calculateTotals();
            }
        });

        static::updating(function ($transaction) {
            // Set updated_by
            if (auth()->check()) {
                $transaction->updated_by = auth()->id();
            }

            // Calculate balance due
            $transaction->balance_due = $transaction->total_amount - $transaction->paid_amount;

            // Update payment status
            $transaction->updatePaymentStatus();
        });

        static::created(function ($transaction) {
            // Log activity
            AuditLog::logModelChange('create', $transaction, [], $transaction->toArray(), 'Transaction created');

            // Generate invoice number for sales and purchases
            if (in_array($transaction->type, [self::TYPE_PURCHASE, self::TYPE_SALE]) && !$transaction->invoice_number) {
                $transaction->generateInvoiceNumber();
            }
        });

        static::updated(function ($transaction) {
            // Log activity
            $oldData = $transaction->getOriginal();
            $newData = $transaction->toArray();
            AuditLog::logModelChange('update', $transaction, $oldData, $newData, 'Transaction updated');
        });

        static::deleted(function ($transaction) {
            // Log activity
            AuditLog::logModelChange('delete', $transaction, $transaction->toArray(), [], 'Transaction deleted');
        });
    }

    /**
     * Generate unique transaction number based on type
     */
    public static function generateTransactionNumber(string $type): string
    {
        $prefixes = [
            self::TYPE_PURCHASE => 'PUR',
            self::TYPE_SALE => 'SAL',
            self::TYPE_RETURN_SALE => 'RET-SAL',
            self::TYPE_RETURN_PURCHASE => 'RET-PUR',
            self::TYPE_TRANSFER => 'TRF',
            self::TYPE_ADJUSTMENT => 'ADJ',
            self::TYPE_AUDIT => 'AUD',
            self::TYPE_PRODUCTION => 'PRO',
            self::TYPE_CONSUMPTION => 'CON',
        ];

        $prefix = $prefixes[$type] ?? 'TRX';
        $date = now()->format('Ymd');

        $latest = self::where('transaction_number', 'like', "{$prefix}{$date}-%")
            ->latest('id')
            ->first();

        $sequence = $latest ? (int) substr($latest->transaction_number, -4) + 1 : 1;

        return sprintf('%s%s-%04d', $prefix, $date, $sequence);
    }

    /**
     * Relationships
     */
    public function items(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function sourceWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'source_warehouse_id');
    }

    public function destinationWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'destination_warehouse_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(History::class, 'related_id')
            ->where('related_type', self::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Scopes
     */
    public function scopeType($query, $type)
    {
        return $query->where('type', $type);
    }

    public function scopeStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopePaymentStatus($query, $paymentStatus)
    {
        return $query->where('payment_status', $paymentStatus);
    }

    public function scopeDateRange($query, $startDate, $endDate = null)
    {
        if (!$endDate) {
            $endDate = now();
        }

        return $query->whereBetween('transaction_date', [$startDate, $endDate]);
    }

    public function scopeOverdue($query)
    {
        return $query->where('payment_status', self::PAYMENT_OVERDUE)
            ->orWhere(function ($q) {
                $q->where('payment_status', self::PAYMENT_PENDING)
                    ->where('due_date', '<', now());
            });
    }

    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('transaction_number', 'like', "%{$searchTerm}%")
                ->orWhere('invoice_number', 'like', "%{$searchTerm}%")
                ->orWhere('reference_number', 'like', "%{$searchTerm}%")
                ->orWhere('notes', 'like', "%{$searchTerm}%")
                ->orWhereHas('supplier', function ($supplierQuery) use ($searchTerm) {
                    $supplierQuery->where('name', 'like', "%{$searchTerm}%")
                        ->orWhere('code', 'like', "%{$searchTerm}%");
                })
                ->orWhereHas('customer', function ($customerQuery) use ($searchTerm) {
                    $customerQuery->where('name', 'like', "%{$searchTerm}%")
                        ->orWhere('code', 'like', "%{$searchTerm}%");
                });
        });
    }

    public function scopeByWarehouse($query, $warehouseId)
    {
        return $query->where('warehouse_id', $warehouseId)
            ->orWhere('source_warehouse_id', $warehouseId)
            ->orWhere('destination_warehouse_id', $warehouseId);
    }

    public function scopeByCreator($query, $userId)
    {
        return $query->where('created_by', $userId);
    }

    /**
     * Helper Methods
     */

    /**
     * Get type label
     */
    public function getTypeLabelAttribute(): string
    {
        $types = [
            self::TYPE_PURCHASE => 'Pembelian',
            self::TYPE_SALE => 'Penjualan',
            self::TYPE_RETURN_SALE => 'Retur Penjualan',
            self::TYPE_RETURN_PURCHASE => 'Retur Pembelian',
            self::TYPE_TRANSFER => 'Transfer',
            self::TYPE_ADJUSTMENT => 'Penyesuaian',
            self::TYPE_AUDIT => 'Audit',
            self::TYPE_PRODUCTION => 'Produksi',
            self::TYPE_CONSUMPTION => 'Konsumsi',
        ];

        return $types[$this->type] ?? ucfirst(str_replace('_', ' ', $this->type));
    }

    /**
     * Get status label
     */
    public function getStatusLabelAttribute(): string
    {
        $statuses = [
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_PENDING => 'Menunggu',
            self::STATUS_APPROVED => 'Disetujui',
            self::STATUS_COMPLETED => 'Selesai',
            self::STATUS_CANCELLED => 'Dibatalkan',
            self::STATUS_REJECTED => 'Ditolak',
            self::STATUS_PARTIALLY_COMPLETED => 'Sebagian Selesai',
        ];

        return $statuses[$this->status] ?? ucfirst($this->status);
    }

    /**
     * Get payment status label
     */
    public function getPaymentStatusLabelAttribute(): string
    {
        $statuses = [
            self::PAYMENT_PENDING => 'Menunggu',
            self::PAYMENT_PARTIAL => 'Sebagian',
            self::PAYMENT_PAID => 'Lunas',
            self::PAYMENT_OVERDUE => 'Jatuh Tempo',
            self::PAYMENT_REFUNDED => 'Dikembalikan',
        ];

        return $statuses[$this->payment_status] ?? ucfirst($this->payment_status);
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
     * Check if transaction is purchase
     */
    public function isPurchase(): bool
    {
        return $this->type === self::TYPE_PURCHASE;
    }

    /**
     * Check if transaction is sale
     */
    public function isSale(): bool
    {
        return $this->type === self::TYPE_SALE;
    }

    /**
     * Check if transaction is transfer
     */
    public function isTransfer(): bool
    {
        return $this->type === self::TYPE_TRANSFER;
    }

    /**
     * Check if transaction is draft
     */
    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    /**
     * Check if transaction is pending
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Check if transaction is approved
     */
    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /**
     * Check if transaction is completed
     */
    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    /**
     * Check if transaction is overdue
     */
    public function isOverdue(): bool
    {
        return $this->payment_status === self::PAYMENT_OVERDUE ||
            ($this->payment_status === self::PAYMENT_PENDING &&
                $this->due_date && $this->due_date < now());
    }

    /**
     * Check if payment is pending
     */
    public function isPaymentPending(): bool
    {
        return $this->payment_status === self::PAYMENT_PENDING;
    }

    /**
     * Check if payment is partial
     */
    public function isPaymentPartial(): bool
    {
        return $this->payment_status === self::PAYMENT_PARTIAL;
    }

    /**
     * Check if payment is paid
     */
    public function isPaymentPaid(): bool
    {
        return $this->payment_status === self::PAYMENT_PAID;
    }

    /**
     * Calculate transaction totals
     */
    public function calculateTotals(): void
    {
        $subtotal = $this->items->sum(function ($item) {
            return $item->quantity * $item->unit_price;
        });

        $this->subtotal = $subtotal;
        $this->total_amount = $subtotal + $this->tax_amount + $this->shipping_cost - $this->discount_amount;
        $this->balance_due = $this->total_amount - $this->paid_amount;

        $this->save();
    }

    /**
     * Update payment status based on paid amount
     */
    public function updatePaymentStatus(): void
    {
        if ($this->total_amount == 0) {
            $this->payment_status = self::PAYMENT_PAID;
        } elseif ($this->paid_amount == 0) {
            $this->payment_status = self::PAYMENT_PENDING;

            // Check if overdue
            if ($this->due_date && $this->due_date < now()) {
                $this->payment_status = self::PAYMENT_OVERDUE;
            }
        } elseif ($this->paid_amount < $this->total_amount) {
            $this->payment_status = self::PAYMENT_PARTIAL;
        } elseif ($this->paid_amount >= $this->total_amount) {
            $this->payment_status = self::PAYMENT_PAID;
        }

        $this->save();
    }

    /**
     * Generate invoice number
     */
    public function generateInvoiceNumber(): void
    {
        $prefix = $this->isSale() ? 'INV-S' : 'INV-P';
        $date = now()->format('Ymd');

        $latest = self::where('invoice_number', 'like', "{$prefix}{$date}-%")
            ->latest('id')
            ->first();

        $sequence = $latest ? (int) substr($latest->invoice_number, -4) + 1 : 1;

        $this->invoice_number = sprintf('%s%s-%04d', $prefix, $date, $sequence);
        $this->save();
    }

    /**
     * Add payment
     */
    public function addPayment(float $amount, string $method, array $data = []): Payment
    {
        $payment = Payment::create(array_merge([
            'transaction_id' => $this->id,
            'amount' => $amount,
            'payment_method' => $method,
            'payment_date' => now(),
            'notes' => $data['notes'] ?? null,
            'reference_number' => $data['reference_number'] ?? null,
            'created_by' => auth()->id(),
        ], $data));

        // Update paid amount
        $this->paid_amount += $amount;
        $this->updatePaymentStatus();

        return $payment;
    }

    /**
     * Approve transaction
     */
    public function approve(User $approver, string $notes = null): bool
    {
        if (!$this->isPending()) {
            return false;
        }

        $this->update([
            'status' => self::STATUS_APPROVED,
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'notes' => $this->notes . "\n[Disetujui oleh {$approver->name} pada " . now()->format('d/m/Y H:i') . "]" .
                ($notes ? "\nCatatan: {$notes}" : ''),
        ]);

        // Process items if needed
        if ($this->isPurchase() || $this->isSale()) {
            $this->processItems();
        }

        return true;
    }

    /**
     * Complete transaction
     */
    public function complete(): bool
    {
        if (!$this->isApproved()) {
            return false;
        }

        $this->update([
            'status' => self::STATUS_COMPLETED,
        ]);

        return true;
    }

    /**
     * Cancel transaction
     */
    public function cancel(string $reason = null): bool
    {
        $this->update([
            'status' => self::STATUS_CANCELLED,
            'notes' => $this->notes . "\n[Dibatalkan: " . ($reason ?? 'Tidak ada alasan') . "]",
        ]);

        // Reverse item processing if needed
        if ($this->isApproved() && ($this->isPurchase() || $this->isSale())) {
            $this->reverseItemProcessing();
        }

        return true;
    }

    /**
     * Process transaction items (update stock)
     */
    public function processItems(): void
    {
        foreach ($this->items as $item) {
            $historyType = $this->isPurchase() ? History::TYPE_STOCK_IN : History::TYPE_STOCK_OUT;

            History::create([
                'item_id' => $item->item_id,
                'user_id' => $this->created_by,
                'type' => $historyType,
                'quantity_before' => $item->item->stock_quantity,
                'quantity_after' => $this->isPurchase()
                    ? $item->item->stock_quantity + $item->quantity
                    : $item->item->stock_quantity - $item->quantity,
                'unit_price' => $item->unit_price,
                'total_value' => $item->quantity * $item->unit_price,
                'related_id' => $this->id,
                'related_type' => self::class,
                'notes' => $this->isPurchase() ? 'Pembelian barang' : 'Penjualan barang',
                'status' => History::STATUS_COMPLETED,
                'effective_date' => $this->transaction_date,
            ]);

            // Update item stock
            if ($this->isPurchase()) {
                $item->item->increaseStock($item->quantity, ['unit_price' => $item->unit_price]);
            } else {
                $item->item->decreaseStock($item->quantity);
            }
        }
    }

    /**
     * Reverse item processing
     */
    public function reverseItemProcessing(): void
    {
        foreach ($this->items as $item) {
            $historyType = $this->isPurchase() ? History::TYPE_STOCK_OUT : History::TYPE_STOCK_IN;

            History::create([
                'item_id' => $item->item_id,
                'user_id' => auth()->id(),
                'type' => $historyType,
                'quantity_before' => $item->item->stock_quantity,
                'quantity_after' => $this->isPurchase()
                    ? $item->item->stock_quantity - $item->quantity
                    : $item->item->stock_quantity + $item->quantity,
                'unit_price' => $item->unit_price,
                'total_value' => $item->quantity * $item->unit_price,
                'related_id' => $this->id,
                'related_type' => self::class,
                'notes' => 'Pembatalan ' . ($this->isPurchase() ? 'pembelian' : 'penjualan'),
                'status' => History::STATUS_COMPLETED,
                'effective_date' => now(),
            ]);

            // Reverse item stock
            if ($this->isPurchase()) {
                $item->item->decreaseStock($item->quantity);
            } else {
                $item->item->increaseStock($item->quantity, ['unit_price' => $item->unit_price]);
            }
        }
    }

    /**
     * Get formatted amounts
     */
    public function getFormattedAmounts(): array
    {
        return [
            'subtotal' => 'Rp ' . number_format($this->subtotal, 0, ',', '.'),
            'tax_amount' => 'Rp ' . number_format($this->tax_amount, 0, ',', '.'),
            'discount_amount' => 'Rp ' . number_format($this->discount_amount, 0, ',', '.'),
            'shipping_cost' => 'Rp ' . number_format($this->shipping_cost, 0, ',', '.'),
            'total_amount' => 'Rp ' . number_format($this->total_amount, 0, ',', '.'),
            'paid_amount' => 'Rp ' . number_format($this->paid_amount, 0, ',', '.'),
            'balance_due' => 'Rp ' . number_format($this->balance_due, 0, ',', '.'),
        ];
    }

    /**
     * Get transaction summary
     */
    public function getSummaryAttribute(): string
    {
        return sprintf(
            '%s - %s - %s item(s) - Total: %s',
            $this->transaction_number,
            $this->type_label,
            $this->items->count(),
            'Rp ' . number_format($this->total_amount, 0, ',', '.')
        );
    }

    /**
     * Get statistics for dashboard
     */
    public static function getStatistics($startDate = null, $endDate = null): array
    {
        $query = self::where('status', self::STATUS_COMPLETED);

        if ($startDate && $endDate) {
            $query->dateRange($startDate, $endDate);
        }

        $totalTransactions = $query->count();
        $totalSales = $query->clone()->type(self::TYPE_SALE)->count();
        $totalPurchases = $query->clone()->type(self::TYPE_PURCHASE)->count();

        $totalSalesAmount = $query->clone()->type(self::TYPE_SALE)->sum('total_amount');
        $totalPurchasesAmount = $query->clone()->type(self::TYPE_PURCHASE)->sum('total_amount');
        $totalRevenue = $totalSalesAmount - $totalPurchasesAmount;

        $pendingTransactions = self::where('status', self::STATUS_PENDING)->count();
        $overduePayments = self::overdue()->count();

        // Recent transactions
        $recentTransactions = self::with(['supplier', 'customer'])
            ->latest()
            ->limit(10)
            ->get();

        // Top customers by sales
        $topCustomers = DB::table('transactions')
            ->select('customer_id', DB::raw('COUNT(*) as transaction_count'), DB::raw('SUM(total_amount) as total_spent'))
            ->where('type', self::TYPE_SALE)
            ->where('status', self::STATUS_COMPLETED)
            ->whereNotNull('customer_id')
            ->groupBy('customer_id')
            ->orderByDesc('total_spent')
            ->limit(5)
            ->get()
            ->map(function ($row) {
                $customer = \App\Models\Customer::find($row->customer_id);
                return [
                    'customer' => $customer,
                    'transaction_count' => $row->transaction_count,
                    'total_spent' => $row->total_spent,
                ];
            });

        return [
            'total_transactions' => $totalTransactions,
            'total_sales' => $totalSales,
            'total_purchases' => $totalPurchases,
            'total_sales_amount' => $totalSalesAmount,
            'total_purchases_amount' => $totalPurchasesAmount,
            'total_revenue' => $totalRevenue,
            'pending_transactions' => $pendingTransactions,
            'overdue_payments' => $overduePayments,
            'recent_transactions' => $recentTransactions,
            'top_customers' => $topCustomers,
        ];
    }
}
