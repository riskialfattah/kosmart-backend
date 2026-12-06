<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CodProposal;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DataConsistencyTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;
    protected User $seller;
    protected User $buyer1;
    protected User $buyer2;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin Consistency Test',
            'email' => 'admin_const_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'admin',
        ]);

        $this->seller = User::create([
            'name' => 'Seller Consistency Test',
            'email' => 'seller_const_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $this->buyer1 = User::create([
            'name' => 'Buyer 1 Consistency Test',
            'email' => 'buyer1_const_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $this->buyer2 = User::create([
            'name' => 'Buyer 2 Consistency Test',
            'email' => 'buyer2_const_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $this->category = Category::create([
            'name' => 'Kategori Konsistensi ' . uniqid(),
            'description' => 'Kategori untuk testing konsistensi data',
        ]);
    }

    public function test_deleting_product_via_api_removes_physical_images_and_db_records(): void
    {
        Storage::fake('public');

        $filePath1 = 'products/test_img1_' . uniqid() . '.jpg';
        $filePath2 = 'products/test_img2_' . uniqid() . '.png';
        Storage::disk('public')->put($filePath1, 'dummy-content-1');
        Storage::disk('public')->put($filePath2, 'dummy-content-2');

        $product = Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Produk Dengan Gambar',
            'price' => 50000,
            'condition' => 'bekas_baik',
            'description' => 'Deskripsi',
            'location' => 'Kutek UI',
            'status' => 'available',
        ]);

        ProductImage::create([
            'product_id' => $product->id,
            'image' => $filePath1,
        ]);
        ProductImage::create([
            'product_id' => $product->id,
            'image' => $filePath2,
        ]);

        Storage::disk('public')->assertExists($filePath1);
        Storage::disk('public')->assertExists($filePath2);

        $response = $this->actingAs($this->seller, 'sanctum')->deleteJson('/api/products/' . $product->id);
        $response->assertStatus(200);

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('product_images', ['product_id' => $product->id]);

        Storage::disk('public')->assertMissing($filePath1);
        Storage::disk('public')->assertMissing($filePath2);
    }

    public function test_deleting_product_does_not_delete_images_shared_by_other_products(): void
    {
        Storage::fake('public');

        $sharedPath = 'products/shared_' . uniqid() . '.jpg';
        $uniquePath = 'products/unique_' . uniqid() . '.jpg';
        Storage::disk('public')->put($sharedPath, 'shared-content');
        Storage::disk('public')->put($uniquePath, 'unique-content');

        $productA = Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Produk A',
            'price' => 50000,
            'condition' => 'baru',
            'status' => 'available',
        ]);
        ProductImage::create([
            'product_id' => $productA->id,
            'image' => $sharedPath,
        ]);
        ProductImage::create([
            'product_id' => $productA->id,
            'image' => $uniquePath,
        ]);

        $productB = Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Produk B',
            'price' => 60000,
            'condition' => 'baru',
            'status' => 'available',
        ]);
        ProductImage::create([
            'product_id' => $productB->id,
            'image' => $sharedPath,
        ]);

        // Delete Product A
        $response = $this->actingAs($this->seller, 'sanctum')->deleteJson('/api/products/' . $productA->id);
        $response->assertStatus(200);

        // Unique path should be deleted, but shared path must be preserved because Product B still uses it
        Storage::disk('public')->assertMissing($uniquePath);
        Storage::disk('public')->assertExists($sharedPath);
    }

    public function test_deleting_product_gracefully_handles_already_missing_physical_files(): void
    {
        Storage::fake('public');

        $nonExistentPath = 'products/non_existent_' . uniqid() . '.jpg';

        $product = Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Produk File Hilang',
            'price' => 20000,
            'condition' => 'bekas_layak',
            'status' => 'available',
        ]);
        ProductImage::create([
            'product_id' => $product->id,
            'image' => $nonExistentPath,
        ]);

        $response = $this->actingAs($this->seller, 'sanctum')->deleteJson('/api/products/' . $product->id);
        $response->assertStatus(200);

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_admin_updating_product_to_sold_cancels_pending_and_accepted_proposals(): void
    {
        $product = Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Barang Admin COD Test',
            'price' => 150000,
            'condition' => 'bekas_baik',
            'status' => 'available',
            'location' => 'Perpustakaan UI',
        ]);

        $proposalPending = CodProposal::create([
            'product_id' => $product->id,
            'proposer_id' => $this->buyer1->id,
            'receiver_id' => $this->seller->id,
            'status' => 'pending',
            'price' => '150000',
            'meeting_date' => '2026-11-01',
            'meeting_time' => '14:00',
            'location' => 'Perpustakaan UI',
        ]);

        $proposalAccepted = CodProposal::create([
            'product_id' => $product->id,
            'proposer_id' => $this->buyer2->id,
            'receiver_id' => $this->seller->id,
            'status' => 'accepted',
            'price' => '140000',
            'meeting_date' => '2026-11-01',
            'meeting_time' => '15:00',
            'location' => 'Perpustakaan UI',
        ]);

        // Admin updates status to sold via web panel
        $response = $this->actingAs($this->admin)->put('/admin/products/' . $product->id, [
            'name' => $product->name,
            'price' => $product->price,
            'category_id' => $this->category->id,
            'condition' => $product->condition,
            'status' => 'sold',
            'location' => $product->location,
            'description' => 'Update status to sold',
        ]);

        $response->assertRedirect('/admin/products');
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'status' => 'sold',
        ]);

        $this->assertEquals('cancelled', $proposalPending->fresh()->status);
        $this->assertEquals('cancelled', $proposalAccepted->fresh()->status);
    }

    public function test_admin_updating_product_to_sold_does_not_modify_completed_proposal(): void
    {
        $product = Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Barang Admin COD Completed',
            'price' => 100000,
            'condition' => 'baru',
            'status' => 'available',
        ]);

        $proposalCompleted = CodProposal::create([
            'product_id' => $product->id,
            'proposer_id' => $this->buyer1->id,
            'receiver_id' => $this->seller->id,
            'status' => 'completed',
            'price' => '100000',
            'meeting_date' => '2026-11-01',
            'meeting_time' => '10:00',
            'location' => 'Kantin Vokasi',
        ]);

        $response = $this->actingAs($this->admin)->put('/admin/products/' . $product->id, [
            'name' => $product->name,
            'price' => $product->price,
            'category_id' => $this->category->id,
            'condition' => $product->condition,
            'status' => 'sold',
        ]);

        $response->assertRedirect('/admin/products');
        $this->assertEquals('completed', $proposalCompleted->fresh()->status);
    }

    public function test_category_with_products_cannot_be_deleted_via_admin_web(): void
    {
        Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Produk Penjaga Kategori',
            'price' => 25000,
            'condition' => 'bekas_baik',
            'status' => 'available',
        ]);

        $response = $this->actingAs($this->admin)->delete('/admin/categories/' . $this->category->id);

        $response->assertRedirect();
        $response->assertSessionHas('error', 'Kategori tidak dapat dihapus karena masih memiliki produk.');
        $this->assertDatabaseHas('categories', ['id' => $this->category->id]);
    }

    public function test_category_with_products_cannot_be_deleted_via_api(): void
    {
        Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Produk Penjaga Kategori API',
            'price' => 30000,
            'condition' => 'bekas_baik',
            'status' => 'available',
        ]);

        $response = $this->actingAs($this->admin, 'sanctum')->deleteJson('/api/admin/categories/' . $this->category->id);

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'Kategori tidak dapat dihapus karena masih memiliki produk.');
        $this->assertDatabaseHas('categories', ['id' => $this->category->id]);
    }

    public function test_unused_category_can_be_deleted_via_admin_web_and_api(): void
    {
        $unusedCategoryWeb = Category::create([
            'name' => 'Kategori Kosong Web ' . uniqid(),
            'description' => 'Tidak ada produk',
        ]);

        $responseWeb = $this->actingAs($this->admin)->delete('/admin/categories/' . $unusedCategoryWeb->id);
        $responseWeb->assertRedirect();
        $this->assertDatabaseMissing('categories', ['id' => $unusedCategoryWeb->id]);

        $unusedCategoryApi = Category::create([
            'name' => 'Kategori Kosong API ' . uniqid(),
            'description' => 'Tidak ada produk',
        ]);

        $responseApi = $this->actingAs($this->admin, 'sanctum')->deleteJson('/api/admin/categories/' . $unusedCategoryApi->id);
        $responseApi->assertStatus(200);
        $this->assertDatabaseMissing('categories', ['id' => $unusedCategoryApi->id]);
    }

    public function test_user_cannot_update_sold_product_via_api(): void
    {
        $soldProduct = Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Produk Sudah Terjual',
            'price' => 70000,
            'condition' => 'baru',
            'status' => 'sold',
        ]);

        $response = $this->actingAs($this->seller, 'sanctum')->putJson('/api/products/' . $soldProduct->id, [
            'name' => 'Coba Ubah Nama',
            'price' => 50000,
            'category_id' => $this->category->id,
            'condition' => 'baru',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'Produk yang sudah berstatus terjual (sold) tidak dapat diubah.');
        $this->assertDatabaseHas('products', [
            'id' => $soldProduct->id,
            'name' => 'Produk Sudah Terjual',
            'price' => 70000,
        ]);
    }

    public function test_admin_cannot_revert_sold_product_to_available_via_web(): void
    {
        $soldProduct = Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Produk Sold Admin Test',
            'price' => 80000,
            'condition' => 'baru',
            'status' => 'sold',
        ]);

        $response = $this->actingAs($this->admin)->put('/admin/products/' . $soldProduct->id, [
            'name' => $soldProduct->name,
            'price' => $soldProduct->price,
            'category_id' => $this->category->id,
            'condition' => $soldProduct->condition,
            'status' => 'available', // Trying to revert
        ]);

        $response->assertSessionHasErrors(['status']);
        $this->assertEquals('sold', $soldProduct->fresh()->status);
    }

    public function test_admin_cannot_change_price_of_sold_product_via_web(): void
    {
        $soldProduct = Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Produk Sold Admin Price Test',
            'price' => 80000,
            'condition' => 'baru',
            'status' => 'sold',
        ]);

        $response = $this->actingAs($this->admin)->put('/admin/products/' . $soldProduct->id, [
            'name' => $soldProduct->name,
            'price' => 99999, // Trying to change price
            'category_id' => $this->category->id,
            'condition' => $soldProduct->condition,
            'status' => 'sold',
        ]);

        $response->assertSessionHasErrors(['price']);
        $this->assertEquals(80000, (int)$soldProduct->fresh()->price);
    }

    public function test_deleting_product_image_individually_removes_physical_file_safely(): void
    {
        Storage::fake('public');

        $filePath = 'products/individual_img_' . uniqid() . '.jpg';
        Storage::disk('public')->put($filePath, 'single-content');

        $product = Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Produk Single Image Delete',
            'price' => 50000,
            'condition' => 'baru',
            'status' => 'available',
        ]);

        $image = ProductImage::create([
            'product_id' => $product->id,
            'image' => $filePath,
        ]);

        Storage::disk('public')->assertExists($filePath);

        $response = $this->actingAs($this->seller, 'sanctum')->deleteJson('/api/product-images/' . $image->id);
        $response->assertStatus(200);

        $this->assertDatabaseMissing('product_images', ['id' => $image->id]);
        Storage::disk('public')->assertMissing($filePath);
    }

    public function test_wanted_item_normalizes_legacy_condition_values(): void
    {
        $response = $this->actingAs($this->buyer1, 'sanctum')->postJson('/api/wanted-items', [
            'title' => 'Cari Buku Fisika Dasar',
            'budget' => 50000,
            'condition' => 'bekas_seperti_baru', // legacy frontend condition
            'location' => 'Kutek UI',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('wanted_items', [
            'title' => 'Cari Buku Fisika Dasar',
            'condition' => 'bekas_baik',
        ]);
    }
}
