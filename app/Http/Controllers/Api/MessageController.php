<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MessageController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $messages = Message::with([
            'sender',
            'receiver',
            'product.user',
            'product.images',
        ])
        ->where(function ($query) use ($user) {
            $query->where('sender_id', $user->id)
                  ->orWhere('receiver_id', $user->id);
        })
        ->orderBy('created_at', 'asc')
        ->get();

        return response()->json([
            'messages' => $messages,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'receiver_id' => 'required|exists:users,id',
            'product_id' => 'required|exists:products,id',
            'message' => 'required|string',
        ]);

        $user = $request->user();

        if ($user->id == $validated['receiver_id']) {
            return response()->json([
                'message' => 'Anda tidak dapat mengirim pesan kepada diri sendiri.',
            ], 422);
        }

        $product = Product::find($validated['product_id']);

        // Komunikasi dua arah:
        // Kasus 1: Pembeli mengirim pesan kepada penjual (pemilik produk)
        // Kasus 2: Penjual (pemilik produk) membalas pesan kepada pembeli
        $isSenderOwner = ($user->id == $product->user_id);
        $isReceiverOwner = ($validated['receiver_id'] == $product->user_id);

        if (!$isSenderOwner && !$isReceiverOwner) {
            return response()->json([
                'message' => 'Percakapan produk harus melibatkan pemilik produk.',
            ], 422);
        }

        $message = Message::create([
            'sender_id' => $user->id,
            'receiver_id' => $validated['receiver_id'],
            'product_id' => $validated['product_id'],
            'message' => $validated['message'],
        ]);

        Notification::create([
            'user_id' => $validated['receiver_id'],
            'type' => 'chat',
            'title' => 'Pesan baru dari ' . ($user->name ?? 'Pengguna'),
            'message' => Str::limit($validated['message'], 100),
            'data' => [
                'product_id' => (int) $validated['product_id'],
                'chat_user_id' => (int) $user->id,
                'sender_name' => $user->name,
                'message_id' => (int) $message->id,
            ],
        ]);

        $message->load([
            'sender',
            'receiver',
            'product.user',
            'product.images',
        ]);

        return response()->json([
            'message' => 'Pesan berhasil dikirim',
            'data' => $message,
        ], 201);
    }
}