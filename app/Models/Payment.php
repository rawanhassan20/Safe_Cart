<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    // Locally processed Safe Cart checkout methods (no external provider).
    public const METHODS = [
        'local_transfer' => 'Local Transfer / Test Card',
        'voucher' => 'Safe Cart Voucher',
        'wallet' => 'Safe Cart Wallet',
    ];

    // Test-only inputs for the local transfer/test card form (not real card data).
    public const TEST_CARD_APPROVED = 'TEST-4242';
    public const TEST_CARD_DECLINED = 'TEST-0002';

    protected $fillable = [
        'transaction_id', 'payer_id', 'amount', 'method', 'reference', 'status',
        'paid_at', 'released_at', 'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'released_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_id');
    }



    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? ucfirst(str_replace('_', ' ', (string) $this->method));
    }
}
