<?php

namespace Tests\Feature;

use App\Enums\MessageType;
use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatDeleteForMeTest extends TestCase
{
    use RefreshDatabase;

    public function test_receiver_can_delete_a_read_photo_for_themselves_only(): void
    {
        $buyer = User::factory()->create(['role' => UserRole::Buyer]);
        $seller = User::factory()->create(['role' => UserRole::Seller]);
        $conversation = Conversation::create(['buyer_id' => $buyer->id, 'seller_id' => $seller->id, 'last_message_at' => now()]);
        $keep = Message::create(['conversation_id' => $conversation->id, 'sender_id' => $seller->id, 'type' => MessageType::Text, 'body' => 'Hello', 'metadata' => []]);
        $photo = Message::create(['conversation_id' => $conversation->id, 'sender_id' => $seller->id, 'type' => MessageType::Image, 'body' => null, 'metadata' => [], 'read_at' => now()]);

        // Not the sender and already read: "Delete for everyone" is refused, "Delete for me" works.
        Sanctum::actingAs($buyer);
        $this->deleteJson("/api/v1/messages/{$conversation->id}/messages/{$photo->id}")->assertStatus(422);
        $this->postJson("/api/v1/messages/{$conversation->id}/messages/{$photo->id}/hide")->assertOk()->assertJsonPath('hidden', true);
        $this->postJson("/api/v1/messages/{$conversation->id}/messages/{$photo->id}/hide")->assertOk(); // twice is fine

        $ids = collect($this->getJson("/api/v1/messages/{$conversation->id}")->assertOk()->json('messages'))->pluck('id');
        $this->assertTrue($ids->contains($keep->id));
        $this->assertFalse($ids->contains($photo->id));

        // The sender still sees it.
        Sanctum::actingAs($seller);
        $ids = collect($this->getJson("/api/v1/messages/{$conversation->id}")->assertOk()->json('messages'))->pluck('id');
        $this->assertTrue($ids->contains($photo->id));
        $this->assertNotNull(Message::find($photo->id));
    }

    public function test_outsider_cannot_hide_a_message(): void
    {
        $buyer = User::factory()->create(['role' => UserRole::Buyer]);
        $seller = User::factory()->create(['role' => UserRole::Seller]);
        $stranger = User::factory()->create(['role' => UserRole::Buyer]);
        $conversation = Conversation::create(['buyer_id' => $buyer->id, 'seller_id' => $seller->id, 'last_message_at' => now()]);
        $message = Message::create(['conversation_id' => $conversation->id, 'sender_id' => $seller->id, 'type' => MessageType::Text, 'body' => 'Hi', 'metadata' => []]);

        Sanctum::actingAs($stranger);
        $this->postJson("/api/v1/messages/{$conversation->id}/messages/{$message->id}/hide")->assertForbidden();
        $this->assertDatabaseCount('message_hides', 0);
    }
}
