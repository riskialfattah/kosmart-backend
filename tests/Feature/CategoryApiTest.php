<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryApiTest extends TestCase
{
    public function test_can_fetch_public_categories_list(): void
    {
        $response = $this->getJson('/api/categories');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data',
                'categories',
            ]);

        $this->assertEquals('success', $response->json('status'));
        $this->assertIsArray($response->json('data'));
    }

    public function test_can_fetch_single_category(): void
    {
        $category = Category::first() ?? Category::create(['name' => 'Kategori Uji']);

        $response = $this->getJson('/api/categories/' . $category->id);

        $response->assertStatus(200)
            ->assertJsonFragment([
                'id' => $category->id,
                'name' => $category->name,
            ]);
    }
}

