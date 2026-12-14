<?php

namespace App\Services\Mailboxes;

class SendResult
{
    public function __construct(
        public bool $success,
        public ?string $providerMessageId = null,
        public ?string $threadId = null,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
        public bool $isRateLimited = false,
        public bool $isAuthError = false
    ) {}

    public static function successful(string $providerMessageId, ?string $threadId = null): self
    {
        return new self(
            success: true,
            providerMessageId: $providerMessageId,
            threadId: $threadId
        );
    }

    public static function failure(string $errorCode, string $errorMessage, bool $isRateLimited = false, bool $isAuthError = false): self
    {
        return new self(
            success: false,
            errorCode: $errorCode,
            errorMessage: $errorMessage,
            isRateLimited: $isRateLimited,
            isAuthError: $isAuthError
        );
    }
}
