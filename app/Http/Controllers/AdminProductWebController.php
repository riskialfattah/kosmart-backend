<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category; // Tambahkan import Category untuk dropdown edit
use Illuminate\Http\Request;

class AdminProductWebController extends Controller
{
    // 1. Tampilkan semua produk
    public function index()
    {
        $products = Product::with([
            'user',
            'category',
            'images'
        ])
        ->latest()
        ->get();

        return view('admin.products', compact('products'));
    }

    // 2. Tampilkan detail satu produk
    public function show(Product $product)
    {
        $product->load([
            'user',
            'category',
            'images'
        ]);

        return view('admin.product-detail', compact('product'));
    }

    // 3. Tampilkan form edit produk (BARU)
    public function edit(Product $product)
    {
        // Ambil semua kategori untuk pilihan dropdown di form edit
        $categories = Category::all();
        
        return view('admin.product-edit', compact('product', 'categories'));
    }

    // 4. Simpan perubahan produk (BARU)
    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'category_id' => 'required|exists:categories,id',
            'price' => 'required|numeric|min:0',
            'condition' => 'required|in:baru,bekas_baik,bekas_layak',
            'status' => 'required|in:available,sold', // Admin bisa mengubah status jadi sold
            'description' => 'nullable|string',
            'location' => 'nullable|string|max:150',
        ]);

        // Perlindungan Produk Terjual:
        // Produk yang sudah berstatus 'sold' tidak dapat diubah kembali menjadi 'available'
        if ($product->status === 'sold' && $validated['status'] === 'available') {
            return back()->withErrors([
                'status' => 'Produk yang sudah berstatus terjual (sold) tidak dapat diubah kembali menjadi tersedia (available).',
            ])->withInput();
        }

        // Harga produk yang sudah terjual tidak dapat diubah untuk menjaga integritas transaksi
        if ($product->status === 'sold' && (float)$validated['price'] != (float)$product->price) {
            return back()->withErrors([
                'price' => 'Harga produk yang sudah terjual tidak dapat diubah untuk menjaga integritas transaksi.',
            ])->withInput();
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($product, $validated) {
            // Urutan locking konsisten dengan CodProposalController
            $lockedProduct = Product::whereKey($product->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedProduct->update([
                'name' => $validated['name'],
                'category_id' => $validated['category_id'],
                'price' => $validated['price'],
                'condition' => $validated['condition'],
                'status' => $validated['status'],
                'description' => $validated['description'] ?? null,
                'location' => $validated['location'] ?? null,
            ]);

            // Jika status produk diubah menjadi 'sold', batalkan proposal pending dan accepted
            if ($validated['status'] === 'sold') {
                \App\Models\CodProposal::where('product_id', $lockedProduct->id)
                    ->whereIn('status', ['pending', 'accepted'])
                    ->update(['status' => 'cancelled']);
            }
        });

        return redirect('/admin/products')->with('success', 'Data produk berhasil diperbarui oleh Admin.');
    }

    // 5. Hapus produk
    public function destroy(Product $product)
    {
        $product->deleteWithImages();

        return redirect('/admin/products')->with('success', 'Produk berhasil dihapus.');
    }
}