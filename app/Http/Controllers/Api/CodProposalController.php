<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CodProposal;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CodProposalController extends Controller
{
    /**
     * Menampilkan daftar usulan COD yang melibatkan pengguna aktif.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        $query = CodProposal::with([
            'proposer',
            'receiver',
            'product.user',
            'product.images',
        ])
        ->where(function ($q) use ($user) {
            $q->where('proposer_id', $user->id)
              ->orWhere('receiver_id', $user->id);
        });

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->product_id);
        }

        if ($request->filled('peer_id')) {
            $peerId = $request->peer_id;
            $query->where(function ($q) use ($peerId) {
                $q->where('proposer_id', $peerId)
                  ->orWhere('receiver_id', $peerId);
            });
        }

        $proposals = $query->orderBy('created_at', 'desc')->get();

        return response()->json([
            'data' => $proposals,
            'current' => $proposals->first(),
        ]);
    }

    /**
     * Mengambil usulan COD terbaru untuk percakapan spesifik (product_id + peer_id).
     */
    public function current(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'peer_id' => 'required|exists:users,id',
        ]);

        $user = $request->user();
        $peerId = $validated['peer_id'];
        $productId = $validated['product_id'];

        $proposal = CodProposal::with([
            'proposer',
            'receiver',
            'product.user',
            'product.images',
        ])
        ->where('product_id', $productId)
        ->where(function ($q) use ($user, $peerId) {
            $q->where(function ($q2) use ($user, $peerId) {
                $q2->where('proposer_id', $user->id)
                   ->where('receiver_id', $peerId);
            })->orWhere(function ($q2) use ($user, $peerId) {
                $q2->where('proposer_id', $peerId)
                   ->where('receiver_id', $user->id);
            });
        })
        ->orderBy('created_at', 'desc')
        ->first();

        return response()->json([
            'data' => $proposal,
        ]);
    }

    /**
     * Membuat usulan pertemuan COD baru.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'receiver_id' => 'required|exists:users,id',
            'price' => 'required',
            'meeting_date' => 'nullable|string|max:100',
            'date' => 'nullable|string|max:100',
            'meeting_time' => 'nullable|string|max:100',
            'time' => 'nullable|string|max:100',
            'location' => 'required|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'note' => 'nullable|string|max:500',
        ]);

        $user = $request->user();

        if ($user->id == $validated['receiver_id']) {
            return response()->json([
                'message' => 'Anda tidak dapat mengajukan usulan COD kepada diri sendiri.',
            ], 422);
        }

        $product = Product::findOrFail($validated['product_id']);

        $isSenderOwner = ($user->id == $product->user_id);
        $isReceiverOwner = ($validated['receiver_id'] == $product->user_id);

        if (!$isSenderOwner && !$isReceiverOwner) {
            return response()->json([
                'message' => 'Usulan pertemuan COD harus melibatkan pemilik produk.',
            ], 422);
        }

        if ($product->status !== 'available') {
            return response()->json([
                'message' => 'Produk tidak tersedia untuk transaksi COD baru.',
            ], 422);
        }

        // Normalisasi harga (misal "Rp45.000", "Rp 70.000", "1.500.000", atau "45000.00")
        $cleanPrice = $this->normalizePrice($validated['price']);
        if ($cleanPrice === null) {
            $cleanPrice = (float) $product->price;
        }

        $dateVal = $validated['meeting_date'] ?? $validated['date'] ?? 'Hari Ini';
        $timeVal = $validated['meeting_time'] ?? $validated['time'] ?? '16:15 WIB';
        $locationVal = $validated['location'];
        $latitudeVal = isset($validated['latitude']) ? (float) $validated['latitude'] : null;
        $longitudeVal = isset($validated['longitude']) ? (float) $validated['longitude'] : null;
        $noteVal = $validated['note'] ?? '';

        $proposal = null;

        try {
            DB::transaction(function () use ($user, $validated, $cleanPrice, $dateVal, $timeVal, $locationVal, $latitudeVal, $longitudeVal, $noteVal, &$proposal) {
                $lockedProduct = Product::whereKey($validated['product_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedProduct->status !== 'available') {
                    throw new \DomainException('Produk tidak tersedia untuk transaksi COD baru.');
                }

                // Batalkan usulan pending atau accepted sebelumnya untuk produk & pasangan user ini
                CodProposal::where('product_id', $lockedProduct->id)
                    ->whereIn('status', ['pending', 'accepted'])
                    ->where(function ($q) use ($user, $validated) {
                        $q->where(function ($q2) use ($user, $validated) {
                            $q2->where('proposer_id', $user->id)
                               ->where('receiver_id', $validated['receiver_id']);
                        })->orWhere(function ($q2) use ($user, $validated) {
                            $q2->where('proposer_id', $validated['receiver_id'])
                               ->where('receiver_id', $user->id);
                        });
                    })
                    ->update(['status' => 'cancelled']);

                $proposal = CodProposal::create([
                    'product_id' => $lockedProduct->id,
                    'proposer_id' => $user->id,
                    'receiver_id' => $validated['receiver_id'],
                    'price' => $cleanPrice,
                    'meeting_date' => $dateVal,
                    'meeting_time' => $timeVal,
                    'location' => $locationVal,
                    'latitude' => $latitudeVal,
                    'longitude' => $longitudeVal,
                    'proposer_latitude' => $latitudeVal,
                    'proposer_longitude' => $longitudeVal,
                    'note' => $noteVal,
                    'status' => 'pending',
                ]);

                // Sinkronisasi pesan chat timeline
                $formattedPrice = $this->formatRupiah((float) $cleanPrice);
                $coordText = ($latitudeVal !== null && $longitudeVal !== null)
                    ? "\nKoordinat: {$latitudeVal}, {$longitudeVal}"
                    : '';
                $msgText = "[USULAN COD]\n" .
                    "Harga Akhir: {$formattedPrice}\n" .
                    "Tanggal: {$dateVal}\n" .
                    "Waktu: {$timeVal}\n" .
                    "Lokasi: {$locationVal}" .
                    $coordText .
                    ($noteVal !== '' ? "\nCatatan: {$noteVal}" : '');

                Message::create([
                    'sender_id' => $user->id,
                    'receiver_id' => $validated['receiver_id'],
                    'product_id' => $lockedProduct->id,
                    'message' => $msgText,
                ]);

                Notification::create([
                    'user_id' => $validated['receiver_id'],
                    'type' => 'cod_proposal',
                    'title' => 'Usulan Janji Temu COD Baru',
                    'message' => ($user->name ?? 'Pengguna') . " mengusulkan COD di {$locationVal} pada {$dateVal} {$timeVal}",
                    'data' => [
                        'proposal_id' => (int) $proposal->id,
                        'product_id' => (int) $lockedProduct->id,
                        'peer_id' => (int) $user->id,
                        'location' => $locationVal,
                        'latitude' => $latitudeVal,
                        'longitude' => $longitudeVal,
                    ],
                ]);
            });
        } catch (\DomainException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        $proposal->load([
            'proposer',
            'receiver',
            'product.user',
            'product.images',
        ]);

        return response()->json([
            'message' => 'Usulan pertemuan COD berhasil diajukan',
            'data' => $proposal,
        ], 201);
    }

    /**
     * Menampilkan detail usulan COD tertentu.
     */
    public function show(Request $request, CodProposal $codProposal)
    {
        $user = $request->user();

        if ($user->id !== $codProposal->proposer_id && $user->id !== $codProposal->receiver_id) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses ke usulan COD ini.',
            ], 403);
        }

        $codProposal->load([
            'proposer',
            'receiver',
            'product.user',
            'product.images',
        ]);

        return response()->json([
            'data' => $codProposal,
        ]);
    }

    /**
     * Menerima usulan COD (hanya oleh pihak penerima).
     */
    public function accept(Request $request, CodProposal $codProposal)
    {
        $user = $request->user();

        if ($user->id !== $codProposal->receiver_id) {
            return response()->json([
                'message' => 'Hanya pihak penerima usulan yang dapat menyetujui pertemuan COD ini.',
            ], 403);
        }

        try {
            DB::transaction(function () use ($codProposal, $user) {
                // 1. Kunci baris Produk terlebih dahulu untuk memastikan urutan locking konsisten secara global
                $product = Product::whereKey($codProposal->product_id)
                    ->lockForUpdate()
                    ->first();

                if (!$product || $product->status !== 'available') {
                    throw new \DomainException('Produk sudah tidak tersedia lagi.');
                }

                // 2. Kunci baris Proposal COD
                $proposal = CodProposal::whereKey($codProposal->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($proposal->status !== 'pending') {
                    throw new \DomainException("Hanya usulan berstatus pending yang dapat disetujui. Status saat ini: {$proposal->status}.");
                }

                $proposal->update([
                    'status' => 'accepted',
                    'receiver_latitude' => $proposal->latitude,
                    'receiver_longitude' => $proposal->longitude,
                ]);

                $formattedPrice = $this->formatRupiah((float) $proposal->price);
                $msgText = "[KESEPAKATAN COD DISETUJUI]\nKedua pihak sepakat bertemu di {$proposal->location} pada {$proposal->meeting_date}, {$proposal->meeting_time} dengan harga {$formattedPrice}.";

                Message::create([
                    'sender_id' => $user->id,
                    'receiver_id' => $proposal->proposer_id,
                    'product_id' => $proposal->product_id,
                    'message' => $msgText,
                ]);

                Notification::create([
                    'user_id' => $proposal->proposer_id,
                    'type' => 'cod_status',
                    'title' => 'Kesepakatan COD Disetujui!',
                    'message' => ($user->name ?? 'Partner COD') . " menyetujui jadwal dan titik temu COD di {$proposal->location}",
                    'data' => [
                        'proposal_id' => (int) $proposal->id,
                        'product_id' => (int) $proposal->product_id,
                        'status' => 'accepted',
                    ],
                ]);
            });
        } catch (\DomainException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        $codProposal->refresh()->load([
            'proposer',
            'receiver',
            'product.user',
            'product.images',
        ]);

        return response()->json([
            'message' => 'Kesepakatan COD berhasil disetujui bersama',
            'data' => $codProposal,
        ]);
    }

    /**
     * Menolak usulan COD (hanya oleh pihak penerima).
     */
    public function reject(Request $request, CodProposal $codProposal)
    {
        $user = $request->user();

        if ($user->id !== $codProposal->receiver_id) {
            return response()->json([
                'message' => 'Hanya pihak penerima usulan yang dapat menolak pertemuan COD ini.',
            ], 403);
        }

        try {
            DB::transaction(function () use ($codProposal, $user) {
                // 1. Kunci baris Produk terlebih dahulu
                Product::whereKey($codProposal->product_id)
                    ->lockForUpdate()
                    ->first();

                // 2. Kunci baris Proposal COD
                $proposal = CodProposal::whereKey($codProposal->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($proposal->status !== 'pending') {
                    throw new \DomainException("Hanya usulan berstatus pending yang dapat ditolak. Status saat ini: {$proposal->status}.");
                }

                $proposal->update([
                    'status' => 'rejected',
                ]);

                $msgText = "[USULAN COD DITOLAK]\nUsulan pertemuan COD belum disetujui. Silakan diskusikan kembali di chat.";

                Message::create([
                    'sender_id' => $user->id,
                    'receiver_id' => $proposal->proposer_id,
                    'product_id' => $proposal->product_id,
                    'message' => $msgText,
                ]);

                Notification::create([
                    'user_id' => $proposal->proposer_id,
                    'type' => 'cod_status',
                    'title' => 'Usulan Pertemuan COD Belum Disetujui',
                    'message' => ($user->name ?? 'Partner COD') . ' belum menyetujui usulan jadwal/lokasi COD.',
                    'data' => [
                        'proposal_id' => (int) $proposal->id,
                        'product_id' => (int) $proposal->product_id,
                        'status' => 'rejected',
                    ],
                ]);
            });
        } catch (\DomainException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        $codProposal->refresh()->load([
            'proposer',
            'receiver',
            'product.user',
            'product.images',
        ]);

        return response()->json([
            'message' => 'Usulan pertemuan COD ditolak',
            'data' => $codProposal,
        ]);
    }

    /**
     * Membatalkan usulan COD (hanya oleh pihak pengusul).
     */
    public function cancel(Request $request, CodProposal $codProposal)
    {
        $user = $request->user();

        if ($user->id !== $codProposal->proposer_id) {
            return response()->json([
                'message' => 'Hanya pihak pengusul yang dapat membatalkan usulan COD miliknya.',
            ], 403);
        }

        try {
            DB::transaction(function () use ($codProposal, $user) {
                // 1. Kunci baris Produk terlebih dahulu
                Product::whereKey($codProposal->product_id)
                    ->lockForUpdate()
                    ->first();

                // 2. Kunci baris Proposal COD
                $proposal = CodProposal::whereKey($codProposal->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($proposal->status !== 'pending') {
                    throw new \DomainException("Hanya usulan berstatus pending yang dapat dibatalkan. Status saat ini: {$proposal->status}.");
                }

                $proposal->update([
                    'status' => 'cancelled',
                ]);

                $msgText = "[USULAN COD DIBATALKAN]\nPengusul membatalkan usulan pertemuan sebelumnya.";

                Message::create([
                    'sender_id' => $user->id,
                    'receiver_id' => $proposal->receiver_id,
                    'product_id' => $proposal->product_id,
                    'message' => $msgText,
                ]);
            });
        } catch (\DomainException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        $codProposal->refresh()->load([
            'proposer',
            'receiver',
            'product.user',
            'product.images',
        ]);

        return response()->json([
            'message' => 'Usulan pertemuan COD berhasil dibatalkan',
            'data' => $codProposal,
        ]);
    }
    
    /**
     * Mengonfirmasi penyelesaian transaksi COD oleh masing-masing pihak.
     * Produk baru menjadi sold setelah kedua pihak mengonfirmasi.
     */
    public function complete(Request $request, CodProposal $codProposal)
    {
        $user = $request->user();

        if (
            $user->id !== $codProposal->proposer_id &&
            $user->id !== $codProposal->receiver_id
        ) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses ke transaksi COD ini.',
            ], 403);
        }

        try {
            $result = DB::transaction(function () use ($user, $codProposal) {
                // 1. Kunci baris Produk terlebih dahulu untuk memastikan urutan locking konsisten
                $product = Product::whereKey($codProposal->product_id)
                    ->lockForUpdate()
                    ->first();

                // 2. Kunci baris Proposal COD
                $proposal = CodProposal::whereKey($codProposal->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($proposal->status === 'completed') {
                    return [
                        'code' => 200,
                        'message' => 'Transaksi COD ini sudah selesai.',
                        'data' => $proposal,
                    ];
                }

                if ($proposal->status !== 'accepted') {
                    return [
                        'code' => 422,
                        'message' => 'Hanya kesepakatan COD yang sudah disetujui yang dapat diselesaikan.',
                        'data' => $proposal,
                    ];
                }

                if (!$product || $product->status !== 'available') {
                    return [
                        'code' => 422,
                        'message' => 'Produk tidak tersedia lagi. Transaksi COD tidak dapat diselesaikan.',
                        'data' => $proposal,
                    ];
                }

                if (!$proposal->is_payment_simulated) {
                    return [
                        'code' => 422,
                        'message' => 'Transaksi COD tidak dapat diselesaikan karena pembayaran simulasi QRIS belum berhasil dilakukan.',
                        'data' => $proposal,
                    ];
                }

                $isProposer = $user->id === $proposal->proposer_id;

                $confirmationColumn = $isProposer
                    ? 'proposer_confirmed_at'
                    : 'receiver_confirmed_at';

                $alreadyConfirmed = $proposal->{$confirmationColumn} !== null;

                if (!$alreadyConfirmed) {
                    $proposal->{$confirmationColumn} = now();
                    $proposal->save();
                }

                $bothConfirmed =
                    $proposal->proposer_confirmed_at !== null &&
                    $proposal->receiver_confirmed_at !== null;

                if ($bothConfirmed) {
                    $product->status = 'sold';
                    $product->save();

                    $proposal->status = 'completed';
                    $proposal->save();

                    // Batalkan proposal lain yang bersaing untuk produk yang sama agar tidak terjadi penjualan ganda
                    CodProposal::where('product_id', $product->id)
                        ->where('id', '!=', $proposal->id)
                        ->whereIn('status', ['pending', 'accepted'])
                        ->update(['status' => 'cancelled']);

                    Message::create([
                        'sender_id' => $user->id,
                        'receiver_id' => $isProposer
                            ? $proposal->receiver_id
                            : $proposal->proposer_id,
                        'product_id' => $proposal->product_id,
                        'message' => '[TRANSAKSI COD SELESAI]' .
                            "\nKedua pihak telah mengonfirmasi serah terima barang." .
                            "\nStatus transaksi: selesai." .
                            "\nPembayaran dilakukan secara langsung saat pertemuan COD.",
                    ]);

                    $productTitle = $product->name ?? 'produk';
                    Notification::create([
                        'user_id' => $proposal->proposer_id,
                        'type' => 'completion',
                        'title' => 'Transaksi COD Selesai!',
                        'message' => "Transaksi untuk {$productTitle} telah selesai dikonfirmasi kedua pihak. Silakan berikan ulasan rating!",
                        'data' => [
                            'proposal_id' => (int) $proposal->id,
                            'product_id' => (int) $proposal->product_id,
                        ],
                    ]);
                    Notification::create([
                        'user_id' => $proposal->receiver_id,
                        'type' => 'completion',
                        'title' => 'Transaksi COD Selesai!',
                        'message' => "Transaksi untuk {$productTitle} telah selesai dikonfirmasi kedua pihak. Silakan berikan ulasan rating!",
                        'data' => [
                            'proposal_id' => (int) $proposal->id,
                            'product_id' => (int) $proposal->product_id,
                        ],
                    ]);

                    return [
                        'code' => 200,
                        'message' => 'Kedua pihak telah mengonfirmasi. Transaksi COD berhasil diselesaikan.',
                        'data' => $proposal->fresh(),
                    ];
                }

                // Jika pengguna sudah pernah konfirmasi sebelumnya dan sedang menunggu pihak lawan,
                // tetap kembalikan status sukses tanpa membuat pesan chat duplikat (idempoten)
                if ($alreadyConfirmed) {
                    return [
                        'code' => 200,
                        'message' => 'Konfirmasi Anda tersimpan. Transaksi menunggu konfirmasi pihak lainnya.',
                        'data' => $proposal->fresh(),
                    ];
                }

                Message::create([
                    'sender_id' => $user->id,
                    'receiver_id' => $isProposer
                        ? $proposal->receiver_id
                        : $proposal->proposer_id,
                    'product_id' => $proposal->product_id,
                    'message' => '[KONFIRMASI PENYELESAIAN COD]' .
                        "\nSatu pihak telah mengonfirmasi serah terima barang." .
                        "\nTransaksi menunggu konfirmasi pihak lainnya.",
                ]);

                Notification::create([
                    'user_id' => $isProposer ? $proposal->receiver_id : $proposal->proposer_id,
                    'type' => 'completion',
                    'title' => 'Menunggu Konfirmasi Penyelesaian Anda',
                    'message' => ($user->name ?? 'Partner COD') . ' telah mengonfirmasi serah terima barang. Harap konfirmasi transaksi.',
                    'data' => [
                        'proposal_id' => (int) $proposal->id,
                        'product_id' => (int) $proposal->product_id,
                    ],
                ]);

                return [
                    'code' => 200,
                    'message' => 'Konfirmasi Anda tersimpan. Transaksi menunggu konfirmasi pihak lainnya.',
                    'data' => $proposal->fresh(),
                ];
            });

            $result['data']->load([
                'proposer',
                'receiver',
                'product.user',
                'product.images',
            ]);

            return response()->json([
                'message' => $result['message'],
                'data' => $result['data'],
            ], $result['code']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Terjadi kesalahan saat memproses konfirmasi COD.',
            ], 500);
        }
    }

    /**
     * Memproses simulasi pembayaran QRIS dinamis oleh pembeli.
     */
    public function simulatePayment(Request $request, CodProposal $codProposal)
    {
        $user = $request->user();

        $product = Product::findOrFail($codProposal->product_id);

        // Verifikasi bahwa user adalah pembeli (bukan pemilik produk) dan terlibat dalam proposal
        $isBuyer = ($user->id !== $product->user_id) &&
            ($user->id === $codProposal->proposer_id || $user->id === $codProposal->receiver_id);

        if (!$isBuyer) {
            return response()->json([
                'message' => 'Hanya pembeli yang dapat melakukan simulasi pembayaran QRIS.',
            ], 403);
        }

        if ($codProposal->status !== 'accepted') {
            return response()->json([
                'message' => 'Simulasi pembayaran hanya dapat dilakukan untuk pertemuan COD yang sudah disetujui bersama.',
            ], 422);
        }

        if ($product->status !== 'available') {
            return response()->json([
                'message' => 'Produk tidak tersedia lagi untuk transaksi.',
            ], 422);
        }

        $reference = 'PRM-QRIS-' . date('Ymd') . '-' . str_pad((string)$codProposal->id, 5, '0', STR_PAD_LEFT);
        $codProposal->markPaymentSimulated($reference);

        $otherUserId = ($user->id === $codProposal->proposer_id)
            ? $codProposal->receiver_id
            : $codProposal->proposer_id;

        $formattedPrice = $this->formatRupiah((float) $codProposal->price);
        Message::create([
            'sender_id' => $user->id,
            'receiver_id' => $otherUserId,
            'product_id' => $codProposal->product_id,
            'message' => "[SIMULASI PEMBAYARAN QRIS BERHASIL]\n" .
                "Pembeli telah menyelesaikan simulasi pembayaran sebesar {$formattedPrice}.\n" .
                "Kode Referensi: {$reference}\n" .
                "(SIMULASI PEMBAYARAN — BUKAN QRIS AKTIF)\n" .
                "Silakan kedua pihak selesaikan konfirmasi serah terima barang.",
        ]);

        Notification::create([
            'user_id' => $otherUserId,
            'type' => 'payment',
            'title' => 'Simulasi Pembayaran QRIS Sukses',
            'message' => "Pembeli telah memverifikasi barang dan simulasi pembayaran QRIS sebesar {$formattedPrice} berhasil.",
            'data' => [
                'proposal_id' => (int) $codProposal->id,
                'product_id' => (int) $codProposal->product_id,
                'reference' => $reference,
            ],
        ]);

        $codProposal->refresh()->load([
            'proposer',
            'receiver',
            'product.user',
            'product.images',
        ]);

        return response()->json([
            'message' => 'Simulasi pembayaran QRIS dinamis berhasil diproses.',
            'data' => $codProposal,
            'payment' => [
                'status' => 'simulated_success',
                'reference' => $reference,
                'amount' => (float)$codProposal->price,
                'simulated_at' => $codProposal->payment_simulated_at,
            ],
        ]);
    }

    /**
     * Pembeli menolak barang karena kondisi fisik tidak sesuai saat bertemu di lokasi COD.
     */
    public function rejectItem(Request $request, CodProposal $codProposal)
    {
        $user = $request->user();

        if (
            $user->id !== $codProposal->proposer_id &&
            $user->id !== $codProposal->receiver_id
        ) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses ke transaksi COD ini.',
            ], 403);
        }

        if ($codProposal->status !== 'accepted') {
            return response()->json([
                'message' => 'Penolakan barang hanya dapat dilakukan untuk pertemuan COD yang sudah disetujui bersama.',
            ], 422);
        }

        $otherUserId = ($user->id === $codProposal->proposer_id)
            ? $codProposal->receiver_id
            : $codProposal->proposer_id;

        $reason = $request->input('reason', 'Kondisi fisik barang tidak sesuai kesepakatan');

        DB::transaction(function () use ($codProposal, $user, $otherUserId, $reason) {
            $proposal = CodProposal::whereKey($codProposal->id)->lockForUpdate()->firstOrFail();
            $proposal->status = 'cancelled';
            $proposal->save();

            Message::create([
                'sender_id' => $user->id,
                'receiver_id' => $otherUserId,
                'product_id' => $proposal->product_id,
                'message' => "[TRANSAKSI DIBATALKAN: BARANG TIDAK SESUAI]\n" .
                    "Pembeli telah memeriksa kondisi fisik barang di lokasi COD dan menolak melanjutkan transaksi.\n" .
                    "Alasan: {$reason}\n" .
                    "Status transaksi: Dibatalkan. Produk tetap tersedia.",
            ]);

            Notification::create([
                'user_id' => $otherUserId,
                'type' => 'cod_status',
                'title' => 'Barang Tidak Sesuai: Transaksi Dibatalkan',
                'message' => 'Pembeli menolak transaksi saat pemeriksaan barang fisik di titik COD: ' . $reason,
                'data' => [
                    'proposal_id' => (int) $proposal->id,
                    'product_id' => (int) $proposal->product_id,
                    'reason' => $reason,
                ],
            ]);
        });

        $codProposal->refresh()->load([
            'proposer',
            'receiver',
            'product.user',
            'product.images',
        ]);

        return response()->json([
            'message' => 'Transaksi COD dibatalkan karena kondisi barang tidak sesuai.',
            'data' => $codProposal,
        ]);
    }

    /**
     * Menormalisasi input harga (angka, desimal DB "45000.00", maupun format Rupiah
     * "Rp45.000" / "Rp 1.500.000") tanpa menganggap pemisah ribuan "." sebagai desimal.
     */
    private function normalizePrice(mixed $rawInput): ?float
    {
        if (is_int($rawInput) || is_float($rawInput)) {
            $val = (float) $rawInput;
            return $val >= 0 ? $val : null;
        }

        $str = trim((string) $rawInput);
        if ($str === '') {
            return null;
        }

        $str = preg_replace('/^rp\s*/i', '', $str) ?? $str;
        $str = preg_replace('/\s+/', '', $str) ?? $str;
        if ($str === '' || !preg_match('/^[\d.,]+$/', $str)) {
            return null;
        }

        $hasDot = str_contains($str, '.');
        $hasComma = str_contains($str, ',');

        if ($hasDot && $hasComma) {
            if (strrpos($str, ',') > strrpos($str, '.')) {
                $normalized = str_replace('.', '', $str);
                $normalized = str_replace(',', '.', $normalized);
            } else {
                $normalized = str_replace(',', '', $str);
            }
        } elseif ($hasDot) {
            if (preg_match('/^\d{1,3}(\.\d{3})+$/', $str)) {
                $normalized = str_replace('.', '', $str);
            } elseif (substr_count($str, '.') > 1) {
                return null;
            } else {
                $normalized = $str;
            }
        } elseif ($hasComma) {
            if (preg_match('/^\d{1,3}(,\d{3})+$/', $str)) {
                $normalized = str_replace(',', '', $str);
            } elseif (substr_count($str, ',') > 1) {
                return null;
            } else {
                $normalized = str_replace(',', '.', $str);
            }
        } else {
            $normalized = $str;
        }

        if (!is_numeric($normalized)) {
            return null;
        }

        $val = (float) $normalized;
        return $val >= 0 ? $val : null;
    }

    /**
     * Format nominal angka ke format Rupiah Indonesia (contoh: Rp45.000).
     */
    private function formatRupiah(float $amount): string
    {
        return 'Rp' . number_format($amount, 0, ',', '.');
    }
}
