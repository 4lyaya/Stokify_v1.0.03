<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Category extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'code',
        'name',
        'slug',
        'description',
        'image',
        'status',
        'sort_order',
        'parent_id',
        'created_by',
        'updated_by',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Status constants
     */
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($category) {
            // Generate code if not provided
            if (empty($category->code)) {
                $category->code = self::generateCategoryCode();
            }

            // Generate slug if not provided
            if (empty($category->slug)) {
                $category->slug = Str::slug($category->name);
            }

            // Set created_by if not set
            if (empty($category->created_by) && auth()->check()) {
                $category->created_by = auth()->id();
            }
        });

        static::updating(function ($category) {
            // Update slug if name changed
            if ($category->isDirty('name') && empty($category->slug)) {
                $category->slug = Str::slug($category->name);
            }

            // Set updated_by
            if (auth()->check()) {
                $category->updated_by = auth()->id();
            }
        });

        static::created(function ($category) {
            // Log activity
            AuditLog::logModelChange('create', $category, [], $category->toArray(), 'Category created');
        });

        static::updated(function ($category) {
            // Log activity
            $oldData = $category->getOriginal();
            $newData = $category->toArray();
            AuditLog::logModelChange('update', $category, $oldData, $newData, 'Category updated');
        });

        static::deleted(function ($category) {
            // Log activity
            AuditLog::logModelChange('delete', $category, $category->toArray(), [], 'Category deleted');
        });
    }

    /**
     * Generate unique category code
     */
    public static function generateCategoryCode(): string
    {
        $prefix = 'CAT';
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
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('sort_order');
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    public function activeItems(): HasMany
    {
        return $this->hasMany(Item::class)->where('status', Item::STATUS_ACTIVE);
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

    public function scopeRoot($query)
    {
        return $query->whereNull('parent_id');
    }

    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('name', 'like', "%{$searchTerm}%")
                ->orWhere('code', 'like', "%{$searchTerm}%")
                ->orWhere('description', 'like', "%{$searchTerm}%");
        });
    }

    public function scopeWithItemsCount($query)
    {
        return $query->withCount(['items', 'activeItems']);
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
        ];

        return $statuses[$this->status] ?? $this->status;
    }

    /**
     * Check if category is active
     */
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Check if category has parent
     */
    public function hasParent(): bool
    {
        return !is_null($this->parent_id);
    }

    /**
     * Check if category has children
     */
    public function hasChildren(): bool
    {
        return $this->children()->exists();
    }

    /**
     * Check if category has items
     */
    public function hasItems(): bool
    {
        return $this->items()->exists();
    }

    /**
     * Get image URL
     */
    public function getImageUrlAttribute(): ?string
    {
        if (!$this->image) {
            return null;
        }

        return asset('storage/categories/' . $this->image);
    }

    /**
     * Get default image URL
     */
    public function getDefaultImageUrlAttribute(): string
    {
        return "https://ui-avatars.com/api/?name=" . urlencode($this->name) . "&background=random&color=fff&size=128";
    }

    /**
     * Get breadcrumb path
     */
    public function getBreadcrumbAttribute(): array
    {
        $breadcrumb = [];
        $current = $this;

        while ($current) {
            $breadcrumb[] = [
                'id' => $current->id,
                'name' => $current->name,
                'slug' => $current->slug,
            ];
            $current = $current->parent;
        }

        return array_reverse($breadcrumb);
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
     * Get nested tree structure
     */
    public static function getTree(): array
    {
        $categories = self::with('children')
            ->whereNull('parent_id')
            ->orderBy('sort_order')
            ->get();

        return self::buildTree($categories);
    }

    /**
     * Build nested tree
     */
    private static function buildTree($categories, $level = 0): array
    {
        $tree = [];

        foreach ($categories as $category) {
            $item = [
                'id' => $category->id,
                'name' => $category->name,
                'code' => $category->code,
                'status' => $category->status,
                'level' => $level,
                'has_children' => $category->children->isNotEmpty(),
                'items_count' => $category->items_count ?? $category->items()->count(),
                'active_items_count' => $category->active_items_count ?? $category->activeItems()->count(),
            ];

            if ($category->children->isNotEmpty()) {
                $item['children'] = self::buildTree($category->children, $level + 1);
            }

            $tree[] = $item;
        }

        return $tree;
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
     * Get statistics for dashboard
     */
    public static function getStatistics(): array
    {
        $totalCategories = self::count();
        $activeCategories = self::active()->count();
        $categoriesWithItems = self::has('items')->count();
        $rootCategories = self::root()->count();
        $nestedCategories = $totalCategories - $rootCategories;

        // Top 5 categories by item count
        $topCategories = self::withCount('items')
            ->orderByDesc('items_count')
            ->limit(5)
            ->get();

        return [
            'total_categories' => $totalCategories,
            'active_categories' => $activeCategories,
            'categories_with_items' => $categoriesWithItems,
            'root_categories' => $rootCategories,
            'nested_categories' => $nestedCategories,
            'top_categories' => $topCategories,
            'inactive_percentage' => $totalCategories > 0 ? round((($totalCategories - $activeCategories) / $totalCategories) * 100, 2) : 0,
        ];
    }

    /**
     * Get category options for select dropdown
     */
    public static function getSelectOptions(): array
    {
        $options = [];
        $categories = self::active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        foreach ($categories as $category) {
            $options[$category->id] = $category->full_path;
        }

        return $options;
    }

    /**
     * Validate if category can be deleted
     */
    public function canBeDeleted(): array
    {
        $errors = [];

        // Check if category has items
        if ($this->items()->exists()) {
            $errors[] = 'Kategori memiliki item yang terkait.';
        }

        // Check if category has children
        if ($this->children()->exists()) {
            $errors[] = 'Kategori memiliki sub-kategori.';
        }

        return [
            'can_delete' => empty($errors),
            'errors' => $errors,
        ];
    }

    /**
     * Move items to another category before deletion
     */
    public function moveItemsToCategory(Category $targetCategory): int
    {
        return $this->items()->update(['category_id' => $targetCategory->id]);
    }

    /**
     * Move children to parent category before deletion
     */
    public function moveChildrenToParent(): int
    {
        $count = 0;

        foreach ($this->children as $child) {
            $child->parent_id = $this->parent_id;
            if ($child->save()) {
                $count++;
            }
        }

        return $count;
    }
}
