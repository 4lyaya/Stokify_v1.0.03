<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PurchaseItemHistory extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'purchase_item_id',
        'purchase_id',
        'item_id',
        'action',
        'quantity_before',
        'quantity_after',
        'quantity_change',
        'unit_price_before',
        'unit_price_after',
        'total_price_before',
        'total_price_after',
        'from_status',
        'to_status',
        'from_location_id',
        'to_location_id',
        'notes',
        'metadata',
        'created_by',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'quantity_before' => 'decimal:2',
        'quantity_after' => 'decimal:2',
        'quantity_change' => 'decimal:2',
        'unit_price_before' => 'decimal:2',
        'unit_price_after' => 'decimal:2',
        'total_price_before' => 'decimal:2',
        'total_price_after' => 'decimal:2',
        'metadata' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Action constants
     */
    public const ACTION_CREATED = 'created';
    public const ACTION_UPDATED = 'updated';
    public const ACTION_RECEIVED = 'received';
    public const ACTION_PARTIALLY_RECEIVED = 'partially_received';
    public const ACTION_CANCELLED = 'cancelled';
    public const ACTION_RETURNED = 'returned';
    public const ACTION_DAMAGED = 'damaged';
    public const ACTION_EXPIRED = 'expired';
    public const ACTION_PRICE_ADJUSTED = 'price_adjusted';
    public const ACTION_QUANTITY_ADJUSTED = 'quantity_adjusted';
    public const ACTION_STATUS_CHANGED = 'status_changed';
    public const ACTION_LOCATION_CHANGED = 'location_changed';
    public const ACTION_APPROVED = 'approved';
    public const ACTION_REJECTED = 'rejected';
    public const ACTION_QUALITY_CHECK_PASSED = 'quality_check_passed';
    public const ACTION_QUALITY_CHECK_FAILED = 'quality_check_failed';
    public const ACTION_DISPOSED = 'disposed';
    public const ACTION_TRANSFERRED = 'transferred';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($history) {
            // Set created_by if not set
            if (empty($history->created_by) && auth()->check()) {
                $history->created_by = auth()->id();
            }

            // Calculate quantity change if not set
            if (is_null($history->quantity_change) && !is_null($history->quantity_before) && !is_null($history->quantity_after)) {
                $history->quantity_change = $history->quantity_after - $history->quantity_before;
            }

            // Calculate total prices if not set
            if (is_null($history->total_price_before) && !is_null($history->quantity_before) && !is_null($history->unit_price_before)) {
                $history->total_price_before = $history->quantity_before * $history->unit_price_before;
            }

            if (is_null($history->total_price_after) && !is_null($history->quantity_after) && !is_null($history->unit_price_after)) {
                $history->total_price_after = $history->quantity_after * $history->unit_price_after;
            }
        });

        static::created(function ($history) {
            // Log activity
            AuditLog::logModelChange('create', $history, [], $history->toArray(), 'Purchase item history created');
        });

        static::updated(function ($history) {
            // Log activity
            $oldData = $history->getOriginal();
            $newData = $history->toArray();
            AuditLog::logModelChange('update', $history, $oldData, $newData, 'Purchase item history updated');
        });

        static::deleted(function ($history) {
            // Log activity
            AuditLog::logModelChange('delete', $history, $history->toArray(), [], 'Purchase item history deleted');
        });
    }

    /**
     * Relationships
     */
    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Scopes
     */
    public function scopeByPurchaseItem($query, $purchaseItemId)
    {
        return $query->where('purchase_item_id', $purchaseItemId);
    }

    public function scopeByPurchase($query, $purchaseId)
    {
        return $query->where('purchase_id', $purchaseId);
    }

    public function scopeByItem($query, $itemId)
    {
        return $query->where('item_id', $itemId);
    }

    public function scopeByAction($query, $action)
    {
        return $query->where('action', $action);
    }

    public function scopeDateRange($query, $startDate, $endDate = null)
    {
        if (!$endDate) {
            $endDate = now();
        }

        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    public function scopeReceipts($query)
    {
        return $query->whereIn('action', [self::ACTION_RECEIVED, self::ACTION_PARTIALLY_RECEIVED]);
    }

    public function scopeAdjustments($query)
    {
        return $query->whereIn('action', [self::ACTION_PRICE_ADJUSTED, self::ACTION_QUANTITY_ADJUSTED]);
    }

    public function scopeQualityChecks($query)
    {
        return $query->whereIn('action', [self::ACTION_QUALITY_CHECK_PASSED, self::ACTION_QUALITY_CHECK_FAILED]);
    }

    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('notes', 'like', "%{$searchTerm}%")
                ->orWhereHas('purchaseItem', function ($itemQuery) use ($searchTerm) {
                    $itemQuery->whereHas('item', function ($itemSubQuery) use ($searchTerm) {
                        $itemSubQuery->where('name', 'like', "%{$searchTerm}%")
                            ->orWhere('code', 'like', "%{$searchTerm}%");
                    });
                })
                ->orWhereHas('purchase', function ($purchaseQuery) use ($searchTerm) {
                    $purchaseQuery->where('purchase_number', 'like', "%{$searchTerm}%");
                });
        });
    }

    /**
     * Helper Methods
     */

    /**
     * Get action label
     */
    public function getActionLabelAttribute(): string
    {
        $actions = [
            self::ACTION_CREATED => 'Dibuat',
            self::ACTION_UPDATED => 'Diperbarui',
            self::ACTION_RECEIVED => 'Diterima',
            self::ACTION_PARTIALLY_RECEIVED => 'Sebagian Diterima',
            self::ACTION_CANCELLED => 'Dibatalkan',
            self::ACTION_RETURNED => 'Dikembalikan',
            self::ACTION_DAMAGED => 'Rusak',
            self::ACTION_EXPIRED => 'Kadaluarsa',
            self::ACTION_PRICE_ADJUSTED => 'Harga Disesuaikan',
            self::ACTION_QUANTITY_ADJUSTED => 'Kuantitas Disesuaikan',
            self::ACTION_STATUS_CHANGED => 'Status Berubah',
            self::ACTION_LOCATION_CHANGED => 'Lokasi Berubah',
            self::ACTION_APPROVED => 'Disetujui',
            self::ACTION_REJECTED => 'Ditolak',
            self::ACTION_QUALITY_CHECK_PASSED => 'QC Lulus',
            self::ACTION_QUALITY_CHECK_FAILED => 'QC Gagal',
            self::ACTION_DISPOSED => 'Dibuang',
            self::ACTION_TRANSFERRED => 'Ditransfer',
        ];

        return $actions[$this->action] ?? ucfirst(str_replace('_', ' ', $this->action));
    }

    /**
     * Check if action is receipt related
     */
    public function isReceipt(): bool
    {
        return in_array($this->action, [self::ACTION_RECEIVED, self::ACTION_PARTIALLY_RECEIVED]);
    }

    /**
     * Check if action is adjustment related
     */
    public function isAdjustment(): bool
    {
        return in_array($this->action, [self::ACTION_PRICE_ADJUSTED, self::ACTION_QUANTITY_ADJUSTED]);
    }

    /**
     * Check if action is quality check related
     */
    public function isQualityCheck(): bool
    {
        return in_array($this->action, [self::ACTION_QUALITY_CHECK_PASSED, self::ACTION_QUALITY_CHECK_FAILED]);
    }

    /**
     * Check if action is cancellation
     */
    public function isCancellation(): bool
    {
        return $this->action === self::ACTION_CANCELLED;
    }

    /**
     * Get quantity change with sign
     */
    public function getQuantityChangeWithSignAttribute(): string
    {
        if (is_null($this->quantity_change)) {
            return '0';
        }

        $sign = $this->quantity_change >= 0 ? '+' : '';
        return $sign . $this->quantity_change;
    }

    /**
     * Get formatted prices
     */
    public function getFormattedPricesAttribute(): array
    {
        return [
            'unit_price_before' => $this->unit_price_before ? 'Rp ' . number_format($this->unit_price_before, 0, ',', '.') : '-',
            'unit_price_after' => $this->unit_price_after ? 'Rp ' . number_format($this->unit_price_after, 0, ',', '.') : '-',
            'total_price_before' => $this->total_price_before ? 'Rp ' . number_format($this->total_price_before, 0, ',', '.') : '-',
            'total_price_after' => $this->total_price_after ? 'Rp ' . number_format($this->total_price_after, 0, ',', '.') : '-',
        ];
    }

    /**
     * Get description based on action
     */
    public function getDescriptionAttribute(): string
    {
        $base = $this->action_label;

        if ($this->notes) {
            return $base . ': ' . $this->notes;
        }

        // Generate description based on action
        switch ($this->action) {
            case self::ACTION_QUANTITY_ADJUSTED:
                if (!is_null($this->quantity_before) && !is_null($this->quantity_after)) {
                    return "Kuantitas disesuaikan dari {$this->quantity_before} menjadi {$this->quantity_after} ({$this->quantity_change_with_sign})";
                }
                break;

            case self::ACTION_PRICE_ADJUSTED:
                if (!is_null($this->unit_price_before) && !is_null($this->unit_price_after)) {
                    $before = 'Rp ' . number_format($this->unit_price_before, 0, ',', '.');
                    $after = 'Rp ' . number_format($this->unit_price_after, 0, ',', '.');
                    return "Harga disesuaikan dari {$before} menjadi {$after} per unit";
                }
                break;

            case self::ACTION_STATUS_CHANGED:
                if ($this->from_status && $this->to_status) {
                    return "Status berubah dari {$this->from_status} menjadi {$this->to_status}";
                }
                break;

            case self::ACTION_LOCATION_CHANGED:
                $from = $this->fromLocation ? $this->fromLocation->full_path : 'Tidak diketahui';
                $to = $this->toLocation ? $this->toLocation->full_path : 'Tidak diketahui';
                return "Lokasi berubah dari {$from} ke {$to}";

            case self::ACTION_RECEIVED:
                if (!is_null($this->quantity_after)) {
                    return "Diterima {$this->quantity_after} unit";
                }
                break;
        }

        return $base;
    }

    /**
     * Get metadata array
     */
    public function getMetadataArray(): array
    {
        if (empty($this->metadata)) {
            return [];
        }

        return is_array($this->metadata) ? $this->metadata : json_decode($this->metadata, true);
    }

    /**
     * Get formatted created date
     */
    public function getFormattedDateAttribute(): string
    {
        return $this->created_at->format('d M Y H:i:s');
    }

    /**
     * Create a history record
     */
    public static function createHistory(array $data): self
    {
        // Ensure required fields
        if (!isset($data['purchase_item_id'])) {
            throw new \Exception('purchase_item_id is required');
        }

        if (!isset($data['action'])) {
            throw new \Exception('action is required');
        }

        // Get purchase item details if not provided
        $purchaseItem = PurchaseItem::find($data['purchase_item_id']);
        if ($purchaseItem) {
            if (!isset($data['purchase_id'])) {
                $data['purchase_id'] = $purchaseItem->purchase_id;
            }

            if (!isset($data['item_id'])) {
                $data['item_id'] = $purchaseItem->item_id;
            }

            // Set before values if not provided
            if (!isset($data['quantity_before'])) {
                $data['quantity_before'] = $purchaseItem->quantity;
            }

            if (!isset($data['unit_price_before'])) {
                $data['unit_price_before'] = $purchaseItem->unit_price;
            }

            if (!isset($data['total_price_before'])) {
                $data['total_price_before'] = $purchaseItem->total_price;
            }

            if (!isset($data['from_status'])) {
                $data['from_status'] = $purchaseItem->status;
            }
        }

        return self::create($data);
    }

    /**
     * Create receipt history
     */
    public static function createReceiptHistory(PurchaseItem $purchaseItem, float $receivedQuantity, string $notes = null): self
    {
        $action = $receivedQuantity < $purchaseItem->quantity ?
            self::ACTION_PARTIALLY_RECEIVED : self::ACTION_RECEIVED;

        return self::createHistory([
            'purchase_item_id' => $purchaseItem->id,
            'action' => $action,
            'quantity_after' => $receivedQuantity,
            'notes' => $notes ?? "Diterima {$receivedQuantity} unit",
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Create cancellation history
     */
    public static function createCancellationHistory(PurchaseItem $purchaseItem, string $reason = null): self
    {
        return self::createHistory([
            'purchase_item_id' => $purchaseItem->id,
            'action' => self::ACTION_CANCELLED,
            'quantity_after' => 0,
            'notes' => 'Dibatalkan' . ($reason ? ': ' . $reason : ''),
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Create quantity adjustment history
     */
    public static function createQuantityAdjustmentHistory(PurchaseItem $purchaseItem, float $newQuantity, string $notes = null): self
    {
        return self::createHistory([
            'purchase_item_id' => $purchaseItem->id,
            'action' => self::ACTION_QUANTITY_ADJUSTED,
            'quantity_after' => $newQuantity,
            'notes' => $notes ?? "Kuantitas disesuaikan menjadi {$newQuantity}",
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Create price adjustment history
     */
    public static function createPriceAdjustmentHistory(PurchaseItem $purchaseItem, float $newUnitPrice, string $notes = null): self
    {
        return self::createHistory([
            'purchase_item_id' => $purchaseItem->id,
            'action' => self::ACTION_PRICE_ADJUSTED,
            'unit_price_after' => $newUnitPrice,
            'notes' => $notes ?? "Harga disesuaikan menjadi Rp " . number_format($newUnitPrice, 0, ',', '.'),
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Create status change history
     */
    public static function createStatusChangeHistory(PurchaseItem $purchaseItem, string $newStatus, string $notes = null): self
    {
        return self::createHistory([
            'purchase_item_id' => $purchaseItem->id,
            'action' => self::ACTION_STATUS_CHANGED,
            'to_status' => $newStatus,
            'notes' => $notes ?? "Status berubah menjadi {$newStatus}",
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Create quality check history
     */
    public static function createQualityCheckHistory(PurchaseItem $purchaseItem, bool $passed, string $notes = null): self
    {
        $action = $passed ? self::ACTION_QUALITY_CHECK_PASSED : self::ACTION_QUALITY_CHECK_FAILED;

        return self::createHistory([
            'purchase_item_id' => $purchaseItem->id,
            'action' => $action,
            'notes' => $notes ?? ($passed ? 'Lulus quality check' : 'Gagal quality check'),
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Create return history
     */
    public static function createReturnHistory(PurchaseItem $purchaseItem, float $returnedQuantity, string $reason = null): self
    {
        $newQuantity = max(0, $purchaseItem->quantity - $returnedQuantity);

        return self::createHistory([
            'purchase_item_id' => $purchaseItem->id,
            'action' => self::ACTION_RETURNED,
            'quantity_after' => $newQuantity,
            'notes' => 'Dikembalikan ' . $returnedQuantity . ' unit' . ($reason ? ': ' . $reason : ''),
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Create damage history
     */
    public static function createDamageHistory(PurchaseItem $purchaseItem, float $damagedQuantity, string $reason = null): self
    {
        $newQuantity = max(0, $purchaseItem->quantity - $damagedQuantity);

        return self::createHistory([
            'purchase_item_id' => $purchaseItem->id,
            'action' => self::ACTION_DAMAGED,
            'quantity_after' => $newQuantity,
            'notes' => 'Rusak ' . $damagedQuantity . ' unit' . ($reason ? ': ' . $reason : ''),
            'created_by' => auth()->id(),
        ]);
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

        $totalHistories = $query->count();

        // Histories by action
        $historiesByAction = self::select('action', DB::raw('COUNT(*) as count'))
            ->groupBy('action')
            ->orderByDesc('count')
            ->get();

        // Recent activities
        $recentActivities = self::with(['purchaseItem', 'purchaseItem.item', 'purchase', 'creator'])
            ->latest()
            ->limit(10)
            ->get();

        // Most active purchase items
        $mostActiveItems = DB::table('purchase_item_histories')
            ->select('purchase_item_id', DB::raw('COUNT(*) as history_count'))
            ->groupBy('purchase_item_id')
            ->orderByDesc('history_count')
            ->limit(10)
            ->get()
            ->map(function ($row) {
                $purchaseItem = PurchaseItem::with('item')->find($row->purchase_item_id);
                return [
                    'purchase_item' => $purchaseItem,
                    'history_count' => $row->history_count,
                ];
            });

        // Total quantity received
        $totalQuantityReceived = self::where('action', self::ACTION_RECEIVED)
            ->sum('quantity_after');

        $totalQuantityCancelled = self::where('action', self::ACTION_CANCELLED)
            ->sum('quantity_before');

        $totalQuantityReturned = self::where('action', self::ACTION_RETURNED)
            ->sum(DB::raw('quantity_before - quantity_after'));

        // Common actions
        $commonActions = $historiesByAction->take(5)->pluck('count', 'action');

        return [
            'total_histories' => $totalHistories,
            'histories_by_action' => $historiesByAction,
            'recent_activities' => $recentActivities,
            'most_active_items' => $mostActiveItems,
            'total_quantity_received' => $totalQuantityReceived,
            'total_quantity_cancelled' => $totalQuantityCancelled,
            'total_quantity_returned' => $totalQuantityReturned,
            'common_actions' => $commonActions,
            'average_histories_per_day' => $totalHistories > 0 ? round($totalHistories / 30, 2) : 0,
        ];
    }

    /**
     * Get purchase item history
     */
    public static function getPurchaseItemHistory($purchaseItemId, $limit = 20)
    {
        return self::with(['creator', 'fromLocation', 'toLocation'])
            ->where('purchase_item_id', $purchaseItemId)
            ->orderByDesc('created_at')
            ->paginate($limit);
    }

    /**
     * Get purchase history
     */
    public static function getPurchaseHistory($purchaseId, $limit = 20)
    {
        return self::with(['purchaseItem', 'purchaseItem.item', 'creator'])
            ->where('purchase_id', $purchaseId)
            ->orderByDesc('created_at')
            ->paginate($limit);
    }

    /**
     * Get item purchase history
     */
    public static function getItemPurchaseHistory($itemId, $limit = 20)
    {
        return self::with(['purchase', 'purchaseItem', 'creator'])
            ->where('item_id', $itemId)
            ->orderByDesc('created_at')
            ->paginate($limit);
    }
}
