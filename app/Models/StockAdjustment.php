<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class StockAdjustment extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'item_id',
        'adjusted_by',
        'warehouse_id',
        'adjustment_number',
        'type',
        'old_quantity',
        'new_quantity',
        'adjustment',
        'old_value',
        'new_value',
        'reason',
        'note',
        'adjustment_date',
        'attachments',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'old_value' => 'decimal:2',
        'new_value' => 'decimal:2',
        'adjustment_date' => 'date',
        'attachments' => 'array',
        'approved_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Type constants
     */
    public const TYPE_INCREASE = 'increase';
    public const TYPE_DECREASE = 'decrease';
    public const TYPE_CORRECTION = 'correction';
    public const TYPE_OPNAME = 'opname';

    /**
     * Reason constants
     */
    public const REASON_STOCK_OPNAME = 'stock_opname';
    public const REASON_DAMAGED = 'damaged';
    public const REASON_EXPIRED = 'expired';
    public const REASON_LOST = 'lost';
    public const REASON_THEFT = 'theft';
    public const REASON_SYSTEM_CORRECTION = 'system_correction';
    public const REASON_RETURN_SUPPLIER = 'return_supplier';
    public const REASON_SAMPLE = 'sample';
    public const REASON_DONATION = 'donation';
    public const REASON_OTHER = 'other';

    /**
     * Status constants
     */
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_COMPLETED = 'completed';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->adjustment_number)) {
                $model->adjustment_number = self::generateAdjustmentNumber();
            }

            // Hitung selisih
            $model->adjustment = $model->new_quantity - $model->old_quantity;
        });

        static::created(function ($model) {
            // Update stok item jika status approved/completed
            if (in_array($model->status, [self::STATUS_APPROVED, self::STATUS_COMPLETED])) {
                $model->updateItemStock();
            }

            // Log activity
            AuditLog::logModelChange('create', $model, [], $model->toArray(), 'Penyesuaian stok dibuat');
        });

        static::updated(function ($model) {
            // Update stok item jika status berubah menjadi approved/completed
            $originalStatus = $model->getOriginal('status');
            $newStatus = $model->status;

            if (($originalStatus != $newStatus) &&
                in_array($newStatus, [self::STATUS_APPROVED, self::STATUS_COMPLETED])
            ) {
                $model->updateItemStock();
            }

            // Log activity
            $oldData = $model->getOriginal();
            $newData = $model->toArray();
            AuditLog::logModelChange('update', $model, $oldData, $newData, 'Penyesuaian stok diperbarui');
        });
    }

    /**
     * Generate unique adjustment number
     */
    public static function generateAdjustmentNumber(): string
    {
        $prefix = 'ADJ';
        $date = now()->format('Ymd');
        $latest = self::where('adjustment_number', 'like', "{$prefix}-{$date}-%")
            ->latest('id')
            ->first();

        $sequence = $latest ? (int) substr($latest->adjustment_number, -4) + 1 : 1;

        return sprintf('%s-%s-%04d', $prefix, $date, $sequence);
    }

    /**
     * Get the item that was adjusted.
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Get the user who made the adjustment.
     */
    public function adjuster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }

    /**
     * Get the user who approved the adjustment.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get the warehouse where adjustment occurred.
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * Scope for filtering by type
     */
    public function scopeType($query, $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope for filtering by reason
     */
    public function scopeReason($query, $reason)
    {
        return $query->where('reason', $reason);
    }

    /**
     * Scope for filtering by status
     */
    public function scopeStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope for filtering by date range
     */
    public function scopeDateRange($query, $startDate, $endDate = null)
    {
        if (!$endDate) {
            $endDate = now();
        }

        return $query->whereBetween('adjustment_date', [$startDate, $endDate]);
    }

    /**
     * Scope for filtering by user
     */
    public function scopeByAdjuster($query, $userId)
    {
        return $query->where('adjusted_by', $userId);
    }

    /**
     * Scope for filtering by item
     */
    public function scopeByItem($query, $itemId)
    {
        return $query->where('item_id', $itemId);
    }

    /**
     * Scope for filtering by warehouse
     */
    public function scopeByWarehouse($query, $warehouseId)
    {
        return $query->where('warehouse_id', $warehouseId);
    }

    /**
     * Scope for searching in adjustment number or note
     */
    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('adjustment_number', 'like', "%{$searchTerm}%")
                ->orWhere('note', 'like', "%{$searchTerm}%")
                ->orWhereHas('item', function ($itemQuery) use ($searchTerm) {
                    $itemQuery->where('name', 'like', "%{$searchTerm}%")
                        ->orWhere('code', 'like', "%{$searchTerm}%");
                });
        });
    }

    /**
     * Get readable type name
     */
    public function getTypeNameAttribute(): string
    {
        $types = [
            self::TYPE_INCREASE => 'Penambahan',
            self::TYPE_DECREASE => 'Pengurangan',
            self::TYPE_CORRECTION => 'Koreksi',
            self::TYPE_OPNAME => 'Stok Opname',
        ];

        return $types[$this->type] ?? ucfirst($this->type);
    }

    /**
     * Get readable reason name
     */
    public function getReasonNameAttribute(): string
    {
        $reasons = [
            self::REASON_STOCK_OPNAME => 'Stok Opname',
            self::REASON_DAMAGED => 'Barang Rusak',
            self::REASON_EXPIRED => 'Kadaluarsa',
            self::REASON_LOST => 'Barang Hilang',
            self::REASON_THEFT => 'Pencurian',
            self::REASON_SYSTEM_CORRECTION => 'Koreksi Sistem',
            self::REASON_RETURN_SUPPLIER => 'Retur ke Supplier',
            self::REASON_SAMPLE => 'Sampel',
            self::REASON_DONATION => 'Donasi',
            self::REASON_OTHER => 'Lainnya',
        ];

        return $reasons[$this->reason] ?? ucfirst(str_replace('_', ' ', $this->reason));
    }

    /**
     * Get readable status name
     */
    public function getStatusNameAttribute(): string
    {
        $statuses = [
            self::STATUS_PENDING => 'Menunggu',
            self::STATUS_APPROVED => 'Disetujui',
            self::STATUS_REJECTED => 'Ditolak',
            self::STATUS_COMPLETED => 'Selesai',
        ];

        return $statuses[$this->status] ?? ucfirst($this->status);
    }

    /**
     * Get adjustment with sign
     */
    public function getAdjustmentWithSignAttribute(): string
    {
        $sign = $this->adjustment >= 0 ? '+' : '';
        return $sign . $this->adjustment;
    }

    /**
     * Check if adjustment increases stock
     */
    public function isIncrease(): bool
    {
        return $this->adjustment > 0;
    }

    /**
     * Check if adjustment decreases stock
     */
    public function isDecrease(): bool
    {
        return $this->adjustment < 0;
    }

    /**
     * Check if adjustment is pending
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Check if adjustment is approved
     */
    public function isApproved(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_COMPLETED]);
    }

    /**
     * Check if user can approve this adjustment
     */
    public function canApprove(User $user): bool
    {
        // Hanya admin/supervisor yang bisa approve
        if (!$user->canManageInventory()) {
            return false;
        }

        // Tidak bisa approve sendiri
        if ($user->id === $this->adjusted_by) {
            return false;
        }

        // Hanya yang pending bisa di-approve
        return $this->isPending();
    }

    /**
     * Approve the adjustment
     */
    public function approve(User $approver, ?string $note = null): bool
    {
        if (!$this->canApprove($approver)) {
            return false;
        }

        $this->update([
            'status' => self::STATUS_APPROVED,
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'note' => $note ? ($this->note . "\n[Disetujui oleh: {$approver->name}] " . $note) : $this->note,
        ]);

        // Update item stock
        $this->updateItemStock();

        return true;
    }

    /**
     * Reject the adjustment
     */
    public function reject(User $rejecter, string $reason): bool
    {
        if (!$rejecter->canManageInventory() || $rejecter->id === $this->adjusted_by) {
            return false;
        }

        $this->update([
            'status' => self::STATUS_REJECTED,
            'approved_by' => $rejecter->id,
            'approved_at' => now(),
            'rejection_reason' => $reason,
            'note' => $this->note . "\n[Ditolak oleh: {$rejecter->name}] " . $reason,
        ]);

        return true;
    }

    /**
     * Complete the adjustment
     */
    public function complete(User $completer): bool
    {
        if (!$completer->canManageInventory()) {
            return false;
        }

        $this->update([
            'status' => self::STATUS_COMPLETED,
        ]);

        return true;
    }

    /**
     * Update item stock based on adjustment
     */
    public function updateItemStock(): bool
    {
        if (!$this->item || !$this->isApproved()) {
            return false;
        }

        $item = $this->item;
        $item->stock_quantity = $this->new_quantity;

        // Jika ada nilai valuasi, update juga
        if (!is_null($this->new_value)) {
            $item->stock_value = $this->new_value;
        }

        $item->save();

        return true;
    }

    /**
     * Get adjustment summary for reporting
     */
    public function getSummaryAttribute(): string
    {
        return sprintf(
            '%s: %s → %s (%s%d) - %s',
            $this->item->name,
            $this->old_quantity,
            $this->new_quantity,
            $this->adjustment >= 0 ? '+' : '',
            $this->adjustment,
            $this->reason_name
        );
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
            return asset('storage/attachments/' . $attachment);
        }, $this->attachments);
    }

    /**
     * Create a stock adjustment
     */
    public static function createAdjustment(array $data, User $adjuster): self
    {
        $data['adjusted_by'] = $adjuster->id;
        $data['status'] = $adjuster->canManageInventory() ? self::STATUS_APPROVED : self::STATUS_PENDING;

        $adjustment = self::create($data);

        // Jika langsung approved, update stok
        if ($adjustment->isApproved()) {
            $adjustment->updateItemStock();
        }

        return $adjustment;
    }

    /**
     * Get statistics for dashboard
     */
    public static function getStatistics(?string $startDate = null, ?string $endDate = null): array
    {
        $query = self::query();

        if ($startDate && $endDate) {
            $query->dateRange($startDate, $endDate);
        } elseif ($startDate) {
            $query->whereDate('adjustment_date', '>=', $startDate);
        }

        $total = $query->count();
        $pending = $query->clone()->status(self::STATUS_PENDING)->count();
        $approved = $query->clone()->status(self::STATUS_APPROVED)->count();
        $rejected = $query->clone()->status(self::STATUS_REJECTED)->count();
        $completed = $query->clone()->status(self::STATUS_COMPLETED)->count();

        $increase = $query->clone()->type(self::TYPE_INCREASE)->count();
        $decrease = $query->clone()->type(self::TYPE_DECREASE)->count();

        return [
            'total' => $total,
            'pending' => $pending,
            'approved' => $approved,
            'rejected' => $rejected,
            'completed' => $completed,
            'increase' => $increase,
            'decrease' => $decrease,
            'approval_rate' => $total > 0 ? round(($approved + $completed) / $total * 100, 2) : 0,
        ];
    }
}
