<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Transaction extends Model
{
    protected $fillable = [
        'token', 'seller_id', 'buyer_id', 'product_id', 'external_url', 'title', 'description',
        'amount', 'expected_delivery_date', 'conditions', 'status',
        'accepted_at', 'rejected_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expected_delivery_date' => 'date',
            'accepted_at' => 'datetime',
            'rejected_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    public function otps(): HasMany
    {
        return $this->hasMany(DeliveryOtp::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }

    // True when the buyer or seller belongs to this transaction.
    public function involves(int $userId): bool
    {
        return $this->seller_id === $userId || $this->buyer_id === $userId;
    }

    // True while any dispute on this transaction is not resolved.
    public function hasOpenDispute(): bool
    {
        return $this->relationLoaded('disputes')
            ? $this->disputes->contains(fn ($d) => $d->status !== 'resolved')
            : $this->disputes()->where('status', '!=', 'resolved')->exists();
    }
}
