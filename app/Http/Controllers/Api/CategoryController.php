<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    /**
     * Mengambil daftar kategori publik untuk aplikasi mobile / web.
     */
    public function index()
    {
        $categories = Category::orderBy('id', 'asc')->get();

        return response()->json([
            'status' => 'success',
            'data' => $categories,
            'categories' => $categories,
        ]);
    }

    /**
     * Mengambil detail satu kategori publik.
     */
    public function show(Category $category)
    {
        return response()->json([
            'status' => 'success',
            'data' => $category,
            'category' => $category,
        ]);
    }
}

