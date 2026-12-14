<?php

namespace App\Services\Mailboxes;

use App\Models\Mailbox;

class MailboxManagerService implements MailboxProviderInterface
{
    public function __construct(
        protected GmailApiAdapter $gmailAdapter,
        protected WebmailSmtpAdapter $webmailAdapter
    ) {}

    public function getProvider(Mailbox $mailbox): MailboxProviderInterface
    {
        return $mailbox->provider === 'webmail' || $mailbox->provider === 'smtp'
            ? $this->webmailAdapter
            : $this->gmailAdapter;
    }

    public function send(Mailbox $mailbox, OutgoingMessage $message): SendResult
    {
        return $this->getProvider($mailbox)->send($mailbox, $message);
    }

    public function testConnection(Mailbox $mailbox): array
    {
        return $this->getProvider($mailbox)->testConnection($mailbox);
    }

    public function syncReplies(Mailbox $mailbox, int $maxResults = 20): array
    {
        return $this->getProvider($mailbox)->syncReplies($mailbox, $maxResults);
    }

    public function findSentByMessageId(Mailbox $mailbox, string $rfcMessageId): ?string
    {
        return $this->getProvider($mailbox)->findSentByMessageId($mailbox, $rfcMessageId);
    }
}
