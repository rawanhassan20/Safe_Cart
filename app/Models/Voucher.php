<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Voucher extends Model
{
    protected $fillable = [
        'code', 'value', 'is_active', 'expires_at', 'used_at', 'used_by_id', 'payment_id',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'is_active' => 'boolean',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    protected function setCodeAttribute(string $value): void
    {
        $this->attributes['code'] = strtoupper(trim($value));
    }

    public function usedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    // Error message when this voucher cannot cover the transaction, or null if valid.
    public function invalidityReason(float $amount): ?string
    {
        if (! $this->is_active) {
            return 'This voucher is not active.';
        }
        if ($this->used_at !== null) {
            return 'This voucher has already been used.';
        }
        if ($this->expires_at && $this->expires_at->isPast()) {
            return 'This voucher has expired.';
        }
        if ($this->value < $amount) {
            return 'This voucher value is less than the transaction amount.';
        }

        return null;
    }
}
