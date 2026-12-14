<?php

namespace Tests\Unit;

use App\Models\Mailbox;
use App\Models\User;
use App\Services\Mailboxes\GmailApiAdapter;
use App\Services\Mailboxes\GoogleOAuthService;
use App\Services\Mailboxes\OutgoingMessage;
use Google\Service\Exception as GoogleException;
use Google\Service\Gmail;
use Google\Service\Gmail\Resource\UsersMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class GmailApiAdapterTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::create([
            'name' => 'Admin',
            'email' => 'admin@agency.com',
            'password' => 'secret123',
        ]);
    }

    public function test_outgoing_message_rfc2822_formatting_and_base64_url_encoding(): void
    {
        $msg = new OutgoingMessage(
            toEmail: 'client@example.com',
            toName: 'Client Name',
            subject: 'Quick question about your tech',
            bodyHtml: '<p>Hello world!</p>',
            bodyText: 'Hello world!',
            rfcMessageId: '<12345.abc@gmail.com>',
            inReplyTo: '<orig.123@gmail.com>',
            references: '<orig.123@gmail.com>',
            threadId: 'thread_xyz',
            headers: [
                'List-Unsubscribe' => '<https://example.com/unsub>',
            ]
        );

        $raw = $msg->toRfc2822Raw('sender@gmail.com', 'My Agency');

        $this->assertStringContainsString('From: My Agency <sender@gmail.com>', $raw);
        $this->assertStringContainsString('To: Client Name <client@example.com>', $raw);
        $this->assertStringContainsString('Message-ID: <12345.abc@gmail.com>', $raw);
        $this->assertStringContainsString('In-Reply-To: <orig.123@gmail.com>', $raw);
        $this->assertStringContainsString('References: <orig.123@gmail.com>', $raw);
        $this->assertStringContainsString('List-Unsubscribe: <https://example.com/unsub>', $raw);

        $encoded = OutgoingMessage::base64UrlEncode($raw);
        $this->assertStringNotContainsString('+', $encoded);
        $this->assertStringNotContainsString('/', $encoded);
        $this->assertStringNotContainsString('=', $encoded);
    }

    public function test_gmail_adapter_handles_rate_limit_gracefully(): void
    {
        $mailbox = Mailbox::create([
            'user_id' => $this->user->id,
            'email_address' => 'sender@gmail.com',
            'connection_status' => 'connected',
        ]);

        $oauthMock = Mockery::mock(GoogleOAuthService::class);
        $oauthMock->shouldReceive('getAuthenticatedClient')
            ->andThrow(new GoogleException('User Rate Limit Exceeded', 429));

        $adapter = new GmailApiAdapter($oauthMock);

        $message = new OutgoingMessage(
            toEmail: 'test@target.com',
            subject: 'Test',
            bodyHtml: 'Body',
            rfcMessageId: '<123@gmail.com>'
        );

        $res = $adapter->send($mailbox, $message);

        $this->assertFalse($res->success);
        $this->assertTrue($res->isRateLimited);
        $this->assertEquals('rate_limited', $mailbox->fresh()->connection_status);
    }

    public function test_gmail_adapter_handles_auth_revocation_gracefully(): void
    {
        $mailbox = Mailbox::create([
            'user_id' => $this->user->id,
            'email_address' => 'sender@gmail.com',
            'connection_status' => 'connected',
        ]);

        $oauthMock = Mockery::mock(GoogleOAuthService::class);
        $oauthMock->shouldReceive('getAuthenticatedClient')
            ->andThrow(new GoogleException('invalid_grant: Token has been expired or revoked.', 401));

        $adapter = new GmailApiAdapter($oauthMock);

        $message = new OutgoingMessage(
            toEmail: 'test@target.com',
            subject: 'Test',
            bodyHtml: 'Body',
            rfcMessageId: '<123@gmail.com>'
        );

        $res = $adapter->send($mailbox, $message);

        $this->assertFalse($res->success);
        $this->assertTrue($res->isAuthError);
        $this->assertEquals('needs_reauth', $mailbox->fresh()->connection_status);
    }
}
