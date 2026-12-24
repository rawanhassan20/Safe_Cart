<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delivery extends Model
{
    protected $fillable = ['transaction_id', 'status', 'tracking_info', 'delivered_at', 'confirmed_at'];

    protected function casts(): array
    {
        return ['delivered_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
