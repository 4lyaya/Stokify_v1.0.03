<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class History extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'item_id',
        'user_id',
        'reference_number',
        'type',
        'quantity_before',
        'quantity_after',
        'quantity_change',
        'value_before',
        'value_after',
        'unit_price',
        'total_value',
        'related_id',
        'related_type',
        'source_location_id',
        'destination_location_id',
        'status',
        'notes',
        'metadata',
        'effective_date',
        'document_number',
        'document_reference',
        'approved_by',
        'approved_at',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'quantity_before' => 'integer',
        'quantity_after' => 'integer',
        'quantity_change' => 'integer',
        'value_before' => 'decimal:2',
        'value_after' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'total_value' => 'decimal:2',
        'metadata' => 'array',
        'effective_date' => 'date',
        'approved_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Type constants
     */
    public const TYPE_STOCK_IN = 'stock_in';
    public const TYPE_STOCK_OUT = 'stock_out';
    public const TYPE_ADJUSTMENT = 'adjustment';
    public const TYPE_TRANSFER = 'transfer';
    public const TYPE_RETURN = 'return';
    public const TYPE_DAMAGE = 'damage';
    public const TYPE_EXPIRED = 'expired';
    public const TYPE_AUDIT = 'audit';
    public const TYPE_INITIAL = 'initial';
    public const TYPE_CORRECTION = 'correction';

    /**
     * Status constants
     */
    public const STATUS_PENDING = 'pending';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REJECTED = 'rejected';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($history) {
            // Generate reference number if not provided
            if (empty($history->reference_number)) {
                $history->reference_number = self::generateReferenceNumber($history->type);
            }

            // Calculate quantity change
            $history->quantity_change = $history->quantity_after - $history->quantity_before;

            // Calculate total value if unit price is provided
            if (!is_null($history->unit_price) && !is_null($history->quantity_change)) {
                $history->total_value = abs($history->quantity_change) * $history->unit_price;
            }
        });

        static::created(function ($history) {
            // Update item stock if history is completed
            if ($history->status === self::STATUS_COMPLETED) {
                $history->updateItemStock();
            }

            // Log activity
            AuditLog::logModelChange('create', $history, [], $history->toArray(), 'History created');
        });

        static::updated(function ($history) {
            // Update item stock if status changed to completed
            $originalStatus = $history->getOriginal('status');
            if ($originalStatus !== $history->status && $history->status === self::STATUS_COMPLETED) {
                $history->updateItemStock();
            }

            // Log activity
            $oldData = $history->getOriginal();
            $newData = $history->toArray();
            AuditLog::logModelChange('update', $history, $oldData, $newData, 'History updated');
        });

        static::deleted(function ($history) {
            // Log activity
            AuditLog::logModelChange('delete', $history, $history->toArray(), [], 'History deleted');
        });
    }

    /**
     * Generate unique reference number based on type
     */
    public static function generateReferenceNumber(string $type): string
    {
        $prefixes = [
            self::TYPE_STOCK_IN => 'IN',
            self::TYPE_STOCK_OUT => 'OUT',
            self::TYPE_ADJUSTMENT => 'ADJ',
            self::TYPE_TRANSFER => 'TRF',
            self::TYPE_RETURN => 'RET',
            self::TYPE_DAMAGE => 'DMG',
            self::TYPE_EXPIRED => 'EXP',
            self::TYPE_AUDIT => 'AUD',
            self::TYPE_INITIAL => 'INI',
            self::TYPE_CORRECTION => 'COR',
        ];

        $prefix = $prefixes[$type] ?? 'HIS';
        $date = now()->format('Ymd');

        $latest = self::where('reference_number', 'like', "{$prefix}{$date}-%")
            ->latest('id')
            ->first();

        $sequence = $latest ? (int) substr($latest->reference_number, -4) + 1 : 1;

        return sprintf('%s%s-%04d', $prefix, $date, $sequence);
    }

    /**
     * Relationships
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sourceLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'source_location_id');
    }

    public function destinationLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_location_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function related(): MorphTo
    {
        return $this->morphTo();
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

    public function scopeCompleted($query)
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeByItem($query, $itemId)
    {
        return $query->where('item_id', $itemId);
    }

    public function scopeByUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeDateRange($query, $startDate, $endDate = null)
    {
        if (!$endDate) {
            $endDate = now();
        }

        return $query->whereBetween('effective_date', [$startDate, $endDate]);
    }

    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('reference_number', 'like', "%{$searchTerm}%")
                ->orWhere('document_number', 'like', "%{$searchTerm}%")
                ->orWhere('notes', 'like', "%{$searchTerm}%")
                ->orWhereHas('item', function ($itemQuery) use ($searchTerm) {
                    $itemQuery->where('name', 'like', "%{$searchTerm}%")
                        ->orWhere('code', 'like', "%{$searchTerm}%");
                })
                ->orWhereHas('user', function ($userQuery) use ($searchTerm) {
                    $userQuery->where('name', 'like', "%{$searchTerm}%");
                });
        });
    }

    public function scopeStockIn($query)
    {
        return $query->where('type', self::TYPE_STOCK_IN);
    }

    public function scopeStockOut($query)
    {
        return $query->where('type', self::TYPE_STOCK_OUT);
    }

    public function scopeAdjustments($query)
    {
        return $query->where('type', self::TYPE_ADJUSTMENT);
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
            self::TYPE_STOCK_IN => 'Stok Masuk',
            self::TYPE_STOCK_OUT => 'Stok Keluar',
            self::TYPE_ADJUSTMENT => 'Penyesuaian',
            self::TYPE_TRANSFER => 'Transfer',
            self::TYPE_RETURN => 'Retur',
            self::TYPE_DAMAGE => 'Kerusakan',
            self::TYPE_EXPIRED => 'Kadaluarsa',
            self::TYPE_AUDIT => 'Audit',
            self::TYPE_INITIAL => 'Stok Awal',
            self::TYPE_CORRECTION => 'Koreksi',
        ];

        return $types[$this->type] ?? ucfirst(str_replace('_', ' ', $this->type));
    }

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
        ];

        return $statuses[$this->status] ?? ucfirst($this->status);
    }

    /**
     * Check if history is stock in
     */
    public function isStockIn(): bool
    {
        return $this->type === self::TYPE_STOCK_IN;
    }

    /**
     * Check if history is stock out
     */
    public function isStockOut(): bool
    {
        return $this->type === self::TYPE_STOCK_OUT;
    }

    /**
     * Check if history increases stock
     */
    public function increasesStock(): bool
    {
        return $this->quantity_change > 0;
    }

    /**
     * Check if history decreases stock
     */
    public function decreasesStock(): bool
    {
        return $this->quantity_change < 0;
    }

    /**
     * Check if history is completed
     */
    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    /**
     * Check if history is pending
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Get quantity change with sign
     */
    public function getQuantityChangeWithSignAttribute(): string
    {
        $sign = $this->quantity_change >= 0 ? '+' : '';
        return $sign . $this->quantity_change;
    }

    /**
     * Get total value formatted
     */
    public function getTotalValueFormattedAttribute(): string
    {
        return 'Rp ' . number_format($this->total_value ?? 0, 0, ',', '.');
    }

    /**
     * Get description based on type
     */
    public function getDescriptionAttribute(): string
    {
        $descriptions = [
            self::TYPE_STOCK_IN => 'Stok masuk',
            self::TYPE_STOCK_OUT => 'Stok keluar',
            self::TYPE_ADJUSTMENT => 'Penyesuaian stok',
            self::TYPE_TRANSFER => 'Transfer stok',
            self::TYPE_RETURN => 'Retur barang',
            self::TYPE_DAMAGE => 'Barang rusak',
            self::TYPE_EXPIRED => 'Barang kadaluarsa',
            self::TYPE_AUDIT => 'Audit stok',
            self::TYPE_INITIAL => 'Stok awal',
            self::TYPE_CORRECTION => 'Koreksi data',
        ];

        $base = $descriptions[$this->type] ?? 'Transaksi';

        if ($this->notes) {
            return $base . ': ' . $this->notes;
        }

        return $base;
    }

    /**
     * Update item stock based on history
     */
    public function updateItemStock(): bool
    {
        if (!$this->item || !$this->isCompleted()) {
            return false;
        }

        $item = $this->item;
        $item->stock_quantity = $this->quantity_after;

        // Update value if provided
        if (!is_null($this->value_after)) {
            $item->stock_value = $this->value_after;
        }

        $item->save();

        return true;
    }

    /**
     * Complete the history
     */
    public function complete(User $approver = null): bool
    {
        $this->update([
            'status' => self::STATUS_COMPLETED,
            'approved_by' => $approver ? $approver->id : auth()->id(),
            'approved_at' => now(),
        ]);

        // Update item stock
        $this->updateItemStock();

        return true;
    }

    /**
     * Cancel the history
     */
    public function cancel(string $reason = null): bool
    {
        $this->update([
            'status' => self::STATUS_CANCELLED,
            'notes' => $this->notes . "\n[Dibatalkan: " . ($reason ?? 'Tidak ada alasan') . "]",
        ]);

        return true;
    }

    /**
     * Reject the history
     */
    public function reject(string $reason): bool
    {
        $this->update([
            'status' => self::STATUS_REJECTED,
            'notes' => $this->notes . "\n[Ditolak: " . $reason . "]",
        ]);

        return true;
    }

    /**
     * Create a stock in history
     */
    public static function createStockIn(array $data, User $user, $related = null): self
    {
        $item = Item::findOrFail($data['item_id']);

        $historyData = [
            'item_id' => $item->id,
            'user_id' => $user->id,
            'type' => self::TYPE_STOCK_IN,
            'quantity_before' => $item->stock_quantity,
            'quantity_after' => $item->stock_quantity + $data['quantity'],
            'unit_price' => $data['unit_price'] ?? $item->unit_price,
            'value_before' => $item->stock_value,
            'value_after' => $item->stock_value + (($data['unit_price'] ?? $item->unit_price) * $data['quantity']),
            'status' => $user->canManageInventory() ? self::STATUS_COMPLETED : self::STATUS_PENDING,
            'notes' => $data['notes'] ?? null,
            'effective_date' => $data['effective_date'] ?? now(),
            'document_number' => $data['document_number'] ?? null,
            'document_reference' => $data['document_reference'] ?? null,
            'source_location_id' => $data['source_location_id'] ?? null,
            'destination_location_id' => $data['destination_location_id'] ?? null,
        ];

        if ($related) {
            $historyData['related_id'] = $related->id;
            $historyData['related_type'] = get_class($related);
        }

        $history = self::create($historyData);

        // If immediately completed, update item stock
        if ($history->isCompleted()) {
            $history->updateItemStock();
        }

        return $history;
    }

    /**
     * Create a stock out history
     */
    public static function createStockOut(array $data, User $user, $related = null): self
    {
        $item = Item::findOrFail($data['item_id']);

        if ($item->stock_quantity < $data['quantity']) {
            throw new \Exception('Stok tidak mencukupi');
        }

        $historyData = [
            'item_id' => $item->id,
            'user_id' => $user->id,
            'type' => self::TYPE_STOCK_OUT,
            'quantity_before' => $item->stock_quantity,
            'quantity_after' => $item->stock_quantity - $data['quantity'],
            'unit_price' => $data['unit_price'] ?? $item->unit_price,
            'value_before' => $item->stock_value,
            'value_after' => $item->stock_value - (($data['unit_price'] ?? $item->unit_price) * $data['quantity']),
            'status' => $user->canManageInventory() ? self::STATUS_COMPLETED : self::STATUS_PENDING,
            'notes' => $data['notes'] ?? null,
            'effective_date' => $data['effective_date'] ?? now(),
            'document_number' => $data['document_number'] ?? null,
            'document_reference' => $data['document_reference'] ?? null,
            'source_location_id' => $data['source_location_id'] ?? null,
            'destination_location_id' => $data['destination_location_id'] ?? null,
        ];

        if ($related) {
            $historyData['related_id'] = $related->id;
            $historyData['related_type'] = get_class($related);
        }

        $history = self::create($historyData);

        // If immediately completed, update item stock
        if ($history->isCompleted()) {
            $history->updateItemStock();
        }

        return $history;
    }

    /**
     * Create an adjustment history
     */
    public static function createAdjustment(array $data, User $user): self
    {
        $item = Item::findOrFail($data['item_id']);

        $historyData = [
            'item_id' => $item->id,
            'user_id' => $user->id,
            'type' => self::TYPE_ADJUSTMENT,
            'quantity_before' => $item->stock_quantity,
            'quantity_after' => $data['quantity_after'],
            'unit_price' => $data['unit_price'] ?? $item->unit_price,
            'value_before' => $item->stock_value,
            'value_after' => $data['value_after'] ?? null,
            'status' => $user->canManageInventory() ? self::STATUS_COMPLETED : self::STATUS_PENDING,
            'notes' => $data['notes'] ?? null,
            'effective_date' => $data['effective_date'] ?? now(),
            'metadata' => $data['metadata'] ?? null,
        ];

        $history = self::create($historyData);

        // If immediately completed, update item stock
        if ($history->isCompleted()) {
            $history->updateItemStock();
        }

        return $history;
    }

    /**
     * Get statistics for dashboard
     */
    public static function getStatistics($startDate = null, $endDate = null): array
    {
        $query = self::completed();

        if ($startDate && $endDate) {
            $query->dateRange($startDate, $endDate);
        }

        $total = $query->count();
        $stockIn = $query->clone()->stockIn()->count();
        $stockOut = $query->clone()->stockOut()->count();
        $adjustments = $query->clone()->adjustments()->count();

        $totalQuantityIn = $query->clone()->stockIn()->sum('quantity_change');
        $totalQuantityOut = abs($query->clone()->stockOut()->sum('quantity_change'));
        $totalValueIn = $query->clone()->stockIn()->sum('total_value');
        $totalValueOut = $query->clone()->stockOut()->sum('total_value');

        // Get recent activities
        $recentActivities = self::with(['item', 'user'])
            ->latest()
            ->limit(10)
            ->get();

        // Get top items by movement
        $topItems = DB::table('histories')
            ->select('item_id', DB::raw('SUM(ABS(quantity_change)) as total_movement'))
            ->where('status', self::STATUS_COMPLETED)
            ->groupBy('item_id')
            ->orderByDesc('total_movement')
            ->limit(10)
            ->get()
            ->map(function ($row) {
                $item = Item::find($row->item_id);
                return [
                    'item' => $item,
                    'total_movement' => $row->total_movement,
                ];
            });

        return [
            'total_transactions' => $total,
            'stock_in_count' => $stockIn,
            'stock_out_count' => $stockOut,
            'adjustments_count' => $adjustments,
            'total_quantity_in' => $totalQuantityIn,
            'total_quantity_out' => $totalQuantityOut,
            'total_value_in' => $totalValueIn,
            'total_value_out' => $totalValueOut,
            'net_quantity_change' => $totalQuantityIn - $totalQuantityOut,
            'net_value_change' => $totalValueIn - $totalValueOut,
            'recent_activities' => $recentActivities,
            'top_items' => $topItems,
        ];
    }
}
