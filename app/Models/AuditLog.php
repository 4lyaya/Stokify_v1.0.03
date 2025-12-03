<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'user_id',
        'action',
        'model_type',
        'model_id',
        'old_data',
        'new_data',
        'description',
        'ip_address',
        'user_agent',
        'url',
        'method',
        'request_data',
        'status_code',
        'level',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'old_data' => 'array',
        'new_data' => 'array',
        'request_data' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Level constants for consistency
     */
    public const LEVEL_INFO = 'info';
    public const LEVEL_WARNING = 'warning';
    public const LEVEL_ERROR = 'error';
    public const LEVEL_CRITICAL = 'critical';

    /**
     * Get the user that performed the action.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the model that was affected.
     */
    public function model()
    {
        return $this->morphTo();
    }

    /**
     * Scope for filtering by action
     */
    public function scopeAction($query, $action)
    {
        return $query->where('action', $action);
    }

    /**
     * Scope for filtering by model type
     */
    public function scopeModelType($query, $modelType)
    {
        return $query->where('model_type', $modelType);
    }

    /**
     * Scope for filtering by user
     */
    public function scopeByUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope for filtering by level
     */
    public function scopeLevel($query, $level)
    {
        return $query->where('level', $level);
    }

    /**
     * Scope for filtering by date range
     */
    public function scopeDateRange($query, $startDate, $endDate = null)
    {
        if (!$endDate) {
            $endDate = now();
        }

        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    /**
     * Scope for searching in description
     */
    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('description', 'like', "%{$searchTerm}%")
                ->orWhere('action', 'like', "%{$searchTerm}%")
                ->orWhere('model_type', 'like', "%{$searchTerm}%");
        });
    }

    /**
     * Get readable action name
     */
    public function getActionNameAttribute(): string
    {
        $actions = [
            'create' => 'Tambah Data',
            'update' => 'Ubah Data',
            'delete' => 'Hapus Data',
            'login' => 'Login',
            'logout' => 'Logout',
            'impersonate' => 'Impersonate',
            'failed_login' => 'Login Gagal',
            'export' => 'Ekspor Data',
            'import' => 'Impor Data',
            'backup' => 'Backup',
            'restore' => 'Restore',
        ];

        return $actions[$this->action] ?? ucfirst(str_replace('_', ' ', $this->action));
    }

    /**
     * Get readable model name
     */
    public function getModelNameAttribute(): string
    {
        $models = [
            'App\Models\User' => 'User',
            'App\Models\Item' => 'Barang',
            'App\Models\Category' => 'Kategori',
            'App\Models\Supplier' => 'Supplier',
            'App\Models\Transaction' => 'Transaksi',
            'App\Models\StockAdjustment' => 'Penyesuaian Stok',
        ];

        return $models[$this->model_type] ?? class_basename($this->model_type);
    }

    /**
     * Get formatted date
     */
    public function getFormattedDateAttribute(): string
    {
        return $this->created_at->format('d M Y H:i:s');
    }

    /**
     * Get the changes summary
     */
    public function getChangesSummaryAttribute(): ?string
    {
        if (empty($this->old_data) && empty($this->new_data)) {
            return null;
        }

        $changes = [];

        if (!empty($this->old_data) && !empty($this->new_data)) {
            foreach ($this->new_data as $key => $value) {
                if (isset($this->old_data[$key]) && $this->old_data[$key] != $value) {
                    $changes[] = "{$key}: {$this->old_data[$key]} → {$value}";
                }
            }
        }

        return !empty($changes) ? implode(', ', $changes) : null;
    }

    /**
     * Check if this is an error log
     */
    public function isError(): bool
    {
        return in_array($this->level, [self::LEVEL_ERROR, self::LEVEL_CRITICAL]);
    }

    /**
     * Static method to log activity
     */
    public static function logActivity(array $data): self
    {
        return self::create(array_merge([
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(),
            'method' => request()->method(),
        ], $data));
    }

    /**
     * Log user action
     */
    public static function logUserAction(string $action, ?User $user = null, ?string $description = null, array $data = []): self
    {
        return self::create(array_merge([
            'user_id' => $user ? $user->id : auth()->id(),
            'action' => $action,
            'description' => $description,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(),
            'method' => request()->method(),
        ], $data));
    }

    /**
     * Log model changes
     */
    public static function logModelChange(string $action, Model $model, array $oldData = [], array $newData = [], ?string $description = null): self
    {
        return self::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'model_type' => get_class($model),
            'model_id' => $model->id,
            'old_data' => $oldData,
            'new_data' => $newData,
            'description' => $description,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(),
            'method' => request()->method(),
        ]);
    }

    /**
     * Log error
     */
    public static function logError(string $action, string $description, array $data = []): self
    {
        return self::create(array_merge([
            'user_id' => auth()->id(),
            'action' => $action,
            'description' => $description,
            'level' => self::LEVEL_ERROR,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(),
            'method' => request()->method(),
            'status_code' => 500,
        ], $data));
    }
}
