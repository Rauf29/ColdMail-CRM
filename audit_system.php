<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "========================================================\n";
echo "   INSTAREACH PRO - COMPREHENSIVE SYSTEM & CAMPAIGN AUDIT\n";
echo "========================================================\n\n";

// 1. User & Settings
$user = \App\Models\User::first();
echo "[1] USER & AUTH:\n";
echo "  - User: {$user->name} ({$user->email})\n";
echo "  - Role: {$user->role}, Timezone: {$user->timezone}\n\n";

// 2. AI Provider & Settings
echo "[2] AI PROVIDER SETTINGS:\n";
$aiProvider = \App\Models\SystemSetting::get('active_ai_provider', 'gemini');
$geminiKey = \App\Models\SystemSetting::get('gemini_api_key');
$groqKey = \App\Models\SystemSetting::get('groq_api_key');
$groqModel = \App\Models\SystemSetting::get('groq_model', 'openai/gpt-oss-120b');
$openrouterKey = \App\Models\SystemSetting::get('openrouter_api_key');
$openrouterModel = \App\Models\SystemSetting::get('openrouter_model');
$deepseekKey = \App\Models\SystemSetting::get('deepseek_api_key');

echo "  - Active AI Provider: " . strtoupper($aiProvider) . "\n";
echo "  - Groq Configured: " . (!empty($groqKey) ? "YES (Key: " . substr($groqKey, 0, 8) . "..., Model: {$groqModel})" : "NO") . "\n";
echo "  - Gemini Configured: " . (!empty($geminiKey) ? "YES (Key: " . substr($geminiKey, 0, 8) . "...)" : "NO") . "\n";
echo "  - OpenRouter Configured: " . (!empty($openrouterKey) ? "YES (Model: {$openrouterModel})" : "NO") . "\n";
echo "  - DeepSeek Configured: " . (!empty($deepseekKey) ? "YES" : "NO") . "\n\n";

// 3. Mailboxes & Sending Pool
echo "[3] MAILBOXES & WARMUP POOL:\n";
$mailboxes = \App\Models\Mailbox::where('user_id', $user->id)->get();
echo "  - Total Mailboxes: {$mailboxes->count()}\n";
foreach ($mailboxes as $mb) {
    echo "    * {$mb->email} | Active: " . ($mb->is_active ? 'YES' : 'NO') . " | Warmup: " . ($mb->is_warmup_enabled ? 'ON' : 'OFF') . " | Daily Limit: {$mb->daily_limit} | Sent Today: {$mb->sent_today}\n";
    echo "      Type: {$mb->type} | Refresh Token: " . (!empty($mb->refresh_token) ? 'Valid' : 'None') . "\n";
}
echo "\n";

// 4. Contact Lists & Audience
echo "[4] CONTACTS & SEGMENTATION:\n";
$contactCount = \App\Models\Contact::where('user_id', $user->id)->count();
$phoneCount = \App\Models\Contact::where('user_id', $user->id)->whereNotNull('phone')->count();
$emailCount = \App\Models\Contact::where('user_id', $user->id)->where('email', 'not like', '%@coldlead.local')->count();
echo "  - Total Leads: {$contactCount}\n";
echo "  - Leads with Phone (Dialer): {$phoneCount}\n";
echo "  - Leads with Real Email: {$emailCount}\n";
$lists = \App\Models\ContactList::where('user_id', $user->id)->get();
echo "  - Lists Count: {$lists->count()}\n";
foreach ($lists as $l) {
    echo "    * List #{$l->id}: '{$l->name}' ({$l->contacts()->count()} leads)\n";
}
echo "\n";

// 5. Campaigns & AI Personalization
echo "[5] CAMPAIGNS & 1-TO-1 AI PERSONALIZATION STUDIO:\n";
$campaigns = \App\Models\Campaign::where('user_id', $user->id)->with(['mailboxes', 'steps', 'recipients'])->get();
foreach ($campaigns as $camp) {
    echo "  --- CAMPAIGN #{$camp->id}: '{$camp->name}' ---\n";
    echo "  Status: " . strtoupper($camp->status) . "\n";
    echo "  AI Personalized: " . ($camp->is_ai_personalized ? 'YES' : 'NO') . "\n";
    echo "  Schedule Window: {$camp->sending_window_start} to {$camp->sending_window_end} ({$camp->timezone})\n";
    echo "  Sending Days: " . implode(', ', $camp->sending_days ?? []) . "\n";
    echo "  Mailboxes Attached: " . $camp->mailboxes->pluck('email')->implode(', ') . "\n";
    echo "  Sequence Steps: {$camp->steps->count()}\n";
    foreach ($camp->steps as $s) {
        echo "    Step {$s->step_number}: '{$s->subject}' (Delay: {$s->delay_days} days)\n";
    }
    echo "  Recipients In Queue: {$camp->recipients->count()}\n";
    
    $drafts = \App\Models\AiPersonalizedDraft::where('campaign_id', $camp->id)->get();
    echo "  AI Personalization Drafts Total: {$drafts->count()}\n";
    echo "    - Approved to Send: " . $drafts->where('status', 'approved')->count() . "\n";
    echo "    - Ready for Approval (Pending Review): " . $drafts->where('status', 'pending_review')->count() . "\n";
    echo "    - Needs Review (Flagged): " . $drafts->where('status', 'flagged')->count() . "\n";
    echo "    - Rejected: " . $drafts->where('status', 'rejected')->count() . "\n";
    
    // Check recipient progression
    $queued = $camp->recipients->where('status', 'queued')->count();
    $sent = $camp->recipients->where('status', 'sent')->count();
    $completed = $camp->recipients->where('status', 'completed')->count();
    echo "  Recipient Telemetry:\n";
    echo "    Queued: {$queued} | Sent: {$sent} | Completed: {$completed}\n\n";
}

// 6. Cold Calling Dialer Check
echo "[6] USA COLD CALLING POWER DIALER:\n";
$twilioSid = \App\Models\SystemSetting::get('twilio_account_sid');
$twilioAuth = \App\Models\SystemSetting::get('twilio_auth_token');
$twilioCallerId = \App\Models\SystemSetting::get('twilio_caller_id');
$twilioAppSid = \App\Models\SystemSetting::get('twilio_twiml_app_sid');
$isTwilioConfigured = !empty($twilioSid) && !empty($twilioAuth) && !empty($twilioCallerId) && !empty($twilioAppSid);
echo "  - Twilio Voice Configured: " . ($isTwilioConfigured ? "YES (Caller ID: {$twilioCallerId})" : "INCOMPLETE") . "\n";
$callLogsCount = \App\Models\CallLog::count();
echo "  - Call Logs Recorded: {$callLogsCount}\n\n";

// 7. Live AI Test Generation (Groq / Active Provider)
echo "[7] LIVE AI GENERATION TEST (Verifying Active AI Provider Connection):\n";
try {
    $aiService = app(\App\Services\Ai\GeminiPersonalizationService::class);
    $testResult = $aiService->generatePersonalizedEmail(
        "Dr. Harry Rosen",
        "East Avenue Dentistry PLLC",
        "Dentist",
        "https://eastavenuedentistry.com",
        "Missing mobile viewport tag and missing schema markup",
        "Comprehensive Website & Local SEO Audit for Dental Practices",
        "professional yet conversational"
    );
    echo "  - Live Generation Status: SUCCESS!\n";
    echo "  - Subject Line: " . ($testResult['subject'] ?? 'N/A') . "\n";
    echo "  - Body Sample: " . substr($testResult['body'] ?? '', 0, 150) . "...\n";
    echo "  - Flagged: " . (!empty($testResult['is_flagged']) ? 'YES' : 'NO (High Quality)') . "\n";
} catch (\Throwable $e) {
    echo "  - Live Generation Status: FAILED! Error: " . $e->getMessage() . "\n";
}
echo "\n========================================================\n";
