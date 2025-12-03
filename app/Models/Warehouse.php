<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Warehouse extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'type',
        'parent_id',
        'address',
        'city',
        'state',
        'country',
        'postal_code',
        'area',
        'capacity',
        'contact_person',
        'contact_phone',
        'contact_email',
        'status',
        'is_default',
        'zones',
        'rack_configuration',
        'notes',
        'manager_id',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'area' => 'decimal:2',
        'capacity' => 'decimal:2',
        'zones' => 'array',
        'rack_configuration' => 'array',
        'is_default' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Type constants
     */
    public const TYPE_WAREHOUSE = 'warehouse';
    public const TYPE_STORE = 'store';
    public const TYPE_SHELF = 'shelf';
    public const TYPE_BIN = 'bin';

    /**
     * Status constants
     */
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_MAINTENANCE = 'maintenance';
    public const STATUS_CLOSED = 'closed';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($warehouse) {
            // Generate code if not provided
            if (empty($warehouse->code)) {
                $warehouse->code = self::generateWarehouseCode();
            }

            // Set created_by if not set
            if (empty($warehouse->created_by) && auth()->check()) {
                $warehouse->created_by = auth()->id();
            }

            // If this is set as default, unset other defaults
            if ($warehouse->is_default) {
                self::where('is_default', true)->update(['is_default' => false]);
            }
        });

        static::updating(function ($warehouse) {
            // Set updated_by
            if (auth()->check()) {
                $warehouse->updated_by = auth()->id();
            }

            // If this is set as default, unset other defaults
            if ($warehouse->is_default && $warehouse->isDirty('is_default')) {
                self::where('id', '!=', $warehouse->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }
        });

        static::created(function ($warehouse) {
            // Log activity
            AuditLog::logModelChange('create', $warehouse, [], $warehouse->toArray(), 'Warehouse created');
        });

        static::updated(function ($warehouse) {
            // Log activity
            $oldData = $warehouse->getOriginal();
            $newData = $warehouse->toArray();
            AuditLog::logModelChange('update', $warehouse, $oldData, $newData, 'Warehouse updated');
        });

        static::deleted(function ($warehouse) {
            // Log activity
            AuditLog::logModelChange('delete', $warehouse, $warehouse->toArray(), [], 'Warehouse deleted');
        });
    }

    /**
     * Generate unique warehouse code
     */
    public static function generateWarehouseCode(): string
    {
        $prefix = 'WH';
        $latest = self::where('code', 'like', "{$prefix}%")
            ->latest('id')
            ->first();

        $sequence = $latest ? (int) substr($latest->code, 2) + 1 : 1;

        return sprintf('%s%03d', $prefix, $sequence);
    }

    /**
     * Relationships
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'warehouse_id');
    }

    public function sourceTransactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'source_warehouse_id');
    }

    public function destinationTransactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'destination_warehouse_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function serialNumbers(): HasMany
    {
        return $this->hasMany(SerialNumber::class, 'current_location_id');
    }

    public function batchNumbers(): HasMany
    {
        return $this->hasMany(BatchNumber::class, 'location_id');
    }

    /**
     * Scopes
     */
    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    public function scopeRoot($query)
    {
        return $query->whereNull('parent_id');
    }

    public function scopeByType($query, $type)
    {
        return $query->where('type', $type);
    }

    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('name', 'like', "%{$searchTerm}%")
                ->orWhere('code', 'like', "%{$searchTerm}%")
                ->orWhere('address', 'like', "%{$searchTerm}%")
                ->orWhere('city', 'like', "%{$searchTerm}%");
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
            self::TYPE_WAREHOUSE => 'Gudang',
            self::TYPE_STORE => 'Toko',
            self::TYPE_SHELF => 'Rak',
            self::TYPE_BIN => 'Bin',
        ];

        return $types[$this->type] ?? ucfirst($this->type);
    }

    /**
     * Get status label
     */
    public function getStatusLabelAttribute(): string
    {
        $statuses = [
            self::STATUS_ACTIVE => 'Aktif',
            self::STATUS_INACTIVE => 'Tidak Aktif',
            self::STATUS_MAINTENANCE => 'Perawatan',
            self::STATUS_CLOSED => 'Ditutup',
        ];

        return $statuses[$this->status] ?? ucfirst($this->status);
    }

    /**
     * Check if warehouse is active
     */
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Check if warehouse is default
     */
    public function isDefault(): bool
    {
        return $this->is_default;
    }

    /**
     * Check if warehouse has parent
     */
    public function hasParent(): bool
    {
        return !is_null($this->parent_id);
    }

    /**
     * Check if warehouse has children
     */
    public function hasChildren(): bool
    {
        return $this->children()->exists();
    }

    /**
     * Get full path name
     */
    public function getFullPathAttribute(): string
    {
        $path = $this->name;
        $parent = $this->parent;

        while ($parent) {
            $path = $parent->name . ' > ' . $path;
            $parent = $parent->parent;
        }

        return $path;
    }

    /**
     * Get all descendant IDs (including self)
     */
    public function getAllDescendantIds(): array
    {
        $ids = [$this->id];

        foreach ($this->children as $child) {
            $ids = array_merge($ids, $child->getAllDescendantIds());
        }

        return $ids;
    }

    /**
     * Get zones array
     */
    public function getZonesArray(): array
    {
        if (empty($this->zones)) {
            return [];
        }

        return is_array($this->zones) ? $this->zones : json_decode($this->zones, true);
    }

    /**
     * Get rack configuration
     */
    public function getRackConfigurationArray(): array
    {
        if (empty($this->rack_configuration)) {
            return [];
        }

        return is_array($this->rack_configuration) ? $this->rack_configuration : json_decode($this->rack_configuration, true);
    }

    /**
     * Get capacity usage percentage
     */
    public function getCapacityUsageAttribute(): float
    {
        if (!$this->capacity) {
            return 0;
        }

        // Calculate current stock value in this warehouse
        $currentStockValue = $this->items()->sum(DB::raw('stock_quantity * unit_price'));

        return min(100, ($currentStockValue / $this->capacity) * 100);
    }

    /**
     * Get item count in warehouse
     */
    public function getItemCountAttribute(): int
    {
        return $this->items()->count();
    }

    /**
     * Get stock value in warehouse
     */
    public function getStockValueAttribute(): float
    {
        return $this->items()->sum(DB::raw('stock_quantity * unit_price'));
    }

    /**
     * Get statistics for dashboard
     */
    public static function getStatistics(): array
    {
        $totalWarehouses = self::count();
        $activeWarehouses = self::active()->count();
        $defaultWarehouse = self::default()->first();

        // Warehouses by type
        $warehousesByType = self::select('type', DB::raw('COUNT(*) as count'))
            ->groupBy('type')
            ->get()
            ->pluck('count', 'type');

        // Total capacity and usage
        $totalCapacity = self::sum('capacity');
        $totalStockValue = DB::table('items')->sum(DB::raw('stock_quantity * unit_price'));
        $capacityUsage = $totalCapacity > 0 ? ($totalStockValue / $totalCapacity) * 100 : 0;

        // Warehouses with highest stock value
        $topWarehouses = self::withCount('items')
            ->withSum(['items as stock_value' => function ($query) {
                $query->select(DB::raw('SUM(stock_quantity * unit_price)'));
            }])
            ->orderByDesc('stock_value')
            ->limit(5)
            ->get();

        return [
            'total_warehouses' => $totalWarehouses,
            'active_warehouses' => $activeWarehouses,
            'default_warehouse' => $defaultWarehouse,
            'warehouses_by_type' => $warehousesByType,
            'total_capacity' => $totalCapacity,
            'total_stock_value' => $totalStockValue,
            'capacity_usage_percentage' => round($capacityUsage, 2),
            'top_warehouses' => $topWarehouses,
            'inactive_percentage' => $totalWarehouses > 0 ? round((($totalWarehouses - $activeWarehouses) / $totalWarehouses) * 100, 2) : 0,
        ];
    }

    /**
     * Get warehouse options for select
     */
    public static function getSelectOptions(): array
    {
        $options = [];
        $warehouses = self::active()
            ->orderBy('name')
            ->get();

        foreach ($warehouses as $warehouse) {
            $options[$warehouse->id] = $warehouse->full_path;
        }

        return $options;
    }
}
