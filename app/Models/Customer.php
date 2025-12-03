<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'type',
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
        'credit_limit',
        'current_balance',
        'notes',
        'bank_accounts',
        'preferences',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'credit_limit' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'bank_accounts' => 'array',
        'preferences' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Type constants
     */
    public const TYPE_INDIVIDUAL = 'individual';
    public const TYPE_COMPANY = 'company';
    public const TYPE_GOVERNMENT = 'government';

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

        static::creating(function ($customer) {
            // Generate code if not provided
            if (empty($customer->code)) {
                $customer->code = self::generateCustomerCode();
            }

            // Set created_by if not set
            if (empty($customer->created_by) && auth()->check()) {
                $customer->created_by = auth()->id();
            }
        });

        static::updating(function ($customer) {
            // Set updated_by
            if (auth()->check()) {
                $customer->updated_by = auth()->id();
            }
        });

        static::created(function ($customer) {
            // Log activity
            AuditLog::logModelChange('create', $customer, [], $customer->toArray(), 'Customer created');
        });

        static::updated(function ($customer) {
            // Log activity
            $oldData = $customer->getOriginal();
            $newData = $customer->toArray();
            AuditLog::logModelChange('update', $customer, $oldData, $newData, 'Customer updated');
        });

        static::deleted(function ($customer) {
            // Log activity
            AuditLog::logModelChange('delete', $customer, $customer->toArray(), [], 'Customer deleted');
        });
    }

    /**
     * Generate unique customer code
     */
    public static function generateCustomerCode(): string
    {
        $prefix = 'CUST';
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
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Transaction::class)->where('type', Transaction::TYPE_SALE);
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

    public function scopeByType($query, $type)
    {
        return $query->where('type', $type);
    }

    public function scopeHasCreditLimit($query)
    {
        return $query->whereNotNull('credit_limit');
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
            self::TYPE_INDIVIDUAL => 'Perorangan',
            self::TYPE_COMPANY => 'Perusahaan',
            self::TYPE_GOVERNMENT => 'Pemerintah',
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
            self::STATUS_BLACKLISTED => 'Diblacklist',
        ];

        return $statuses[$this->status] ?? ucfirst($this->status);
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
     * Check if customer is active
     */
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Check if customer has credit limit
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
     * Update balance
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
     * Get bank accounts array
     */
    public function getBankAccountsArray(): array
    {
        if (empty($this->bank_accounts)) {
            return [];
        }

        return is_array($this->bank_accounts) ? $this->bank_accounts : json_decode($this->bank_accounts, true);
    }

    /**
     * Get statistics
     */
    public static function getStatistics(): array
    {
        $totalCustomers = self::count();
        $activeCustomers = self::active()->count();
        $blacklistedCustomers = self::where('status', self::STATUS_BLACKLISTED)->count();

        $individualCustomers = self::where('type', self::TYPE_INDIVIDUAL)->count();
        $companyCustomers = self::where('type', self::TYPE_COMPANY)->count();
        $governmentCustomers = self::where('type', self::TYPE_GOVERNMENT)->count();

        // Top customers by transaction value
        $topCustomers = DB::table('customers')
            ->select('customers.*', DB::raw('COUNT(transactions.id) as transaction_count'), DB::raw('SUM(transactions.total_amount) as total_spent'))
            ->leftJoin('transactions', 'customers.id', '=', 'transactions.customer_id')
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->where('transactions.type', Transaction::TYPE_SALE)
            ->groupBy('customers.id')
            ->orderByDesc('total_spent')
            ->limit(10)
            ->get();

        // Customers near credit limit
        $nearCreditLimit = self::hasCreditLimit()
            ->whereRaw('current_balance >= credit_limit * 0.8')
            ->orderByDesc('current_balance')
            ->limit(10)
            ->get();

        return [
            'total_customers' => $totalCustomers,
            'active_customers' => $activeCustomers,
            'blacklisted_customers' => $blacklistedCustomers,
            'individual_customers' => $individualCustomers,
            'company_customers' => $companyCustomers,
            'government_customers' => $governmentCustomers,
            'top_customers' => $topCustomers,
            'near_credit_limit' => $nearCreditLimit,
            'active_percentage' => $totalCustomers > 0 ? round(($activeCustomers / $totalCustomers) * 100, 2) : 0,
        ];
    }

    /**
     * Get customer options for select
     */
    public static function getSelectOptions(): array
    {
        $options = [];
        $customers = self::active()
            ->orderBy('name')
            ->get();

        foreach ($customers as $customer) {
            $options[$customer->id] = $customer->name . ' (' . $customer->code . ')';
        }

        return $options;
    }
}
