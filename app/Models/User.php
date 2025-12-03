<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'status',
        'phone',
        'avatar',
        'last_login_at',
        'login_count',
        'created_by',
        'notification_preferences',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'login_count' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
        'notification_preferences' => 'array',
    ];

    public function getNotificationPreferencesAttribute($value)
    {
        $defaults = [
            'low_stock' => true,
            'out_of_stock' => true,
            'stock_adjustment' => true,
            'transaction' => true,
            'email' => true,
            'push' => true,
        ];

        if (!$value) {
            return $defaults;
        }

        $preferences = is_array($value) ? $value : json_decode($value, true);
        return array_merge($defaults, $preferences);
    }

    /**
     * Scope untuk filter user aktif
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope untuk filter berdasarkan role
     */
    public function scopeByRole($query, $role)
    {
        return $query->where('role', $role);
    }

    /**
     * Scope untuk pencarian
     */
    public function scopeSearch($query, $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('username', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%");
        });
    }

    /**
     * Cek apakah user memiliki role tertentu
     */
    public function hasRole($role)
    {
        return $this->role === $role;
    }

    /**
     * Cek apakah user memiliki salah satu dari beberapa role
     */
    public function hasAnyRole(array $roles)
    {
        return in_array($this->role, $roles);
    }

    /**
     * Cek apakah user adalah admin gudang
     */
    public function isAdminGudang()
    {
        return $this->role === 'admin_gudang';
    }

    /**
     * Cek apakah user adalah operator
     */
    public function isOperator()
    {
        return $this->role === 'operator';
    }

    /**
     * Cek apakah user adalah supervisor
     */
    public function isSupervisor()
    {
        return $this->role === 'supervisor';
    }

    /**
     * Cek apakah user aktif
     */
    public function isActive()
    {
        return $this->status === 'active';
    }

    /**
     * Cek apakah user bisa mengelola inventaris
     */
    public function canManageInventory()
    {
        return in_array($this->role, ['admin_gudang', 'supervisor']);
    }

    /**
     * Cek apakah user bisa mengelola user
     */
    public function canManageUsers()
    {
        return $this->role === 'admin_gudang';
    }

    /**
     * Cek apakah user bisa melihat laporan
     */
    public function canViewReports()
    {
        return in_array($this->role, ['admin_gudang', 'supervisor']);
    }

    /**
     * Update last login
     */
    public function updateLastLogin()
    {
        $this->update([
            'last_login_at' => now(),
            'login_count' => $this->login_count + 1
        ]);
    }

    /**
     * Get the creator of this user
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Relationships
     */
    public function riwayat()
    {
        return $this->hasMany(History::class);
    }

    public function items()
    {
        return $this->hasMany(Item::class, 'created_by');
    }

    public function stockAdjustments()
    {
        return $this->hasMany(StockAdjustment::class, 'adjusted_by');
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class);
    }

    /**
     * Notifications
     */
    public function notifications()
    {
        return $this->morphMany(\Illuminate\Notifications\DatabaseNotification::class, 'notifiable')
            ->latest();
    }

    public function unreadNotifications()
    {
        return $this->notifications()->whereNull('read_at');
    }

    public function readNotifications()
    {
        return $this->notifications()->whereNotNull('read_at');
    }

    // === Custom Notification Relationships ===

    public function customNotifications()
    {
        return $this->belongsToMany(CustomNotification::class, 'notification_user')
            ->withPivot(['read_at', 'acknowledged_at'])
            ->withTimestamps();
    }

    public function unreadCustomNotifications()
    {
        return $this->customNotifications()->wherePivotNull('read_at');
    }

    public function readCustomNotifications()
    {
        return $this->customNotifications()->wherePivotNotNull('read_at');
    }

    public function acknowledgedCustomNotifications()
    {
        return $this->customNotifications()->wherePivotNotNull('acknowledged_at');
    }

    public function pendingCustomNotifications()
    {
        return $this->customNotifications()->wherePivotNull('acknowledged_at');
    }

    /**
     * Get notification statistics for user
     */
    public function getNotificationStatisticsAttribute(): array
    {
        $total = $this->customNotifications()->count();
        $unread = $this->unreadCustomNotifications()->count();
        $read = $this->readCustomNotifications()->count();
        $acknowledged = $this->acknowledgedCustomNotifications()->count();
        $pending = $this->pendingCustomNotifications()->count();

        return [
            'total' => $total,
            'unread' => $unread,
            'read' => $read,
            'acknowledged' => $acknowledged,
            'pending' => $pending,
            'read_percentage' => $total > 0 ? round(($read / $total) * 100, 2) : 0,
            'acknowledged_percentage' => $total > 0 ? round(($acknowledged / $total) * 100, 2) : 0,
        ];
    }

    /**
     * Mark all notifications as read
     */
    public function markAllNotificationsAsRead(): int
    {
        $updated = $this->customNotifications()
            ->wherePivotNull('read_at')
            ->update(['notification_user.read_at' => now()]);

        return $updated;
    }

    /**
     * Mark all notifications as acknowledged
     */
    public function markAllNotificationsAsAcknowledged(): int
    {
        $updated = $this->customNotifications()
            ->wherePivotNull('acknowledged_at')
            ->update(['notification_user.acknowledged_at' => now()]);

        return $updated;
    }

    /**
     * Helper Methods
     */
    public function markNotificationsAsRead()
    {
        $this->unreadNotifications->each(function ($notification) {
            $notification->markAsRead();
        });

        return $this;
    }

    public function markNotificationAsRead($notificationId)
    {
        $notification = $this->notifications()->find($notificationId);

        if ($notification && is_null($notification->read_at)) {
            $notification->markAsRead();
        }

        return $this;
    }

    public function hasUnreadNotifications()
    {
        return $this->unreadNotifications()->count() > 0;
    }

    public function latestNotifications($limit = 10)
    {
        return $this->notifications()->take($limit)->get();
    }

    /**
     * Get user's role label
     */
    public function getRoleLabelAttribute()
    {
        $roles = [
            'admin_gudang' => 'Admin Gudang',
            'operator' => 'Operator',
            'supervisor' => 'Supervisor',
        ];

        return $roles[$this->role] ?? $this->role;
    }

    /**
     * Get user's status label
     */
    public function getStatusLabelAttribute()
    {
        $statuses = [
            'active' => 'Aktif',
            'inactive' => 'Tidak Aktif',
            'suspended' => 'Ditangguhkan',
        ];

        return $statuses[$this->status] ?? $this->status;
    }

    /**
     * Get user's avatar URL
     */
    public function getAvatarUrlAttribute()
    {
        if ($this->avatar) {
            return asset('storage/avatars/' . $this->avatar);
        }

        return $this->defaultAvatarUrl();
    }

    /**
     * Default avatar URL
     */
    protected function defaultAvatarUrl()
    {
        $name = urlencode($this->name);
        return "https://ui-avatars.com/api/?name={$name}&background=random&color=fff&size=128";
    }
}
