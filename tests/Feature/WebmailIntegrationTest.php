<?php

namespace Tests\Feature;

use App\Models\Mailbox;
use App\Models\User;
use App\Services\Mailboxes\MailboxManagerService;
use App\Services\Mailboxes\OutgoingMessage;
use App\Services\Mailboxes\WebmailSmtpAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebmailIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_can_connect_custom_webmail_mailbox(): void
    {
        $response = $this->actingAs($this->user)->post(route('mailboxes.webmail'), [
            'email_address' => 'hello@agencydomain.com',
            'from_name' => 'Agency Outreach',
            'smtp_host' => 'smtp.hostinger.com',
            'smtp_port' => 465,
            'smtp_encryption' => 'ssl',
            'smtp_username' => 'hello@agencydomain.com',
            'smtp_password' => 'secret_password_123',
        ]);

        $response->assertRedirect(route('mailboxes.index'));
        $this->assertDatabaseHas('mailboxes', [
            'email_address' => 'hello@agencydomain.com',
            'provider' => 'webmail',
            'smtp_host' => 'smtp.hostinger.com',
            'smtp_port' => 465,
            'smtp_encryption' => 'ssl',
            'connection_status' => 'connected',
        ]);

        $mailbox = Mailbox::where('email_address', 'hello@agencydomain.com')->first();
        $this->assertEquals('secret_password_123', $mailbox->encrypted_smtp_password);
    }

    public function test_mailbox_manager_routes_to_webmail_adapter_for_webmail_mailboxes(): void
    {
        $mailbox = Mailbox::create([
            'user_id' => $this->user->id,
            'provider' => 'webmail',
            'email_address' => 'contact@agency.com',
            'smtp_host' => 'smtp.example.com',
            'smtp_port' => 587,
            'smtp_encryption' => 'tls',
            'smtp_username' => 'contact@agency.com',
            'encrypted_smtp_password' => 'pass123',
            'connection_status' => 'connected',
        ]);

        $manager = app(MailboxManagerService::class);
        $provider = $manager->getProvider($mailbox);

        $this->assertInstanceOf(WebmailSmtpAdapter::class, $provider);
    }
}
