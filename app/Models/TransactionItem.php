<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'transaction_id',
        'item_id',
        'quantity',
        'unit_price',
        'discount_percentage',
        'discount_amount',
        'tax_percentage',
        'tax_amount',
        'subtotal',
        'total',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_percentage' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'total' => 'decimal:2',
        'metadata' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($item) {
            $item->calculateTotals();
        });

        static::updating(function ($item) {
            $item->calculateTotals();
        });
    }

    /**
     * Relationships
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Calculate item totals
     */
    public function calculateTotals(): void
    {
        $this->subtotal = $this->quantity * $this->unit_price;

        // Calculate discount
        if ($this->discount_percentage > 0) {
            $this->discount_amount = $this->subtotal * ($this->discount_percentage / 100);
        }

        // Calculate tax
        $taxableAmount = $this->subtotal - $this->discount_amount;
        if ($this->tax_percentage > 0) {
            $this->tax_amount = $taxableAmount * ($this->tax_percentage / 100);
        }

        $this->total = $taxableAmount + $this->tax_amount;
    }

    /**
     * Get formatted amounts
     */
    public function getFormattedAmounts(): array
    {
        return [
            'unit_price' => 'Rp ' . number_format($this->unit_price, 0, ',', '.'),
            'subtotal' => 'Rp ' . number_format($this->subtotal, 0, ',', '.'),
            'discount_amount' => 'Rp ' . number_format($this->discount_amount, 0, ',', '.'),
            'tax_amount' => 'Rp ' . number_format($this->tax_amount, 0, ',', '.'),
            'total' => 'Rp ' . number_format($this->total, 0, ',', '.'),
        ];
    }

    /**
     * Get item summary
     */
    public function getSummaryAttribute(): string
    {
        return sprintf(
            '%s x %d = %s',
            $this->item->name,
            $this->quantity,
            'Rp ' . number_format($this->total, 0, ',', '.')
        );
    }
}
