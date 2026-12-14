<?php

namespace App\Services\Mailboxes;

use App\Models\Mailbox;
use Google\Client as GoogleClient;
use Google\Service\Gmail;
use Google\Service\Oauth2;
use Illuminate\Support\Facades\Log;

class GoogleOAuthService
{
    protected string $clientId;
    protected string $clientSecret;
    protected string $redirectUri;

    public function __construct()
    {
        $this->clientId = (string) (config('services.google.client_id') ?? env('GOOGLE_CLIENT_ID') ?? '');
        $this->clientSecret = (string) (config('services.google.client_secret') ?? env('GOOGLE_CLIENT_SECRET') ?? '');
        $this->redirectUri = (string) (config('services.google.redirect_uri') ?? env('GOOGLE_REDIRECT_URI') ?? '');
    }

    /**
     * Create configured GoogleClient instance.
     */
    public function createClient(): GoogleClient
    {
        $client = new GoogleClient();
        $client->setClientId($this->clientId);
        $client->setClientSecret($this->clientSecret);
        $client->setRedirectUri($this->redirectUri);
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->setIncludeGrantedScopes(true);

        $client->addScope([
            Gmail::GMAIL_SEND,
            Gmail::GMAIL_MODIFY,
            'https://www.googleapis.com/auth/userinfo.email',
        ]);

        return $client;
    }

    /**
     * Generate Auth URL for user to connect Gmail account.
     */
    public function getAuthUrl(?string $state = null): string
    {
        $client = $this->createClient();
        if ($state) {
            $client->setState($state);
        }
        return $client->createAuthUrl();
    }

    /**
     * Exchange OAuth callback authorization code for access and refresh tokens.
     */
    public function exchangeCode(string $code): array
    {
        $client = $this->createClient();
        $token = $client->fetchAccessTokenWithAuthCode($code);

        if (isset($token['error'])) {
            throw new \Exception("Google OAuth token error: " . ($token['error_description'] ?? $token['error']));
        }

        $oauth2 = new Oauth2($client);
        $userInfo = $oauth2->userinfo->get();

        return [
            'email' => $userInfo->email,
            'access_token' => $token['access_token'] ?? null,
            'refresh_token' => $token['refresh_token'] ?? null,
            'expires_in' => $token['expires_in'] ?? 3600,
        ];
    }

    /**
     * Configure an authenticated GoogleClient for a specific Mailbox.
     * Automatically handles token refresh if expired.
     */
    public function getAuthenticatedClient(Mailbox $mailbox): GoogleClient
    {
        $client = $this->createClient();

        $tokenData = [
            'access_token' => $mailbox->encrypted_access_token,
            'refresh_token' => $mailbox->encrypted_refresh_token,
            'expires_in' => 3600,
            'created' => $mailbox->token_expires_at ? $mailbox->token_expires_at->timestamp - 3600 : time() - 3600,
        ];

        $client->setAccessToken($tokenData);

        // Check if token is expired or expires in next 60 seconds
        if ($client->isAccessTokenExpired() && $mailbox->encrypted_refresh_token) {
            try {
                $refreshed = $client->fetchAccessTokenWithRefreshToken($mailbox->encrypted_refresh_token);
                if (isset($refreshed['access_token'])) {
                    $mailbox->update([
                        'encrypted_access_token' => $refreshed['access_token'],
                        'token_expires_at' => now()->addSeconds($refreshed['expires_in'] ?? 3600),
                        'connection_status' => 'connected',
                    ]);
                }
            } catch (\Throwable $e) {
                Log::error("Failed to refresh token for mailbox {$mailbox->email_address}: " . $e->getMessage());
                $mailbox->update([
                    'connection_status' => 'needs_reauth',
                    'paused_reason' => 'Refresh token expired or revoked',
                ]);
                throw $e;
            }
        }

        return $client;
    }
}
