<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SellerProfile extends Model
{
    // New profiles always start pending (and never demo-verified) unless set explicitly.
    protected $attributes = [
        'status' => 'pending',
        'verification_source' => 'none',
    ];

    protected $fillable = [
        'user_id', 'seller_type', 'legal_name', 'display_name', 'slug', 'description',
        'contact_email', 'contact_phone', 'country_code', 'city',
        'business_license_number', 'tax_id_encrypted', 'status', 'verification_source',
        'verified_at', 'suspended_at', 'suspension_reason',
    ];

    protected function casts(): array
    {
        return [
            // Encrypted at rest (Laravel encrypted cast); the model reads it back as plain text.
            'tax_id_encrypted' => 'encrypted',
            'verified_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Intended rule: only seller accounts may have a seller profile.
        static::creating(function (SellerProfile $profile) {
            $user = $profile->user;

            if (! $user || $user->role !== 'seller') {
                throw new \InvalidArgumentException('Seller profiles can only be created for seller accounts.');
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(SellerVerification::class)->latest();
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }

    // Demo backfill only: status is verified, but no real verification ever happened.
    public function isDemoVerified(): bool
    {
        return $this->status === 'verified' && $this->verification_source === 'demo_simulated';
    }

    public function isReallyVerified(): bool
    {
        return $this->status === 'verified'
            && in_array($this->verification_source, ['manual_review', 'provider'], true);
    }
}
