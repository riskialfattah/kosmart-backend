<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CodProposal;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CodPaymentSimulationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $seller;
    protected User $buyer;
    protected Category $category;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = User::create([
            'name' => 'Penjual Kampus',
            'email' => 'seller_' . uniqid() . '@kampus.ac.id',
            'password' => bcrypt('password123'),
            'role' => 'user',
            'phone' => '081234567801',
        ]);

        $this->buyer = User::create([
            'name' => 'Pembeli Mahasiswa',
            'email' => 'buyer_' . uniqid() . '@kampus.ac.id',
            'password' => bcrypt('password123'),
            'role' => 'user',
            'phone' => '081234567802',
        ]);

        $this->category = Category::create([
            'name' => 'Buku',
        ]);

        $this->product = Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'name' => 'Fisika Dasar Halliday Resnick',
            'price' => 85000,
            'condition' => 'bekas_baik',
            'description' => 'Buku mulus lengkap coretan pensil',
            'location' => 'Kampus Depok',
            'status' => 'available',
        ]);
    }

    /**
     * Skenario 1: Pembeli mengajukan lokasi dan waktu pertemuan COD.
     */
    public function test_scenario_1_buyer_proposes_meetup_location(): void
    {
        $response = $this->actingAs($this->buyer, 'sanctum')
            ->postJson('/api/cod-proposals', [
                'product_id' => $this->product->id,
                'receiver_id' => $this->seller->id,
                'price' => 80000,
                'meeting_date' => 'Hari Ini',
                'meeting_time' => '14:00 WIB',
                'location' => 'Lobi Perpustakaan Pusat',
                'note' => 'Saya tunggu di dekat pintu kaca',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.location', 'Lobi Perpustakaan Pusat')
            ->assertJsonPath('data.meeting_time', '14:00 WIB')
            ->assertJsonPath('data.proposer_id', $this->buyer->id);
    }

    /**
     * Skenario 2: Penjual menyetujui lokasi dan waktu yang diajukan pembeli.
     */
    public function test_scenario_2_seller_accepts_proposal(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 80000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '14:00 WIB',
            'location' => 'Lobi Perpustakaan Pusat',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->seller, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/accept");

        $response->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.location', 'Lobi Perpustakaan Pusat');
    }

    /**
     * Skenario 3: Penjual mengusulkan lokasi dan waktu alternatif.
     */
    public function test_scenario_3_seller_proposes_alternative_location(): void
    {
        $proposal1 = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 80000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '14:00 WIB',
            'location' => 'Lobi Perpustakaan Pusat',
            'status' => 'pending',
        ]);

        $counterResponse = $this->actingAs($this->seller, 'sanctum')
            ->postJson('/api/cod-proposals', [
                'product_id' => $this->product->id,
                'receiver_id' => $this->buyer->id,
                'price' => 85000,
                'meeting_date' => 'Besok',
                'meeting_time' => '11:00 WIB',
                'location' => 'Kantin Utama Food Court',
                'note' => 'Perpustakaan sedang tutup jam 2, bagaimana kalau di kantin?',
            ]);

        $counterResponse->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.location', 'Kantin Utama Food Court')
            ->assertJsonPath('data.proposer_id', $this->seller->id);

        // Usulan lama otomatis dibatalkan
        $this->assertSame('cancelled', $proposal1->fresh()->status);
    }

    /**
     * Skenario 4: Pembeli menyetujui lokasi alternatif dari penjual.
     */
    public function test_scenario_4_buyer_accepts_alternative_location(): void
    {
        $counterProposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->seller->id,
            'receiver_id' => $this->buyer->id,
            'price' => 85000,
            'meeting_date' => 'Besok',
            'meeting_time' => '11:00 WIB',
            'location' => 'Kantin Utama Food Court',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$counterProposal->id}/accept");

        $response->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.location', 'Kantin Utama Food Court');
    }

    /**
     * Skenario 5: Pembeli menolak barang karena kondisi fisik tidak sesuai saat bertemu di lokasi.
     */
    public function test_scenario_5_buyer_rejects_mismatched_item(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 85000,
            'meeting_date' => 'Besok',
            'meeting_time' => '11:00 WIB',
            'location' => 'Kantin Utama Food Court',
            'status' => 'accepted',
        ]);

        $response = $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/reject-item", [
                'reason' => 'Halaman buku ada yang sobek tidak sesuai deskripsi',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        // Transaksi batal, dan produk tetap available (tidak sold)
        $this->assertSame('available', $this->product->fresh()->status);
        $this->assertSame('cancelled', $proposal->fresh()->status);
    }

    /**
     * Skenario 6 & 7: Barang sesuai dan simulasi pembayaran QRIS dinamis berhasil diproses.
     */
    public function test_scenario_6_and_7_dynamic_qris_simulation_succeeds(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 85000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Lobi Perpustakaan Pusat',
            'status' => 'accepted',
        ]);

        $response = $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/simulate-payment");

        $response->assertOk()
            ->assertJsonPath('message', 'Simulasi pembayaran QRIS dinamis berhasil diproses.')
            ->assertJsonPath('payment.status', 'simulated_success')
            ->assertJsonPath('payment.amount', 85000)
            ->assertJsonPath('payment.reference', fn ($ref) => str_starts_with($ref, 'PRM-QRIS-'));

        $this->assertTrue($proposal->fresh()->is_payment_simulated);
        $this->assertSame('simulated_success', $proposal->fresh()->payment_status);
    }

    /**
     * Skenario 10: Transaksi tidak dapat selesai jika pembayaran simulasi belum berhasil.
     */
    public function test_scenario_10_transaction_cannot_complete_without_simulated_payment(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 85000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Lobi Perpustakaan Pusat',
            'status' => 'accepted',
            // Belum ada simulasi pembayaran
        ]);

        $response = $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/complete");

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Transaksi COD tidak dapat diselesaikan karena pembayaran simulasi QRIS belum berhasil dilakukan.');

        $this->assertSame('available', $this->product->fresh()->status);
        $this->assertSame('accepted', $proposal->fresh()->status);
    }

    /**
     * Skenario 8 & 9: Konfirmasi penyelesaian dari kedua pihak, transaksi selesai, dan rating tersedia.
     */
    public function test_scenario_8_and_9_double_confirmation_completes_and_enables_rating(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 85000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Lobi Perpustakaan Pusat',
            'status' => 'accepted',
        ]);

        // 1. Pembeli simulasikan pembayaran
        $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/simulate-payment")
            ->assertOk();

        // 2. Konfirmasi pihak pertama (Pembeli)
        $confBuyer = $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/complete");

        $confBuyer->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.proposer_confirmed_at', fn ($val) => !is_null($val));

        $this->assertSame('available', $this->product->fresh()->status);

        // 3. Konfirmasi pihak kedua (Penjual)
        $confSeller = $this->actingAs($this->seller, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/complete");

        $confSeller->assertOk()
            ->assertJsonPath('data.status', 'completed');

        // Produk menjadi sold
        $this->assertSame('sold', $this->product->fresh()->status);
        $this->assertSame('completed', $proposal->fresh()->status);

        // 4. Pembeli memberikan rating dan review kepada penjual
        $ratingRes = $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/products/{$this->product->id}/ratings", [
                'rating' => 5,
                'review' => 'Transaksi COD sangat lancar, buku sesuai dan QRIS simulasi berfungsi baik!',
            ]);

        $ratingRes->assertCreated()
            ->assertJsonPath('rating.rating', 5);

        $this->assertDatabaseHas('ratings', [
            'product_id' => $this->product->id,
            'reviewer_id' => $this->buyer->id,
            'rating' => 5,
        ]);
    }
}
