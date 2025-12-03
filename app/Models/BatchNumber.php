<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class BatchNumber extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'item_id',
        'batch_number',
        'quantity',
        'available_quantity',
        'manufacture_date',
        'expiry_date',
        'supplier_id',
        'supplier_batch_number',
        'status',
        'location_id',
        'notes',
        'test_results',
        'certificates',
        'created_by',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'available_quantity' => 'decimal:2',
        'manufacture_date' => 'date',
        'expiry_date' => 'date',
        'test_results' => 'array',
        'certificates' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Status constants
     */
    public const STATUS_ACTIVE = 'active';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_DEPLETED = 'depleted';
    public const STATUS_QUARANTINED = 'quarantined';
    public const STATUS_RECALLED = 'recalled';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($batch) {
            // Set created_by if not set
            if (empty($batch->created_by) && auth()->check()) {
                $batch->created_by = auth()->id();
            }

            // Set available quantity same as quantity if not set
            if (empty($batch->available_quantity)) {
                $batch->available_quantity = $batch->quantity;
            }
        });

        static::created(function ($batch) {
            // Log activity
            AuditLog::logModelChange('create', $batch, [], $batch->toArray(), 'Batch number created');
        });

        static::updated(function ($batch) {
            // Log activity
            $oldData = $batch->getOriginal();
            $newData = $batch->toArray();
            AuditLog::logModelChange('update', $batch, $oldData, $newData, 'Batch number updated');

            // Update status based on conditions
            $batch->updateStatus();
        });

        static::deleted(function ($batch) {
            // Log activity
            AuditLog::logModelChange('delete', $batch, $batch->toArray(), [], 'Batch number deleted');
        });
    }

    /**
     * Relationships
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function transactions()
    {
        return $this->hasMany(BatchTransaction::class);
    }

    /**
     * Scopes
     */
    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeExpired($query)
    {
        return $query->where('status', self::STATUS_EXPIRED)
            ->orWhere(function ($q) {
                $q->whereNotNull('expiry_date')
                    ->where('expiry_date', '<', now());
            });
    }

    public function scopeExpiringSoon($query, $days = 30)
    {
        return $query->whereNotNull('expiry_date')
            ->where('expiry_date', '>', now())
            ->where('expiry_date', '<=', now()->addDays($days));
    }

    public function scopeByItem($query, $itemId)
    {
        return $query->where('item_id', $itemId);
    }

    public function scopeByBatch($query, $batchNumber)
    {
        return $query->where('batch_number', 'like', "%{$batchNumber}%");
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeBySupplier($query, $supplierId)
    {
        return $query->where('supplier_id', $supplierId);
    }

    public function scopeByLocation($query, $locationId)
    {
        return $query->where('location_id', $locationId);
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
            self::STATUS_ACTIVE => 'Aktif',
            self::STATUS_EXPIRED => 'Kadaluarsa',
            self::STATUS_DEPLETED => 'Habis',
            self::STATUS_QUARANTINED => 'Dikarantina',
            self::STATUS_RECALLED => 'Ditarik',
        ];

        return $statuses[$this->status] ?? ucfirst($this->status);
    }

    /**
     * Check if batch is active
     */
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Check if batch is expired
     */
    public function isExpired(): bool
    {
        if ($this->status === self::STATUS_EXPIRED) {
            return true;
        }

        if ($this->expiry_date && now()->gt($this->expiry_date)) {
            return true;
        }

        return false;
    }

    /**
     * Check if batch is depleted
     */
    public function isDepleted(): bool
    {
        return $this->status === self::STATUS_DEPLETED || $this->available_quantity <= 0;
    }

    /**
     * Check if batch is expiring soon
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
     * Check if batch has available quantity
     */
    public function hasAvailableQuantity(): bool
    {
        return $this->available_quantity > 0;
    }

    /**
     * Get days until expiry
     */
    public function getDaysUntilExpiryAttribute(): ?int
    {
        if (!$this->expiry_date) {
            return null;
        }

        return now()->diffInDays($this->expiry_date, false);
    }

    /**
     * Update batch status based on conditions
     */
    public function updateStatus(): void
    {
        $newStatus = $this->status;

        // Check if expired
        if ($this->isExpired()) {
            $newStatus = self::STATUS_EXPIRED;
        }
        // Check if depleted
        elseif ($this->available_quantity <= 0) {
            $newStatus = self::STATUS_DEPLETED;
        }
        // Check if still active
        elseif ($this->available_quantity > 0 && !$this->isExpired()) {
            $newStatus = self::STATUS_ACTIVE;
        }

        if ($newStatus !== $this->status) {
            $this->update(['status' => $newStatus]);
        }
    }

    /**
     * Consume quantity from batch
     */
    public function consumeQuantity(float $quantity, Transaction $transaction = null, string $notes = null): bool
    {
        if ($quantity <= 0 || $quantity > $this->available_quantity) {
            return false;
        }

        $this->available_quantity -= $quantity;
        $this->save();

        // Log transaction
        if ($transaction) {
            BatchTransaction::create([
                'batch_number_id' => $this->id,
                'transaction_id' => $transaction->id,
                'type' => 'consumption',
                'quantity' => $quantity,
                'notes' => $notes,
                'created_by' => auth()->id(),
            ]);
        }

        // Update status
        $this->updateStatus();

        return true;
    }

    /**
     * Add quantity to batch
     */
    public function addQuantity(float $quantity, Transaction $transaction = null, string $notes = null): bool
    {
        if ($quantity <= 0) {
            return false;
        }

        $this->quantity += $quantity;
        $this->available_quantity += $quantity;
        $this->save();

        // Log transaction
        if ($transaction) {
            BatchTransaction::create([
                'batch_number_id' => $this->id,
                'transaction_id' => $transaction->id,
                'type' => 'addition',
                'quantity' => $quantity,
                'notes' => $notes,
                'created_by' => auth()->id(),
            ]);
        }

        // Update status
        $this->updateStatus();

        return true;
    }

    /**
     * Transfer batch to another location
     */
    public function transferToLocation(Location $location, float $quantity = null, string $notes = null): bool
    {
        $transferQuantity = $quantity ?? $this->available_quantity;

        if ($transferQuantity <= 0 || $transferQuantity > $this->available_quantity) {
            return false;
        }

        // Create new batch at destination or update existing
        $destinationBatch = self::where('item_id', $this->item_id)
            ->where('batch_number', $this->batch_number)
            ->where('location_id', $location->id)
            ->first();

        if ($destinationBatch) {
            $destinationBatch->addQuantity($transferQuantity, null, "Transfer dari lokasi " . $this->location->name);
        } else {
            $destinationBatch = self::create([
                'item_id' => $this->item_id,
                'batch_number' => $this->batch_number,
                'quantity' => $transferQuantity,
                'available_quantity' => $transferQuantity,
                'manufacture_date' => $this->manufacture_date,
                'expiry_date' => $this->expiry_date,
                'supplier_id' => $this->supplier_id,
                'supplier_batch_number' => $this->supplier_batch_number,
                'status' => self::STATUS_ACTIVE,
                'location_id' => $location->id,
                'notes' => "Transfer dari lokasi " . $this->location->name,
                'created_by' => auth()->id(),
            ]);
        }

        // Reduce quantity from source batch
        $this->consumeQuantity($transferQuantity, null, "Transfer ke lokasi " . $location->name);

        // Log transfer
        BatchTransaction::create([
            'batch_number_id' => $this->id,
            'related_batch_id' => $destinationBatch->id,
            'type' => 'transfer_out',
            'quantity' => $transferQuantity,
            'notes' => "Transfer ke lokasi " . $location->name . ($notes ? ": " . $notes : ''),
            'created_by' => auth()->id(),
        ]);

        BatchTransaction::create([
            'batch_number_id' => $destinationBatch->id,
            'related_batch_id' => $this->id,
            'type' => 'transfer_in',
            'quantity' => $transferQuantity,
            'notes' => "Transfer dari lokasi " . $this->location->name . ($notes ? ": " . $notes : ''),
            'created_by' => auth()->id(),
        ]);

        return true;
    }

    /**
     * Mark batch as quarantined
     */
    public function quarantine(string $reason): bool
    {
        $this->update([
            'status' => self::STATUS_QUARANTINED,
            'notes' => $this->notes . "\n[Dikarantina: " . $reason . "]",
        ]);

        return true;
    }

    /**
     * Mark batch as recalled
     */
    public function recall(string $reason): bool
    {
        $this->update([
            'status' => self::STATUS_RECALLED,
            'notes' => $this->notes . "\n[Ditarik: " . $reason . "]",
        ]);

        return true;
    }

    /**
     * Get transaction history
     */
    public function getTransactionHistory()
    {
        return $this->transactions()
            ->with(['transaction', 'relatedBatch', 'creator'])
            ->latest()
            ->get();
    }

    /**
     * Get test results array
     */
    public function getTestResultsArray(): array
    {
        if (empty($this->test_results)) {
            return [];
        }

        return is_array($this->test_results) ? $this->test_results : json_decode($this->test_results, true);
    }

    /**
     * Get certificates array
     */
    public function getCertificatesArray(): array
    {
        if (empty($this->certificates)) {
            return [];
        }

        return is_array($this->certificates) ? $this->certificates : json_decode($this->certificates, true);
    }

    /**
     * Get batch summary
     */
    public function getSummaryAttribute(): string
    {
        return sprintf(
            'Batch %s - Tersedia: %s/%s - Exp: %s',
            $this->batch_number,
            $this->available_quantity,
            $this->quantity,
            $this->expiry_date ? $this->expiry_date->format('d/m/Y') : 'N/A'
        );
    }

    /**
     * Get statistics for dashboard
     */
    public static function getStatistics(): array
    {
        $totalBatches = self::count();
        $activeBatches = self::active()->count();
        $expiredBatches = self::expired()->count();
        $expiringSoonBatches = self::expiringSoon()->count();
        $depletedBatches = self::where('status', self::STATUS_DEPLETED)->count();

        // Total quantity by status
        $totalQuantity = self::sum('quantity');
        $totalAvailableQuantity = self::sum('available_quantity');
        $activeQuantity = self::active()->sum('quantity');
        $activeAvailableQuantity = self::active()->sum('available_quantity');

        // Items with multiple batches
        $itemsWithMultipleBatches = DB::table('batch_numbers')
            ->select('item_id', DB::raw('COUNT(*) as batch_count'))
            ->groupBy('item_id')
            ->having('batch_count', '>', 1)
            ->count();

        return [
            'total_batches' => $totalBatches,
            'active_batches' => $activeBatches,
            'expired_batches' => $expiredBatches,
            'expiring_soon_batches' => $expiringSoonBatches,
            'depleted_batches' => $depletedBatches,
            'total_quantity' => $totalQuantity,
            'total_available_quantity' => $totalAvailableQuantity,
            'active_quantity' => $activeQuantity,
            'active_available_quantity' => $activeAvailableQuantity,
            'items_with_multiple_batches' => $itemsWithMultipleBatches,
            'expired_percentage' => $totalBatches > 0 ? round(($expiredBatches / $totalBatches) * 100, 2) : 0,
            'availability_percentage' => $totalQuantity > 0 ? round(($totalAvailableQuantity / $totalQuantity) * 100, 2) : 0,
        ];
    }
}
