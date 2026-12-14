<?php

namespace App\Services\Mailboxes;

class OutgoingMessage
{
    public function __construct(
        public string $toEmail,
        public string $toName = '',
        public string $subject = '',
        public string $bodyHtml = '',
        public string $bodyText = '',
        public string $rfcMessageId = '',
        public ?string $inReplyTo = null,
        public ?string $references = null,
        public ?string $threadId = null,
        public array $headers = []
    ) {}

    /**
     * Build standard RFC 2822 raw email string suitable for Gmail API (base64url encoded).
     */
    public function toRfc2822Raw(string $fromEmail, string $fromName = ''): string
    {
        $headers = [];
        $fromFormatted = $fromName ? "{$fromName} <{$fromEmail}>" : $fromEmail;
        $toFormatted = $this->toName ? "{$this->toName} <{$this->toEmail}>" : $this->toEmail;

        $headers[] = "From: {$fromFormatted}";
        $headers[] = "To: {$toFormatted}";
        $headers[] = "Subject: =?UTF-8?B?" . base64_encode($this->subject) . "?=";
        $headers[] = "Date: " . date('r');
        $headers[] = "Message-ID: {$this->rfcMessageId}";

        if ($this->inReplyTo) {
            $headers[] = "In-Reply-To: {$this->inReplyTo}";
        }

        if ($this->references) {
            $headers[] = "References: {$this->references}";
        }

        // Add custom headers (e.g. List-Unsubscribe)
        foreach ($this->headers as $headerKey => $headerValue) {
            $headers[] = "{$headerKey}: {$headerValue}";
        }

        $headers[] = "MIME-Version: 1.0";
        $boundary = "bnd_" . md5(uniqid((string) time(), true));
        $headers[] = "Content-Type: multipart/alternative; boundary=\"{$boundary}\"";

        $body = [];
        $body[] = implode("\r\n", $headers);
        $body[] = "";
        $body[] = "--{$boundary}";
        $body[] = "Content-Type: text/plain; charset=UTF-8";
        $body[] = "Content-Transfer-Encoding: base64";
        $body[] = "";
        $body[] = chunk_split(base64_encode($this->bodyText ?: strip_tags($this->bodyHtml)));
        $body[] = "--{$boundary}";
        $body[] = "Content-Type: text/html; charset=UTF-8";
        $body[] = "Content-Transfer-Encoding: base64";
        $body[] = "";
        $body[] = chunk_split(base64_encode($this->bodyHtml));
        $body[] = "--{$boundary}--";

        return implode("\r\n", $body);
    }

    /**
     * Helper to encode RFC 2822 raw string to base64url for Gmail API.
     */
    public static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
