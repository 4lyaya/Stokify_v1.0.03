<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Location extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'code',
        'name',
        'type',
        'parent_id',
        'warehouse_id',
        'zone',
        'row',
        'column',
        'level',
        'capacity',
        'width',
        'height',
        'depth',
        'current_utilization',
        'status',
        'is_pickable',
        'is_storable',
        'notes',
        'dimensions',
        'created_by',
        'updated_by',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'capacity' => 'decimal:2',
        'width' => 'decimal:2',
        'height' => 'decimal:2',
        'depth' => 'decimal:2',
        'current_utilization' => 'decimal:2',
        'is_pickable' => 'boolean',
        'is_storable' => 'boolean',
        'dimensions' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Type constants
     */
    public const TYPE_SHELF = 'shelf';
    public const TYPE_RACK = 'rack';
    public const TYPE_BIN = 'bin';
    public const TYPE_ROOM = 'room';
    public const TYPE_AREA = 'area';

    /**
     * Status constants
     */
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_MAINTENANCE = 'maintenance';
    public const STATUS_FULL = 'full';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($location) {
            // Generate code if not provided
            if (empty($location->code)) {
                $location->code = self::generateLocationCode();
            }

            // Set created_by if not set
            if (empty($location->created_by) && auth()->check()) {
                $location->created_by = auth()->id();
            }

            // Generate name from coordinates if not provided
            if (empty($location->name) && $location->zone && $location->row && $location->column && $location->level) {
                $location->name = sprintf(
                    '%s-%s-%s-%s',
                    $location->zone,
                    $location->row,
                    $location->column,
                    $location->level
                );
            }
        });

        static::updating(function ($location) {
            // Set updated_by
            if (auth()->check()) {
                $location->updated_by = auth()->id();
            }

            // Generate name from coordinates if not provided and coordinates changed
            if ((empty($location->name) || $location->isDirty(['zone', 'row', 'column', 'level'])) &&
                $location->zone && $location->row && $location->column && $location->level
            ) {
                $location->name = sprintf(
                    '%s-%s-%s-%s',
                    $location->zone,
                    $location->row,
                    $location->column,
                    $location->level
                );
            }
        });

        static::created(function ($location) {
            // Log activity
            AuditLog::logModelChange('create', $location, [], $location->toArray(), 'Location created');
        });

        static::updated(function ($location) {
            // Log activity
            $oldData = $location->getOriginal();
            $newData = $location->toArray();
            AuditLog::logModelChange('update', $location, $oldData, $newData, 'Location updated');
        });

        static::deleted(function ($location) {
            // Log activity
            AuditLog::logModelChange('delete', $location, $location->toArray(), [], 'Location deleted');
        });
    }

    /**
     * Generate unique location code
     */
    public static function generateLocationCode(): string
    {
        $prefix = 'LOC';
        $latest = self::where('code', 'like', "{$prefix}%")
            ->latest('id')
            ->first();

        $sequence = $latest ? (int) substr($latest->code, 3) + 1 : 1;

        return sprintf('%s%04d', $prefix, $sequence);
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
        return $this->hasMany(self::class, 'parent_id')->orderBy('zone')->orderBy('row')->orderBy('column')->orderBy('level');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function serialNumbers(): HasMany
    {
        return $this->hasMany(SerialNumber::class, 'current_location_id');
    }

    public function batchNumbers(): HasMany
    {
        return $this->hasMany(BatchNumber::class, 'location_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'location');
    }

    public function sourceHistories(): HasMany
    {
        return $this->hasMany(History::class, 'source_location_id');
    }

    public function destinationHistories(): HasMany
    {
        return $this->hasMany(History::class, 'destination_location_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Scopes
     */
    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopePickable($query)
    {
        return $query->where('is_pickable', true);
    }

    public function scopeStorable($query)
    {
        return $query->where('is_storable', true);
    }

    public function scopeByWarehouse($query, $warehouseId)
    {
        return $query->where('warehouse_id', $warehouseId);
    }

    public function scopeByType($query, $type)
    {
        return $query->where('type', $type);
    }

    public function scopeByZone($query, $zone)
    {
        return $query->where('zone', $zone);
    }

    public function scopeRoot($query)
    {
        return $query->whereNull('parent_id');
    }

    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('name', 'like', "%{$searchTerm}%")
                ->orWhere('code', 'like', "%{$searchTerm}%")
                ->orWhere('zone', 'like', "%{$searchTerm}%")
                ->orWhere('row', 'like', "%{$searchTerm}%")
                ->orWhere('column', 'like', "%{$searchTerm}%")
                ->orWhere('level', 'like', "%{$searchTerm}%");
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
            self::TYPE_SHELF => 'Rak',
            self::TYPE_RACK => 'Gantungan',
            self::TYPE_BIN => 'Bin',
            self::TYPE_ROOM => 'Ruangan',
            self::TYPE_AREA => 'Area',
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
            self::STATUS_FULL => 'Penuh',
        ];

        return $statuses[$this->status] ?? ucfirst($this->status);
    }

    /**
     * Check if location is active
     */
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Check if location is pickable
     */
    public function isPickable(): bool
    {
        return $this->is_pickable && $this->isActive();
    }

    /**
     * Check if location is storable
     */
    public function isStorable(): bool
    {
        return $this->is_storable && $this->isActive();
    }

    /**
     * Check if location is full
     */
    public function isFull(): bool
    {
        return $this->status === self::STATUS_FULL || $this->current_utilization >= 100;
    }

    /**
     * Check if location has parent
     */
    public function hasParent(): bool
    {
        return !is_null($this->parent_id);
    }

    /**
     * Check if location has children
     */
    public function hasChildren(): bool
    {
        return $this->children()->exists();
    }

    /**
     * Get full location code (with parent hierarchy)
     */
    public function getFullCodeAttribute(): string
    {
        $codes = [$this->code];
        $parent = $this->parent;

        while ($parent) {
            $codes[] = $parent->code;
            $parent = $parent->parent;
        }

        return implode(' > ', array_reverse($codes));
    }

    /**
     * Get full location path
     */
    public function getFullPathAttribute(): string
    {
        $path = $this->name;
        $parent = $this->parent;

        while ($parent) {
            $path = $parent->name . ' > ' . $path;
            $parent = $parent->parent;
        }

        if ($this->warehouse) {
            $path = $this->warehouse->name . ' > ' . $path;
        }

        return $path;
    }

    /**
     * Get location coordinates
     */
    public function getCoordinatesAttribute(): string
    {
        $parts = [];

        if ($this->zone) $parts[] = 'Zona ' . $this->zone;
        if ($this->row) $parts[] = 'Baris ' . $this->row;
        if ($this->column) $parts[] = 'Kolom ' . $this->column;
        if ($this->level) $parts[] = 'Tingkat ' . $this->level;

        return implode(', ', $parts);
    }

    /**
     * Get dimensions summary
     */
    public function getDimensionsSummaryAttribute(): string
    {
        $dimensions = [];

        if ($this->width) $dimensions[] = 'W: ' . $this->width . 'cm';
        if ($this->height) $dimensions[] = 'H: ' . $this->height . 'cm';
        if ($this->depth) $dimensions[] = 'D: ' . $this->depth . 'cm';

        if (!empty($dimensions)) {
            return implode(' × ', $dimensions);
        }

        return '-';
    }

    /**
     * Get volume (if all dimensions available)
     */
    public function getVolumeAttribute(): ?float
    {
        if ($this->width && $this->height && $this->depth) {
            return $this->width * $this->height * $this->depth;
        }

        return null;
    }

    /**
     * Get dimensions array
     */
    public function getDimensionsArray(): array
    {
        if (empty($this->dimensions)) {
            return [];
        }

        return is_array($this->dimensions) ? $this->dimensions : json_decode($this->dimensions, true);
    }

    /**
     * Update utilization percentage
     */
    public function updateUtilization(): void
    {
        if (!$this->capacity) {
            $this->current_utilization = 0;
            $this->save();
            return;
        }

        // Calculate current utilization based on items in this location
        // This is a simplified calculation - you might want to adjust based on your business logic
        $itemValue = $this->items()->sum(DB::raw('stock_quantity * unit_price'));

        $utilization = ($itemValue / $this->capacity) * 100;
        $this->current_utilization = min(100, $utilization);

        // Update status if full
        if ($this->current_utilization >= 100) {
            $this->status = self::STATUS_FULL;
        } elseif ($this->status === self::STATUS_FULL) {
            $this->status = self::STATUS_ACTIVE;
        }

        $this->save();
    }

    /**
     * Get available capacity
     */
    public function getAvailableCapacityAttribute(): float
    {
        if (!$this->capacity) {
            return 0;
        }

        return max(0, $this->capacity * (1 - ($this->current_utilization / 100)));
    }

    /**
     * Get item count in location
     */
    public function getItemCountAttribute(): int
    {
        return $this->items()->count();
    }

    /**
     * Get serial number count in location
     */
    public function getSerialNumberCountAttribute(): int
    {
        return $this->serialNumbers()->count();
    }

    /**
     * Get batch number count in location
     */
    public function getBatchNumberCountAttribute(): int
    {
        return $this->batchNumbers()->count();
    }

    /**
     * Get statistics for dashboard
     */
    public static function getStatistics(): array
    {
        $totalLocations = self::count();
        $activeLocations = self::active()->count();
        $fullLocations = self::where('status', self::STATUS_FULL)->count();
        $pickableLocations = self::pickable()->count();
        $storableLocations = self::storable()->count();

        // Locations by type
        $locationsByType = self::select('type', DB::raw('COUNT(*) as count'))
            ->groupBy('type')
            ->get()
            ->pluck('count', 'type');

        // Average utilization
        $averageUtilization = self::avg('current_utilization');

        // Locations with high utilization (>80%)
        $highUtilizationLocations = self::where('current_utilization', '>=', 80)
            ->where('status', '!=', self::STATUS_FULL)
            ->count();

        // Warehouse with most locations
        $topWarehouses = DB::table('locations')
            ->select('warehouse_id', DB::raw('COUNT(*) as location_count'))
            ->whereNotNull('warehouse_id')
            ->groupBy('warehouse_id')
            ->orderByDesc('location_count')
            ->limit(5)
            ->get()
            ->map(function ($row) {
                $warehouse = Warehouse::find($row->warehouse_id);
                return [
                    'warehouse' => $warehouse,
                    'location_count' => $row->location_count,
                ];
            });

        return [
            'total_locations' => $totalLocations,
            'active_locations' => $activeLocations,
            'full_locations' => $fullLocations,
            'pickable_locations' => $pickableLocations,
            'storable_locations' => $storableLocations,
            'locations_by_type' => $locationsByType,
            'average_utilization' => round($averageUtilization, 2),
            'high_utilization_locations' => $highUtilizationLocations,
            'top_warehouses' => $topWarehouses,
            'utilization_percentage' => $totalLocations > 0 ? round(($activeLocations / $totalLocations) * 100, 2) : 0,
        ];
    }

    /**
     * Get location options for select
     */
    public static function getSelectOptions(): array
    {
        $options = [];
        $locations = self::with('warehouse')
            ->active()
            ->storable()
            ->orderBy('warehouse_id')
            ->orderBy('zone')
            ->orderBy('row')
            ->orderBy('column')
            ->orderBy('level')
            ->get();

        foreach ($locations as $location) {
            $warehouseName = $location->warehouse ? $location->warehouse->name . ' - ' : '';
            $options[$location->id] = $warehouseName . $location->full_path;
        }

        return $options;
    }

    /**
     * Get next available location in sequence
     */
    public static function getNextAvailableLocation($warehouseId = null, $zone = null): ?self
    {
        $query = self::active()->storable()->where('current_utilization', '<', 80);

        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }

        if ($zone) {
            $query->where('zone', $zone);
        }

        return $query->orderBy('current_utilization')
            ->orderBy('zone')
            ->orderBy('row')
            ->orderBy('column')
            ->orderBy('level')
            ->first();
    }

    /**
     * Validate if location can be deleted
     */
    public function canBeDeleted(): array
    {
        $errors = [];

        // Check if location has items
        if ($this->items()->exists()) {
            $errors[] = 'Lokasi memiliki item yang terkait.';
        }

        // Check if location has serial numbers
        if ($this->serialNumbers()->exists()) {
            $errors[] = 'Lokasi memiliki serial number yang terkait.';
        }

        // Check if location has batch numbers
        if ($this->batchNumbers()->exists()) {
            $errors[] = 'Lokasi memiliki batch number yang terkait.';
        }

        // Check if location has children
        if ($this->children()->exists()) {
            $errors[] = 'Lokasi memiliki sub-lokasi.';
        }

        // Check if location has history
        if ($this->sourceHistories()->exists() || $this->destinationHistories()->exists()) {
            $errors[] = 'Lokasi memiliki riwayat transaksi.';
        }

        return [
            'can_delete' => empty($errors),
            'errors' => $errors,
        ];
    }
}
