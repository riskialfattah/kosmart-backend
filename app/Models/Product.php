<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use HasFactory;

    protected $table = 'products';

    protected $fillable = [
        'user_id',
        'category_id',
        'name',
        'description',
        'price',
        'condition',
        'status',
        'location',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
        ];
    }

    /**
     * User pemilik produk.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Kategori produk.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Relasi ke semua gambar produk.
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class);
    }

    /**
     * Mengambil URL gambar utama.
     */
    public function getMainImageUrlAttribute(): ?string
    {
        $firstImage = $this->images->first();
        if ($firstImage && $firstImage->image) {
            return asset('storage/' . $firstImage->image);
        }

        return null;
    }

    /**
     * Favorit produk oleh pengguna.
     */
    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    /**
     * Cek apakah produk difavoritkan oleh user tertentu.
     */
    public function isFavoritedBy(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $this->favorites()->where('user_id', $user->id)->exists();
    }

    /**
     * Pesan terkait produk.
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * Rating produk.
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    /**
     * Laporan produk.
     */
    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    /**
     * Usulan COD terkait produk.
     */
    public function codProposals(): HasMany
    {
        return $this->hasMany(CodProposal::class);
    }

    /**
     * Hapus produk beserta file fisik gambar terkait secara aman dan transaksional.
     */
    public function deleteWithImages(): bool
    {
        $deletedImages = [];

        DB::transaction(function () use (&$deletedImages) {
            $images = $this->images()->get();
            foreach ($images as $img) {
                if (!empty($img->image)) {
                    $deletedImages[] = $img->image;
                }
            }

            // Hapus record produk dari database (relasi product_images cascade terhapus)
            $this->delete();
        });

        // Hanya hapus file fisik dari storage SETELAH transaksi database berhasil di-commit
        foreach ($deletedImages as $imagePath) {
            // Pastikan file tidak digunakan oleh record produk/gambar lain
            $isStillUsed = ProductImage::where('image', $imagePath)->exists();

            if (!$isStillUsed && Storage::disk('public')->exists($imagePath)) {
                Storage::disk('public')->delete($imagePath);
            }
        }

        return true;
    }
}
