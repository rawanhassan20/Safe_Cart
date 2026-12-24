<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OpenBeautyFactsCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function makeSampleSeller(): User
    {
        $seller = User::create([
            'name' => 'Demo Seller',
            'email' => 'demo-seller@safecart.test',
            'password' => Hash::make('password'),
            'role' => 'seller',
        ]);
        $seller->sellerProfile()->create([
            'seller_type' => 'individual',
            'legal_name' => 'Demo Seller',
            'display_name' => 'Demo Seller',
            'contact_email' => $seller->email,
            'status' => 'verified',
            'verification_source' => 'demo_simulated',
            'verified_at' => now(),
        ]);
        return $seller;
    }

    public function test_catalog_shows_sample_products_from_database(): void
    {
        $seller = $this->makeSampleSeller();
        Product::create([
            'seller_id' => $seller->id,
            'title' => 'CeraVe Hydrating Cleanser (Sample)',
            'description' => 'Gentle cleanser sample demo listing.',
            'price' => 350.00,
            'condition' => 'new',
            'is_sample' => true,
        ]);

        $this->get('/catalog')
            ->assertOk()
            ->assertSee('Explore Products')
            ->assertSee('CeraVe Hydrating Cleanser (Sample)')
            ->assertSee('EGP 350.00');
    }

    public function test_catalog_search_filters_sample_products(): void
    {
        $seller = $this->makeSampleSeller();
        Product::create([
            'seller_id' => $seller->id,
            'title' => 'CeraVe Hydrating Cleanser (Sample)',
            'description' => 'Gentle cleanser sample demo listing.',
            'price' => 350.00,
            'condition' => 'new',
            'is_sample' => true,
        ]);
        Product::create([
            'seller_id' => $seller->id,
            'title' => 'Maybelline Fit Me Matte Foundation (Sample)',
            'description' => 'Foundation sample demo listing.',
            'price' => 280.00,
            'condition' => 'new',
            'is_sample' => true,
        ]);

        $this->get('/catalog?q=cerave')
            ->assertOk()
            ->assertSee('CeraVe Hydrating Cleanser (Sample)')
            ->assertDontSee('Maybelline Fit Me Matte Foundation (Sample)');
    }

    public function test_catalog_does_not_show_non_sample_products(): void
    {
        $seller = $this->makeSampleSeller();
        Product::create([
            'seller_id' => $seller->id,
            'title' => 'Regular Seller Product',
            'description' => 'Not a sample.',
            'price' => 100.00,
            'condition' => 'new',
            'is_sample' => false,
        ]);

        $this->get('/catalog')
            ->assertOk()
            ->assertDontSee('Regular Seller Product')
            ->assertSee('No sample products available yet.');
    }
}
