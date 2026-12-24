<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('seller_type', ['individual', 'business']);
            $table->string('legal_name');
            $table->string('display_name');
            $table->string('slug')->nullable()->unique();
            $table->text('description')->nullable();
            $table->string('contact_email');
            $table->string('contact_phone')->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('city')->nullable();
            $table->string('business_license_number')->nullable();
            $table->text('tax_id_encrypted')->nullable();
            $table->enum('status', ['pending', 'under_review', 'verified', 'rejected', 'suspended'])
                ->default('pending');
            // How the current status was reached. 'demo_simulated' marks profiles that were
            // only marked verified for local Demo compatibility during backfill; they have
            // NOT passed any real identity/business verification.
            $table->enum('verification_source', ['none', 'demo_simulated', 'manual_review', 'provider'])
                ->default('none');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->text('suspension_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'seller_type']);
        });

        // Backfill (Demo compatibility): every existing seller account gets one
        // individual profile. Existing users, products and transactions are not
        // modified. Demo-seller profiles are marked verified ONLY as simulated:
        // verification_source = demo_simulated (never present this as real verification).
        $now = now();
        DB::table('users')
            ->where('role', 'seller')
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'phone'])
            ->each(function ($seller) use ($now) {
                DB::table('seller_profiles')->insertOrIgnore([
                    'user_id' => $seller->id,
                    'seller_type' => 'individual',
                    'legal_name' => $seller->name,
                    'display_name' => $seller->name,
                    'slug' => null,
                    'description' => null,
                    'contact_email' => $seller->email,
                    'contact_phone' => $seller->phone,
                    'country_code' => null,
                    'city' => null,
                    'business_license_number' => null,
                    'tax_id_encrypted' => null,
                    'status' => 'verified',
                    'verification_source' => 'demo_simulated',
                    'verified_at' => $now,
                    'suspended_at' => null,
                    'suspension_reason' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_profiles');
    }
};
