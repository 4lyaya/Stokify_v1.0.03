<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SerialNumberHistory extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'serial_number_id',
        'action',
        'transaction_id',
        'from_location_id',
        'to_location_id',
        'from_status',
        'to_status',
        'from_specifications',
        'to_specifications',
        'from_warranty_end_date',
        'to_warranty_end_date',
        'notes',
        'metadata',
        'created_by',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'from_specifications' => 'array',
        'to_specifications' => 'array',
        'from_warranty_end_date' => 'date',
        'to_warranty_end_date' => 'date',
        'metadata' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Action constants
     */
    public const ACTION_CREATED = 'created';
    public const ACTION_ALLOCATED = 'allocated';
    public const ACTION_SOLD = 'sold';
    public const ACTION_RETURNED = 'returned';
    public const ACTION_DAMAGED = 'damaged';
    public const ACTION_LOST = 'lost';
    public const ACTION_EXPIRED = 'expired';
    public const ACTION_RESERVED = 'reserved';
    public const ACTION_LOCATION_CHANGED = 'location_changed';
    public const ACTION_STATUS_CHANGED = 'status_changed';
    public const ACTION_WARRANTY_UPDATED = 'warranty_updated';
    public const ACTION_SPECIFICATION_UPDATED = 'specification_updated';
    public const ACTION_TRANSFERRED = 'transferred';
    public const ACTION_INSPECTED = 'inspected';
    public const ACTION_REPAIRED = 'repaired';
    public const ACTION_DISPOSED = 'disposed';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($history) {
            // Set created_by if not set
            if (empty($history->created_by) && auth()->check()) {
                $history->created_by = auth()->id();
            }
        });

        static::created(function ($history) {
            // Log activity (but not for audit log creation to avoid infinite loop)
            if (class_exists('App\Models\AuditLog') && $history->action !== 'created') {
                AuditLog::logModelChange('create', $history, [], $history->toArray(), 'Serial number history created');
            }
        });
    }

    /**
     * Relationships
     */
    public function serialNumber(): BelongsTo
    {
        return $this->belongsTo(SerialNumber::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Scopes
     */
    public function scopeBySerialNumber($query, $serialNumberId)
    {
        return $query->where('serial_number_id', $serialNumberId);
    }

    public function scopeByAction($query, $action)
    {
        return $query->where('action', $action);
    }

    public function scopeByTransaction($query, $transactionId)
    {
        return $query->where('transaction_id', $transactionId);
    }

    public function scopeDateRange($query, $startDate, $endDate = null)
    {
        if (!$endDate) {
            $endDate = now();
        }

        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    public function scopeSearch($query, $searchTerm)
    {
        return $query->where(function ($q) use ($searchTerm) {
            $q->where('notes', 'like', "%{$searchTerm}%")
                ->orWhereHas('serialNumber', function ($serialQuery) use ($searchTerm) {
                    $serialQuery->where('serial_number', 'like', "%{$searchTerm}%");
                })
                ->orWhereHas('transaction', function ($transactionQuery) use ($searchTerm) {
                    $transactionQuery->where('transaction_number', 'like', "%{$searchTerm}%");
                });
        });
    }

    /**
     * Helper Methods
     */

    /**
     * Get action label
     */
    public function getActionLabelAttribute(): string
    {
        $actions = [
            self::ACTION_CREATED => 'Dibuat',
            self::ACTION_ALLOCATED => 'Dialokasikan',
            self::ACTION_SOLD => 'Terjual',
            self::ACTION_RETURNED => 'Dikembalikan',
            self::ACTION_DAMAGED => 'Rusak',
            self::ACTION_LOST => 'Hilang',
            self::ACTION_EXPIRED => 'Kadaluarsa',
            self::ACTION_RESERVED => 'Dipesan',
            self::ACTION_LOCATION_CHANGED => 'Pindah Lokasi',
            self::ACTION_STATUS_CHANGED => 'Status Berubah',
            self::ACTION_WARRANTY_UPDATED => 'Garansi Diperbarui',
            self::ACTION_SPECIFICATION_UPDATED => 'Spesifikasi Diperbarui',
            self::ACTION_TRANSFERRED => 'Ditransfer',
            self::ACTION_INSPECTED => 'Diinspeksi',
            self::ACTION_REPAIRED => 'Diperbaiki',
            self::ACTION_DISPOSED => 'Dibuang',
        ];

        return $actions[$this->action] ?? ucfirst(str_replace('_', ' ', $this->action));
    }

    /**
     * Get description
     */
    public function getDescriptionAttribute(): string
    {
        $base = $this->action_label;

        if ($this->notes) {
            return $base . ': ' . $this->notes;
        }

        // Generate description based on action
        switch ($this->action) {
            case self::ACTION_CREATED:
                return 'Serial number dibuat';

            case self::ACTION_LOCATION_CHANGED:
                $from = $this->fromLocation ? $this->fromLocation->full_path : 'Tidak diketahui';
                $to = $this->toLocation ? $this->toLocation->full_path : 'Tidak diketahui';
                return "Pindah lokasi dari {$from} ke {$to}";

            case self::ACTION_STATUS_CHANGED:
                $from = $this->from_status ? SerialNumber::getStatusLabel($this->from_status) : 'Tidak diketahui';
                $to = $this->to_status ? SerialNumber::getStatusLabel($this->to_status) : 'Tidak diketahui';
                return "Status berubah dari {$from} ke {$to}";

            case self::ACTION_WARRANTY_UPDATED:
                $from = $this->from_warranty_end_date ? $this->from_warranty_end_date->format('d/m/Y') : 'Tidak ada';
                $to = $this->to_warranty_end_date ? $this->to_warranty_end_date->format('d/m/Y') : 'Tidak ada';
                return "Garansi diperbarui dari {$from} ke {$to}";

            case self::ACTION_TRANSFERRED:
                return 'Ditransfer ke transaksi lain';

            default:
                return $base;
        }
    }

    /**
     * Check if action is a status change
     */
    public function isStatusChange(): bool
    {
        return $this->action === self::ACTION_STATUS_CHANGED;
    }

    /**
     * Check if action is a location change
     */
    public function isLocationChange(): bool
    {
        return $this->action === self::ACTION_LOCATION_CHANGED;
    }

    /**
     * Check if action is related to warranty
     */
    public function isWarrantyRelated(): bool
    {
        return $this->action === self::ACTION_WARRANTY_UPDATED;
    }

    /**
     * Get status label helper (static method for SerialNumber)
     */
    public static function getStatusLabel($status): string
    {
        $statuses = [
            SerialNumber::STATUS_AVAILABLE => 'Tersedia',
            SerialNumber::STATUS_ALLOCATED => 'Dialokasikan',
            SerialNumber::STATUS_SOLD => 'Terjual',
            SerialNumber::STATUS_RETURNED => 'Dikembalikan',
            SerialNumber::STATUS_DAMAGED => 'Rusak',
            SerialNumber::STATUS_LOST => 'Hilang',
            SerialNumber::STATUS_EXPIRED => 'Kadaluarsa',
            SerialNumber::STATUS_RESERVED => 'Dipesan',
        ];

        return $statuses[$status] ?? ucfirst($status);
    }

    /**
     * Get specifications change summary
     */
    public function getSpecificationsChangeAttribute(): ?array
    {
        if (empty($this->from_specifications) && empty($this->to_specifications)) {
            return null;
        }

        $fromSpecs = $this->from_specifications ? (is_array($this->from_specifications) ? $this->from_specifications : json_decode($this->from_specifications, true)) : [];
        $toSpecs = $this->to_specifications ? (is_array($this->to_specifications) ? $this->to_specifications : json_decode($this->to_specifications, true)) : [];

        $changes = [];

        // Find added specifications
        foreach ($toSpecs as $key => $value) {
            if (!isset($fromSpecs[$key])) {
                $changes[] = [
                    'type' => 'added',
                    'key' => $key,
                    'old_value' => null,
                    'new_value' => $value,
                ];
            }
        }

        // Find changed specifications
        foreach ($fromSpecs as $key => $value) {
            if (isset($toSpecs[$key])) {
                if ($toSpecs[$key] != $value) {
                    $changes[] = [
                        'type' => 'changed',
                        'key' => $key,
                        'old_value' => $value,
                        'new_value' => $toSpecs[$key],
                    ];
                }
            } else {
                $changes[] = [
                    'type' => 'removed',
                    'key' => $key,
                    'old_value' => $value,
                    'new_value' => null,
                ];
            }
        }

        return $changes;
    }

    /**
     * Get formatted created date
     */
    public function getFormattedDateAttribute(): string
    {
        return $this->created_at->format('d M Y H:i:s');
    }

    /**
     * Create history record
     */
    public static function createHistory(array $data): self
    {
        return self::create($data);
    }

    /**
     * Create location change history
     */
    public static function createLocationChange(SerialNumber $serial, Location $fromLocation, Location $toLocation, string $notes = null): self
    {
        return self::create([
            'serial_number_id' => $serial->id,
            'action' => self::ACTION_LOCATION_CHANGED,
            'from_location_id' => $fromLocation->id,
            'to_location_id' => $toLocation->id,
            'notes' => $notes,
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Create status change history
     */
    public static function createStatusChange(SerialNumber $serial, string $fromStatus, string $toStatus, string $notes = null): self
    {
        return self::create([
            'serial_number_id' => $serial->id,
            'action' => self::ACTION_STATUS_CHANGED,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'notes' => $notes,
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Create warranty update history
     */
    public static function createWarrantyUpdate(SerialNumber $serial, $fromDate, $toDate, string $notes = null): self
    {
        return self::create([
            'serial_number_id' => $serial->id,
            'action' => self::ACTION_WARRANTY_UPDATED,
            'from_warranty_end_date' => $fromDate,
            'to_warranty_end_date' => $toDate,
            'notes' => $notes,
            'created_by' => auth()->id(),
        ]);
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

        $totalHistories = $query->count();

        // Histories by action
        $historiesByAction = self::select('action', DB::raw('COUNT(*) as count'))
            ->groupBy('action')
            ->orderByDesc('count')
            ->get();

        // Recent activities
        $recentActivities = self::with(['serialNumber', 'serialNumber.item', 'creator'])
            ->latest()
            ->limit(10)
            ->get();

        // Most active serial numbers
        $mostActiveSerials = DB::table('serial_number_histories')
            ->select('serial_number_id', DB::raw('COUNT(*) as history_count'))
            ->groupBy('serial_number_id')
            ->orderByDesc('history_count')
            ->limit(10)
            ->get()
            ->map(function ($row) {
                $serial = SerialNumber::with('item')->find($row->serial_number_id);
                return [
                    'serial' => $serial,
                    'history_count' => $row->history_count,
                ];
            });

        // Common actions
        $commonActions = $historiesByAction->take(5)->pluck('count', 'action');

        return [
            'total_histories' => $totalHistories,
            'histories_by_action' => $historiesByAction,
            'recent_activities' => $recentActivities,
            'most_active_serials' => $mostActiveSerials,
            'common_actions' => $commonActions,
            'average_histories_per_day' => $totalHistories > 0 ? round($totalHistories / 30, 2) : 0, // Assuming 30 days
        ];
    }
}
