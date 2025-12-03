<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Purchase extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'purchase_number',
        'supplier_id',
        'warehouse_id',
        'order_date',
        'expected_delivery_date',
        'delivery_date',
        'status',
        'payment_status',
        'shipping_status',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'shipping_cost',
        'total_amount',
        'paid_amount',
        'balance_due',
        'total_ordered_quantity',
        'total_received_quantity',
        'invoice_number',
        'reference_number',
        'tracking_number',
        'shipping_carrier',
        'notes',
        'terms_and_conditions',
        'attachments',
        'approved_by',
        'approved_at',
        'received_by',
        'received_at',
        'created_by',
        'updated_by',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'order_date' => 'date',
        'expected_delivery_date' => 'date',
        'delivery_date' => 'date',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'balance_due' => 'decimal:2',
        'total_ordered_quantity' => 'decimal:2',
        'total_received_quantity' => 'decimal:2',
        'attachments' => 'array',
        'approved_at' => 'datetime',
        'received_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Status constants
     */
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING = 'pending';
    public const STATUS_ORDERED = 'ordered';
    public const STATUS_PARTIALLY_RECEIVED = 'partially_received';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REJECTED = 'rejected';

    /**
     * Payment status constants
     */
    public const PAYMENT_PENDING = 'pending';
    public const PAYMENT_PARTIAL = 'partial';
    public const PAYMENT_PAID = 'paid';
    public const PAYMENT_OVERDUE = 'overdue';

    /**
     * Shipping status constants
     */
    public const SHIPPING_PENDING = 'pending';
    public const SHIPPING_PROCESSING = 'processing';
    public const SHIPPING_SHIPPED = 'shipped';
    public const SHIPPING_DELIVERED = 'delivered';
    public const SHIPPING_RETURNED = 'returned';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($purchase) {
            // Generate purchase number if not provided
            if (empty($purchase->purchase_number)) {
                $purchase->purchase_number = self::generatePurchaseNumber();
            }

            // Set created_by if not set
            if (empty($purchase->created_by) && auth()->check()) {
                $purchase->created_by = auth()->id();
            }

            // Set order date if not set
            if (empty($purchase->order_date)) {
                $purchase->order_date = now();
            }
        });

        static::updating(function ($purchase) {
            // Set updated_by
            if (auth()->check()) {
                $purchase->updated_by = auth()->id();
            }

            // Calculate balance due
            $purchase->balance_due = $purchase->total_amount - $purchase->paid_amount;

            // Update payment status
            $purchase->updatePaymentStatus();

            // Update shipping status based on delivery date
            $purchase->updateShippingStatus();

            // Update received quantity from items
            $purchase->updateReceivedQuantity();
        });

        static::created(function ($purchase) {
            // Log activity
            AuditLog::logModelChange('create', $purchase, [], $purchase->toArray(), 'Purchase created');
        });

        static::updated(function ($purchase) {
            // Log activity
            $oldData = $purchase->getOriginal();
            $newData = $purchase->toArray();
            AuditLog::logModelChange('update', $purchase, $oldData, $newData, 'Purchase updated');
        });

        static::deleted(function ($purchase) {
            // Log activity
            AuditLog::logModelChange('delete', $purchase, $purchase->toArray(), [], 'Purchase deleted');
        });
    }

    /**
     * Generate unique purchase number
     */
    public static function generatePurchaseNumber(): string
    {
        $prefix = 'PO';
        $date = now()->format('Ymd');

        $latest = self::where('purchase_number', 'like', "{$prefix}{$date}-%")
            ->latest('id')
            ->first();

        $sequence = $latest ? (int) substr($latest->purchase_number, -4) + 1 : 1;

        return sprintf('%s%s-%04d', $prefix, $date, $sequence);
    }

    /**
     * Relationships
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'transaction_id')
            ->whereHas('transaction', function ($query) {
                $query->where('type', Transaction::TYPE_PURCHASE);
            });
    }

    public function transaction()
    {
        return $this->hasOne(Transaction::class, 'reference_number', 'purchase_number')
            ->where('type', Transaction::TYPE_PURCHASE);
    }

    /**
     * Scopes
     */
    public function scopeStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopePaymentStatus($query, $paymentStatus)
    {
        return $query->where('payment_status', $paymentStatus);
    }

    public function scopeShippingStatus($query, $shippingStatus)
    {
        return $query->where('shipping_status', $shippingStatus);
    }

    public function scopeDateRange($query, $startDate, $endDate = null)
    {
        if (!$endDate) {
            $endDate = now();
        }

        return $query->whereBetween('order_date', [$startDate, $endDate]);
    }

    public function scopeOverdue($query)
    {
        return $query->where(function ($q) {
            $q->where('payment_status', self::PAYMENT_OVERDUE)
                ->orWhere(function ($q2) {
                    $q2->where('payment_status', self::PAYMENT_PENDING)
                        ->whereDate('expected_delivery_date', '<', now());
                });
        });
    }

    public function scopeBySupplier($query, $supplierId)
    {
        return $query->where('supplier_id', $supplierId);
    }

    public function scopeByWarehouse($query, $warehouseId)
    {
        return $query->where('warehouse_id', $warehouseId);
    }

    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('purchase_number', 'like', "%{$searchTerm}%")
                ->orWhere('invoice_number', 'like', "%{$searchTerm}%")
                ->orWhere('reference_number', 'like', "%{$searchTerm}%")
                ->orWhere('tracking_number', 'like', "%{$searchTerm}%")
                ->orWhere('notes', 'like', "%{$searchTerm}%")
                ->orWhereHas('supplier', function ($supplierQuery) use ($searchTerm) {
                    $supplierQuery->where('name', 'like', "%{$searchTerm}%")
                        ->orWhere('code', 'like', "%{$searchTerm}%");
                });
        });
    }

    public function scopeDraft($query)
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeOrdered($query)
    {
        return $query->where('status', self::STATUS_ORDERED);
    }

    public function scopeReceived($query)
    {
        return $query->where('status', self::STATUS_RECEIVED);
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
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_PENDING => 'Menunggu',
            self::STATUS_ORDERED => 'Dipesan',
            self::STATUS_PARTIALLY_RECEIVED => 'Sebagian Diterima',
            self::STATUS_RECEIVED => 'Diterima',
            self::STATUS_CANCELLED => 'Dibatalkan',
            self::STATUS_REJECTED => 'Ditolak',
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
        ];

        return $statuses[$this->payment_status] ?? ucfirst($this->payment_status);
    }

    /**
     * Get shipping status label
     */
    public function getShippingStatusLabelAttribute(): string
    {
        $statuses = [
            self::SHIPPING_PENDING => 'Menunggu',
            self::SHIPPING_PROCESSING => 'Diproses',
            self::SHIPPING_SHIPPED => 'Dikirim',
            self::SHIPPING_DELIVERED => 'Terkirim',
            self::SHIPPING_RETURNED => 'Dikembalikan',
        ];

        return $statuses[$this->shipping_status] ?? ucfirst($this->shipping_status);
    }

    /**
     * Check if purchase is draft
     */
    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    /**
     * Check if purchase is pending
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Check if purchase is ordered
     */
    public function isOrdered(): bool
    {
        return $this->status === self::STATUS_ORDERED;
    }

    /**
     * Check if purchase is received
     */
    public function isReceived(): bool
    {
        return $this->status === self::STATUS_RECEIVED;
    }

    /**
     * Check if purchase is partially received
     */
    public function isPartiallyReceived(): bool
    {
        return $this->status === self::STATUS_PARTIALLY_RECEIVED;
    }

    /**
     * Check if purchase is cancelled
     */
    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /**
     * Check if payment is pending
     */
    public function isPaymentPending(): bool
    {
        return $this->payment_status === self::PAYMENT_PENDING;
    }

    /**
     * Check if payment is paid
     */
    public function isPaymentPaid(): bool
    {
        return $this->payment_status === self::PAYMENT_PAID;
    }

    /**
     * Check if purchase is overdue
     */
    public function isOverdue(): bool
    {
        return $this->payment_status === self::PAYMENT_OVERDUE ||
            ($this->payment_status === self::PAYMENT_PENDING &&
                $this->expected_delivery_date &&
                $this->expected_delivery_date < now());
    }

    /**
     * Check if purchase is delivered
     */
    public function isDelivered(): bool
    {
        return $this->shipping_status === self::SHIPPING_DELIVERED;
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
            if ($this->expected_delivery_date && $this->expected_delivery_date < now()) {
                $this->payment_status = self::PAYMENT_OVERDUE;
            }
        } elseif ($this->paid_amount < $this->total_amount) {
            $this->payment_status = self::PAYMENT_PARTIAL;
        } elseif ($this->paid_amount >= $this->total_amount) {
            $this->payment_status = self::PAYMENT_PAID;
        }
    }

    /**
     * Update shipping status
     */
    public function updateShippingStatus(): void
    {
        if ($this->delivery_date) {
            $this->shipping_status = self::SHIPPING_DELIVERED;
        } elseif ($this->tracking_number) {
            $this->shipping_status = self::SHIPPING_SHIPPED;
        } elseif ($this->isOrdered() || $this->isPartiallyReceived()) {
            $this->shipping_status = self::SHIPPING_PROCESSING;
        } else {
            $this->shipping_status = self::SHIPPING_PENDING;
        }
    }

    /**
     * Update received quantity from items
     */
    public function updateReceivedQuantity(): void
    {
        $totalReceived = $this->items()->sum('received_quantity');
        $totalOrdered = $this->items()->sum('ordered_quantity');

        $this->total_received_quantity = $totalReceived;
        $this->total_ordered_quantity = $totalOrdered;

        // Update status based on received quantity
        if ($totalReceived == 0) {
            $this->status = $this->isOrdered() ? self::STATUS_ORDERED : self::STATUS_PENDING;
        } elseif ($totalReceived > 0 && $totalReceived < $totalOrdered) {
            $this->status = self::STATUS_PARTIALLY_RECEIVED;
        } elseif ($totalReceived >= $totalOrdered) {
            $this->status = self::STATUS_RECEIVED;
        }
    }

    /**
     * Calculate purchase totals
     */
    public function calculateTotals(): void
    {
        $subtotal = $this->items->sum(function ($item) {
            return $item->ordered_quantity * $item->unit_price;
        });

        $this->subtotal = $subtotal;
        $this->total_amount = $subtotal + $this->tax_amount + $this->shipping_cost - $this->discount_amount;
        $this->balance_due = $this->total_amount - $this->paid_amount;

        $this->save();
    }

    /**
     * Approve purchase
     */
    public function approve(User $approver, string $notes = null): bool
    {
        if (!$this->isPending() && !$this->isDraft()) {
            return false;
        }

        $this->update([
            'status' => self::STATUS_ORDERED,
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'notes' => $this->notes . "\n[Disetujui oleh {$approver->name} pada " . now()->format('d/m/Y H:i') . "]" .
                ($notes ? "\nCatatan: {$notes}" : ''),
        ]);

        // Create transaction record
        $this->createTransaction();

        return true;
    }

    /**
     * Create transaction record for this purchase
     */
    public function createTransaction(): Transaction
    {
        $transaction = Transaction::create([
            'transaction_number' => $this->purchase_number,
            'type' => Transaction::TYPE_PURCHASE,
            'status' => Transaction::STATUS_APPROVED,
            'supplier_id' => $this->supplier_id,
            'warehouse_id' => $this->warehouse_id,
            'transaction_date' => $this->order_date,
            'subtotal' => $this->subtotal,
            'tax_amount' => $this->tax_amount,
            'discount_amount' => $this->discount_amount,
            'shipping_cost' => $this->shipping_cost,
            'total_amount' => $this->total_amount,
            'paid_amount' => $this->paid_amount,
            'balance_due' => $this->balance_due,
            'payment_status' => $this->payment_status,
            'invoice_number' => $this->invoice_number,
            'reference_number' => $this->reference_number,
            'notes' => $this->notes,
            'approved_by' => $this->approved_by,
            'approved_at' => $this->approved_at,
            'created_by' => $this->created_by,
        ]);

        // Create transaction items
        foreach ($this->items as $item) {
            TransactionItem::create([
                'transaction_id' => $transaction->id,
                'item_id' => $item->item_id,
                'quantity' => $item->ordered_quantity,
                'unit_price' => $item->unit_price,
                'notes' => $item->notes,
            ]);
        }

        return $transaction;
    }

    /**
     * Receive purchase items
     */
    public function receiveItems(array $receivedItems, User $receiver): bool
    {
        if (!$this->isOrdered() && !$this->isPartiallyReceived()) {
            return false;
        }

        foreach ($receivedItems as $itemId => $receivedData) {
            $item = $this->items()->where('item_id', $itemId)->first();
            if ($item) {
                $receivedQuantity = $receivedData['quantity'] ?? 0;
                $receivedBatch = $receivedData['batch_number'] ?? null;
                $receivedSerial = $receivedData['serial_numbers'] ?? null;

                $item->receive($receivedQuantity, $receivedBatch, $receivedSerial);
            }
        }

        // Update purchase status and received info
        $this->update([
            'received_by' => $receiver->id,
            'received_at' => now(),
            'delivery_date' => now(),
            'notes' => $this->notes . "\n[Diterima oleh {$receiver->name} pada " . now()->format('d/m/Y H:i') . "]",
        ]);

        // Update totals
        $this->updateReceivedQuantity();

        // Update transaction if exists
        if ($this->transaction) {
            $this->transaction->processItems();
        }

        return true;
    }

    /**
     * Cancel purchase
     */
    public function cancel(string $reason = null): bool
    {
        if ($this->isReceived() || $this->isCancelled()) {
            return false;
        }

        $this->update([
            'status' => self::STATUS_CANCELLED,
            'notes' => $this->notes . "\n[Dibatalkan: " . ($reason ?? 'Tidak ada alasan') . "]",
        ]);

        // Cancel transaction if exists
        if ($this->transaction && $this->transaction->isApproved()) {
            $this->transaction->cancel($reason);
        }

        return true;
    }

    /**
     * Add payment
     */
    public function addPayment(float $amount, string $method, array $data = []): Payment
    {
        $payment = Payment::create(array_merge([
            'transaction_id' => $this->transaction ? $this->transaction->id : null,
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
        $this->save();

        // Update transaction if exists
        if ($this->transaction) {
            $this->transaction->paid_amount += $amount;
            $this->transaction->updatePaymentStatus();
            $this->transaction->save();
        }

        return $payment;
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
     * Get receipt rate percentage
     */
    public function getReceiptRateAttribute(): float
    {
        if ($this->total_ordered_quantity == 0) {
            return 0;
        }

        return ($this->total_received_quantity / $this->total_ordered_quantity) * 100;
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
            return asset('storage/purchases/' . $attachment);
        }, $this->attachments);
    }

    /**
     * Get purchase summary
     */
    public function getSummaryAttribute(): string
    {
        return sprintf(
            '%s - %s - %s item(s) - Total: %s',
            $this->purchase_number,
            $this->supplier->name,
            $this->items->count(),
            'Rp ' . number_format($this->total_amount, 0, ',', '.')
        );
    }

    /**
     * Get statistics for dashboard
     */
    public static function getStatistics($startDate = null, $endDate = null): array
    {
        $query = self::whereNotIn('status', [self::STATUS_DRAFT, self::STATUS_CANCELLED, self::STATUS_REJECTED]);

        if ($startDate && $endDate) {
            $query->dateRange($startDate, $endDate);
        }

        $totalPurchases = $query->count();
        $totalAmount = $query->sum('total_amount');
        $totalPaid = $query->sum('paid_amount');
        $totalDue = $totalAmount - $totalPaid;

        $draftPurchases = self::draft()->count();
        $pendingPurchases = self::pending()->count();
        $orderedPurchases = self::ordered()->count();
        $receivedPurchases = self::received()->count();
        $overduePurchases = self::overdue()->count();

        // Average receipt rate
        $averageReceiptRate = self::where('total_ordered_quantity', '>', 0)
            ->avg(DB::raw('(total_received_quantity / total_ordered_quantity) * 100'));

        // Recent purchases
        $recentPurchases = self::with(['supplier', 'warehouse'])
            ->latest()
            ->limit(10)
            ->get();

        // Top suppliers by purchase amount
        $topSuppliers = DB::table('purchases')
            ->select('supplier_id', DB::raw('COUNT(*) as purchase_count'), DB::raw('SUM(total_amount) as total_spent'))
            ->whereNotIn('status', [self::STATUS_DRAFT, self::STATUS_CANCELLED, self::STATUS_REJECTED])
            ->groupBy('supplier_id')
            ->orderByDesc('total_spent')
            ->limit(5)
            ->get()
            ->map(function ($row) {
                $supplier = Supplier::find($row->supplier_id);
                return [
                    'supplier' => $supplier,
                    'purchase_count' => $row->purchase_count,
                    'total_spent' => $row->total_spent,
                ];
            });

        return [
            'total_purchases' => $totalPurchases,
            'total_amount' => $totalAmount,
            'total_paid' => $totalPaid,
            'total_due' => $totalDue,
            'draft_purchases' => $draftPurchases,
            'pending_purchases' => $pendingPurchases,
            'ordered_purchases' => $orderedPurchases,
            'received_purchases' => $receivedPurchases,
            'overdue_purchases' => $overduePurchases,
            'average_receipt_rate' => round($averageReceiptRate, 2),
            'recent_purchases' => $recentPurchases,
            'top_suppliers' => $topSuppliers,
            'payment_rate' => $totalAmount > 0 ? round(($totalPaid / $totalAmount) * 100, 2) : 0,
        ];
    }
}
