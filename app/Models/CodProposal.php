<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CodProposal extends Model
{
    protected $table = 'cod_proposals';

    protected $fillable = [
        'product_id',
        'proposer_id',
        'receiver_id',
        'price',
        'meeting_date',
        'meeting_time',
        'location',
        'latitude',
        'longitude',
        'proposer_latitude',
        'proposer_longitude',
        'receiver_latitude',
        'receiver_longitude',
        'note',
        'status',
        'proposer_confirmed_at',
        'receiver_confirmed_at',
    ];

    protected $appends = [
        'payment_status',
        'payment_reference',
        'payment_simulated_at',
        'is_payment_simulated',
        'user_note',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'proposer_latitude' => 'decimal:7',
            'proposer_longitude' => 'decimal:7',
            'receiver_latitude' => 'decimal:7',
            'receiver_longitude' => 'decimal:7',
            'proposer_confirmed_at' => 'datetime',
            'receiver_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Membaca payload note (mendukung plain text maupun JSON metadata simulasi pembayaran).
     */
    protected function parseNotePayload(): array
    {
        $raw = $this->attributes['note'] ?? '';
        if (is_string($raw) && str_starts_with(trim($raw), '{')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return [
            'user_note' => $raw,
            'payment_status' => 'unpaid',
            'payment_reference' => null,
            'payment_simulated_at' => null,
        ];
    }

    public function getUserNoteAttribute(): string
    {
        $payload = $this->parseNotePayload();
        return (string) ($payload['user_note'] ?? $this->attributes['note'] ?? '');
    }

    public function getPaymentStatusAttribute(): string
    {
        $payload = $this->parseNotePayload();
        return (string) ($payload['payment_status'] ?? 'unpaid');
    }

    public function getPaymentReferenceAttribute(): ?string
    {
        $payload = $this->parseNotePayload();
        return isset($payload['payment_reference']) ? (string) $payload['payment_reference'] : null;
    }

    public function getPaymentSimulatedAtAttribute(): ?string
    {
        $payload = $this->parseNotePayload();
        return isset($payload['payment_simulated_at']) ? (string) $payload['payment_simulated_at'] : null;
    }

    public function getIsPaymentSimulatedAttribute(): bool
    {
        return $this->payment_status === 'simulated_success';
    }

    /**
     * Menandai status pembayaran QRIS simulasi dinamis sebagai berhasil.
     */
    public function markPaymentSimulated(string $reference): void
    {
        $payload = $this->parseNotePayload();
        $payload['payment_status'] = 'simulated_success';
        $payload['payment_reference'] = $reference;
        $payload['payment_simulated_at'] = now()->toIso8601String();
        $this->note = json_encode($payload);
        $this->save();
    }

    /**
     * Produk yang diajukan COD.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * User yang mengajukan usulan COD.
     */
    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposer_id');
    }

    /**
     * User yang menerima usulan COD.
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }
}
