<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AdminPanelSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;
    protected User $regularUser;
    protected Category $category;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'admin',
        ]);

        $this->regularUser = User::create([
            'name' => 'Regular User Test',
            'email' => 'user_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $this->category = Category::firstOrCreate(
            ['name' => 'Kategori Admin Test'],
            ['description' => 'Kategori Deskripsi']
        );

        $this->product = Product::create([
            'user_id' => $this->regularUser->id,
            'category_id' => $this->category->id,
            'name' => 'Produk Uji Admin',
            'price' => 100000,
            'condition' => 'bekas_baik',
            'description' => 'Deskripsi produk',
            'location' => 'Kutek UI',
            'status' => 'available',
        ]);
    }

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $response = $this->get('/admin/dashboard');
        $response->assertStatus(302);
        $response->assertRedirect('/admin/login');

        $responseUsers = $this->get('/admin/users');
        $responseUsers->assertStatus(302);
        $responseUsers->assertRedirect('/admin/login');
    }

    public function test_regular_user_receives_403_forbidden_on_admin_pages(): void
    {
        // Pengguna dengan role 'user' login via web session
        $this->actingAs($this->regularUser, 'web');

        $routesToTest = [
            '/admin/dashboard',
            '/admin/users',
            '/admin/products',
            '/admin/products/' . $this->product->id . '/edit',
            '/admin/categories',
            '/admin/wanted-items',
            '/admin/reports',
        ];

        foreach ($routesToTest as $url) {
            $response = $this->get($url);
            $response->assertStatus(403);
        }
    }

    public function test_regular_user_cannot_perform_admin_mutations(): void
    {
        $this->actingAs($this->regularUser, 'web');

        // Mencoba update produk via admin PUT
        $responsePut = $this->put('/admin/products/' . $this->product->id, [
            'name' => 'Produk Dihack',
            'category_id' => $this->category->id,
            'price' => 1000,
            'condition' => 'bekas_layak',
            'status' => 'sold',
        ]);
        $responsePut->assertStatus(403);

        // Mencoba delete produk via admin DELETE
        $responseDelete = $this->delete('/admin/products/' . $this->product->id);
        $responseDelete->assertStatus(403);

        // Mencoba create kategori via admin POST
        $responsePostCategory = $this->post('/admin/categories', [
            'name' => 'Kategori Liar',
        ]);
        $responsePostCategory->assertStatus(403);

        // Pastikan data di database tidak berubah
        $this->assertDatabaseHas('products', [
            'id' => $this->product->id,
            'name' => 'Produk Uji Admin',
        ]);
    }

    public function test_admin_can_access_admin_dashboard_and_pages(): void
    {
        $this->actingAs($this->admin, 'web');

        $responseDashboard = $this->get('/admin/dashboard');
        $responseDashboard->assertStatus(200);

        $responseProducts = $this->get('/admin/products');
        $responseProducts->assertStatus(200);

        $responseUsers = $this->get('/admin/users');
        $responseUsers->assertStatus(200);
    }
}

