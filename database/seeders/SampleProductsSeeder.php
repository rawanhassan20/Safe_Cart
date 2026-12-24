<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SampleProductsSeeder extends Seeder
{
    public function run(): void
    {
        $demoSeller = User::firstOrCreate(
            ['email' => 'demo-seller@safecart.test'],
            [
                'name' => 'Safe Cart Demo Seller',
                'password' => Hash::make('password'),
                'role' => 'seller',
                'phone' => '01000000099',
            ]
        );

        if (! $demoSeller->sellerProfile) {
            SellerProfile::create([
                'user_id' => $demoSeller->id,
                'seller_type' => 'individual',
                'legal_name' => 'Safe Cart Demo Seller',
                'display_name' => 'Safe Cart Demo',
                'contact_email' => $demoSeller->email,
                'contact_phone' => $demoSeller->phone,
                'status' => 'verified',
                'verification_source' => 'demo_simulated',
                'verified_at' => now(),
            ]);
        }

        $products = [
            [
                'title' => 'CeraVe Hydrating Cleanser (Sample)',
                'description' => 'Gentle facial cleanser with hyaluronic acid and ceramides. Sample demo listing for Safe Cart marketplace testing.',
                'price' => 350.00,
                'condition' => 'new',
                'image' => null,
            ],
            [
                'title' => "L'Oréal Paris Revitalift Moisturizer (Sample)",
                'description' => 'Daily anti-aging moisturizer with hyaluronic acid. Sample demo listing for Safe Cart marketplace testing.',
                'price' => 420.00,
                'condition' => 'new',
                'image' => null,
            ],
            [
                'title' => 'Maybelline Fit Me Matte Foundation (Sample)',
                'description' => 'Lightweight liquid foundation for a natural matte finish. Sample demo listing for Safe Cart marketplace testing.',
                'price' => 280.00,
                'condition' => 'new',
                'image' => null,
            ],
        ];

        foreach ($products as $p) {
            Product::updateOrCreate(
                [
                    'seller_id' => $demoSeller->id,
                    'title' => $p['title'],
                ],
                [
                    'description' => $p['description'],
                    'price' => $p['price'],
                    'condition' => $p['condition'],
                    'image' => $p['image'],
                    'is_sample' => true,
                ]
            );
        }
    }
}
