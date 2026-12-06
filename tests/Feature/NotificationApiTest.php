<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CodProposal;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function createUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'User ' . uniqid(),
            'email' => 'user_' . uniqid() . '@test.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
        ], $overrides));
    }

    public function test_can_fetch_notifications_and_unread_count(): void
    {
        $user = $this->createUser();

        Notification::create([
            'user_id' => $user->id,
            'type' => 'chat',
            'title' => 'Pesan Baru',
            'message' => 'Halo apakah barang masih ada?',
            'data' => ['sender_id' => 999],
        ]);

        Notification::create([
            'user_id' => $user->id,
            'type' => 'cod_proposal',
            'title' => 'Usulan COD',
            'message' => 'Usulan COD di Perpustakaan Pusat',
            'data' => ['proposal_id' => 10],
        ]);

        $response = $this->actingAs($user)->getJson('/api/notifications');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data',
                'unread_count',
            ]);

        $this->assertEquals(2, $response->json('unread_count'));
        $this->assertCount(2, $response->json('data'));
    }

    public function test_can_mark_single_notification_as_read(): void
    {
        $user = $this->createUser();

        $notification = Notification::create([
            'user_id' => $user->id,
            'type' => 'chat',
            'title' => 'Pesan Baru',
            'message' => 'Tes pesan',
        ]);

        $this->assertNull($notification->read_at);

        $response = $this->actingAs($user)->postJson("/api/notifications/{$notification->id}/read");

        $response->assertStatus(200)
            ->assertJsonFragment([
                'unread_count' => 0,
            ]);

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_user_cannot_mark_other_users_notification_as_read(): void
    {
        $userA = $this->createUser();
        $userB = $this->createUser();

        $notification = Notification::create([
            'user_id' => $userA->id,
            'type' => 'chat',
            'title' => 'Pesan Rahasia',
            'message' => 'Untuk user A saja',
        ]);

        $response = $this->actingAs($userB)->postJson("/api/notifications/{$notification->id}/read");

        $response->assertStatus(403);
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_can_mark_all_notifications_as_read(): void
    {
        $user = $this->createUser();

        Notification::create([
            'user_id' => $user->id,
            'type' => 'chat',
            'title' => 'Pesan 1',
            'message' => 'Halo 1',
        ]);

        Notification::create([
            'user_id' => $user->id,
            'type' => 'cod_proposal',
            'title' => 'Pesan 2',
            'message' => 'Halo 2',
        ]);

        $response = $this->actingAs($user)->postJson('/api/notifications/read-all');

        $response->assertStatus(200)
            ->assertJsonFragment([
                'unread_count' => 0,
            ]);

        $unreadRemaining = Notification::where('user_id', $user->id)->unread()->count();
        $this->assertEquals(0, $unreadRemaining);
    }

    public function test_message_creation_triggers_chat_notification_for_recipient(): void
    {
        $sender = $this->createUser(['name' => 'Fulan Pengirim']);
        $receiver = $this->createUser(['name' => 'Fulan Penerima']);

        $category = Category::first() ?? Category::create(['name' => 'Buku']);
        $product = Product::create([
            'name' => 'Buku Kalkulus',
            'description' => 'Edisi 8',
            'price' => 50000,
            'condition' => 'bekas_baik',
            'status' => 'available',
            'category_id' => $category->id,
            'user_id' => $receiver->id,
        ]);

        $response = $this->actingAs($sender)->postJson('/api/messages', [
            'receiver_id' => $receiver->id,
            'product_id' => $product->id,
            'message' => 'Halo kak, apakah buku kalkulusnya masih bisa dinego?',
        ]);

        $response->assertStatus(201);

        $notification = Notification::where('user_id', $receiver->id)
            ->where('type', 'chat')
            ->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('Fulan Pengirim', $notification->title);
        $this->assertStringContainsString('kalkulus', $notification->message);
        $this->assertEquals($product->id, $notification->data['product_id']);
    }

    public function test_cod_proposal_with_coordinates_stores_coordinates_and_notifies_receiver(): void
    {
        $seller = $this->createUser(['name' => 'Penjual Kampus']);
        $buyer = $this->createUser(['name' => 'Pembeli Kampus']);

        $category = Category::first() ?? Category::create(['name' => 'Elektronik']);
        $product = Product::create([
            'name' => 'Kipas Angin Meja',
            'description' => 'Mulus dingin',
            'price' => 80000,
            'condition' => 'bekas_baik',
            'status' => 'available',
            'category_id' => $category->id,
            'user_id' => $seller->id,
        ]);

        $lat = -6.3638210;
        $lng = 106.8285120;

        $response = $this->actingAs($buyer)->postJson('/api/cod-proposals', [
            'product_id' => $product->id,
            'receiver_id' => $seller->id,
            'price' => 75000,
            'meeting_date' => 'Besok Sore',
            'meeting_time' => '17:00 WIB',
            'location' => 'Perpustakaan Pusat UI (Lantai 1)',
            'latitude' => $lat,
            'longitude' => $lng,
            'note' => 'Bawa kabel cadangan ya',
        ]);

        $response->assertStatus(201);

        $proposal = CodProposal::where('product_id', $product->id)->first();
        $this->assertNotNull($proposal);
        $this->assertEquals($lat, (float) $proposal->latitude);
        $this->assertEquals($lng, (float) $proposal->longitude);
        $this->assertEquals($lat, (float) $proposal->proposer_latitude);
        $this->assertEquals($lng, (float) $proposal->proposer_longitude);

        $notification = Notification::where('user_id', $seller->id)
            ->where('type', 'cod_proposal')
            ->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('Perpustakaan Pusat UI', $notification->message);
        $this->assertEquals($proposal->id, $notification->data['proposal_id']);
    }
}
