<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CodProposal;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CodProposalTest extends TestCase
{
    use DatabaseTransactions;

    protected User $seller;
    protected User $buyer;
    protected User $stranger;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = User::create([
            'name' => 'Penjual Test',
            'email' => 'seller_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $this->buyer = User::create([
            'name' => 'Pembeli Test',
            'email' => 'buyer_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $this->stranger = User::create([
            'name' => 'Orang Lain',
            'email' => 'stranger_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $category = Category::firstOrCreate(
            ['name' => 'Buku'],
            ['description' => 'Kategori Buku']
        );

        $this->product = Product::create([
            'user_id' => $this->seller->id,
            'category_id' => $category->id,
            'name' => 'Buku Algoritma Pemrograman',
            'price' => 75000.00,
            'condition' => 'bekas_baik',
            'description' => 'Buku kuliah masih mulus',
            'location' => 'Lobi Perpustakaan UI',
            'status' => 'available',
        ]);
    }

    public function test_buyer_can_create_cod_proposal(): void
    {
        $response = $this->actingAs($this->buyer, 'sanctum')->postJson('/api/cod-proposals', [
            'product_id' => $this->product->id,
            'receiver_id' => $this->seller->id,
            'price' => 'Rp 70.000',
            'meeting_date' => 'Besok Siang',
            'meeting_time' => '13:00 WIB',
            'location' => 'Lobi Perpustakaan Pusat UI',
            'note' => 'Ketemu dekat pintu masuk utama',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.price', '70000.00')
            ->assertJsonPath('data.proposer_id', $this->buyer->id)
            ->assertJsonPath('data.receiver_id', $this->seller->id);

        $this->assertDatabaseHas('cod_proposals', [
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'status' => 'pending',
            'location' => 'Lobi Perpustakaan Pusat UI',
        ]);

        // Message should also be created
        $this->assertDatabaseHas('messages', [
            'sender_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'product_id' => $this->product->id,
        ]);
    }

    public function test_user_cannot_propose_to_themselves(): void
    {
        $response = $this->actingAs($this->seller, 'sanctum')->postJson('/api/cod-proposals', [
            'product_id' => $this->product->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'location' => 'Lobi Perpusat',
        ]);

        $response->assertStatus(422);
    }

    public function test_third_party_user_cannot_create_proposal_for_unrelated_product(): void
    {
        $anotherUser = User::create([
            'name' => 'User Lain',
            'email' => 'other_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        $response = $this->actingAs($this->stranger, 'sanctum')->postJson('/api/cod-proposals', [
            'product_id' => $this->product->id,
            'receiver_id' => $anotherUser->id,
            'price' => 50000,
            'location' => 'Kantin',
        ]);

        $response->assertStatus(422);
    }

    public function test_receiver_can_accept_pending_proposal(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->seller, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/accept");

        $response->assertStatus(200)
            ->assertJsonPath('data.status', 'accepted');

        $this->assertDatabaseHas('cod_proposals', [
            'id' => $proposal->id,
            'status' => 'accepted',
        ]);

        // Product should still remain available (NOT marked sold or completed)
        $this->assertEquals('available', $this->product->fresh()->status);
    }

    public function test_proposer_cannot_accept_their_own_proposal(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'pending',
        ]);

        // Buyer is the proposer, only seller (receiver) can accept
        $response = $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/accept");

        $response->assertStatus(403);
    }

    public function test_receiver_can_reject_pending_proposal(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->seller, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/reject");

        $response->assertStatus(200)
            ->assertJsonPath('data.status', 'rejected');

        $this->assertDatabaseHas('cod_proposals', [
            'id' => $proposal->id,
            'status' => 'rejected',
        ]);
    }

    public function test_proposer_can_cancel_their_own_pending_proposal(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/cancel");

        $response->assertStatus(200)
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('cod_proposals', [
            'id' => $proposal->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_unauthorized_user_cannot_view_or_cancel_proposal(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'pending',
        ]);

        $responseShow = $this->actingAs($this->stranger, 'sanctum')
            ->getJson("/api/cod-proposals/{$proposal->id}");
        $responseShow->assertStatus(403);

        $responseCancel = $this->actingAs($this->stranger, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/cancel");
        $responseCancel->assertStatus(403);
    }

    public function test_cannot_respond_to_already_accepted_proposal(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'accepted',
        ]);

        $response = $this->actingAs($this->seller, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/accept");

        $response->assertStatus(422);
    }

    public function test_current_endpoint_returns_latest_proposal_for_conversation(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Lobi Perpustakaan UI',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->buyer, 'sanctum')
            ->getJson("/api/cod-proposals/current?product_id={$this->product->id}&peer_id={$this->seller->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $proposal->id)
            ->assertJsonPath('data.status', 'pending');
    }

    
    public function test_first_confirmation_does_not_mark_product_as_sold(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'accepted',
        ]);
        $proposal->markPaymentSimulated('PRM-QRIS-TEST-1');

        $response = $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/complete");

        $response->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.proposer_confirmed_at', fn ($value) => !is_null($value))
            ->assertJsonPath('data.receiver_confirmed_at', null);

        $this->assertSame('available', $this->product->fresh()->status);
    }

    public function test_second_confirmation_completes_transaction_and_marks_product_sold(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'accepted',
            'proposer_confirmed_at' => now(),
        ]);
        $proposal->markPaymentSimulated('PRM-QRIS-TEST-2');

        $response = $this->actingAs($this->seller, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/complete");

        $response->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->assertNotNull($proposal->fresh()->receiver_confirmed_at);
        $this->assertSame('sold', $this->product->fresh()->status);
    }

    public function test_stranger_cannot_confirm_cod_completion(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'accepted',
        ]);

        $response = $this->actingAs($this->stranger, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/complete");

        $response->assertStatus(403);
        $this->assertSame('available', $this->product->fresh()->status);
    }

    public function test_pending_proposal_cannot_be_completed(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/complete");

        $response->assertStatus(422);
        $this->assertSame('available', $this->product->fresh()->status);
    }

    public function test_cannot_create_proposal_for_sold_product(): void
    {
        $this->product->update(['status' => 'sold']);

        $response = $this->actingAs($this->buyer, 'sanctum')->postJson('/api/cod-proposals', [
            'product_id' => $this->product->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Besok',
            'meeting_time' => '14:00 WIB',
            'location' => 'Lobi Rektorat',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Produk tidak tersedia untuk transaksi COD baru.');
    }

    public function test_cannot_accept_proposal_if_product_has_become_sold(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'pending',
        ]);

        // Simulasikan produk terjual sebelum penjual menerima
        $this->product->update(['status' => 'sold']);

        $response = $this->actingAs($this->seller, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/accept");

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Produk sudah tidak tersedia lagi.');

        $this->assertSame('pending', $proposal->fresh()->status);
    }

    public function test_competing_proposals_cannot_cause_double_sale(): void
    {
        $buyer2 = User::create([
            'name' => 'Pembeli Kedua',
            'email' => 'buyer2_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);

        // Proposal 1: Buyer 1
        $proposal1 = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Lobi Perpusat',
            'status' => 'accepted',
        ]);
        $proposal1->markPaymentSimulated('PRM-QRIS-COMPETE-1');

        // Proposal 2: Buyer 2 (bersaing)
        $proposal2 = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $buyer2->id,
            'receiver_id' => $this->seller->id,
            'price' => 75000,
            'meeting_date' => 'Besok',
            'meeting_time' => '10:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'accepted',
        ]);
        $proposal2->markPaymentSimulated('PRM-QRIS-COMPETE-2');

        // Buyer 1 konfirmasi proposal 1
        $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal1->id}/complete")
            ->assertOk();

        // Seller konfirmasi proposal 1 -> transaksi selesai, produk terjual
        $resComplete1 = $this->actingAs($this->seller, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal1->id}/complete");

        $resComplete1->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->assertSame('sold', $this->product->fresh()->status);

        // Proposal 2 harus otomatis dibatalkan dan tidak bisa diselesaikan
        $this->assertSame('cancelled', $proposal2->fresh()->status);

        // Buyer 2 mencoba menyelesaikan proposal 2 -> harus ditolak
        $resComplete2 = $this->actingAs($buyer2, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal2->id}/complete");

        $resComplete2->assertStatus(422);

        // Produk tetap terjual dan tidak terjadi penjualan ganda
        $this->assertSame('sold', $this->product->fresh()->status);
    }

    public function test_duplicate_confirmation_by_same_user_is_idempotent_and_does_not_spam_messages(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'accepted',
        ]);
        $proposal->markPaymentSimulated('PRM-QRIS-IDEMPOTENT');

        // Konfirmasi pertama oleh buyer
        $res1 = $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/complete");
        $res1->assertOk();

        $initialMessageCount = \App\Models\Message::where('product_id', $this->product->id)->count();

        // Konfirmasi kedua oleh buyer yang sama (misal double submit)
        $res2 = $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposal->id}/complete");
        $res2->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        // Jumlah pesan tidak boleh bertambah
        $this->assertSame($initialMessageCount, \App\Models\Message::where('product_id', $this->product->id)->count());
        $this->assertSame('available', $this->product->fresh()->status);
    }

    public function test_rejected_or_cancelled_proposal_cannot_be_completed(): void
    {
        $rejectedProposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'rejected',
        ]);

        $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$rejectedProposal->id}/complete")
            ->assertStatus(422);

        $cancelledProposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'cancelled',
        ]);

        $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$cancelledProposal->id}/complete")
            ->assertStatus(422);
    }

    public function test_mark_as_sold_via_product_endpoint_cancels_active_proposals(): void
    {
        $proposal = CodProposal::create([
            'product_id' => $this->product->id,
            'proposer_id' => $this->buyer->id,
            'receiver_id' => $this->seller->id,
            'price' => 70000,
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '15:00 WIB',
            'location' => 'Kantin Boulevard',
            'status' => 'accepted',
        ]);

        $response = $this->actingAs($this->seller, 'sanctum')
            ->patchJson("/api/products/{$this->product->id}/sold");

        $response->assertOk();
        $this->assertSame('sold', $this->product->fresh()->status);
        $this->assertSame('cancelled', $proposal->fresh()->status);
    }

    public function test_cod_proposal_preserves_indonesian_rupiah_formatted_prices_without_truncating_thousands(): void
    {
        $cases = [
            ['input' => 'Rp45.000', 'expectedDb' => '45000.00', 'expectedText' => 'Rp45.000'],
            ['input' => 'Rp 100.000', 'expectedDb' => '100000.00', 'expectedText' => 'Rp100.000'],
            ['input' => 'Rp1.500.000', 'expectedDb' => '1500000.00', 'expectedText' => 'Rp1.500.000'],
            ['input' => '25.000', 'expectedDb' => '25000.00', 'expectedText' => 'Rp25.000'],
            ['input' => '45000.00', 'expectedDb' => '45000.00', 'expectedText' => 'Rp45.000'],
        ];

        foreach ($cases as $case) {
            $res = $this->actingAs($this->buyer, 'sanctum')->postJson('/api/cod-proposals', [
                'product_id' => $this->product->id,
                'receiver_id' => $this->seller->id,
                'price' => $case['input'],
                'meeting_date' => 'Hari Ini',
                'meeting_time' => '16:00 WIB',
                'location' => 'Titik Peta (5.12045, 97.15832)',
                'latitude' => 5.12045,
                'longitude' => 97.15832,
            ]);

            $res->assertCreated()
                ->assertJsonPath('data.price', $case['expectedDb']);

            $proposalId = $res->json('data.id');
            $this->assertSame($case['expectedDb'], (string) CodProposal::findOrFail($proposalId)->price);

            $this->assertDatabaseHas('messages', [
                'product_id' => $this->product->id,
                'sender_id' => $this->buyer->id,
                'message' => "[USULAN COD]\nHarga Akhir: {$case['expectedText']}\nTanggal: Hari Ini\nWaktu: 16:00 WIB\nLokasi: Titik Peta (5.12045, 97.15832)\nKoordinat: 5.12045, 97.15832",
            ]);
        }
    }

    public function test_qris_simulation_uses_exact_cod_proposal_amount_after_rupiah_normalization(): void
    {
        $createRes = $this->actingAs($this->buyer, 'sanctum')->postJson('/api/cod-proposals', [
            'product_id' => $this->product->id,
            'receiver_id' => $this->seller->id,
            'price' => 'Rp45.000',
            'meeting_date' => 'Hari Ini',
            'meeting_time' => '16:15 WIB',
            'location' => 'Buketrata, Lhokseumawe',
        ])->assertCreated();

        $proposalId = $createRes->json('data.id');
        $this->actingAs($this->seller, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposalId}/accept")
            ->assertOk();

        $qrisRes = $this->actingAs($this->buyer, 'sanctum')
            ->postJson("/api/cod-proposals/{$proposalId}/simulate-payment")
            ->assertOk();

        $this->assertEquals(45000.0, (float) $qrisRes->json('payment.amount'));
        $this->assertSame('45000.00', (string) $qrisRes->json('data.price'));
    }
}
