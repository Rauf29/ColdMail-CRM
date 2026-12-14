<?php

namespace App\Services\Mailboxes;

use App\Models\Mailbox;
use Google\Service\Gmail;
use Google\Service\Gmail\Message as GmailMessage;
use Illuminate\Support\Facades\Log;

class GmailApiAdapter implements MailboxProviderInterface
{
    public function __construct(
        protected GoogleOAuthService $oauthService
    ) {}

    /**
     * Send email via Gmail API.
     */
    public function send(Mailbox $mailbox, OutgoingMessage $message): SendResult
    {
        try {
            $client = $this->oauthService->getAuthenticatedClient($mailbox);
            $service = new Gmail($client);

            $rawRfc = $message->toRfc2822Raw($mailbox->email_address);
            $base64UrlRaw = OutgoingMessage::base64UrlEncode($rawRfc);

            $gmailMessage = new GmailMessage();
            $gmailMessage->setRaw($base64UrlRaw);

            // If this is a follow-up in an existing thread, link threadId
            if ($message->threadId) {
                $gmailMessage->setThreadId($message->threadId);
            }

            $sentMessage = null;
            $maxAttempts = 3;
            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                try {
                    $sentMessage = $service->users_messages->send('me', $gmailMessage);
                    break;
                } catch (\Google\Service\Exception $ge) {
                    $gCode = (int) $ge->getCode();
                    if (in_array($gCode, [429, 503], true) && $attempt < $maxAttempts) {
                        if (!app()->runningUnitTests()) {
                            sleep($attempt * 2); // Exponential backoff: 2s, 4s
                        }
                        continue;
                    }
                    throw $ge;
                }
            }

            return SendResult::successful(
                providerMessageId: $sentMessage->getId(),
                threadId: $sentMessage->getThreadId()
            );
        } catch (\Google\Service\Exception $e) {
            $code = (int) $e->getCode();
            $msg = $e->getMessage();
            Log::error("Gmail API exception on send for {$mailbox->email_address}: [{$code}] {$msg}");

            $isRateLimited = in_array($code, [429, 503]) || str_contains(strtolower($msg), 'user rate limit exceeded');
            $isAuthError = in_array($code, [401, 403]) && (str_contains(strtolower($msg), 'token') || str_contains(strtolower($msg), 'invalid_grant'));

            if ($isAuthError) {
                $mailbox->update([
                    'connection_status' => 'needs_reauth',
                    'paused_reason' => 'Google authorization error: ' . substr($msg, 0, 100),
                ]);
            } elseif ($isRateLimited) {
                $mailbox->update([
                    'connection_status' => 'rate_limited',
                    'paused_reason' => 'Daily sending quota or user rate limit hit.',
                ]);
            }

            return SendResult::failure(
                errorCode: (string) $code,
                errorMessage: $msg,
                isRateLimited: $isRateLimited,
                isAuthError: $isAuthError
            );
        } catch (\Throwable $e) {
            Log::error("Unexpected error on send for {$mailbox->email_address}: " . $e->getMessage());
            return SendResult::failure(
                errorCode: 'UNEXPECTED_ERROR',
                errorMessage: $e->getMessage()
            );
        }
    }

    /**
     * Test connection to mailbox.
     */
    public function testConnection(Mailbox $mailbox): array
    {
        try {
            $client = $this->oauthService->getAuthenticatedClient($mailbox);
            $service = new Gmail($client);
            $profile = $service->users->getProfile('me');

            $mailbox->update([
                'connection_status' => 'connected',
                'paused_reason' => null,
            ]);

            return [
                'success' => true,
                'email' => $profile->getEmailAddress(),
                'messages_total' => $profile->getMessagesTotal(),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Look up whether an email with specific RFC Message-ID was sent.
     * Prevents duplicate sends when background jobs are killed at Hostinger's 2-minute mark.
     */
    public function findSentByMessageId(Mailbox $mailbox, string $rfcMessageId): ?string
    {
        try {
            $client = $this->oauthService->getAuthenticatedClient($mailbox);
            $service = new Gmail($client);

            // Clean message id for search query: e.g. "rfc822msgid:123@domain.com"
            $cleanId = trim($rfcMessageId, '<>');
            $query = "rfc822msgid:\"{$cleanId}\"";

            $res = $service->users_messages->listUsersMessages('me', [
                'q' => $query,
                'maxResults' => 1,
            ]);

            $messages = $res->getMessages();
            if (!empty($messages)) {
                return $messages[0]->getId();
            }

            return null;
        } catch (\Throwable $e) {
            Log::warning("findSentByMessageId check failed for {$rfcMessageId}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Incremental sync of incoming messages/replies.
     */
    public function syncReplies(Mailbox $mailbox, int $maxResults = 20): array
    {
        try {
            $client = $this->oauthService->getAuthenticatedClient($mailbox);
            $service = new Gmail($client);

            $params = [
                'maxResults' => $maxResults,
                'q' => 'label:INBOX',
            ];

            $res = $service->users_messages->listUsersMessages('me', $params);
            $messages = $res->getMessages() ?? [];

            $parsed = [];
            foreach ($messages as $msg) {
                $detail = $service->users_messages->get('me', $msg->getId(), ['format' => 'metadata']);
                $headers = $detail->getPayload()->getHeaders();

                $from = '';
                $subject = '';
                $inReplyTo = '';
                $rfcId = '';

                foreach ($headers as $h) {
                    $name = strtolower($h->getName());
                    if ($name === 'from') $from = $h->getValue();
                    if ($name === 'subject') $subject = $h->getValue();
                    if ($name === 'in-reply-to') $inReplyTo = $h->getValue();
                    if ($name === 'message-id') $rfcId = $h->getValue();
                }

                $parsed[] = [
                    'provider_message_id' => $msg->getId(),
                    'thread_id' => $msg->getThreadId(),
                    'from' => $from,
                    'subject' => html_entity_decode($subject, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'in_reply_to' => $inReplyTo,
                    'rfc_message_id' => $rfcId,
                    'snippet' => html_entity_decode($detail->getSnippet() ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                ];
            }

            $mailbox->update(['last_synced_at' => now()]);

            return [
                'success' => true,
                'count' => count($parsed),
                'messages' => $parsed,
            ];
        } catch (\Throwable $e) {
            Log::error("syncReplies failed for {$mailbox->email_address}: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}
