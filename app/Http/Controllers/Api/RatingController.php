<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CodProposal;
use App\Models\Product;
use App\Models\Rating;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RatingController extends Controller
{
    public function store(Request $request, Product $product)
    {
        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'review' => 'nullable|string|max:1000',
        ]);

        $user = $request->user();

        // User tidak boleh memberi rating kepada dirinya sendiri
        if ($product->user_id === $user->id) {
            return response()->json([
                'message' => 'Anda tidak dapat memberikan rating pada produk sendiri.',
            ], 403);
        }

        // Hanya pembeli dalam transaksi COD yang telah berstatus 'completed' yang berhak memberi rating
        $completedTransaction = CodProposal::where('product_id', $product->id)
            ->where('status', 'completed')
            ->where(function ($q) use ($user, $product) {
                $q->where(function ($q2) use ($user, $product) {
                    $q2->where('proposer_id', $user->id)
                       ->where('receiver_id', $product->user_id);
                })->orWhere(function ($q2) use ($user, $product) {
                    $q2->where('receiver_id', $user->id)
                       ->where('proposer_id', $product->user_id);
                });
            })
            ->first();

        if (!$completedTransaction) {
            return response()->json([
                'message' => 'Hanya pembeli dengan transaksi COD yang telah selesai yang dapat memberikan rating.',
            ], 403);
        }

        // Pastikan peran pembeli dan penjual ditentukan dengan benar berdasarkan alur transaksi sebenarnya
        $sellerId = $product->user_id;
        $buyerId = ($completedTransaction->proposer_id === $sellerId)
            ? $completedTransaction->receiver_id
            : $completedTransaction->proposer_id;

        if ($user->id !== $buyerId) {
            return response()->json([
                'message' => 'Hanya pembeli dengan transaksi COD yang telah selesai yang dapat memberikan rating.',
            ], 403);
        }

        try {
            $rating = DB::transaction(function () use ($product, $user, $sellerId, $validated) {
                // Cek apakah user sudah pernah memberikan rating untuk produk ini dengan lock
                $existingRating = Rating::where('product_id', $product->id)
                    ->where('reviewer_id', $user->id)
                    ->lockForUpdate()
                    ->first();

                if ($existingRating) {
                    throw new \DomainException('Anda sudah memberikan rating untuk produk ini.');
                }

                return Rating::create([
                    'product_id' => $product->id,
                    'reviewer_id' => $user->id,
                    'seller_id' => $sellerId,
                    'rating' => $validated['rating'],
                    'review' => $validated['review'] ?? null,
                ]);
            });
        } catch (\DomainException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 409);
        } catch (QueryException $e) {
            // Tangkap race condition jika ada request bersamaan yang terkena unique constraint
            return response()->json([
                'message' => 'Anda sudah memberikan rating untuk produk ini.',
            ], 409);
        }

        $rating->load([
            'reviewer',
            'seller',
            'product',
        ]);

        return response()->json([
            'message' => 'Rating berhasil diberikan',
            'rating' => $rating,
        ], 201);
    }

    public function index(Product $product)
    {
        $ratings = Rating::with([
            'reviewer',
            'seller',
        ])
        ->where('product_id', $product->id)
        ->latest()
        ->get();

        return response()->json([
            'product' => $product,
            'ratings' => $ratings,
        ]);
    }
}
