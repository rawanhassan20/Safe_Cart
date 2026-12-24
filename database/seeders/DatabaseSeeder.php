<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Local/test accounts — change the passwords before any real deployment.
        $admin = User::create([
            'name' => 'Safe Cart Admin',
            'email' => 'admin@safecart.test',
            'password' => Hash::make('password'),
            'role' => 'admin',
        ]);

        $seller = User::create([
            'name' => 'Demo Seller',
            'email' => 'seller@safecart.test',
            'password' => Hash::make('password'),
            'role' => 'seller',
            'phone' => '01000000001',
        ]);

        // Local/test-only profile: verified/demo_simulated is for local
        // testing only. This is NOT real identity verification and must
        // never be used as real verification in production.
        SellerProfile::create([
            'user_id' => $seller->id,
            'seller_type' => 'individual',
            'legal_name' => $seller->name,
            'display_name' => $seller->name,
            'contact_email' => $seller->email,
            'contact_phone' => $seller->phone,
            'status' => 'verified',
            'verification_source' => 'demo_simulated',
            'verified_at' => now(),
        ]);

        $buyer = User::create([
            'name' => 'Demo Buyer',
            'email' => 'buyer@safecart.test',
            'password' => Hash::make('password'),
            'role' => 'buyer',
            'phone' => '01000000002',
        ]);

        Product::create([
            'seller_id' => $seller->id,
            'title' => 'Demo Laptop Stand',
            'description' => 'Adjustable aluminium laptop stand, like new.',
            'price' => 25.00,
            'condition' => 'new',
        ]);

        $this->call(SampleProductsSeeder::class);
    }
}
