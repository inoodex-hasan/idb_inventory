<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_contact_form_saves_message_with_optional_body(): void
    {
        $user = User::factory()->withPersonalTeam()->create();

        $res = $this->postJson('/api/v1/store/contact', [
            'name' => 'Rahim Ahmed',
            'email' => 'rahim@example.com',
            'subject' => 'Return question',
            'message' => null,
        ]);

        $res->assertCreated()->assertJsonStructure(['message', 'id']);
        $this->assertDatabaseHas('contact_messages', [
            'team_id' => $user->currentTeam->id,
            'email' => 'rahim@example.com',
            'subject' => 'Return question',
            'status' => 'new',
        ]);

        $id = $res->json('id');
        $this->actingAs($user)
            ->post("/ecommerce/marketing/messages/{$id}/status", ['status' => 'replied'])
            ->assertRedirect();

        $this->assertSame('replied', ContactMessage::find($id)?->status);
    }
}
