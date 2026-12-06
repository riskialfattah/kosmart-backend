<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CodProposal;
use App\Models\Product;
use App\Models\Rating;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RatingSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected User $seller;
    protected User $buyer;
    protected User $stranger;
    protected Product $product;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = User::create([
            'name' => 'Seller Test',
            'email' => 'seller_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $this->buyer = User::create([
            'name' => 'Buyer Test',
            'email' => 'buyer_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $this->stranger = User::create([
            'name' => 'Stranger Test',
            'email' => 'stranger_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $this->category = Category::firstOrCreate(
            ['name' => 'Buku Rating Test'],
            ['description' => 'Kategori Buku']
        );

        $this->product = Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Buku Kalkulus Mulus',
            'price' => 80000,
            'condition' => 'bekas_baik',
            'description' => 'Buku kuliah semester 1',
            'location' => 'Perpustakaan UI',
            'status' => 'available',
        ]);
    }

    public function test_seller_cannot_rate_their_own_product(): void
    {
        $response = $this->actingAs($this->seller, 'sanctum')->postJson("/api/products/{$this->product->id}/ratings", [
            'rating' => 5,
            'review' => 'Produk saya sendiri paling bagus',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('ratings', [
            'product_id' => $this->product->id,
            'reviewer_id' => $this->seller->id,
        ]);
    }

    public function test_stranger_without_completed_cod_cannot_rate(): void
    {
        $response = $this->actingAs($this->stranger, 'sanctum')->postJson("/api/products/{$this->product->id}/ratings", [
            'rating' => 1,
            'review' => 'Saya belum pernah beli tapi mau review jelek',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('message', 'Hanya pembeli dengan transaksi COD yang telah selesai yang dapat memberikan rating.');

        $this->assertDatabaseMissing('ratings', [
            'product_id' => $this->product->id,
            'reviewer_id' => $this->stranger->id,
        ]);
    }

    public function test_buyer_with_pending_or_accepted_cod_cannot_rate(): void
    {
        // COD proposal berstatus accepted (belum selesai)
        CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 80000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Lobi Perpus UI',
            'status' => 'accepted',
        ]);

        $response = $this->actingAs($this->buyer, 'sanctum')->postJson("/api/products/{$this->product->id}/ratings", [
            'rating' => 5,
            'review' => 'Belum ketemu tapi mau review duluan',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('message', 'Hanya pembeli dengan transaksi COD yang telah selesai yang dapat memberikan rating.');

        $this->assertDatabaseMissing('ratings', [
            'product_id' => $this->product->id,
            'reviewer_id' => $this->buyer->id,
        ]);
    }

    public function test_buyer_with_completed_cod_can_rate_product_and_seller(): void
    {
        // Transaksi COD sudah selesai (completed)
        CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 80000,
            'meeting_date' => 'Kemarin',
            'meeting_time' => '14:00 WIB',
            'location' => 'Lobi Perpus UI',
            'status' => 'completed',
            'proposer_confirmed_at' => now(),
            'receiver_confirmed_at' => now(),
        ]);

        $response = $this->actingAs($this->buyer, 'sanctum')->postJson("/api/products/{$this->product->id}/ratings", [
            'rating' => 5,
            'review' => 'Buku sangat mulus dan penjual ramah tepat waktu!',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('rating.rating', 5)
            ->assertJsonPath('rating.reviewer_id', $this->buyer->id)
            ->assertJsonPath('rating.seller_id', $this->seller->id);

        $this->assertDatabaseHas('ratings', [
            'product_id' => $this->product->id,
            'reviewer_id' => $this->buyer->id,
            'seller_id' => $this->seller->id,
            'rating' => 5,
        ]);
    }

    public function test_buyer_cannot_rate_same_product_twice(): void
    {
        CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 80000,
            'meeting_date' => 'Kemarin',
            'meeting_time' => '14:00 WIB',
            'location' => 'Lobi Perpus UI',
            'status' => 'completed',
            'proposer_confirmed_at' => now(),
            'receiver_confirmed_at' => now(),
        ]);

        // Rating pertama
        $this->actingAs($this->buyer, 'sanctum')->postJson("/api/products/{$this->product->id}/ratings", [
            'rating' => 5,
            'review' => 'Review pertama',
        ])->assertStatus(201);

        // Rating kedua mencoba spam
        $responseSecond = $this->actingAs($this->buyer, 'sanctum')->postJson("/api/products/{$this->product->id}/ratings", [
            'rating' => 4,
            'review' => 'Review kedua spam',
        ]);

        $responseSecond->assertStatus(409)
            ->assertJsonPath('message', 'Anda sudah memberikan rating untuk produk ini.');
    }

    public function test_rating_score_must_be_between_one_and_five(): void
    {
        CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 80000,
            'meeting_date' => 'Kemarin',
            'meeting_time' => '14:00 WIB',
            'location' => 'Lobi Perpus UI',
            'status' => 'completed',
            'proposer_confirmed_at' => now(),
            'receiver_confirmed_at' => now(),
        ]);

        // Rating 0 (invalid)
        $this->actingAs($this->buyer, 'sanctum')->postJson("/api/products/{$this->product->id}/ratings", [
            'rating' => 0,
            'review' => 'Rating nol',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['rating']);

        // Rating 6 (invalid)
        $this->actingAs($this->buyer, 'sanctum')->postJson("/api/products/{$this->product->id}/ratings", [
            'rating' => 6,
            'review' => 'Rating enam',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['rating']);
    }

    public function test_seller_who_proposed_cod_cannot_rate_when_completed(): void
    {
        // COD diajukan oleh Penjual kepada Pembeli, dan telah selesai
        CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->seller->id,
            'receiver_id' => $this->buyer->id,
            'price' => 80000,
            'meeting_date' => 'Kemarin',
            'meeting_time' => '14:00 WIB',
            'location' => 'Lobi Perpus UI',
            'status' => 'completed',
            'proposer_confirmed_at' => now(),
            'receiver_confirmed_at' => now(),
        ]);

        // Penjual (pemilik produk) tidak boleh memberikan rating ke produk sendiri
        $responseSeller = $this->actingAs($this->seller, 'sanctum')->postJson("/api/products/{$this->product->id}/ratings", [
            'rating' => 5,
            'review' => 'Penjual coba beri rating',
        ]);
        $responseSeller->assertStatus(403);

        // Pembeli (pihak lawan) yang berhak memberi rating
        $responseBuyer = $this->actingAs($this->buyer, 'sanctum')->postJson("/api/products/{$this->product->id}/ratings", [
            'rating' => 5,
            'review' => 'Pembeli memberikan rating sukses',
        ]);
        $responseBuyer->assertStatus(201);
    }
}

