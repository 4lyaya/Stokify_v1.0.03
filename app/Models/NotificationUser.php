<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class NotificationUser extends Pivot
{
    /**
     * The table associated with the model.
     */
    protected $table = 'notification_user';

    /**
     * Indicates if the IDs are auto-incrementing.
     */
    public $incrementing = true;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'custom_notification_id',
        'user_id',
        'read_at',
        'acknowledged_at',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'read_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::created(function ($pivot) {
            // Log activity
            if (class_exists('App\Models\AuditLog')) {
                $notification = CustomNotification::find($pivot->custom_notification_id);
                $user = User::find($pivot->user_id);

                if ($notification && $user) {
                    AuditLog::logUserAction('notification_assigned', $user, "Assigned to notification: {$notification->title}");
                }
            }
        });

        static::updated(function ($pivot) {
            // Log when notification is read
            if ($pivot->isDirty('read_at') && $pivot->read_at) {
                if (class_exists('App\Models\AuditLog')) {
                    $notification = CustomNotification::find($pivot->custom_notification_id);
                    $user = User::find($pivot->user_id);

                    if ($notification && $user) {
                        AuditLog::logUserAction('notification_read', $user, "Read notification: {$notification->title}");
                    }
                }
            }

            // Log when notification is acknowledged
            if ($pivot->isDirty('acknowledged_at') && $pivot->acknowledged_at) {
                if (class_exists('App\Models\AuditLog')) {
                    $notification = CustomNotification::find($pivot->custom_notification_id);
                    $user = User::find($pivot->user_id);

                    if ($notification && $user) {
                        AuditLog::logUserAction('notification_acknowledged', $user, "Acknowledged notification: {$notification->title}");
                    }
                }
            }
        });
    }

    /**
     * Relationships
     */
    public function notification()
    {
        return $this->belongsTo(CustomNotification::class, 'custom_notification_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Check if notification is read for this user
     */
    public function isRead(): bool
    {
        return !is_null($this->read_at);
    }

    /**
     * Check if notification is acknowledged by this user
     */
    public function isAcknowledged(): bool
    {
        return !is_null($this->acknowledged_at);
    }

    /**
     * Mark as read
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
     * Mark as acknowledged
     */
    public function markAsAcknowledged(): bool
    {
        if ($this->isAcknowledged()) {
            return false;
        }

        $this->update(['acknowledged_at' => now()]);
        return true;
    }

    /**
     * Get time to read (in minutes)
     */
    public function getTimeToReadAttribute(): ?float
    {
        if (!$this->read_at || !$this->notification->sent_at) {
            return null;
        }

        return $this->notification->sent_at->diffInMinutes($this->read_at);
    }

    /**
     * Get time to acknowledge (in minutes)
     */
    public function getTimeToAcknowledgeAttribute(): ?float
    {
        if (!$this->acknowledged_at || !$this->notification->sent_at) {
            return null;
        }

        return $this->notification->sent_at->diffInMinutes($this->acknowledged_at);
    }
}
