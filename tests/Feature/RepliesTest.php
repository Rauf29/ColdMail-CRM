<?php

namespace Tests\Feature;

use App\Models\EmailMessage;
use App\Models\Mailbox;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepliesTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Mailbox $mailbox1;
    protected Mailbox $mailbox2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $this->mailbox1 = Mailbox::create([
            'user_id' => $this->user->id,
            'provider' => 'gmail',
            'email_address' => 'sender1@agency.test',
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
            'daily_limit_target' => 30,
        ]);

        $this->mailbox2 = Mailbox::create([
            'user_id' => $this->user->id,
            'provider' => 'gmail',
            'email_address' => 'sender2@agency.test',
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
            'daily_limit_target' => 30,
        ]);
    }

    public function test_replies_feed_loads_and_displays_messages(): void
    {
        EmailMessage::create([
            'mailbox_id' => $this->mailbox1->id,
            'provider_message_id' => 'msg-1',
            'thread_id' => 'th-1',
            'direction' => 'incoming',
            'classification' => 'human_reply',
            'from_email' => 'lead1@client.com',
            'from_name' => 'John Doe',
            'to_email' => $this->mailbox1->email_address,
            'subject' => 'Re: Quick Question',
            'body_snippet' => "It&#39;s really helpful!",
            'is_read' => false,
            'received_at' => now(),
        ]);

        $response = $this->actingAs($this->user)->get(route('replies.index'));

        $response->assertStatus(200);
        $response->assertSee('Unified Replies Feed');
        $response->assertSee('sender1@agency.test');
        $response->assertSee('John Doe');
        $response->assertSee("It's really helpful!", false);
        $response->assertSee('NEW');
    }

    public function test_can_filter_replies_by_specific_mailbox(): void
    {
        EmailMessage::create([
            'mailbox_id' => $this->mailbox1->id,
            'provider_message_id' => 'msg-mbox1',
            'thread_id' => 'th-1',
            'direction' => 'incoming',
            'classification' => 'human_reply',
            'from_email' => 'client1@test.com',
            'to_email' => $this->mailbox1->email_address,
            'subject' => 'Mailbox 1 Response',
            'received_at' => now(),
        ]);

        EmailMessage::create([
            'mailbox_id' => $this->mailbox2->id,
            'provider_message_id' => 'msg-mbox2',
            'thread_id' => 'th-2',
            'direction' => 'incoming',
            'classification' => 'human_reply',
            'from_email' => 'client2@test.com',
            'to_email' => $this->mailbox2->email_address,
            'subject' => 'Mailbox 2 Response',
            'received_at' => now(),
        ]);

        // Filter mailbox 1
        $response1 = $this->actingAs($this->user)->get(route('replies.index', ['mailbox_id' => $this->mailbox1->id]));
        $response1->assertStatus(200);
        $response1->assertSee('Mailbox 1 Response');
        $response1->assertDontSee('Mailbox 2 Response');

        // Filter mailbox 2
        $response2 = $this->actingAs($this->user)->get(route('replies.index', ['mailbox_id' => $this->mailbox2->id]));
        $response2->assertStatus(200);
        $response2->assertDontSee('Mailbox 1 Response');
        $response2->assertSee('Mailbox 2 Response');
    }

    public function test_can_toggle_read_status_of_message(): void
    {
        $message = EmailMessage::create([
            'mailbox_id' => $this->mailbox1->id,
            'provider_message_id' => 'msg-unread',
            'thread_id' => 'th-unread',
            'direction' => 'incoming',
            'classification' => 'human_reply',
            'from_email' => 'lead@test.com',
            'to_email' => $this->mailbox1->email_address,
            'subject' => 'Interested',
            'is_read' => false,
            'received_at' => now(),
        ]);

        $this->assertFalse($message->is_read);

        // Mark as read
        $response = $this->actingAs($this->user)->post(route('replies.toggle-read', $message));
        $response->assertRedirect();

        $message->refresh();
        $this->assertTrue($message->is_read);
        $this->assertNotNull($message->read_at);

        // Toggle back to unread
        $response2 = $this->actingAs($this->user)->post(route('replies.toggle-read', $message));
        $response2->assertRedirect();

        $message->refresh();
        $this->assertFalse($message->is_read);
        $this->assertNull($message->read_at);
    }

    public function test_can_mark_all_replies_as_read(): void
    {
        EmailMessage::create([
            'mailbox_id' => $this->mailbox1->id,
            'provider_message_id' => 'msg-1',
            'thread_id' => 'th-1',
            'direction' => 'incoming',
            'classification' => 'human_reply',
            'from_email' => 'lead1@test.com',
            'to_email' => $this->mailbox1->email_address,
            'subject' => 'Interested 1',
            'is_read' => false,
            'received_at' => now(),
        ]);

        EmailMessage::create([
            'mailbox_id' => $this->mailbox1->id,
            'provider_message_id' => 'msg-2',
            'thread_id' => 'th-2',
            'direction' => 'incoming',
            'classification' => 'human_reply',
            'from_email' => 'lead2@test.com',
            'to_email' => $this->mailbox1->email_address,
            'subject' => 'Interested 2',
            'is_read' => false,
            'received_at' => now(),
        ]);

        $response = $this->actingAs($this->user)->post(route('replies.mark-all-read'));
        $response->assertRedirect();

        $unreadCount = EmailMessage::where('direction', 'incoming')->where('is_read', false)->count();
        $this->assertEquals(0, $unreadCount);
    }
}
