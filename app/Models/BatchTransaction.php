<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class BatchTransaction extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'batch_number_id',
        'transaction_id',
        'related_batch_id',
        'type',
        'quantity',
        'quantity_before',
        'quantity_after',
        'notes',
        'created_by',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'quantity' => 'decimal:2',
        'quantity_before' => 'decimal:2',
        'quantity_after' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Type constants
     */
    public const TYPE_ADDITION = 'addition';
    public const TYPE_CONSUMPTION = 'consumption';
    public const TYPE_TRANSFER_IN = 'transfer_in';
    public const TYPE_TRANSFER_OUT = 'transfer_out';
    public const TYPE_ADJUSTMENT = 'adjustment';
    public const TYPE_EXPIRY = 'expiry';
    public const TYPE_DAMAGE = 'damage';
    public const TYPE_RETURN = 'return';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($batchTransaction) {
            // Set created_by if not set
            if (empty($batchTransaction->created_by) && auth()->check()) {
                $batchTransaction->created_by = auth()->id();
            }
        });

        static::created(function ($batchTransaction) {
            // Log activity
            AuditLog::logModelChange('create', $batchTransaction, [], $batchTransaction->toArray(), 'Batch transaction created');

            // Update batch number quantities
            $batchTransaction->updateBatchQuantities();
        });

        static::updated(function ($batchTransaction) {
            // Log activity
            $oldData = $batchTransaction->getOriginal();
            $newData = $batchTransaction->toArray();
            AuditLog::logModelChange('update', $batchTransaction, $oldData, $newData, 'Batch transaction updated');
        });

        static::deleted(function ($batchTransaction) {
            // Log activity
            AuditLog::logModelChange('delete', $batchTransaction, $batchTransaction->toArray(), [], 'Batch transaction deleted');

            // Reverse batch number quantities
            $batchTransaction->reverseBatchQuantities();
        });
    }

    /**
     * Relationships
     */
    public function batchNumber(): BelongsTo
    {
        return $this->belongsTo(BatchNumber::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function relatedBatch(): BelongsTo
    {
        return $this->belongsTo(BatchNumber::class, 'related_batch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Scopes
     */
    public function scopeType($query, $type)
    {
        return $query->where('type', $type);
    }

    public function scopeByBatch($query, $batchNumberId)
    {
        return $query->where('batch_number_id', $batchNumberId);
    }

    public function scopeByTransaction($query, $transactionId)
    {
        return $query->where('transaction_id', $transactionId);
    }

    public function scopeDateRange($query, $startDate, $endDate = null)
    {
        if (!$endDate) {
            $endDate = now();
        }

        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    public function scopeAdditions($query)
    {
        return $query->where('type', self::TYPE_ADDITION);
    }

    public function scopeConsumptions($query)
    {
        return $query->where('type', self::TYPE_CONSUMPTION);
    }

    public function scopeTransfers($query)
    {
        return $query->whereIn('type', [self::TYPE_TRANSFER_IN, self::TYPE_TRANSFER_OUT]);
    }

    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('notes', 'like', "%{$searchTerm}%")
                ->orWhereHas('batchNumber', function ($batchQuery) use ($searchTerm) {
                    $batchQuery->where('batch_number', 'like', "%{$searchTerm}%")
                        ->orWhereHas('item', function ($itemQuery) use ($searchTerm) {
                            $itemQuery->where('name', 'like', "%{$searchTerm}%")
                                ->orWhere('code', 'like', "%{$searchTerm}%");
                        });
                });
        });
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
            self::TYPE_ADDITION => 'Penambahan',
            self::TYPE_CONSUMPTION => 'Penggunaan',
            self::TYPE_TRANSFER_IN => 'Transfer Masuk',
            self::TYPE_TRANSFER_OUT => 'Transfer Keluar',
            self::TYPE_ADJUSTMENT => 'Penyesuaian',
            self::TYPE_EXPIRY => 'Kadaluarsa',
            self::TYPE_DAMAGE => 'Kerusakan',
            self::TYPE_RETURN => 'Retur',
        ];

        return $types[$this->type] ?? ucfirst(str_replace('_', ' ', $this->type));
    }

    /**
     * Get quantity change with sign
     */
    public function getQuantityChangeAttribute(): float
    {
        return $this->quantity_after - $this->quantity_before;
    }

    /**
     * Get quantity change with sign as string
     */
    public function getQuantityChangeWithSignAttribute(): string
    {
        $change = $this->quantity_change;
        $sign = $change >= 0 ? '+' : '';
        return $sign . $change;
    }

    /**
     * Check if transaction increases quantity
     */
    public function increasesQuantity(): bool
    {
        return in_array($this->type, [
            self::TYPE_ADDITION,
            self::TYPE_TRANSFER_IN,
            self::TYPE_RETURN,
        ]);
    }

    /**
     * Check if transaction decreases quantity
     */
    public function decreasesQuantity(): bool
    {
        return in_array($this->type, [
            self::TYPE_CONSUMPTION,
            self::TYPE_TRANSFER_OUT,
            self::TYPE_EXPIRY,
            self::TYPE_DAMAGE,
        ]);
    }

    /**
     * Check if transaction is transfer
     */
    public function isTransfer(): bool
    {
        return in_array($this->type, [self::TYPE_TRANSFER_IN, self::TYPE_TRANSFER_OUT]);
    }

    /**
     * Check if transaction is adjustment
     */
    public function isAdjustment(): bool
    {
        return $this->type === self::TYPE_ADJUSTMENT;
    }

    /**
     * Update batch quantities based on transaction
     */
    public function updateBatchQuantities(): void
    {
        $batch = $this->batchNumber;
        if (!$batch) {
            return;
        }

        // Calculate new quantities
        if ($this->increasesQuantity()) {
            $batch->quantity += $this->quantity;
            $batch->available_quantity += $this->quantity;
        } elseif ($this->decreasesQuantity()) {
            $batch->available_quantity -= $this->quantity;
        }

        // For adjustments, set specific quantities
        if ($this->isAdjustment()) {
            $batch->quantity = $this->quantity_after;
            $batch->available_quantity = $this->quantity_after;
        }

        // Update batch status
        $batch->updateStatus();
        $batch->save();
    }

    /**
     * Reverse batch quantities (for deletion)
     */
    public function reverseBatchQuantities(): void
    {
        $batch = $this->batchNumber;
        if (!$batch) {
            return;
        }

        // Reverse the quantity changes
        if ($this->increasesQuantity()) {
            $batch->quantity -= $this->quantity;
            $batch->available_quantity -= $this->quantity;
        } elseif ($this->decreasesQuantity()) {
            $batch->available_quantity += $this->quantity;
        }

        // For adjustments, revert to before quantity
        if ($this->isAdjustment()) {
            $batch->quantity = $this->quantity_before;
            $batch->available_quantity = $this->quantity_before;
        }

        // Update batch status
        $batch->updateStatus();
        $batch->save();
    }

    /**
     * Get transaction summary
     */
    public function getSummaryAttribute(): string
    {
        return sprintf(
            '%s - %s: %s -> %s (%s)',
            $this->batchNumber->batch_number,
            $this->type_label,
            $this->quantity_before,
            $this->quantity_after,
            $this->quantity_change_with_sign
        );
    }

    /**
     * Create an addition transaction
     */
    public static function createAddition(array $data): self
    {
        $batch = BatchNumber::findOrFail($data['batch_number_id']);

        $transactionData = [
            'batch_number_id' => $batch->id,
            'type' => self::TYPE_ADDITION,
            'quantity' => $data['quantity'],
            'quantity_before' => $batch->quantity,
            'quantity_after' => $batch->quantity + $data['quantity'],
            'notes' => $data['notes'] ?? null,
            'transaction_id' => $data['transaction_id'] ?? null,
        ];

        return self::create($transactionData);
    }

    /**
     * Create a consumption transaction
     */
    public static function createConsumption(array $data): self
    {
        $batch = BatchNumber::findOrFail($data['batch_number_id']);

        if ($batch->available_quantity < $data['quantity']) {
            throw new \Exception('Quantity tidak mencukupi. Tersedia: ' . $batch->available_quantity);
        }

        $transactionData = [
            'batch_number_id' => $batch->id,
            'type' => self::TYPE_CONSUMPTION,
            'quantity' => $data['quantity'],
            'quantity_before' => $batch->available_quantity,
            'quantity_after' => $batch->available_quantity - $data['quantity'],
            'notes' => $data['notes'] ?? null,
            'transaction_id' => $data['transaction_id'] ?? null,
        ];

        return self::create($transactionData);
    }

    /**
     * Create a transfer transaction
     */
    public static function createTransfer(array $data): array
    {
        $sourceBatch = BatchNumber::findOrFail($data['source_batch_id']);
        $destinationBatch = BatchNumber::findOrFail($data['destination_batch_id']);

        if ($sourceBatch->available_quantity < $data['quantity']) {
            throw new \Exception('Quantity tidak mencukupi. Tersedia: ' . $sourceBatch->available_quantity);
        }

        // Create transfer out transaction
        $transferOut = self::create([
            'batch_number_id' => $sourceBatch->id,
            'related_batch_id' => $destinationBatch->id,
            'type' => self::TYPE_TRANSFER_OUT,
            'quantity' => $data['quantity'],
            'quantity_before' => $sourceBatch->available_quantity,
            'quantity_after' => $sourceBatch->available_quantity - $data['quantity'],
            'notes' => $data['notes'] ?? null,
            'transaction_id' => $data['transaction_id'] ?? null,
        ]);

        // Create transfer in transaction
        $transferIn = self::create([
            'batch_number_id' => $destinationBatch->id,
            'related_batch_id' => $sourceBatch->id,
            'type' => self::TYPE_TRANSFER_IN,
            'quantity' => $data['quantity'],
            'quantity_before' => $destinationBatch->available_quantity,
            'quantity_after' => $destinationBatch->available_quantity + $data['quantity'],
            'notes' => $data['notes'] ?? null,
            'transaction_id' => $data['transaction_id'] ?? null,
        ]);

        return [
            'transfer_out' => $transferOut,
            'transfer_in' => $transferIn,
        ];
    }

    /**
     * Create an adjustment transaction
     */
    public static function createAdjustment(array $data): self
    {
        $batch = BatchNumber::findOrFail($data['batch_number_id']);

        $transactionData = [
            'batch_number_id' => $batch->id,
            'type' => self::TYPE_ADJUSTMENT,
            'quantity' => abs($data['new_quantity'] - $batch->quantity),
            'quantity_before' => $batch->quantity,
            'quantity_after' => $data['new_quantity'],
            'notes' => $data['notes'] ?? null,
            'transaction_id' => $data['transaction_id'] ?? null,
        ];

        return self::create($transactionData);
    }

    /**
     * Create an expiry transaction
     */
    public static function createExpiry(array $data): self
    {
        $batch = BatchNumber::findOrFail($data['batch_number_id']);

        if ($batch->available_quantity < $data['quantity']) {
            throw new \Exception('Quantity tidak mencukupi. Tersedia: ' . $batch->available_quantity);
        }

        $transactionData = [
            'batch_number_id' => $batch->id,
            'type' => self::TYPE_EXPIRY,
            'quantity' => $data['quantity'],
            'quantity_before' => $batch->available_quantity,
            'quantity_after' => $batch->available_quantity - $data['quantity'],
            'notes' => $data['notes'] ?? null,
        ];

        return self::create($transactionData);
    }

    /**
     * Create a damage transaction
     */
    public static function createDamage(array $data): self
    {
        $batch = BatchNumber::findOrFail($data['batch_number_id']);

        if ($batch->available_quantity < $data['quantity']) {
            throw new \Exception('Quantity tidak mencukupi. Tersedia: ' . $batch->available_quantity);
        }

        $transactionData = [
            'batch_number_id' => $batch->id,
            'type' => self::TYPE_DAMAGE,
            'quantity' => $data['quantity'],
            'quantity_before' => $batch->available_quantity,
            'quantity_after' => $batch->available_quantity - $data['quantity'],
            'notes' => $data['notes'] ?? null,
        ];

        return self::create($transactionData);
    }

    /**
     * Create a return transaction
     */
    public static function createReturn(array $data): self
    {
        $batch = BatchNumber::findOrFail($data['batch_number_id']);

        $transactionData = [
            'batch_number_id' => $batch->id,
            'type' => self::TYPE_RETURN,
            'quantity' => $data['quantity'],
            'quantity_before' => $batch->quantity,
            'quantity_after' => $batch->quantity + $data['quantity'],
            'notes' => $data['notes'] ?? null,
            'transaction_id' => $data['transaction_id'] ?? null,
        ];

        return self::create($transactionData);
    }

    /**
     * Get statistics for dashboard
     */
    public static function getStatistics($startDate = null, $endDate = null): array
    {
        $query = self::query();

        if ($startDate && $endDate) {
            $query->dateRange($startDate, $endDate);
        }

        $totalTransactions = $query->count();
        $additions = $query->clone()->additions()->count();
        $consumptions = $query->clone()->consumptions()->count();
        $transfers = $query->clone()->transfers()->count();
        $adjustments = $query->clone()->where('type', self::TYPE_ADJUSTMENT)->count();
        $expiries = $query->clone()->where('type', self::TYPE_EXPIRY)->count();
        $damages = $query->clone()->where('type', self::TYPE_DAMAGE)->count();
        $returns = $query->clone()->where('type', self::TYPE_RETURN)->count();

        $totalQuantityAdded = $query->clone()->additions()->sum('quantity');
        $totalQuantityConsumed = $query->clone()->consumptions()->sum('quantity');
        $totalQuantityTransferred = $query->clone()->transfers()->sum('quantity') / 2; // Divide by 2 because each transfer has two records

        // Recent transactions
        $recentTransactions = self::with(['batchNumber', 'batchNumber.item', 'transaction', 'creator'])
            ->latest()
            ->limit(10)
            ->get();

        // Most active batches
        $mostActiveBatches = DB::table('batch_transactions')
            ->select('batch_number_id', DB::raw('COUNT(*) as transaction_count'))
            ->groupBy('batch_number_id')
            ->orderByDesc('transaction_count')
            ->limit(10)
            ->get()
            ->map(function ($row) {
                $batch = BatchNumber::with('item')->find($row->batch_number_id);
                return [
                    'batch' => $batch,
                    'transaction_count' => $row->transaction_count,
                ];
            });

        return [
            'total_transactions' => $totalTransactions,
            'additions' => $additions,
            'consumptions' => $consumptions,
            'transfers' => $transfers,
            'adjustments' => $adjustments,
            'expiries' => $expiries,
            'damages' => $damages,
            'returns' => $returns,
            'total_quantity_added' => $totalQuantityAdded,
            'total_quantity_consumed' => $totalQuantityConsumed,
            'total_quantity_transferred' => $totalQuantityTransferred,
            'net_quantity_change' => $totalQuantityAdded - $totalQuantityConsumed,
            'recent_transactions' => $recentTransactions,
            'most_active_batches' => $mostActiveBatches,
        ];
    }

    /**
     * Get batch transaction history
     */
    public static function getBatchHistory($batchNumberId, $limit = 20)
    {
        return self::with(['transaction', 'creator', 'relatedBatch'])
            ->where('batch_number_id', $batchNumberId)
            ->orderByDesc('created_at')
            ->paginate($limit);
    }
}
