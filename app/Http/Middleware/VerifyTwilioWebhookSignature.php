<?php

namespace App\Http\Middleware;

use App\Services\Calling\TwilioVoiceService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTwilioWebhookSignature
{
    public function __construct(
        protected TwilioVoiceService $twilioService
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Allow in testing / local environment if signature is not passed and verification is not forced
        if ((app()->environment('local', 'testing') || config('services.twilio.disable_webhook_verify', false)) && !$request->hasHeader('X-Twilio-Signature')) {
            return $next($request);
        }

        $signature = $request->header('X-Twilio-Signature');
        $authToken = $this->twilioService->getAuthToken();

        // If credentials are not yet configured on this installation, reject in production
        if (empty($authToken)) {
            if (app()->environment('production')) {
                abort(403, 'Twilio credentials not configured on this server.');
            }
            return $next($request);
        }

        if (empty($signature)) {
            abort(403, 'Missing Twilio Signature header (X-Twilio-Signature).');
        }

        $fullUrl = $request->fullUrl();
        $postData = $request->post();

        if (!$this->twilioService->validateSignature($fullUrl, $postData, $signature)) {
            abort(403, 'Invalid Twilio Webhook Signature.');
        }

        return $next($request);
    }
}
