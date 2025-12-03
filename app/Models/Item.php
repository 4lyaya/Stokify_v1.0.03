<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Item extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'code',
        'name',
        'description',
        'stock_quantity',
        'min_stock',
        'unit_price',
        'unit_type',
        'purchase_price',
        'selling_price',
        'category_id',
        'supplier_id',
        'location',
        'status',
        'barcode',
        'image',
        'specifications',
        'weight',
        'dimension_length',
        'dimension_width',
        'dimension_height',
        'is_serialized',
        'is_batched',
        'expiry_date',
        'created_by',
        'updated_by',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'unit_price' => 'decimal:2',
        'purchase_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'weight' => 'decimal:2',
        'dimension_length' => 'decimal:2',
        'dimension_width' => 'decimal:2',
        'dimension_height' => 'decimal:2',
        'specifications' => 'array',
        'expiry_date' => 'date',
        'is_serialized' => 'boolean',
        'is_batched' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Status constants
     */
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_DISCONTINUED = 'discontinued';

    /**
     * Unit type constants
     */
    public const UNIT_PCS = 'pcs';
    public const UNIT_KG = 'kg';
    public const UNIT_GRAM = 'gram';
    public const UNIT_LITER = 'liter';
    public const UNIT_METER = 'meter';
    public const UNIT_BOX = 'box';
    public const UNIT_PACK = 'pack';
    public const UNIT_ROLL = 'roll';
    public const UNIT_SET = 'set';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($item) {
            if (empty($item->code)) {
                $item->code = self::generateItemCode();
            }

            // Set created_by jika tidak diisi
            if (empty($item->created_by) && auth()->check()) {
                $item->created_by = auth()->id();
            }
        });

        static::updating(function ($item) {
            // Set updated_by
            if (auth()->check()) {
                $item->updated_by = auth()->id();
            }

            // Check stock status and notify if needed
            $item->checkStockStatus();
        });

        static::created(function ($item) {
            // Log activity
            AuditLog::logModelChange('create', $item, [], $item->toArray(), 'Item created');
        });

        static::updated(function ($item) {
            // Log activity
            $oldData = $item->getOriginal();
            $newData = $item->toArray();
            AuditLog::logModelChange('update', $item, $oldData, $newData, 'Item updated');
        });

        static::deleted(function ($item) {
            // Log activity
            AuditLog::logModelChange('delete', $item, $item->toArray(), [], 'Item deleted');
        });
    }

    /**
     * Generate unique item code
     */
    public static function generateItemCode(): string
    {
        $prefix = 'ITM';
        $date = now()->format('ym');
        $latest = self::where('code', 'like', "{$prefix}{$date}%")
            ->latest('id')
            ->first();

        $sequence = $latest ? (int) substr($latest->code, -4) + 1 : 1;

        return sprintf('%s%s%04d', $prefix, $date, $sequence);
    }

    /**
     * Relationships
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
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
        return $this->hasMany(History::class);
    }

    public function stockAdjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function serialNumbers(): HasMany
    {
        return $this->hasMany(SerialNumber::class);
    }

    public function batchNumbers(): HasMany
    {
        return $this->hasMany(BatchNumber::class);
    }

    /**
     * Scopes
     */
    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeLowStock($query)
    {
        return $query->whereColumn('stock_quantity', '<=', 'min_stock');
    }

    public function scopeOutOfStock($query)
    {
        return $query->where('stock_quantity', '<=', 0);
    }

    public function scopeByCategory($query, $categoryId)
    {
        return $query->where('category_id', $categoryId);
    }

    public function scopeBySupplier($query, $supplierId)
    {
        return $query->where('supplier_id', $supplierId);
    }

    public function scopeByLocation($query, $location)
    {
        return $query->where('location', 'like', "%{$location}%");
    }

    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('code', 'like', "%{$searchTerm}%")
                ->orWhere('name', 'like', "%{$searchTerm}%")
                ->orWhere('description', 'like', "%{$searchTerm}%")
                ->orWhere('barcode', 'like', "%{$searchTerm}%")
                ->orWhereHas('category', function ($categoryQuery) use ($searchTerm) {
                    $categoryQuery->where('name', 'like', "%{$searchTerm}%");
                });
        });
    }

    public function scopeExpiringSoon($query, $days = 30)
    {
        return $query->whereNotNull('expiry_date')
            ->where('expiry_date', '<=', now()->addDays($days))
            ->where('expiry_date', '>', now());
    }

    public function scopeExpired($query)
    {
        return $query->whereNotNull('expiry_date')
            ->where('expiry_date', '<', now());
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
            self::STATUS_INACTIVE => 'Tidak Aktif',
            self::STATUS_DISCONTINUED => 'Dihentikan',
        ];

        return $statuses[$this->status] ?? $this->status;
    }

    /**
     * Get unit type label
     */
    public function getUnitTypeLabelAttribute(): string
    {
        $units = [
            self::UNIT_PCS => 'Pcs',
            self::UNIT_KG => 'Kg',
            self::UNIT_GRAM => 'Gram',
            self::UNIT_LITER => 'Liter',
            self::UNIT_METER => 'Meter',
            self::UNIT_BOX => 'Box',
            self::UNIT_PACK => 'Pack',
            self::UNIT_ROLL => 'Roll',
            self::UNIT_SET => 'Set',
        ];

        return $units[$this->unit_type] ?? $this->unit_type;
    }

    /**
     * Get total stock value
     */
    public function getStockValueAttribute(): float
    {
        return $this->stock_quantity * $this->unit_price;
    }

    /**
     * Check if stock is low
     */
    public function isLowStock(): bool
    {
        return $this->stock_quantity <= $this->min_stock;
    }

    /**
     * Check if out of stock
     */
    public function isOutOfStock(): bool
    {
        return $this->stock_quantity <= 0;
    }

    /**
     * Check if item is active
     */
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Check if item has serial numbers
     */
    public function hasSerialNumbers(): bool
    {
        return $this->is_serialized;
    }

    /**
     * Check if item has batch numbers
     */
    public function hasBatchNumbers(): bool
    {
        return $this->is_batched;
    }

    /**
     * Check if item is expiring soon
     */
    public function isExpiringSoon($days = 30): bool
    {
        if (!$this->expiry_date) {
            return false;
        }

        return $this->expiry_date <= now()->addDays($days) &&
            $this->expiry_date > now();
    }

    /**
     * Check if item is expired
     */
    public function isExpired(): bool
    {
        if (!$this->expiry_date) {
            return false;
        }

        return $this->expiry_date < now();
    }

    /**
     * Get image URL
     */
    public function getImageUrlAttribute(): ?string
    {
        if (!$this->image) {
            return null;
        }

        return asset('storage/items/' . $this->image);
    }

    /**
     * Get default image URL
     */
    public function getDefaultImageUrlAttribute(): string
    {
        return "https://ui-avatars.com/api/?name=" . urlencode($this->name) . "&background=random&color=fff&size=128";
    }

    /**
     * Increase stock quantity
     */
    public function increaseStock(int $quantity, array $options = []): bool
    {
        if ($quantity <= 0) {
            return false;
        }

        $this->stock_quantity += $quantity;

        // Update other fields if provided
        if (isset($options['unit_price'])) {
            $this->unit_price = $options['unit_price'];
        }

        if (isset($options['purchase_price'])) {
            $this->purchase_price = $options['purchase_price'];
        }

        return $this->save();
    }

    /**
     * Decrease stock quantity
     */
    public function decreaseStock(int $quantity): bool
    {
        if ($quantity <= 0 || $quantity > $this->stock_quantity) {
            return false;
        }

        $this->stock_quantity -= $quantity;
        return $this->save();
    }

    /**
     * Check stock status and notify if needed
     */
    public function checkStockStatus(): void
    {
        $oldStock = $this->getOriginal('stock_quantity');
        $newStock = $this->stock_quantity;

        // Notify if stock becomes low or out of stock
        if ($oldStock > $this->min_stock && $newStock <= $this->min_stock) {
            $this->notifyLowStock();
        }

        if ($oldStock > 0 && $newStock <= 0) {
            $this->notifyOutOfStock();
        }
    }

    /**
     * Notify low stock
     */
    protected function notifyLowStock(): void
    {
        $users = User::whereIn('role', ['admin_gudang', 'supervisor'])
            ->where('status', 'active')
            ->get();

        foreach ($users as $user) {
            $user->notify(new \App\Notifications\ItemLowStockNotification($this));
        }
    }

    /**
     * Notify out of stock
     */
    protected function notifyOutOfStock(): void
    {
        $users = User::whereIn('role', ['admin_gudang', 'supervisor'])
            ->where('status', 'active')
            ->get();

        foreach ($users as $user) {
            $user->notify(new \App\Notifications\ItemOutOfStockNotification($this));
        }
    }

    /**
     * Get item specifications as array
     */
    public function getSpecificationsArray(): array
    {
        if (empty($this->specifications)) {
            return [];
        }

        return is_array($this->specifications) ? $this->specifications : json_decode($this->specifications, true);
    }

    /**
     * Get item specifications as HTML
     */
    public function getSpecificationsHtml(): string
    {
        $specs = $this->getSpecificationsArray();

        if (empty($specs)) {
            return '-';
        }

        $html = '<ul class="list-unstyled mb-0">';
        foreach ($specs as $key => $value) {
            $html .= "<li><strong>{$key}:</strong> {$value}</li>";
        }
        $html .= '</ul>';

        return $html;
    }

    /**
     * Get stock status color
     */
    public function getStockStatusColorAttribute(): string
    {
        if ($this->isOutOfStock()) {
            return 'danger';
        }

        if ($this->isLowStock()) {
            return 'warning';
        }

        return 'success';
    }

    /**
     * Get stock status text
     */
    public function getStockStatusTextAttribute(): string
    {
        if ($this->isOutOfStock()) {
            return 'Habis';
        }

        if ($this->isLowStock()) {
            return 'Hampir Habis';
        }

        return 'Aman';
    }

    /**
     * Get item summary for reporting
     */
    public function getItemSummaryAttribute(): string
    {
        return sprintf(
            '%s (%s) - Stok: %d %s - Harga: %s',
            $this->name,
            $this->code,
            $this->stock_quantity,
            $this->unit_type_label,
            number_format($this->unit_price, 2)
        );
    }

    /**
     * Get item movement history
     */
    public function getMovementHistory($limit = 10)
    {
        return $this->histories()
            ->with('user')
            ->latest()
            ->limit($limit)
            ->get();
    }

    /**
     * Get item adjustment history
     */
    public function getAdjustmentHistory($limit = 10)
    {
        return $this->stockAdjustments()
            ->with(['adjuster', 'approver'])
            ->latest()
            ->limit($limit)
            ->get();
    }

    /**
     * Get statistics for dashboard
     */
    public static function getStatistics(): array
    {
        $totalItems = self::count();
        $activeItems = self::active()->count();
        $lowStockItems = self::active()->lowStock()->count();
        $outOfStockItems = self::active()->outOfStock()->count();
        $discontinuedItems = self::where('status', self::STATUS_DISCONTINUED)->count();

        $totalStockValue = self::sum(DB::raw('stock_quantity * unit_price'));
        $avgStockValue = $totalItems > 0 ? $totalStockValue / $totalItems : 0;

        return [
            'total_items' => $totalItems,
            'active_items' => $activeItems,
            'low_stock_items' => $lowStockItems,
            'out_of_stock_items' => $outOfStockItems,
            'discontinued_items' => $discontinuedItems,
            'total_stock_value' => $totalStockValue,
            'avg_stock_value' => $avgStockValue,
            'low_stock_percentage' => $activeItems > 0 ? round(($lowStockItems / $activeItems) * 100, 2) : 0,
        ];
    }
}
