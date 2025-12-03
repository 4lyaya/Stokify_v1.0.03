<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PurchaseItem extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'purchase_id',
        'item_id',
        'quantity',
        'unit_price',
        'discount_percentage',
        'discount_amount',
        'tax_percentage',
        'tax_amount',
        'subtotal',
        'total',
        'expected_delivery_date',
        'actual_delivery_date',
        'status',
        'received_quantity',
        'returned_quantity',
        'notes',
        'specifications',
        'batch_number',
        'expiry_date',
        'location_id',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_percentage' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'total' => 'decimal:2',
        'received_quantity' => 'decimal:2',
        'returned_quantity' => 'decimal:2',
        'expected_delivery_date' => 'date',
        'actual_delivery_date' => 'date',
        'expiry_date' => 'date',
        'specifications' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Status constants
     */
    public const STATUS_PENDING = 'pending';
    public const STATUS_ORDERED = 'ordered';
    public const STATUS_PARTIALLY_RECEIVED = 'partially_received';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_RETURNED = 'returned';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($purchaseItem) {
            $purchaseItem->calculateTotals();
        });

        static::updating(function ($purchaseItem) {
            $purchaseItem->calculateTotals();

            // Update status based on received quantity
            $purchaseItem->updateStatus();
        });

        static::created(function ($purchaseItem) {
            // Log activity
            AuditLog::logModelChange('create', $purchaseItem, [], $purchaseItem->toArray(), 'Purchase item created');
        });

        static::updated(function ($purchaseItem) {
            // Log activity
            $oldData = $purchaseItem->getOriginal();
            $newData = $purchaseItem->toArray();
            AuditLog::logModelChange('update', $purchaseItem, $oldData, $newData, 'Purchase item updated');
        });

        static::deleted(function ($purchaseItem) {
            // Log activity
            AuditLog::logModelChange('delete', $purchaseItem, $purchaseItem->toArray(), [], 'Purchase item deleted');
        });
    }

    /**
     * Relationships
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BatchNumber::class, 'batch_number', 'batch_number');
    }

    /**
     * Scopes
     */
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

    public function scopePartiallyReceived($query)
    {
        return $query->where('status', self::STATUS_PARTIALLY_RECEIVED);
    }

    public function scopeOverdue($query)
    {
        return $query->whereIn('status', [self::STATUS_ORDERED, self::STATUS_PARTIALLY_RECEIVED])
            ->where('expected_delivery_date', '<', now());
    }

    public function scopeExpiringSoon($query, $days = 30)
    {
        return $query->whereNotNull('expiry_date')
            ->where('expiry_date', '>', now())
            ->where('expiry_date', '<=', now()->addDays($days));
    }

    public function scopeByPurchase($query, $purchaseId)
    {
        return $query->where('purchase_id', $purchaseId);
    }

    public function scopeByItem($query, $itemId)
    {
        return $query->where('item_id', $itemId);
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Helper Methods
     */

    /**
     * Calculate item totals
     */
    public function calculateTotals(): void
    {
        // Calculate subtotal
        $this->subtotal = $this->quantity * $this->unit_price;

        // Calculate discount
        if ($this->discount_percentage > 0) {
            $this->discount_amount = $this->subtotal * ($this->discount_percentage / 100);
        }

        // Calculate tax
        $taxableAmount = $this->subtotal - $this->discount_amount;
        if ($this->tax_percentage > 0) {
            $this->tax_amount = $taxableAmount * ($this->tax_percentage / 100);
        }

        // Calculate total
        $this->total = $taxableAmount + $this->tax_amount;
    }

    /**
     * Update status based on received quantity
     */
    public function updateStatus(): void
    {
        if ($this->status === self::STATUS_CANCELLED || $this->status === self::STATUS_RETURNED) {
            return;
        }

        $remainingQuantity = $this->quantity - $this->received_quantity - $this->returned_quantity;

        if ($this->received_quantity == 0) {
            $this->status = self::STATUS_ORDERED;
        } elseif ($this->received_quantity >= $this->quantity) {
            $this->status = self::STATUS_RECEIVED;
        } elseif ($this->received_quantity > 0 && $remainingQuantity > 0) {
            $this->status = self::STATUS_PARTIALLY_RECEIVED;
        }
    }

    /**
     * Get status label
     */
    public function getStatusLabelAttribute(): string
    {
        $statuses = [
            self::STATUS_PENDING => 'Menunggu',
            self::STATUS_ORDERED => 'Dipesan',
            self::STATUS_PARTIALLY_RECEIVED => 'Sebagian Diterima',
            self::STATUS_RECEIVED => 'Diterima',
            self::STATUS_CANCELLED => 'Dibatalkan',
            self::STATUS_RETURNED => 'Dikembalikan',
        ];

        return $statuses[$this->status] ?? ucfirst($this->status);
    }

    /**
     * Check if item is pending
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Check if item is ordered
     */
    public function isOrdered(): bool
    {
        return $this->status === self::STATUS_ORDERED;
    }

    /**
     * Check if item is received
     */
    public function isReceived(): bool
    {
        return $this->status === self::STATUS_RECEIVED;
    }

    /**
     * Check if item is partially received
     */
    public function isPartiallyReceived(): bool
    {
        return $this->status === self::STATUS_PARTIALLY_RECEIVED;
    }

    /**
     * Check if item is cancelled
     */
    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /**
     * Check if item is returned
     */
    public function isReturned(): bool
    {
        return $this->status === self::STATUS_RETURNED;
    }

    /**
     * Check if delivery is overdue
     */
    public function isOverdue(): bool
    {
        if (!$this->expected_delivery_date) {
            return false;
        }

        return in_array($this->status, [self::STATUS_ORDERED, self::STATUS_PARTIALLY_RECEIVED]) &&
            now()->gt($this->expected_delivery_date);
    }

    /**
     * Check if item is expiring soon
     */
    public function isExpiringSoon($days = 30): bool
    {
        if (!$this->expiry_date) {
            return false;
        }

        return $this->expiry_date->gt(now()) &&
            $this->expiry_date->lte(now()->addDays($days));
    }

    /**
     * Get remaining quantity to receive
     */
    public function getRemainingQuantityAttribute(): float
    {
        return $this->quantity - $this->received_quantity - $this->returned_quantity;
    }

    /**
     * Get received percentage
     */
    public function getReceivedPercentageAttribute(): float
    {
        if ($this->quantity == 0) {
            return 0;
        }

        return ($this->received_quantity / $this->quantity) * 100;
    }

    /**
     * Get returned percentage
     */
    public function getReturnedPercentageAttribute(): float
    {
        if ($this->quantity == 0) {
            return 0;
        }

        return ($this->returned_quantity / $this->quantity) * 100;
    }

    /**
     * Get formatted amounts
     */
    public function getFormattedAmountsAttribute(): array
    {
        return [
            'unit_price' => 'Rp ' . number_format($this->unit_price, 0, ',', '.'),
            'subtotal' => 'Rp ' . number_format($this->subtotal, 0, ',', '.'),
            'discount_amount' => 'Rp ' . number_format($this->discount_amount, 0, ',', '.'),
            'tax_amount' => 'Rp ' . number_format($this->tax_amount, 0, ',', '.'),
            'total' => 'Rp ' . number_format($this->total, 0, ',', '.'),
        ];
    }

    /**
     * Receive quantity
     */
    public function receiveQuantity(float $quantity, $batchNumber = null, $expiryDate = null, $locationId = null): bool
    {
        if ($quantity <= 0 || $quantity > $this->remaining_quantity) {
            return false;
        }

        $this->received_quantity += $quantity;

        // Update batch number if provided
        if ($batchNumber) {
            $this->batch_number = $batchNumber;
        }

        // Update expiry date if provided
        if ($expiryDate) {
            $this->expiry_date = $expiryDate;
        }

        // Update location if provided
        if ($locationId) {
            $this->location_id = $locationId;
        }

        // Update status
        $this->updateStatus();
        $this->save();

        // Create history record
        if (class_exists('App\Models\PurchaseItemHistory')) {
            PurchaseItemHistory::create([
                'purchase_item_id' => $this->id,
                'action' => 'received',
                'quantity' => $quantity,
                'notes' => 'Menerima barang dari pembelian',
                'created_by' => auth()->id(),
            ]);
        }

        // Update item stock
        $this->item->increaseStock($quantity, [
            'unit_price' => $this->unit_price,
            'purchase_price' => $this->unit_price,
        ]);

        // Create batch number if provided
        if ($batchNumber && class_exists('App\Models\BatchNumber')) {
            BatchNumber::updateOrCreate(
                [
                    'item_id' => $this->item_id,
                    'batch_number' => $batchNumber,
                    'location_id' => $locationId,
                ],
                [
                    'quantity' => DB::raw("quantity + $quantity"),
                    'available_quantity' => DB::raw("available_quantity + $quantity"),
                    'expiry_date' => $expiryDate,
                    'status' => BatchNumber::STATUS_ACTIVE,
                    'supplier_id' => $this->purchase->supplier_id,
                ]
            );
        }

        return true;
    }

    /**
     * Return quantity
     */
    public function returnQuantity(float $quantity, string $reason = null): bool
    {
        if ($quantity <= 0 || $quantity > $this->received_quantity) {
            return false;
        }

        $this->returned_quantity += $quantity;
        $this->updateStatus();
        $this->save();

        // Create history record
        if (class_exists('App\Models\PurchaseItemHistory')) {
            PurchaseItemHistory::create([
                'purchase_item_id' => $this->id,
                'action' => 'returned',
                'quantity' => $quantity,
                'notes' => 'Mengembalikan barang ke supplier' . ($reason ? ': ' . $reason : ''),
                'created_by' => auth()->id(),
            ]);
        }

        // Update item stock
        $this->item->decreaseStock($quantity);

        return true;
    }

    /**
     * Cancel item
     */
    public function cancel(string $reason = null): bool
    {
        if ($this->isCancelled() || $this->isReceived()) {
            return false;
        }

        $this->status = self::STATUS_CANCELLED;
        $this->save();

        // Create history record
        if (class_exists('App\Models\PurchaseItemHistory')) {
            PurchaseItemHistory::create([
                'purchase_item_id' => $this->id,
                'action' => 'cancelled',
                'quantity' => $this->quantity,
                'notes' => 'Dibatalkan' . ($reason ? ': ' . $reason : ''),
                'created_by' => auth()->id(),
            ]);
        }

        return true;
    }

    /**
     * Get specifications array
     */
    public function getSpecificationsArray(): array
    {
        if (empty($this->specifications)) {
            return [];
        }

        return is_array($this->specifications) ? $this->specifications : json_decode($this->specifications, true);
    }

    /**
     * Get item summary
     */
    public function getSummaryAttribute(): string
    {
        return sprintf(
            '%s - %s x %s = %s (Status: %s)',
            $this->item->name,
            $this->quantity,
            'Rp ' . number_format($this->unit_price, 0, ',', '.'),
            'Rp ' . number_format($this->total, 0, ',', '.'),
            $this->status_label
        );
    }

    /**
     * Get delivery status
     */
    public function getDeliveryStatusAttribute(): string
    {
        if ($this->isReceived()) {
            return 'Terkirim';
        }

        if ($this->isPartiallyReceived()) {
            return 'Sebagian Terkirim';
        }

        if ($this->isOverdue()) {
            $daysLate = now()->diffInDays($this->expected_delivery_date);
            return "Terlambat {$daysLate} hari";
        }

        if ($this->expected_delivery_date) {
            $daysRemaining = now()->diffInDays($this->expected_delivery_date, false);

            if ($daysRemaining > 0) {
                return "{$daysRemaining} hari lagi";
            } elseif ($daysRemaining == 0) {
                return 'Hari ini';
            }
        }

        return 'Menunggu';
    }

    /**
     * Get statistics for dashboard
     */
    public static function getStatistics($startDate = null, $endDate = null): array
    {
        $query = self::query();

        if ($startDate && $endDate) {
            $query->whereBetween('created_at', [$startDate, $endDate]);
        }

        $totalItems = $query->count();
        $pendingItems = $query->clone()->pending()->count();
        $orderedItems = $query->clone()->ordered()->count();
        $receivedItems = $query->clone()->received()->count();
        $partiallyReceivedItems = $query->clone()->partiallyReceived()->count();
        $cancelledItems = $query->clone()->where('status', self::STATUS_CANCELLED)->count();
        $returnedItems = $query->clone()->where('status', self::STATUS_RETURNED)->count();

        $totalQuantity = $query->clone()->sum('quantity');
        $totalValue = $query->clone()->sum('total');
        $receivedQuantity = $query->clone()->sum('received_quantity');
        $returnedQuantity = $query->clone()->sum('returned_quantity');

        // Overdue items
        $overdueItems = $query->clone()->overdue()->count();
        $overdueValue = $query->clone()->overdue()->sum('total');

        // Expiring soon items
        $expiringSoonItems = $query->clone()->expiringSoon()->count();
        $expiringSoonQuantity = $query->clone()->expiringSoon()->sum('received_quantity');

        return [
            'total_items' => $totalItems,
            'pending_items' => $pendingItems,
            'ordered_items' => $orderedItems,
            'received_items' => $receivedItems,
            'partially_received_items' => $partiallyReceivedItems,
            'cancelled_items' => $cancelledItems,
            'returned_items' => $returnedItems,
            'total_quantity' => $totalQuantity,
            'total_value' => $totalValue,
            'received_quantity' => $receivedQuantity,
            'returned_quantity' => $returnedQuantity,
            'overdue_items' => $overdueItems,
            'overdue_value' => $overdueValue,
            'expiring_soon_items' => $expiringSoonItems,
            'expiring_soon_quantity' => $expiringSoonQuantity,
            'fulfillment_rate' => $totalQuantity > 0 ? round(($received_quantity / $totalQuantity) * 100, 2) : 0,
            'return_rate' => $received_quantity > 0 ? round(($returned_quantity / $received_quantity) * 100, 2) : 0,
        ];
    }
}
