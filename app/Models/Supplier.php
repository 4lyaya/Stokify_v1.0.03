<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'code',
        'name',
        'email',
        'phone',
        'contact_person',
        'contact_phone',
        'address',
        'city',
        'state',
        'country',
        'postal_code',
        'website',
        'tax_id',
        'status',
        'payment_terms',
        'notes',
        'credit_limit',
        'current_balance',
        'bank_accounts',
        'created_by',
        'updated_by',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'credit_limit' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'bank_accounts' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Status constants
     */
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_BLACKLISTED = 'blacklisted';

    /**
     * Payment terms constants
     */
    public const PAYMENT_COD = 'cod';
    public const PAYMENT_NET_7 = 'net_7';
    public const PAYMENT_NET_15 = 'net_15';
    public const PAYMENT_NET_30 = 'net_30';
    public const PAYMENT_NET_60 = 'net_60';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($supplier) {
            // Generate code if not provided
            if (empty($supplier->code)) {
                $supplier->code = self::generateSupplierCode();
            }

            // Set created_by if not set
            if (empty($supplier->created_by) && auth()->check()) {
                $supplier->created_by = auth()->id();
            }
        });

        static::updating(function ($supplier) {
            // Set updated_by
            if (auth()->check()) {
                $supplier->updated_by = auth()->id();
            }
        });

        static::created(function ($supplier) {
            // Log activity
            AuditLog::logModelChange('create', $supplier, [], $supplier->toArray(), 'Supplier created');
        });

        static::updated(function ($supplier) {
            // Log activity
            $oldData = $supplier->getOriginal();
            $newData = $supplier->toArray();
            AuditLog::logModelChange('update', $supplier, $oldData, $newData, 'Supplier updated');
        });

        static::deleted(function ($supplier) {
            // Log activity
            AuditLog::logModelChange('delete', $supplier, $supplier->toArray(), [], 'Supplier deleted');
        });
    }

    /**
     * Generate unique supplier code
     */
    public static function generateSupplierCode(): string
    {
        $prefix = 'SUP';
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
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    public function activeItems(): HasMany
    {
        return $this->hasMany(Item::class)->where('status', Item::STATUS_ACTIVE);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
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

    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('name', 'like', "%{$searchTerm}%")
                ->orWhere('code', 'like', "%{$searchTerm}%")
                ->orWhere('email', 'like', "%{$searchTerm}%")
                ->orWhere('phone', 'like', "%{$searchTerm}%")
                ->orWhere('contact_person', 'like', "%{$searchTerm}%")
                ->orWhere('city', 'like', "%{$searchTerm}%");
        });
    }

    public function scopeWithItemsCount($query)
    {
        return $query->withCount(['items', 'activeItems']);
    }

    public function scopeWithPurchasesCount($query)
    {
        return $query->withCount('purchases');
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeHasCreditLimit($query)
    {
        return $query->whereNotNull('credit_limit');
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
            self::STATUS_BLACKLISTED => 'Diblacklist',
        ];

        return $statuses[$this->status] ?? $this->status;
    }

    /**
     * Get payment terms label
     */
    public function getPaymentTermsLabelAttribute(): string
    {
        $terms = [
            self::PAYMENT_COD => 'Cash on Delivery',
            self::PAYMENT_NET_7 => 'Net 7 Hari',
            self::PAYMENT_NET_15 => 'Net 15 Hari',
            self::PAYMENT_NET_30 => 'Net 30 Hari',
            self::PAYMENT_NET_60 => 'Net 60 Hari',
        ];

        return $terms[$this->payment_terms] ?? $this->payment_terms;
    }

    /**
     * Check if supplier is active
     */
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Check if supplier is blacklisted
     */
    public function isBlacklisted(): bool
    {
        return $this->status === self::STATUS_BLACKLISTED;
    }

    /**
     * Check if supplier has credit limit
     */
    public function hasCreditLimit(): bool
    {
        return !is_null($this->credit_limit);
    }

    /**
     * Check if credit limit is exceeded
     */
    public function isCreditLimitExceeded(): bool
    {
        if (!$this->hasCreditLimit()) {
            return false;
        }

        return $this->current_balance >= $this->credit_limit;
    }

    /**
     * Get credit limit usage percentage
     */
    public function getCreditLimitUsageAttribute(): float
    {
        if (!$this->hasCreditLimit() || $this->credit_limit == 0) {
            return 0;
        }

        return min(100, ($this->current_balance / $this->credit_limit) * 100);
    }

    /**
     * Get available credit
     */
    public function getAvailableCreditAttribute(): float
    {
        if (!$this->hasCreditLimit()) {
            return 0;
        }

        return max(0, $this->credit_limit - $this->current_balance);
    }

    /**
     * Get full address
     */
    public function getFullAddressAttribute(): string
    {
        $addressParts = [];

        if ($this->address) {
            $addressParts[] = $this->address;
        }

        if ($this->city) {
            $addressParts[] = $this->city;
        }

        if ($this->state) {
            $addressParts[] = $this->state;
        }

        if ($this->country) {
            $addressParts[] = $this->country;
        }

        if ($this->postal_code) {
            $addressParts[] = $this->postal_code;
        }

        return implode(', ', $addressParts);
    }

    /**
     * Get bank accounts as array
     */
    public function getBankAccountsArray(): array
    {
        if (empty($this->bank_accounts)) {
            return [];
        }

        return is_array($this->bank_accounts) ? $this->bank_accounts : json_decode($this->bank_accounts, true);
    }

    /**
     * Update current balance
     */
    public function updateBalance(float $amount, string $type = 'increase'): bool
    {
        if ($type === 'increase') {
            $this->current_balance += $amount;
        } elseif ($type === 'decrease') {
            $this->current_balance -= $amount;
        } elseif ($type === 'set') {
            $this->current_balance = $amount;
        }

        return $this->save();
    }

    /**
     * Reset current balance to zero
     */
    public function resetBalance(): bool
    {
        return $this->update(['current_balance' => 0]);
    }

    /**
     * Get supplier statistics for dashboard
     */
    public static function getStatistics(): array
    {
        $totalSuppliers = self::count();
        $activeSuppliers = self::active()->count();
        $blacklistedSuppliers = self::where('status', self::STATUS_BLACKLISTED)->count();
        $suppliersWithItems = self::has('items')->count();

        // Top 5 suppliers by item count
        $topSuppliers = self::withCount('items')
            ->orderByDesc('items_count')
            ->limit(5)
            ->get();

        // Suppliers near credit limit
        $nearCreditLimit = self::hasCreditLimit()
            ->whereRaw('current_balance >= credit_limit * 0.8')
            ->orderByDesc('current_balance')
            ->limit(5)
            ->get();

        return [
            'total_suppliers' => $totalSuppliers,
            'active_suppliers' => $activeSuppliers,
            'blacklisted_suppliers' => $blacklistedSuppliers,
            'suppliers_with_items' => $suppliersWithItems,
            'top_suppliers' => $topSuppliers,
            'near_credit_limit' => $nearCreditLimit,
            'active_percentage' => $totalSuppliers > 0 ? round(($activeSuppliers / $totalSuppliers) * 100, 2) : 0,
        ];
    }

    /**
     * Get supplier options for select dropdown
     */
    public static function getSelectOptions(): array
    {
        $options = [];
        $suppliers = self::active()
            ->orderBy('name')
            ->get();

        foreach ($suppliers as $supplier) {
            $options[$supplier->id] = $supplier->name . ' (' . $supplier->code . ')';
        }

        return $options;
    }

    /**
     * Validate if supplier can be deleted
     */
    public function canBeDeleted(): array
    {
        $errors = [];

        // Check if supplier has items
        if ($this->items()->exists()) {
            $errors[] = 'Supplier memiliki item yang terkait.';
        }

        // Check if supplier has purchases
        if ($this->purchases()->exists()) {
            $errors[] = 'Supplier memiliki transaksi pembelian.';
        }

        // Check if supplier has outstanding balance
        if ($this->current_balance > 0) {
            $errors[] = 'Supplier memiliki saldo yang belum dilunasi.';
        }

        return [
            'can_delete' => empty($errors),
            'errors' => $errors,
        ];
    }

    /**
     * Move items to another supplier before deletion
     */
    public function moveItemsToSupplier(Supplier $targetSupplier): int
    {
        return $this->items()->update(['supplier_id' => $targetSupplier->id]);
    }

    /**
     * Get supplier performance metrics
     */
    public function getPerformanceMetrics(): array
    {
        $totalItems = $this->items()->count();
        $activeItems = $this->activeItems()->count();
        $totalPurchases = $this->purchases()->count();

        // Calculate average delivery time (if purchase model has delivery date)
        $avgDeliveryTime = null;
        if (class_exists('App\Models\Purchase')) {
            $avgDeliveryTime = $this->purchases()
                ->whereNotNull('delivery_date')
                ->whereNotNull('order_date')
                ->selectRaw('AVG(DATEDIFF(delivery_date, order_date)) as avg_days')
                ->first()
                ->avg_days ?? null;
        }

        // Calculate fulfillment rate (if purchase model has received quantity)
        $fulfillmentRate = null;
        if (class_exists('App\Models\Purchase') && $totalPurchases > 0) {
            $fulfillmentRate = $this->purchases()
                ->selectRaw('SUM(received_quantity) / SUM(ordered_quantity) * 100 as rate')
                ->first()
                ->rate ?? 0;
        }

        return [
            'total_items' => $totalItems,
            'active_items' => $activeItems,
            'total_purchases' => $totalPurchases,
            'avg_delivery_time' => $avgDeliveryTime ? round($avgDeliveryTime, 1) : null,
            'fulfillment_rate' => $fulfillmentRate ? round($fulfillmentRate, 2) : null,
            'current_balance' => $this->current_balance,
            'credit_limit_usage' => $this->credit_limit_usage,
        ];
    }

    /**
     * Blacklist supplier
     */
    public function blacklist(string $reason = null): bool
    {
        $this->update([
            'status' => self::STATUS_BLACKLISTED,
            'notes' => $this->notes . "\n[Diblacklist pada " . now()->format('d/m/Y') . "]" . ($reason ? ": {$reason}" : ''),
        ]);

        return true;
    }

    /**
     * Activate supplier
     */
    public function activate(string $reason = null): bool
    {
        $this->update([
            'status' => self::STATUS_ACTIVE,
            'notes' => $this->notes . "\n[Diaktifkan pada " . now()->format('d/m/Y') . "]" . ($reason ? ": {$reason}" : ''),
        ]);

        return true;
    }
}
