<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CodProposal;
use App\Models\Product;
use App\Models\Rating;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EndToEndMissionSimulationTest extends TestCase
{
    use DatabaseTransactions;

    protected Category $category;
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::firstOrCreate(
            ['name' => 'Buku & Kuliah'],
            ['description' => 'Buku teks dan modul kuliah']
        );

        $this->admin = User::firstOrCreate(
            ['email' => 'admin@kosmart.test'],
            [
                'name' => 'Admin PreloMart',
                'password' => bcrypt('admin123'),
                'role' => 'admin',
            ]
        );
    }

    protected function createFakePng(string $name = 'test.png'): UploadedFile
    {
        $header = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        return UploadedFile::fake()->createWithContent($name, $header);
    }

    public function test_complete_happy_path_peer_to_peer_commerce_lifecycle(): void
    {
        Storage::fake('public');

        // 1. Register User A (Penjual)
        $sellerEmail = 'seller_e2e_' . uniqid() . '@ui.ac.id';
        $regSeller = $this->postJson('/api/register', [
            'name' => 'Mahasiswa Penjual',
            'email' => $sellerEmail,
            'password' => 'secret123',
            'phone' => '081234567890',
            'location' => 'Kutek UI Depok',
        ]);
        $regSeller->assertStatus(201);
        $seller = User::find($regSeller->json('user.id'));

        // 2. Register User B (Pembeli)
        $buyerEmail = 'buyer_e2e_' . uniqid() . '@ui.ac.id';
        $regBuyer = $this->postJson('/api/register', [
            'name' => 'Mahasiswa Pembeli',
            'email' => $buyerEmail,
            'password' => 'secret123',
            'phone' => '089876543210',
            'location' => 'Kober UI Depok',
        ]);
        $regBuyer->assertStatus(201);
        $buyer = User::find($regBuyer->json('user.id'));

        // 3. User A menambahkan produk dengan foto dan kondisi canonical
        $productImage = $this->createFakePng('kalkulus.png');
        $createProduct = $this->actingAs($seller, 'sanctum')
            ->post('/api/products', [
                'name' => 'Buku Kalkulus Purcell Edisi 9',
                'price' => 75000,
                'category_id' => $this->category->id,
                'condition' => 'bekas_baik',
                'description' => 'Mulus no minus, siap pakai untuk semester 1',
                'location' => 'Perpustakaan Pusat UI',
                'images' => [$productImage],
            ]);
        $createProduct->assertStatus(201);
        $productId = $createProduct->json('product.id');
        $this->assertEquals('available', $createProduct->json('product.status'));

        // 4. User B mencari produk di marketplace
        $searchRes = $this->actingAs($buyer, 'sanctum')
            ->getJson('/api/products?search=Kalkulus');
        $searchRes->assertStatus(200);
        $productsFound = $searchRes->json('products');
        $this->assertTrue(collect($productsFound)->contains('id', $productId));

        // 5. User B membuka detail produk & menambahkan ke favorit
        $detailRes = $this->actingAs($buyer, 'sanctum')
            ->getJson("/api/products/{$productId}");
        $detailRes->assertStatus(200);
        $this->assertEquals($productId, $detailRes->json('product.id'));

        $favRes = $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/products/{$productId}/favorite");
        $favRes->assertStatus(201);
        $this->assertDatabaseHas('favorites', [
            'user_id' => $buyer->id,
            'product_id' => $productId,
        ]);

        // 6. Komunikasi Dua Arah melalui Chat
        $msgBuyer = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/messages', [
                'receiver_id' => $seller->id,
                'product_id' => $productId,
                'message' => 'Halo kak, apakah bukunya masih ada? Boleh nego 70rb COD di Perpusat?',
            ]);
        $msgBuyer->assertStatus(201);

        $msgSeller = $this->actingAs($seller, 'sanctum')
            ->postJson('/api/messages', [
                'receiver_id' => $buyer->id,
                'product_id' => $productId,
                'message' => 'Boleh kak, 70rb deal. Jam 16:15 sore ini ya.',
            ]);
        $msgSeller->assertStatus(201);

        // 7. User B mengajukan usulan COD
        $codProposal = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/cod-proposals', [
                'product_id' => $productId,
                'receiver_id' => $seller->id,
                'price' => '70000',
                'meeting_date' => 'Hari Ini',
                'meeting_time' => '16:15 WIB',
                'location' => 'Lobi Perpustakaan Pusat UI',
                'note' => 'Pakai jaket kuning di dekat resepsionis',
            ]);
        $codProposal->assertStatus(201);
        $proposalId = $codProposal->json('data.id');
        $this->assertEquals('pending', $codProposal->json('data.status'));

        // 8. User A menerima usulan COD
        $acceptRes = $this->actingAs($seller, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposalId}/accept");
        $acceptRes->assertStatus(200);
        $this->assertEquals('accepted', $acceptRes->json('data.status'));

        // 8b. Simulasi Pembayaran QRIS Dinamis oleh Pembeli
        $simPayRes = $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposalId}/simulate-payment");
        $simPayRes->assertStatus(200)
            ->assertJsonPath('payment.status', 'simulated_success');

        // 9. Kedua Pihak Melakukan Double Confirmation
        // 9a. Konfirmasi oleh Pembeli (User B)
        $confBuyer = $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposalId}/complete");
        $confBuyer->assertStatus(200);
        $this->assertEquals('accepted', $confBuyer->json('data.status')); // Belum selesai karena seller belum konfirm
        $this->assertEquals('available', Product::find($productId)->status);

        // 9b. Konfirmasi ulang oleh Pembeli (Idempoten)
        $confBuyerRetry = $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposalId}/complete");
        $confBuyerRetry->assertStatus(200);

        // 9c. Konfirmasi oleh Penjual (User A)
        $confSeller = $this->actingAs($seller, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposalId}/complete");
        $confSeller->assertStatus(200);
        $this->assertEquals('completed', $confSeller->json('data.status'));

        // 10. Status Produk Otomatis Berubah Menjadi 'sold'
        $this->assertEquals('sold', Product::find($productId)->status);

        // 11. Rating: Pembeli memberikan rating 5 bintang kepada Penjual
        $ratingRes = $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/products/{$productId}/ratings", [
                'rating' => 5,
                'review' => 'Buku sangat bagus, penjual tepat waktu di Perpusat!',
            ]);
        $ratingRes->assertStatus(201);
        $this->assertDatabaseHas('ratings', [
            'product_id' => $productId,
            'reviewer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'rating' => 5,
        ]);

        // 12. Admin memeriksa data melalui Web Admin Panel
        $adminView = $this->actingAs($this->admin, 'web')->get('/admin/products/' . $productId);
        $adminView->assertStatus(200);
    }

    public function test_negative_scenarios_and_security_controls(): void
    {
        $seller = User::create([
            'name' => 'Seller Security Test',
            'email' => 'seller_sec_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $buyer = User::create([
            'name' => 'Buyer Security Test',
            'email' => 'buyer_sec_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $stranger = User::create([
            'name' => 'Stranger Security Test',
            'email' => 'stranger_sec_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $product = Product::create([
            'user_id' => $seller->id,
            'category_id' => $this->category->id,
            'name' => 'Produk Tes Keamanan',
            'price' => 50000,
            'condition' => 'bekas_baik',
            'status' => 'available',
        ]);

        // Gagal 1: Password salah saat login
        $wrongLogin = $this->postJson('/api/login', [
            'email' => $buyer->email,
            'password' => 'passwordsalah123',
        ]);
        $wrongLogin->assertStatus(422);

        // Gagal 2: Email duplikat saat registrasi
        $dupReg = $this->postJson('/api/register', [
            'name' => 'Akun Duplikat',
            'email' => $buyer->email,
            'password' => 'secret123',
        ]);
        $dupReg->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        // Gagal 3: Mengakses produk yang tidak ada
        $notFound = $this->actingAs($buyer, 'sanctum')->getJson('/api/products/999999');
        $notFound->assertStatus(404);

        // Gagal 4: User biasa mencoba mengedit produk orang lain
        $illegalEdit = $this->actingAs($buyer, 'sanctum')->putJson('/api/products/' . $product->id, [
            'name' => 'Nama Diganti Orang Lain',
            'price' => 1000,
            'category_id' => $this->category->id,
            'condition' => 'bekas_layak',
        ]);
        $illegalEdit->assertStatus(403);

        // Gagal 5: User biasa mencoba menghapus produk orang lain
        $illegalDelete = $this->actingAs($buyer, 'sanctum')->deleteJson('/api/products/' . $product->id);
        $illegalDelete->assertStatus(403);

        // Gagal 6: User asing mencoba chat tanpa melibatkan pemilik produk
        $illegalChat = $this->actingAs($buyer, 'sanctum')->postJson('/api/messages', [
            'receiver_id' => $stranger->id,
            'product_id' => $product->id,
            'message' => 'Chat tanpa pemilik',
        ]);
        $illegalChat->assertStatus(422);

        // Gagal 7: Orang asing memberi rating tanpa transaksi COD selesai
        $illegalRating = $this->actingAs($stranger, 'sanctum')->postJson("/api/products/{$product->id}/ratings", [
            'rating' => 1,
            'review' => 'Mau kasih bintang 1 padahal belum beli',
        ]);
        $illegalRating->assertStatus(403);

        // Gagal 8: Regular user mencoba akses dashboard admin
        $adminAccess = $this->actingAs($buyer, 'web')->get('/admin/dashboard');
        $adminAccess->assertStatus(403);

        // Gagal 9: COD Ditolak
        $proposalToReject = CodProposal::create([
            'product_id' => $product->id,
            'proposer_id' => $buyer->id,
            'receiver_id' => $seller->id,
            'price' => 50000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '16:00 WIB',
            'location' => 'Kutek UI',
            'status' => 'pending',
        ]);

        $rejectRes = $this->actingAs($seller, 'sanctum')->postJson("/api/cod-proposals/{$proposalToReject->id}/reject");
        $rejectRes->assertStatus(200);
        $this->assertEquals('rejected', $proposalToReject->fresh()->status);

        // Gagal 10: COD Dibatalkan oleh pengusul
        $proposalToCancel = CodProposal::create([
            'product_id' => $product->id,
            'proposer_id' => $buyer->id,
            'receiver_id' => $seller->id,
            'price' => 50000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '16:00 WIB',
            'location' => 'Kutek UI',
            'status' => 'pending',
        ]);

        $cancelRes = $this->actingAs($buyer, 'sanctum')->postJson("/api/cod-proposals/{$proposalToCancel->id}/cancel");
        $cancelRes->assertStatus(200);
        $this->assertEquals('cancelled', $proposalToCancel->fresh()->status);
    }
}
