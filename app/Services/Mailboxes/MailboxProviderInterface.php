<?php

namespace App\Services\Mailboxes;

use App\Models\Mailbox;

interface MailboxProviderInterface
{
    /**
     * Send an outgoing email message using the mailbox's credentials.
     */
    public function send(Mailbox $mailbox, OutgoingMessage $message): SendResult;

    /**
     * Test connection to mailbox.
     */
    public function testConnection(Mailbox $mailbox): array;

    /**
     * Sync replies and incoming messages incrementally.
     */
    public function syncReplies(Mailbox $mailbox, int $maxResults = 20): array;

    /**
     * Look up whether an email with specific RFC Message-ID was sent (used for stale reconciliations).
     */
    public function findSentByMessageId(Mailbox $mailbox, string $rfcMessageId): ?string;
}
