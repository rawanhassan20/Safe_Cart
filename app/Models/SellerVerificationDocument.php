<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SellerVerificationDocument extends Model
{
    protected $fillable = [
        'seller_verification_id', 'type', 'file_path', 'original_name',
        'mime_type', 'file_size', 'uploaded_by',
    ];

    public function verification(): BelongsTo
    {
        return $this->belongsTo(SellerVerification::class, 'seller_verification_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
