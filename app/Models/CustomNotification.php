<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CustomNotification extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'title',
        'message',
        'type',
        'priority',
        'data',
        'scheduled_at',
        'sent_at',
        'read_at',
        'expires_at',
        'created_by',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'data' => 'array',
        'scheduled_at' => 'datetime',
        'sent_at' => 'datetime',
        'read_at' => 'datetime',
        'expires_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Type constants
     */
    public const TYPE_INFO = 'info';
    public const TYPE_SUCCESS = 'success';
    public const TYPE_WARNING = 'warning';
    public const TYPE_ERROR = 'error';
    public const TYPE_SYSTEM = 'system';
    public const TYPE_ALERT = 'alert';
    public const TYPE_REMINDER = 'reminder';

    /**
     * Priority constants
     */
    public const PRIORITY_LOW = 'low';
    public const PRIORITY_NORMAL = 'normal';
    public const PRIORITY_HIGH = 'high';
    public const PRIORITY_URGENT = 'urgent';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($notification) {
            // Set created_by if not set
            if (empty($notification->created_by) && auth()->check()) {
                $notification->created_by = auth()->id();
            }

            // Set default scheduled_at to now if not set
            if (empty($notification->scheduled_at)) {
                $notification->scheduled_at = now();
            }

            // Set default expires_at if not set (7 days from creation)
            if (empty($notification->expires_at)) {
                $notification->expires_at = now()->addDays(7);
            }
        });

        static::created(function ($notification) {
            // Log activity
            AuditLog::logModelChange('create', $notification, [], $notification->toArray(), 'Custom notification created');

            // If notification is scheduled for now or past, send it immediately
            if ($notification->scheduled_at <= now()) {
                $notification->send();
            }
        });

        static::updated(function ($notification) {
            // Log activity
            $oldData = $notification->getOriginal();
            $newData = $notification->toArray();
            AuditLog::logModelChange('update', $notification, $oldData, $newData, 'Custom notification updated');

            // If sent_at was just set, update recipients
            if ($notification->isDirty('sent_at') && $notification->sent_at) {
                $notification->markAsSentForAllRecipients();
            }
        });

        static::deleted(function ($notification) {
            // Log activity
            AuditLog::logModelChange('delete', $notification, $notification->toArray(), [], 'Custom notification deleted');
        });
    }

    /**
     * Relationships
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'notification_user')
            ->withPivot(['read_at', 'acknowledged_at'])
            ->withTimestamps();
    }

    public function recipients()
    {
        return $this->hasMany(NotificationUser::class);
    }

    /**
     * Scopes
     */
    public function scopeType($query, $type)
    {
        return $query->where('type', $type);
    }

    public function scopePriority($query, $priority)
    {
        return $query->where('priority', $priority);
    }

    public function scopeScheduled($query)
    {
        return $query->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->whereNull('sent_at');
    }

    public function scopeSent($query)
    {
        return $query->whereNotNull('sent_at');
    }

    public function scopeUnsent($query)
    {
        return $query->whereNull('sent_at');
    }

    public function scopeExpired($query)
    {
        return $query->whereNotNull('expires_at')
            ->where('expires_at', '<', now());
    }

    public function scopeActive($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('expires_at')
                ->orWhere('expires_at', '>=', now());
        });
    }

    public function scopeRead($query)
    {
        return $query->whereNotNull('read_at');
    }

    public function scopeUnread($query)
    {
        return $query->whereNull('read_at');
    }

    public function scopeForUser($query, $userId)
    {
        return $query->whereHas('users', function ($q) use ($userId) {
            $q->where('user_id', $userId);
        });
    }

    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('title', 'like', "%{$searchTerm}%")
                ->orWhere('message', 'like', "%{$searchTerm}%");
        });
    }

    public function scopeDateRange($query, $startDate, $endDate = null)
    {
        if (!$endDate) {
            $endDate = now();
        }

        return $query->whereBetween('created_at', [$startDate, $endDate]);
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
            self::TYPE_INFO => 'Info',
            self::TYPE_SUCCESS => 'Sukses',
            self::TYPE_WARNING => 'Peringatan',
            self::TYPE_ERROR => 'Error',
            self::TYPE_SYSTEM => 'Sistem',
            self::TYPE_ALERT => 'Alert',
            self::TYPE_REMINDER => 'Pengingat',
        ];

        return $types[$this->type] ?? ucfirst($this->type);
    }

    /**
     * Get priority label
     */
    public function getPriorityLabelAttribute(): string
    {
        $priorities = [
            self::PRIORITY_LOW => 'Rendah',
            self::PRIORITY_NORMAL => 'Normal',
            self::PRIORITY_HIGH => 'Tinggi',
            self::PRIORITY_URGENT => 'Urgent',
        ];

        return $priorities[$this->priority] ?? ucfirst($this->priority);
    }

    /**
     * Get type icon class
     */
    public function getTypeIconAttribute(): string
    {
        $icons = [
            self::TYPE_INFO => 'fas fa-info-circle',
            self::TYPE_SUCCESS => 'fas fa-check-circle',
            self::TYPE_WARNING => 'fas fa-exclamation-triangle',
            self::TYPE_ERROR => 'fas fa-times-circle',
            self::TYPE_SYSTEM => 'fas fa-cogs',
            self::TYPE_ALERT => 'fas fa-bell',
            self::TYPE_REMINDER => 'fas fa-clock',
        ];

        return $icons[$this->type] ?? 'fas fa-bell';
    }

    /**
     * Get priority color class
     */
    public function getPriorityColorAttribute(): string
    {
        $colors = [
            self::PRIORITY_LOW => 'info',
            self::PRIORITY_NORMAL => 'primary',
            self::PRIORITY_HIGH => 'warning',
            self::PRIORITY_URGENT => 'danger',
        ];

        return $colors[$this->priority] ?? 'primary';
    }

    /**
     * Get type color class
     */
    public function getTypeColorAttribute(): string
    {
        $colors = [
            self::TYPE_INFO => 'info',
            self::TYPE_SUCCESS => 'success',
            self::TYPE_WARNING => 'warning',
            self::TYPE_ERROR => 'danger',
            self::TYPE_SYSTEM => 'secondary',
            self::TYPE_ALERT => 'danger',
            self::TYPE_REMINDER => 'info',
        ];

        return $colors[$this->type] ?? 'primary';
    }

    /**
     * Check if notification is sent
     */
    public function isSent(): bool
    {
        return !is_null($this->sent_at);
    }

    /**
     * Check if notification is scheduled
     */
    public function isScheduled(): bool
    {
        return !is_null($this->scheduled_at);
    }

    /**
     * Check if notification is expired
     */
    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at < now();
    }

    /**
     * Check if notification is read (globally)
     */
    public function isRead(): bool
    {
        return !is_null($this->read_at);
    }

    /**
     * Check if notification is unread (globally)
     */
    public function isUnread(): bool
    {
        return is_null($this->read_at);
    }

    /**
     * Check if notification should be sent now
     */
    public function shouldBeSent(): bool
    {
        return !$this->isSent() &&
            $this->scheduled_at &&
            $this->scheduled_at <= now() &&
            !$this->isExpired();
    }

    /**
     * Get recipient count
     */
    public function getRecipientCountAttribute(): int
    {
        return $this->users()->count();
    }

    /**
     * Get read recipient count
     */
    public function getReadRecipientCountAttribute(): int
    {
        return $this->recipients()->whereNotNull('read_at')->count();
    }

    /**
     * Get acknowledged recipient count
     */
    public function getAcknowledgedRecipientCountAttribute(): int
    {
        return $this->recipients()->whereNotNull('acknowledged_at')->count();
    }

    /**
     * Get recipient status percentage
     */
    public function getReadPercentageAttribute(): float
    {
        if ($this->recipient_count === 0) {
            return 0;
        }

        return ($this->read_recipient_count / $this->recipient_count) * 100;
    }

    /**
     * Get acknowledged percentage
     */
    public function getAcknowledgedPercentageAttribute(): float
    {
        if ($this->recipient_count === 0) {
            return 0;
        }

        return ($this->acknowledged_recipient_count / $this->recipient_count) * 100;
    }

    /**
     * Send the notification
     */
    public function send(): bool
    {
        if ($this->isSent()) {
            return false;
        }

        $this->update(['sent_at' => now()]);

        // Send actual notifications to users (if using Laravel notifications)
        $this->sendToRecipients();

        // Mark as sent for all recipients in pivot table
        $this->markAsSentForAllRecipients();

        return true;
    }

    /**
     * Send notification to all recipients
     */
    protected function sendToRecipients(): void
    {
        foreach ($this->users as $user) {
            // You can use Laravel's notification system here
            // $user->notify(new CustomNotificationNotification($this));

            // For now, we'll just log it
            if (class_exists('App\Models\AuditLog')) {
                AuditLog::logUserAction('notification_sent', $user, "Notification sent: {$this->title}");
            }
        }
    }

    /**
     * Mark notification as sent for all recipients
     */
    public function markAsSentForAllRecipients(): void
    {
        // This method is called when sent_at is updated
        // The pivot table doesn't need a sent_at column since we have the notification's sent_at
    }

    /**
     * Mark notification as read globally
     */
    public function markAsRead(): bool
    {
        if ($this->isRead()) {
            return false;
        }

        $this->update(['read_at' => now()]);

        return true;
    }

    /**
     * Mark notification as read for a specific user
     */
    public function markAsReadForUser(User $user): bool
    {
        $pivot = $this->recipients()->where('user_id', $user->id)->first();

        if ($pivot && is_null($pivot->read_at)) {
            $pivot->update(['read_at' => now()]);

            // Check if all recipients have read it, then mark globally as read
            $this->checkAndMarkAsReadGlobally();

            return true;
        }

        return false;
    }

    /**
     * Mark notification as acknowledged for a specific user
     */
    public function markAsAcknowledgedForUser(User $user): bool
    {
        $pivot = $this->recipients()->where('user_id', $user->id)->first();

        if ($pivot && is_null($pivot->acknowledged_at)) {
            $pivot->update(['acknowledged_at' => now()]);
            return true;
        }

        return false;
    }

    /**
     * Check if all recipients have read and mark globally as read
     */
    protected function checkAndMarkAsReadGlobally(): void
    {
        $unreadCount = $this->recipients()->whereNull('read_at')->count();

        if ($unreadCount === 0 && is_null($this->read_at)) {
            $this->update(['read_at' => now()]);
        }
    }

    /**
     * Add recipients to notification
     */
    public function addRecipients($users): void
    {
        if (is_array($users) || $users instanceof \Illuminate\Support\Collection) {
            $userIds = collect($users)->pluck('id')->toArray();
        } elseif ($users instanceof User) {
            $userIds = [$users->id];
        } else {
            $userIds = (array) $users;
        }

        $this->users()->syncWithoutDetaching($userIds);
    }

    /**
     * Remove recipients from notification
     */
    public function removeRecipients($users): void
    {
        if (is_array($users) || $users instanceof \Illuminate\Support\Collection) {
            $userIds = collect($users)->pluck('id')->toArray();
        } elseif ($users instanceof User) {
            $userIds = [$users->id];
        } else {
            $userIds = (array) $users;
        }

        $this->users()->detach($userIds);
    }

    /**
     * Set recipients for notification (replace existing)
     */
    public function setRecipients($users): void
    {
        if (is_array($users) || $users instanceof \Illuminate\Support\Collection) {
            $userIds = collect($users)->pluck('id')->toArray();
        } elseif ($users instanceof User) {
            $userIds = [$users->id];
        } else {
            $userIds = (array) $users;
        }

        $this->users()->sync($userIds);
    }

    /**
     * Create and send a notification immediately
     */
    public static function createAndSend(array $data, $recipients = null): self
    {
        $notification = self::create($data);

        if ($recipients) {
            $notification->addRecipients($recipients);
        }

        $notification->send();

        return $notification;
    }

    /**
     * Create a scheduled notification
     */
    public static function createScheduled(array $data, $scheduledAt, $recipients = null): self
    {
        $data['scheduled_at'] = $scheduledAt;

        $notification = self::create($data);

        if ($recipients) {
            $notification->addRecipients($recipients);
        }

        return $notification;
    }

    /**
     * Create notification for low stock items
     */
    public static function createLowStockNotification(Item $item, $recipients = null): self
    {
        $data = [
            'title' => 'Stok Rendah: ' . $item->name,
            'message' => 'Item ' . $item->name . ' (' . $item->code . ') memiliki stok rendah. Stok saat ini: ' . $item->stock_quantity . ', Stok minimal: ' . $item->min_stock,
            'type' => self::TYPE_WARNING,
            'priority' => self::PRIORITY_HIGH,
            'data' => [
                'item_id' => $item->id,
                'item_code' => $item->code,
                'item_name' => $item->name,
                'current_stock' => $item->stock_quantity,
                'min_stock' => $item->min_stock,
            ],
        ];

        return self::createAndSend($data, $recipients);
    }

    /**
     * Create notification for out of stock items
     */
    public static function createOutOfStockNotification(Item $item, $recipients = null): self
    {
        $data = [
            'title' => 'Stok Habis: ' . $item->name,
            'message' => 'Item ' . $item->name . ' (' . $item->code . ') telah habis. Stok saat ini: ' . $item->stock_quantity,
            'type' => self::TYPE_ERROR,
            'priority' => self::PRIORITY_URGENT,
            'data' => [
                'item_id' => $item->id,
                'item_code' => $item->code,
                'item_name' => $item->name,
                'current_stock' => $item->stock_quantity,
            ],
        ];

        return self::createAndSend($data, $recipients);
    }

    /**
     * Create notification for expiring items
     */
    public static function createExpiringItemNotification(Item $item, $daysUntilExpiry, $recipients = null): self
    {
        $data = [
            'title' => 'Item Akan Kadaluarsa: ' . $item->name,
            'message' => 'Item ' . $item->name . ' (' . $item->code . ') akan kadaluarsa dalam ' . $daysUntilExpiry . ' hari. Tanggal kadaluarsa: ' . $item->expiry_date->format('d/m/Y'),
            'type' => self::TYPE_WARNING,
            'priority' => self::PRIORITY_HIGH,
            'data' => [
                'item_id' => $item->id,
                'item_code' => $item->code,
                'item_name' => $item->name,
                'expiry_date' => $item->expiry_date,
                'days_until_expiry' => $daysUntilExpiry,
            ],
        ];

        return self::createAndSend($data, $recipients);
    }

    /**
     * Create notification for pending approvals
     */
    public static function createPendingApprovalNotification($model, $recipients = null): self
    {
        $modelType = class_basename($model);
        $modelName = $model->name ?? $model->title ?? $model->code ?? 'Item';

        $data = [
            'title' => 'Persetujuan Menunggu: ' . $modelType,
            'message' => $modelType . ' "' . $modelName . '" menunggu persetujuan Anda.',
            'type' => self::TYPE_ALERT,
            'priority' => self::PRIORITY_NORMAL,
            'data' => [
                'model_type' => get_class($model),
                'model_id' => $model->id,
                'model_name' => $modelName,
            ],
        ];

        return self::createAndSend($data, $recipients);
    }

    /**
     * Create system maintenance notification
     */
    public static function createSystemMaintenanceNotification($startTime, $endTime, $description = null, $recipients = null): self
    {
        $data = [
            'title' => 'Jadwal Maintenance Sistem',
            'message' => 'Sistem akan dilakukan maintenance pada ' . $startTime->format('d/m/Y H:i') . ' hingga ' . $endTime->format('d/m/Y H:i') . ($description ? '. ' . $description : ''),
            'type' => self::TYPE_SYSTEM,
            'priority' => self::PRIORITY_HIGH,
            'data' => [
                'maintenance_start' => $startTime,
                'maintenance_end' => $endTime,
                'description' => $description,
            ],
        ];

        return self::createScheduled($data, $startTime->subHours(1), $recipients);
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

        $totalNotifications = $query->count();
        $sentNotifications = $query->clone()->sent()->count();
        $scheduledNotifications = $query->clone()->whereNotNull('scheduled_at')->whereNull('sent_at')->count();
        $expiredNotifications = $query->clone()->expired()->count();

        // Notifications by type
        $notificationsByType = self::select('type', DB::raw('COUNT(*) as count'))
            ->groupBy('type')
            ->get()
            ->pluck('count', 'type');

        // Notifications by priority
        $notificationsByPriority = self::select('priority', DB::raw('COUNT(*) as count'))
            ->groupBy('priority')
            ->get()
            ->pluck('count', 'priority');

        // Recent notifications
        $recentNotifications = self::with(['creator', 'users'])
            ->latest()
            ->limit(10)
            ->get();

        // Most active notifiers
        $mostActiveNotifiers = DB::table('custom_notifications')
            ->select('created_by', DB::raw('COUNT(*) as notification_count'))
            ->whereNotNull('created_by')
            ->groupBy('created_by')
            ->orderByDesc('notification_count')
            ->limit(5)
            ->get()
            ->map(function ($row) {
                $user = User::find($row->created_by);
                return [
                    'user' => $user,
                    'notification_count' => $row->notification_count,
                ];
            });

        return [
            'total_notifications' => $totalNotifications,
            'sent_notifications' => $sentNotifications,
            'scheduled_notifications' => $scheduledNotifications,
            'expired_notifications' => $expiredNotifications,
            'notifications_by_type' => $notificationsByType,
            'notifications_by_priority' => $notificationsByPriority,
            'recent_notifications' => $recentNotifications,
            'most_active_notifiers' => $mostActiveNotifiers,
            'sent_percentage' => $totalNotifications > 0 ? round(($sentNotifications / $totalNotifications) * 100, 2) : 0,
            'average_read_time_hours' => self::calculateAverageReadTime(),
        ];
    }

    /**
     * Calculate average read time (in hours)
     */
    protected static function calculateAverageReadTime(): float
    {
        $notifications = self::sent()
            ->whereNotNull('read_at')
            ->get();

        if ($notifications->isEmpty()) {
            return 0;
        }

        $totalHours = 0;
        $count = 0;

        foreach ($notifications as $notification) {
            if ($notification->sent_at && $notification->read_at) {
                $hours = $notification->sent_at->diffInHours($notification->read_at);
                $totalHours += $hours;
                $count++;
            }
        }

        return $count > 0 ? round($totalHours / $count, 2) : 0;
    }

    /**
     * Process scheduled notifications
     */
    public static function processScheduledNotifications(): array
    {
        $scheduled = self::scheduled()->get();
        $sentCount = 0;
        $failedCount = 0;

        foreach ($scheduled as $notification) {
            try {
                if ($notification->send()) {
                    $sentCount++;
                }
            } catch (\Exception $e) {
                $failedCount++;

                // Log error
                if (class_exists('App\Models\AuditLog')) {
                    AuditLog::logError('send_scheduled_notification', 'Failed to send scheduled notification: ' . $e->getMessage());
                }
            }
        }

        return [
            'total_scheduled' => $scheduled->count(),
            'sent' => $sentCount,
            'failed' => $failedCount,
        ];
    }

    /**
     * Clean up expired notifications
     */
    public static function cleanupExpiredNotifications($daysToKeep = 30): array
    {
        $cutoffDate = now()->subDays($daysToKeep);

        $expired = self::expired()
            ->where('expires_at', '<', $cutoffDate)
            ->get();

        $deletedCount = 0;

        foreach ($expired as $notification) {
            try {
                $notification->delete();
                $deletedCount++;
            } catch (\Exception $e) {
                // Log error but continue
                if (class_exists('App\Models\AuditLog')) {
                    AuditLog::logError('cleanup_notification', 'Failed to delete expired notification: ' . $e->getMessage());
                }
            }
        }

        return [
            'deleted_count' => $deletedCount,
            'total_expired' => $expired->count(),
        ];
    }
}
