<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImageUploadTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Seller Test',
            'email' => 'seller_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $this->category = Category::firstOrCreate(
            ['name' => 'Elektronik Test'],
            ['description' => 'Kategori Elektronik']
        );
    }

    protected function createFakePng(string $name = 'test.png', int $extraKilobytes = 0): UploadedFile
    {
        // 1x1 valid transparent PNG
        $header = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $content = $header . str_repeat("\0", $extraKilobytes * 1024);
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    protected function createFakeJpg(string $name = 'test.jpg', int $extraKilobytes = 0): UploadedFile
    {
        // 1x1 valid JPEG
        $header = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');
        $content = $header . str_repeat("\0", $extraKilobytes * 1024);
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    protected function createFakeWebp(string $name = 'test.webp', int $extraKilobytes = 0): UploadedFile
    {
        // 1x1 valid WEBP
        $header = base64_decode('UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAgA0JaQAA3AA/vuUAAA=');
        $content = $header . str_repeat("\0", $extraKilobytes * 1024);
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public function test_user_can_upload_valid_product_images(): void
    {
        Storage::fake('public');

        $images = [
            $this->createFakeJpg('photo1.jpg'),
            $this->createFakePng('photo2.png'),
            $this->createFakeWebp('photo3.webp'),
        ];

        $response = $this->actingAs($this->user, 'sanctum')->post('/api/products', [
            'category_id' => $this->category->id,
            'name' => 'Keyboard Mechanical',
            'price' => 350000,
            'condition' => 'bekas_baik',
            'description' => 'Mulus pemakaian 1 bulan',
            'location' => 'Kutek UI',
            'images' => $images,
        ]);

        $response->assertStatus(201);
        $productId = $response->json('product.id');

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'name' => 'Keyboard Mechanical',
        ]);

        $product = Product::find($productId);
        $this->assertCount(3, $product->images);

        foreach ($product->images as $productImage) {
            Storage::disk('public')->assertExists($productImage->image);
        }
    }

    public function test_upload_fails_if_file_is_not_an_image(): void
    {
        Storage::fake('public');

        $files = [
            UploadedFile::fake()->create('document.pdf', 500, 'application/pdf'),
        ];

        $response = $this->actingAs($this->user, 'sanctum')->postJson('/api/products', [
            'category_id' => $this->category->id,
            'name' => 'Buku PDF Palsu',
            'price' => 50000,
            'condition' => 'bekas_baik',
            'location' => 'Kutek UI',
            'images' => $files,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['images.0']);

        $this->assertDatabaseMissing('products', [
            'name' => 'Buku PDF Palsu',
        ]);
    }

    public function test_upload_fails_if_file_format_is_not_allowed(): void
    {
        Storage::fake('public');

        $files = [
            UploadedFile::fake()->create('animation.gif', 500, 'image/gif'),
        ];

        $response = $this->actingAs($this->user, 'sanctum')->postJson('/api/products', [
            'category_id' => $this->category->id,
            'name' => 'Produk Format Terlarang',
            'price' => 50000,
            'condition' => 'bekas_baik',
            'location' => 'Kutek UI',
            'images' => $files,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['images.0']);

        $this->assertDatabaseMissing('products', [
            'name' => 'Produk Format Terlarang',
        ]);
    }

    public function test_upload_fails_if_file_size_exceeds_maximum(): void
    {
        Storage::fake('public');

        // Batas maksimum 2048 KB (2 MB), kita kirim file 2500 KB
        $files = [
            $this->createFakeJpg('huge.jpg', 2500),
        ];

        $response = $this->actingAs($this->user, 'sanctum')->postJson('/api/products', [
            'category_id' => $this->category->id,
            'name' => 'Produk Foto Terlalu Besar',
            'price' => 50000,
            'condition' => 'bekas_baik',
            'location' => 'Kutek UI',
            'images' => $files,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['images.0']);

        $this->assertDatabaseMissing('products', [
            'name' => 'Produk Foto Terlalu Besar',
        ]);
    }

    public function test_upload_fails_if_more_than_four_images_provided(): void
    {
        Storage::fake('public');

        $files = [
            $this->createFakePng('img1.png'),
            $this->createFakePng('img2.png'),
            $this->createFakePng('img3.png'),
            $this->createFakePng('img4.png'),
            $this->createFakePng('img5.png'),
        ];

        $response = $this->actingAs($this->user, 'sanctum')->postJson('/api/products', [
            'category_id' => $this->category->id,
            'name' => 'Produk Gambar Lebih Dari Empat',
            'price' => 50000,
            'condition' => 'bekas_baik',
            'location' => 'Kutek UI',
            'images' => $files,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['images']);

        $this->assertDatabaseMissing('products', [
            'name' => 'Produk Gambar Lebih Dari Empat',
        ]);
    }
}
