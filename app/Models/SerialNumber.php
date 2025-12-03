<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SerialNumber extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'item_id',
        'serial_number',
        'status',
        'current_location_id',
        'current_transaction_id',
        'current_transaction_item_id',
        'notes',
        'specifications',
        'manufacture_date',
        'warranty_start_date',
        'warranty_end_date',
        'batch_number',
        'created_by',
    ];

    protected $casts = [
        'manufacture_date' => 'date',
        'warranty_start_date' => 'date',
        'warranty_end_date' => 'date',
        'specifications' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Status constants
     */
    public const STATUS_AVAILABLE = 'available';
    public const STATUS_ALLOCATED = 'allocated';
    public const STATUS_SOLD = 'sold';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_DAMAGED = 'damaged';
    public const STATUS_LOST = 'lost';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_RESERVED = 'reserved';

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($serial) {
            // Set created_by if not set
            if (empty($serial->created_by) && auth()->check()) {
                $serial->created_by = auth()->id();
            }

            // Create initial history record
            static::created(function ($serial) {
                // Log creation activity
                AuditLog::logModelChange('create', $serial, [], $serial->toArray(), 'Serial number created');

                // Create initial history record
                SerialNumberHistory::create([
                    'serial_number_id' => $serial->id,
                    'action' => SerialNumberHistory::ACTION_CREATED,
                    'to_status' => $serial->status,
                    'to_location_id' => $serial->current_location_id,
                    'notes' => 'Serial number dibuat',
                    'created_by' => $serial->created_by,
                ]);
            });
        });

        static::updating(function ($serial) {
            // Track changes for history
            $changes = [];

            // Track status changes
            if ($serial->isDirty('status')) {
                $changes['status'] = [
                    'from' => $serial->getOriginal('status'),
                    'to' => $serial->status,
                ];
            }

            // Track location changes
            if ($serial->isDirty('current_location_id')) {
                $changes['location'] = [
                    'from' => $serial->getOriginal('current_location_id'),
                    'to' => $serial->current_location_id,
                ];
            }

            // Track warranty changes
            if ($serial->isDirty('warranty_end_date')) {
                $changes['warranty'] = [
                    'from' => $serial->getOriginal('warranty_end_date'),
                    'to' => $serial->warranty_end_date,
                ];
            }

            // Track specification changes
            if ($serial->isDirty('specifications')) {
                $changes['specifications'] = [
                    'from' => $serial->getOriginal('specifications'),
                    'to' => $serial->specifications,
                ];
            }

            // Store changes for after update
            $serial->pendingChanges = $changes;
        });

        static::updated(function ($serial) {
            // Log update activity
            $oldData = $serial->getOriginal();
            $newData = $serial->toArray();
            AuditLog::logModelChange('update', $serial, $oldData, $newData, 'Serial number updated');

            // Create history records for changes
            if (isset($serial->pendingChanges)) {
                foreach ($serial->pendingChanges as $type => $change) {
                    switch ($type) {
                        case 'status':
                            SerialNumberHistory::createStatusChange(
                                $serial,
                                $change['from'],
                                $change['to'],
                                'Status diperbarui'
                            );
                            break;

                        case 'location':
                            $fromLocation = $change['from'] ? Location::find($change['from']) : null;
                            $toLocation = $change['to'] ? Location::find($change['to']) : null;
                            if ($fromLocation || $toLocation) {
                                SerialNumberHistory::createLocationChange(
                                    $serial,
                                    $fromLocation,
                                    $toLocation,
                                    'Lokasi diperbarui'
                                );
                            }
                            break;

                        case 'warranty':
                            SerialNumberHistory::createWarrantyUpdate(
                                $serial,
                                $change['from'],
                                $change['to'],
                                'Garansi diperbarui'
                            );
                            break;

                        case 'specifications':
                            SerialNumberHistory::create([
                                'serial_number_id' => $serial->id,
                                'action' => SerialNumberHistory::ACTION_SPECIFICATION_UPDATED,
                                'from_specifications' => $change['from'],
                                'to_specifications' => $change['to'],
                                'notes' => 'Spesifikasi diperbarui',
                                'created_by' => auth()->id(),
                            ]);
                            break;
                    }
                }

                // Clear pending changes
                unset($serial->pendingChanges);
            }
        });

        static::deleted(function ($serial) {
            // Log activity
            AuditLog::logModelChange('delete', $serial, $serial->toArray(), [], 'Serial number deleted');
        });
    }

    /**
     * Relationships
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function currentLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'current_location_id');
    }

    public function currentTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'current_transaction_id');
    }

    public function currentTransactionItem(): BelongsTo
    {
        return $this->belongsTo(TransactionItem::class, 'current_transaction_item_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(SerialNumberHistory::class);
    }

    /**
     * Scopes
     */
    public function scopeAvailable($query)
    {
        return $query->where('status', self::STATUS_AVAILABLE);
    }

    public function scopeSold($query)
    {
        return $query->where('status', self::STATUS_SOLD);
    }

    public function scopeByItem($query, $itemId)
    {
        return $query->where('item_id', $itemId);
    }

    public function scopeBySerial($query, $serialNumber)
    {
        return $query->where('serial_number', 'like', "%{$serialNumber}%");
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeByLocation($query, $locationId)
    {
        return $query->where('current_location_id', $locationId);
    }

    public function scopeExpiredWarranty($query)
    {
        return $query->whereNotNull('warranty_end_date')
            ->where('warranty_end_date', '<', now());
    }

    public function scopeExpiringWarrantySoon($query, $days = 30)
    {
        return $query->whereNotNull('warranty_end_date')
            ->where('warranty_end_date', '>', now())
            ->where('warranty_end_date', '<=', now()->addDays($days));
    }

    public function scopeByManufactureDate($query, $startDate, $endDate = null)
    {
        if (!$endDate) {
            $endDate = now();
        }

        return $query->whereBetween('manufacture_date', [$startDate, $endDate]);
    }

    public function scopeWithWarranty($query)
    {
        return $query->whereNotNull('warranty_end_date');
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
            self::STATUS_AVAILABLE => 'Tersedia',
            self::STATUS_ALLOCATED => 'Dialokasikan',
            self::STATUS_SOLD => 'Terjual',
            self::STATUS_RETURNED => 'Dikembalikan',
            self::STATUS_DAMAGED => 'Rusak',
            self::STATUS_LOST => 'Hilang',
            self::STATUS_EXPIRED => 'Kadaluarsa',
            self::STATUS_RESERVED => 'Dipesan',
        ];

        return $statuses[$this->status] ?? ucfirst($this->status);
    }

    /**
     * Check if serial number is available
     */
    public function isAvailable(): bool
    {
        return $this->status === self::STATUS_AVAILABLE;
    }

    /**
     * Check if serial number is allocated
     */
    public function isAllocated(): bool
    {
        return $this->status === self::STATUS_ALLOCATED;
    }

    /**
     * Check if serial number is sold
     */
    public function isSold(): bool
    {
        return $this->status === self::STATUS_SOLD;
    }

    /**
     * Check if serial number is returned
     */
    public function isReturned(): bool
    {
        return $this->status === self::STATUS_RETURNED;
    }

    /**
     * Check if serial number is damaged
     */
    public function isDamaged(): bool
    {
        return $this->status === self::STATUS_DAMAGED;
    }

    /**
     * Check if serial number is lost
     */
    public function isLost(): bool
    {
        return $this->status === self::STATUS_LOST;
    }

    /**
     * Check if serial number is expired
     */
    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED;
    }

    /**
     * Check if serial number is reserved
     */
    public function isReserved(): bool
    {
        return $this->status === self::STATUS_RESERVED;
    }

    /**
     * Check if warranty is active
     */
    public function isUnderWarranty(): bool
    {
        if (!$this->warranty_end_date) {
            return false;
        }

        return now()->lte($this->warranty_end_date);
    }

    /**
     * Get warranty status
     */
    public function getWarrantyStatusAttribute(): string
    {
        if (!$this->warranty_end_date) {
            return 'Tidak Ada Garansi';
        }

        if ($this->isUnderWarranty()) {
            $daysRemaining = now()->diffInDays($this->warranty_end_date, false);

            if ($daysRemaining > 30) {
                return 'Garansi Aktif';
            } elseif ($daysRemaining > 0) {
                return 'Garansi Akan Berakhir (' . $daysRemaining . ' hari)';
            } else {
                return 'Garansi Habis';
            }
        }

        return 'Garansi Habis';
    }

    /**
     * Get warranty days remaining
     */
    public function getWarrantyDaysRemainingAttribute(): ?int
    {
        if (!$this->warranty_end_date) {
            return null;
        }

        return now()->diffInDays($this->warranty_end_date, false);
    }

    /**
     * Get age (days since manufacture)
     */
    public function getAgeInDaysAttribute(): ?int
    {
        if (!$this->manufacture_date) {
            return null;
        }

        return now()->diffInDays($this->manufacture_date);
    }

    /**
     * Allocate serial number to transaction
     */
    public function allocateToTransaction(Transaction $transaction, TransactionItem $item = null): bool
    {
        if (!$this->isAvailable()) {
            return false;
        }

        $oldStatus = $this->status;

        $this->update([
            'status' => self::STATUS_ALLOCATED,
            'current_transaction_id' => $transaction->id,
            'current_transaction_item_id' => $item ? $item->id : null,
        ]);

        // Log history
        SerialNumberHistory::createStatusChange(
            $this,
            $oldStatus,
            self::STATUS_ALLOCATED,
            'Dialokasikan untuk transaksi ' . $transaction->transaction_number
        );

        return true;
    }

    /**
     * Mark as sold
     */
    public function markAsSold(Transaction $transaction, TransactionItem $item = null): bool
    {
        $oldStatus = $this->status;

        $this->update([
            'status' => self::STATUS_SOLD,
            'current_transaction_id' => $transaction->id,
            'current_transaction_item_id' => $item ? $item->id : null,
        ]);

        // Log history
        SerialNumberHistory::create([
            'serial_number_id' => $this->id,
            'action' => SerialNumberHistory::ACTION_SOLD,
            'transaction_id' => $transaction->id,
            'from_status' => $oldStatus,
            'to_status' => self::STATUS_SOLD,
            'notes' => 'Terjual melalui transaksi ' . $transaction->transaction_number,
            'created_by' => auth()->id(),
        ]);

        return true;
    }

    /**
     * Mark as returned
     */
    public function markAsReturned(string $reason = null): bool
    {
        $oldStatus = $this->status;

        $this->update([
            'status' => self::STATUS_RETURNED,
            'current_transaction_id' => null,
            'current_transaction_item_id' => null,
            'notes' => $this->notes . "\n[Dikembalikan: " . ($reason ?? 'Tidak ada alasan') . "]",
        ]);

        // Log history
        SerialNumberHistory::create([
            'serial_number_id' => $this->id,
            'action' => SerialNumberHistory::ACTION_RETURNED,
            'from_status' => $oldStatus,
            'to_status' => self::STATUS_RETURNED,
            'notes' => 'Dikembalikan' . ($reason ? ': ' . $reason : ''),
            'created_by' => auth()->id(),
        ]);

        return true;
    }

    /**
     * Mark as damaged
     */
    public function markAsDamaged(string $reason = null): bool
    {
        $oldStatus = $this->status;

        $this->update([
            'status' => self::STATUS_DAMAGED,
            'notes' => $this->notes . "\n[Dirusak: " . ($reason ?? 'Tidak ada alasan') . "]",
        ]);

        // Log history
        SerialNumberHistory::create([
            'serial_number_id' => $this->id,
            'action' => SerialNumberHistory::ACTION_DAMAGED,
            'from_status' => $oldStatus,
            'to_status' => self::STATUS_DAMAGED,
            'notes' => 'Dirusak' . ($reason ? ': ' . $reason : ''),
            'created_by' => auth()->id(),
        ]);

        return true;
    }

    /**
     * Mark as lost
     */
    public function markAsLost(string $reason = null): bool
    {
        $oldStatus = $this->status;

        $this->update([
            'status' => self::STATUS_LOST,
            'current_location_id' => null,
            'notes' => $this->notes . "\n[Hilang: " . ($reason ?? 'Tidak ada alasan') . "]",
        ]);

        // Log history
        SerialNumberHistory::create([
            'serial_number_id' => $this->id,
            'action' => SerialNumberHistory::ACTION_LOST,
            'from_status' => $oldStatus,
            'to_status' => self::STATUS_LOST,
            'notes' => 'Hilang' . ($reason ? ': ' . $reason : ''),
            'created_by' => auth()->id(),
        ]);

        return true;
    }

    /**
     * Mark as expired
     */
    public function markAsExpired(string $reason = null): bool
    {
        $oldStatus = $this->status;

        $this->update([
            'status' => self::STATUS_EXPIRED,
            'notes' => $this->notes . "\n[Kadaluarsa: " . ($reason ?? 'Tidak ada alasan') . "]",
        ]);

        // Log history
        SerialNumberHistory::create([
            'serial_number_id' => $this->id,
            'action' => SerialNumberHistory::ACTION_EXPIRED,
            'from_status' => $oldStatus,
            'to_status' => self::STATUS_EXPIRED,
            'notes' => 'Kadaluarsa' . ($reason ? ': ' . $reason : ''),
            'created_by' => auth()->id(),
        ]);

        return true;
    }

    /**
     * Mark as reserved
     */
    public function markAsReserved(string $reason = null): bool
    {
        $oldStatus = $this->status;

        $this->update([
            'status' => self::STATUS_RESERVED,
            'notes' => $this->notes . "\n[Dipesan: " . ($reason ?? 'Tidak ada alasan') . "]",
        ]);

        // Log history
        SerialNumberHistory::create([
            'serial_number_id' => $this->id,
            'action' => SerialNumberHistory::ACTION_RESERVED,
            'from_status' => $oldStatus,
            'to_status' => self::STATUS_RESERVED,
            'notes' => 'Dipesan' . ($reason ? ': ' . $reason : ''),
            'created_by' => auth()->id(),
        ]);

        return true;
    }

    /**
     * Release from reservation
     */
    public function releaseFromReservation(): bool
    {
        if (!$this->isReserved()) {
            return false;
        }

        $oldStatus = $this->status;

        $this->update([
            'status' => self::STATUS_AVAILABLE,
            'notes' => $this->notes . "\n[Dibebaskan dari pesanan]",
        ]);

        // Log history
        SerialNumberHistory::createStatusChange(
            $this,
            $oldStatus,
            self::STATUS_AVAILABLE,
            'Dibebaskan dari pesanan'
        );

        return true;
    }

    /**
     * Update location
     */
    public function updateLocation(Location $location, string $notes = null): bool
    {
        $oldLocation = $this->currentLocation;

        $this->update([
            'current_location_id' => $location->id,
        ]);

        // Log history
        SerialNumberHistory::createLocationChange(
            $this,
            $oldLocation,
            $location,
            $notes ?? 'Pindah lokasi'
        );

        return true;
    }

    /**
     * Update warranty
     */
    public function updateWarranty($startDate = null, $endDate = null, string $notes = null): bool
    {
        $oldStartDate = $this->warranty_start_date;
        $oldEndDate = $this->warranty_end_date;

        $updateData = [];
        if ($startDate) $updateData['warranty_start_date'] = $startDate;
        if ($endDate) $updateData['warranty_end_date'] = $endDate;

        $this->update($updateData);

        // Log history if end date changed
        if ($oldEndDate != $this->warranty_end_date) {
            SerialNumberHistory::createWarrantyUpdate(
                $this,
                $oldEndDate,
                $this->warranty_end_date,
                $notes ?? 'Garansi diperbarui'
            );
        }

        return true;
    }

    /**
     * Update specifications
     */
    public function updateSpecifications(array $specifications, string $notes = null): bool
    {
        $oldSpecs = $this->specifications;

        $this->update([
            'specifications' => $specifications,
        ]);

        // Log history
        SerialNumberHistory::create([
            'serial_number_id' => $this->id,
            'action' => SerialNumberHistory::ACTION_SPECIFICATION_UPDATED,
            'from_specifications' => $oldSpecs,
            'to_specifications' => $specifications,
            'notes' => $notes ?? 'Spesifikasi diperbarui',
            'created_by' => auth()->id(),
        ]);

        return true;
    }

    /**
     * Transfer to another transaction
     */
    public function transferToTransaction(Transaction $transaction, TransactionItem $item = null, string $notes = null): bool
    {
        $oldTransactionId = $this->current_transaction_id;

        $this->update([
            'current_transaction_id' => $transaction->id,
            'current_transaction_item_id' => $item ? $item->id : null,
        ]);

        // Log history
        SerialNumberHistory::create([
            'serial_number_id' => $this->id,
            'action' => SerialNumberHistory::ACTION_TRANSFERRED,
            'transaction_id' => $transaction->id,
            'notes' => $notes ?? "Ditransfer dari transaksi {$oldTransactionId} ke {$transaction->transaction_number}",
            'created_by' => auth()->id(),
        ]);

        return true;
    }

    /**
     * Inspect serial number
     */
    public function inspect(array $results, string $inspector = null, string $notes = null): bool
    {
        // Log inspection
        SerialNumberHistory::create([
            'serial_number_id' => $this->id,
            'action' => SerialNumberHistory::ACTION_INSPECTED,
            'metadata' => [
                'results' => $results,
                'inspector' => $inspector,
                'inspection_date' => now()->toISOString(),
            ],
            'notes' => $notes ?? 'Inspeksi dilakukan',
            'created_by' => auth()->id(),
        ]);

        return true;
    }

    /**
     * Repair serial number
     */
    public function repair(array $repairDetails, string $technician = null, string $notes = null): bool
    {
        $oldStatus = $this->status;

        // If was damaged, change to available
        if ($this->isDamaged()) {
            $this->update([
                'status' => self::STATUS_AVAILABLE,
            ]);
        }

        // Log repair
        SerialNumberHistory::create([
            'serial_number_id' => $this->id,
            'action' => SerialNumberHistory::ACTION_REPAIRED,
            'from_status' => $oldStatus,
            'to_status' => $this->status,
            'metadata' => [
                'repair_details' => $repairDetails,
                'technician' => $technician,
                'repair_date' => now()->toISOString(),
            ],
            'notes' => $notes ?? 'Perbaikan dilakukan',
            'created_by' => auth()->id(),
        ]);

        return true;
    }

    /**
     * Dispose serial number
     */
    public function dispose(string $method, string $reason, string $notes = null): bool
    {
        $oldStatus = $this->status;

        $this->update([
            'status' => self::STATUS_DAMAGED, // Or create a new status for disposed
            'current_location_id' => null,
            'notes' => $this->notes . "\n[Dibuang: {$method} - {$reason}]",
        ]);

        // Log disposal
        SerialNumberHistory::create([
            'serial_number_id' => $this->id,
            'action' => SerialNumberHistory::ACTION_DISPOSED,
            'from_status' => $oldStatus,
            'to_status' => $this->status,
            'metadata' => [
                'disposal_method' => $method,
                'disposal_reason' => $reason,
                'disposal_date' => now()->toISOString(),
            ],
            'notes' => $notes ?? "Dibuang dengan metode {$method}",
            'created_by' => auth()->id(),
        ]);

        return true;
    }

    /**
     * Get specifications array
     */
    public function getSpecificationsArray(): array
    {
        if (empty($this->specifications)) {
            return [];
        }

        return is_array($this->specifications) ? $this->specifications : json_decode($this->specifications, true);
    }

    /**
     * Get formatted specifications
     */
    public function getFormattedSpecificationsAttribute(): string
    {
        $specs = $this->getSpecificationsArray();

        if (empty($specs)) {
            return '-';
        }

        $formatted = '';
        foreach ($specs as $key => $value) {
            $formatted .= "<strong>" . ucfirst($key) . ":</strong> " . $value . "<br>";
        }

        return $formatted;
    }

    /**
     * Get current location name
     */
    public function getCurrentLocationNameAttribute(): string
    {
        return $this->currentLocation ? $this->currentLocation->full_path : 'Tidak Ada Lokasi';
    }

    /**
     * Get transaction number
     */
    public function getTransactionNumberAttribute(): ?string
    {
        return $this->currentTransaction ? $this->currentTransaction->transaction_number : null;
    }

    /**
     * Get item name
     */
    public function getItemNameAttribute(): string
    {
        return $this->item ? $this->item->name : 'Item Tidak Ditemukan';
    }

    /**
     * Get item code
     */
    public function getItemCodeAttribute(): string
    {
        return $this->item ? $this->item->code : 'N/A';
    }

    /**
     * Get movement history
     */
    public function getMovementHistory($limit = 20)
    {
        return $this->histories()
            ->with(['transaction', 'fromLocation', 'toLocation', 'creator'])
            ->latest()
            ->limit($limit)
            ->get();
    }

    /**
     * Get warranty information
     */
    public function getWarrantyInfoAttribute(): array
    {
        return [
            'has_warranty' => !is_null($this->warranty_end_date),
            'start_date' => $this->warranty_start_date,
            'end_date' => $this->warranty_end_date,
            'is_active' => $this->isUnderWarranty(),
            'days_remaining' => $this->warranty_days_remaining,
            'status' => $this->warranty_status,
        ];
    }

    /**
     * Get status color for UI
     */
    public function getStatusColorAttribute(): string
    {
        $colors = [
            self::STATUS_AVAILABLE => 'success',
            self::STATUS_ALLOCATED => 'info',
            self::STATUS_SOLD => 'primary',
            self::STATUS_RETURNED => 'warning',
            self::STATUS_DAMAGED => 'danger',
            self::STATUS_LOST => 'dark',
            self::STATUS_EXPIRED => 'secondary',
            self::STATUS_RESERVED => 'purple',
        ];

        return $colors[$this->status] ?? 'secondary';
    }

    /**
     * Check if serial number can be edited
     */
    public function canBeEdited(): bool
    {
        // Cannot edit sold or disposed serial numbers
        return !in_array($this->status, [
            self::STATUS_SOLD,
            self::STATUS_DAMAGED,
            self::STATUS_LOST,
            self::STATUS_EXPIRED,
        ]);
    }

    /**
     * Check if serial number can be deleted
     */
    public function canBeDeleted(): bool
    {
        // Cannot delete sold serial numbers
        return !$this->isSold();
    }

    /**
     * Get statistics for dashboard
     */
    public static function getStatistics(): array
    {
        $totalSerials = self::count();
        $availableSerials = self::available()->count();
        $soldSerials = self::sold()->count();
        $damagedSerials = self::where('status', self::STATUS_DAMAGED)->count();
        $lostSerials = self::where('status', self::STATUS_LOST)->count();

        // Serials by item
        $serialsByItem = DB::table('serial_numbers')
            ->select('item_id', DB::raw('COUNT(*) as count'))
            ->groupBy('item_id')
            ->orderByDesc('count')
            ->limit(10)
            ->get()
            ->map(function ($row) {
                $item = Item::find($row->item_id);
                return [
                    'item' => $item,
                    'count' => $row->count,
                ];
            });

        // Warranty statistics
        $withWarranty = self::withWarranty()->count();
        $expiredWarranty = self::expiredWarranty()->count();
        $expiringSoonWarranty = self::expiringWarrantySoon()->count();

        // Recent serial numbers
        $recentSerials = self::with(['item', 'currentLocation'])
            ->latest()
            ->limit(10)
            ->get();

        return [
            'total_serials' => $totalSerials,
            'available_serials' => $availableSerials,
            'sold_serials' => $soldSerials,
            'damaged_serials' => $damagedSerials,
            'lost_serials' => $lostSerials,
            'serials_by_item' => $serialsByItem,
            'with_warranty' => $withWarranty,
            'expired_warranty' => $expiredWarranty,
            'expiring_soon_warranty' => $expiringSoonWarranty,
            'recent_serials' => $recentSerials,
            'availability_percentage' => $totalSerials > 0 ? round(($availableSerials / $totalSerials) * 100, 2) : 0,
            'sold_percentage' => $totalSerials > 0 ? round(($soldSerials / $totalSerials) * 100, 2) : 0,
        ];
    }

    /**
     * Generate serial numbers in batch
     */
    public static function generateBatch(Item $item, int $count, array $data = []): array
    {
        $serials = [];
        $prefix = $data['prefix'] ?? 'SN';
        $startFrom = $data['start_from'] ?? 1;

        for ($i = 0; $i < $count; $i++) {
            $serialNumber = $prefix . str_pad($startFrom + $i, 6, '0', STR_PAD_LEFT);

            $serial = self::create([
                'item_id' => $item->id,
                'serial_number' => $serialNumber,
                'status' => self::STATUS_AVAILABLE,
                'current_location_id' => $data['location_id'] ?? null,
                'manufacture_date' => $data['manufacture_date'] ?? now(),
                'warranty_start_date' => $data['warranty_start_date'] ?? now(),
                'warranty_end_date' => $data['warranty_end_date'] ?? null,
                'batch_number' => $data['batch_number'] ?? null,
                'specifications' => $data['specifications'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            $serials[] = $serial;
        }

        return $serials;
    }

    /**
     * Import serial numbers from array
     */
    public static function importFromArray(Item $item, array $serialNumbers, array $data = []): array
    {
        $imported = [];
        $failed = [];

        foreach ($serialNumbers as $serialNumber) {
            // Check if serial number already exists
            $existing = self::where('serial_number', $serialNumber)->first();

            if ($existing) {
                $failed[] = [
                    'serial_number' => $serialNumber,
                    'reason' => 'Serial number sudah ada',
                ];
                continue;
            }

            try {
                $serial = self::create([
                    'item_id' => $item->id,
                    'serial_number' => $serialNumber,
                    'status' => self::STATUS_AVAILABLE,
                    'current_location_id' => $data['location_id'] ?? null,
                    'manufacture_date' => $data['manufacture_date'] ?? now(),
                    'warranty_start_date' => $data['warranty_start_date'] ?? now(),
                    'warranty_end_date' => $data['warranty_end_date'] ?? null,
                    'batch_number' => $data['batch_number'] ?? null,
                    'specifications' => $data['specifications'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => auth()->id(),
                ]);

                $imported[] = $serial;
            } catch (\Exception $e) {
                $failed[] = [
                    'serial_number' => $serialNumber,
                    'reason' => $e->getMessage(),
                ];
            }
        }

        return [
            'imported' => $imported,
            'failed' => $failed,
            'total' => count($serialNumbers),
            'success_count' => count($imported),
            'failed_count' => count($failed),
        ];
    }

    /**
     * Export serial numbers
     */
    public function exportToArray(): array
    {
        return [
            'id' => $this->id,
            'serial_number' => $this->serial_number,
            'item_code' => $this->item_code,
            'item_name' => $this->item_name,
            'status' => $this->status_label,
            'current_location' => $this->current_location_name,
            'manufacture_date' => $this->manufacture_date ? $this->manufacture_date->format('d/m/Y') : null,
            'warranty_start_date' => $this->warranty_start_date ? $this->warranty_start_date->format('d/m/Y') : null,
            'warranty_end_date' => $this->warranty_end_date ? $this->warranty_end_date->format('d/m/Y') : null,
            'warranty_status' => $this->warranty_status,
            'batch_number' => $this->batch_number,
            'transaction_number' => $this->transaction_number,
            'notes' => $this->notes,
            'created_at' => $this->created_at->format('d/m/Y H:i:s'),
            'specifications' => $this->getSpecificationsArray(),
        ];
    }
}
