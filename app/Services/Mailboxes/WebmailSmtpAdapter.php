<?php

namespace App\Services\Mailboxes;

use App\Models\Mailbox;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransportFactory;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class WebmailSmtpAdapter implements MailboxProviderInterface
{
    /**
     * Send an outgoing email message using the mailbox's custom SMTP configuration.
     */
    public function send(Mailbox $mailbox, OutgoingMessage $message): SendResult
    {
        try {
            $transport = $this->buildSmtpTransport($mailbox);

            $email = (new Email())
                ->from(new Address($mailbox->email_address, $mailbox->from_name ?: $mailbox->email_address))
                ->to(new Address($message->toEmail, $message->toName ?: $message->toEmail))
                ->subject($message->subject)
                ->html($message->bodyHtml);

            if ($message->rfcMessageId) {
                $email->getHeaders()->addIdHeader('Message-ID', trim($message->rfcMessageId, '<>'));
            }

            if ($message->inReplyTo) {
                $email->getHeaders()->addIdHeader('In-Reply-To', trim($message->inReplyTo, '<>'));
            }

            if ($message->references) {
                $email->getHeaders()->addIdHeader('References', trim($message->references, '<>'));
            }

            foreach ($message->headers as $name => $value) {
                $email->getHeaders()->addTextHeader($name, $value);
            }

            $transport->send($email);

            return SendResult::successful(
                providerMessageId: $message->rfcMessageId ?: ('webmail_' . uniqid()),
                threadId: $message->inReplyTo ? md5($message->inReplyTo) : null
            );
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            $lower = strtolower($msg);
            $code = (string) ($e->getCode() ?: 'SMTP_ERROR');
            $isAuth = in_array($code, ['535', '534', '530'], true)
                || preg_match('/\b(535|534|530)\b/', $msg) === 1
                || str_contains($lower, 'authentication failed')
                || str_contains($lower, 'invalid credentials');
            $isRate = $code === '429'
                || preg_match('/\b(429|421)\b/', $msg) === 1
                || str_contains($lower, 'too many')
                || str_contains($lower, 'rate limit exceeded');

            return SendResult::failure(
                errorCode: $code,
                errorMessage: $msg,
                isRateLimited: $isRate,
                isAuthError: $isAuth
            );
        }
    }

    /**
     * Test connection to SMTP server and optional IMAP server.
     */
    public function testConnection(Mailbox $mailbox): array
    {
        try {
            $transport = $this->buildSmtpTransport($mailbox);
            $transport->start();
            $transport->stop();

            return [
                'success' => true,
                'email' => $mailbox->email_address,
                'provider' => 'webmail',
                'messages_total' => 0,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => 'SMTP Connection failed: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Sync incoming replies and bounces from Webmail IMAP INBOX when configured.
     */
    public function syncReplies(Mailbox $mailbox, int $maxResults = 20): array
    {
        if (empty($mailbox->imap_host)) {
            return ['success' => false, 'error' => 'IMAP host not configured for webmail reply sync.'];
        }

        if (!function_exists('imap_open')) {
            return ['success' => false, 'error' => 'PHP imap extension is not installed on this server; webmail reply sync unavailable.'];
        }

        $inbox = $this->openImapStream($mailbox, 'INBOX');
        if (!$inbox) {
            return ['success' => false, 'error' => 'IMAP connection failed: ' . (imap_last_error() ?: 'Unknown error')];
        }

        try {
            $since = date('d-M-Y', strtotime('-2 days'));
            $uids = @imap_search($inbox, "SINCE \"{$since}\"") ?: [];
            rsort($uids);
            $uids = array_slice($uids, 0, $maxResults);

            $messages = [];
            foreach ($uids as $msgNum) {
                $header = @imap_headerinfo($inbox, $msgNum);
                $rawHeaders = @imap_fetchheader($inbox, $msgNum) ?: '';
                if (!$header) {
                    continue;
                }

                $fromObj = $header->from[0] ?? null;
                $fromEmail = $fromObj ? ($fromObj->mailbox . '@' . $fromObj->host) : '';
                if (strtolower($fromEmail) === strtolower($mailbox->email_address)) {
                    continue;
                }

                $fromName = isset($fromObj->personal) ? imap_utf8($fromObj->personal) : '';
                $subject = isset($header->subject) ? imap_utf8($header->subject) : '';
                $msgId = isset($header->message_id) ? trim($header->message_id) : ('imap_' . $msgNum);
                $inReplyTo = isset($header->in_reply_to) ? trim($header->in_reply_to) : null;

                $body = @imap_fetchbody($inbox, $msgNum, '1') ?: '';
                $snippet = mb_substr(trim(strip_tags(quoted_printable_decode($body))), 0, 300);

                $messages[] = [
                    'provider_message_id' => $msgId,
                    'thread_id' => $inReplyTo ? md5($inReplyTo) : md5($msgId),
                    'rfc_message_id' => $msgId,
                    'in_reply_to' => $inReplyTo,
                    'from' => $fromName ? "{$fromName} <{$fromEmail}>" : $fromEmail,
                    'subject' => $subject,
                    'snippet' => $snippet,
                ];
            }

            $mailbox->update(['last_synced_at' => now()]);
            return ['success' => true, 'messages' => $messages];
        } finally {
            @imap_close($inbox);
        }
    }

    /**
     * Check IMAP Sent folder for an existing RFC Message-ID to prevent duplicate sends.
     */
    public function findSentByMessageId(Mailbox $mailbox, string $rfcMessageId): ?string
    {
        if (empty($mailbox->imap_host) || !function_exists('imap_open')) {
            return null;
        }

        $cleanId = trim($rfcMessageId, '<>');
        foreach (['Sent', 'INBOX.Sent', '[Gmail]/Sent Mail'] as $folder) {
            $stream = $this->openImapStream($mailbox, $folder);
            if (!$stream) {
                continue;
            }
            try {
                $found = @imap_search($stream, 'HEADER Message-ID "' . $cleanId . '"');
                if (!empty($found)) {
                    return $rfcMessageId;
                }
            } finally {
                @imap_close($stream);
            }
        }

        return null;
    }

    protected function openImapStream(Mailbox $mailbox, string $folder)
    {
        $host = $mailbox->imap_host;
        $port = $mailbox->imap_port ?: 993;
        $enc = $mailbox->imap_encryption ?: 'ssl';
        $flags = $enc === 'ssl' ? '/imap/ssl' : ($enc === 'tls' ? '/imap/tls' : '/imap/notls');
        $mailboxStr = "{{$host}:{$port}{$flags}}{$folder}";
        $user = $mailbox->imap_username ?: $mailbox->email_address;
        $pass = $mailbox->encrypted_imap_password ?: $mailbox->encrypted_smtp_password;

        return @imap_open($mailboxStr, $user, $pass, 0, 1);
    }

    /**
     * Build Symfony SMTP Transport from Mailbox settings.
     */
    protected function buildSmtpTransport(Mailbox $mailbox)
    {
        $scheme = ($mailbox->smtp_encryption === 'ssl' || $mailbox->smtp_port == 465) ? 'smtps' : 'smtp';
        $host = $mailbox->smtp_host ?: 'localhost';
        $port = $mailbox->smtp_port ?: ($scheme === 'smtps' ? 465 : 587);
        $user = $mailbox->smtp_username ?: $mailbox->email_address;
        $password = $mailbox->encrypted_smtp_password;

        $dsn = new Dsn($scheme, $host, $user, $password, $port);
        $factory = new EsmtpTransportFactory();

        return $factory->create($dsn);
    }
}
