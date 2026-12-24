<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Wallet extends Model
{
    protected $fillable = ['user_id', 'balance'];

    protected function casts(): array
    {
        return ['balance' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ledger(): HasMany
    {
        return $this->hasMany(WalletTransaction::class)->latest();
    }

    public function credit(float $amount, string $note): WalletTransaction
    {
        return DB::transaction(function () use ($amount, $note) {
            $locked = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $locked->increment('balance', $amount);

            return $locked->ledger()->create([
                'user_id' => $locked->user_id,
                'type' => 'credit',
                'amount' => $amount,
                'balance_after' => $locked->fresh()->balance,
                'note' => $note,
            ]);
        });
    }

    public function debit(float $amount, string $note, ?int $paymentId = null): WalletTransaction
    {
        return DB::transaction(function () use ($amount, $note, $paymentId) {
            $locked = self::whereKey($this->id)->lockForUpdate()->firstOrFail();

            if ($locked->balance < $amount) {
                throw new \DomainException('Insufficient Safe Cart Wallet balance.');
            }

            $locked->decrement('balance', $amount);

            return $locked->ledger()->create([
                'user_id' => $locked->user_id,
                'payment_id' => $paymentId,
                'type' => 'debit',
                'amount' => $amount,
                'balance_after' => $locked->fresh()->balance,
                'note' => $note,
            ]);
        });
    }
}
