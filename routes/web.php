<?php

use App\Http\Controllers\AiController;
use App\Http\Controllers\AiPersonalizationController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DialerController;
use App\Http\Controllers\MailboxController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\PublicUnsubscribeController;
use App\Http\Controllers\RepliesController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SmsInboxController;
use App\Http\Controllers\SuppressionController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

// Public routes
Route::get('/', [PublicPageController::class, 'home'])->name('home');
Route::get('/privacy-policy', [PublicPageController::class, 'privacy'])->name('privacy');
Route::get('/terms', [PublicPageController::class, 'terms'])->name('terms');
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::match(['get', 'post'], '/unsubscribe/{token}', [PublicUnsubscribeController::class, 'unsubscribe'])
    ->middleware('throttle:30,1')
    ->name('unsubscribe');

// Twilio Voice & SMS Public Webhooks with Timing-Safe HMAC-SHA1 Signature Verification
Route::middleware(\App\Http\Middleware\VerifyTwilioWebhookSignature::class)->group(function () {
    Route::post('/dialer/voice/outgoing', [DialerController::class, 'outgoingVoice'])->name('dialer.outgoing-voice');
    Route::post('/dialer/voice/incoming', [DialerController::class, 'incomingVoice'])->name('dialer.incoming-voice');
    Route::post('/dialer/voice/status', [DialerController::class, 'callStatus'])->name('dialer.call-status');
    Route::post('/webhooks/twilio/sms', [SmsInboxController::class, 'webhookIncoming'])->name('webhooks.twilio.sms');
});

// Protected application routes (All authenticated & active users: Admin & Agents)
Route::middleware(['auth', \App\Http\Middleware\EnsureUserIsActive::class])->group(function () {
    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Contacts & CSV (Scoped to user; Admin sees team + can assign)
    Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
    Route::get('/contacts/export', [ContactController::class, 'export'])->name('contacts.export');
    Route::post('/contacts/import', [ContactController::class, 'import'])->name('contacts.import');
    Route::post('/contacts/paste', [ContactController::class, 'paste'])->name('contacts.paste');
    Route::post('/contacts/bulk', [ContactController::class, 'bulkAction'])->name('contacts.bulk');
    Route::get('/contacts/{contact}', [ContactController::class, 'show'])->name('contacts.show');
    Route::post('/contacts/{contact}/timeline-meta', [ContactController::class, 'updateTimelineMeta'])->name('contacts.timeline-meta');
    Route::post('/contacts/lists', [ContactController::class, 'createList'])->name('contacts.lists.create');
    Route::put('/contacts/lists/{list}', [ContactController::class, 'updateList'])->name('contacts.lists.update');
    Route::post('/contacts/lists/{list}/clear', [ContactController::class, 'clearList'])->name('contacts.lists.clear');
    Route::post('/contacts/lists/{list}/delete-contacts', [ContactController::class, 'deleteListContacts'])->name('contacts.lists.delete-contacts');
    Route::delete('/contacts/lists/{list}', [ContactController::class, 'destroyList'])->name('contacts.lists.destroy');
    Route::put('/contacts/{contact}', [ContactController::class, 'updateContact'])->name('contacts.update');
    Route::delete('/contacts/{contact}', [ContactController::class, 'destroyContact'])->name('contacts.destroy');
    Route::post('/contacts/{contact}/audit-website', [AiPersonalizationController::class, 'auditContact'])->name('contacts.audit-website');

    // USA Cold Calling & Power Dialer (Available to both Admin & Agents)
    Route::get('/dialer', [DialerController::class, 'index'])->name('dialer.index');
    Route::get('/dialer/token', [DialerController::class, 'getToken'])->name('dialer.token');
    Route::post('/dialer/contacts/{contact}/disposition', [DialerController::class, 'saveDisposition'])->name('dialer.disposition');
    Route::post('/dialer/contacts/{contact}/skip', [DialerController::class, 'skipContact'])->name('dialer.skip');
    Route::get('/dialer/logs', [DialerController::class, 'logs'])->name('dialer.logs');
    Route::post('/dialer/logs/sync', [DialerController::class, 'syncLogs'])->name('dialer.logs.sync');
    Route::post('/dialer/direct-call', [DialerController::class, 'directCall'])->name('dialer.direct-call');
    Route::post('/dialer/manual-log', [DialerController::class, 'saveManualLog'])->name('dialer.manual-log');
    Route::post('/dialer/send-sms', [DialerController::class, 'sendQuickSms'])->name('dialer.send-sms');
    Route::get('/dialer/call-status/{callSid}', [DialerController::class, 'getCallLiveStatus'])->name('dialer.call-live-status');
    Route::post('/dialer/hangup-call', [DialerController::class, 'endLiveCall'])->name('dialer.end-call');

    // 2-Way SMS Inbox & Prospect Live Chat
    Route::get('/sms', [SmsInboxController::class, 'index'])->name('sms.index');
    Route::post('/sms/reply', [SmsInboxController::class, 'sendReply'])->name('sms.reply');

    // Admin-Only Routes (Email Campaigns, Mailboxes, Replies, AI Settings, Twilio Master, Users)
    Route::middleware(\App\Http\Middleware\EnsureUserIsAdmin::class)->group(function () {
        Route::post('/dashboard/kill-switch', [DashboardController::class, 'toggleKillSwitch'])->name('dashboard.kill-switch');

        // Team / User Management & Multi-Number Twilio Assignment
        Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
        Route::post('/users', [UserManagementController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserManagementController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/toggle-active', [UserManagementController::class, 'toggleActive'])->name('users.toggle-active');
        Route::post('/users/sync-twilio-numbers', [UserManagementController::class, 'syncTwilioNumbers'])->name('users.sync-twilio-numbers');
        Route::post('/contacts/lists/{list}/assign', [ContactController::class, 'assignListToAgent'])->name('contacts.assign-list');

        // Mailboxes & Google OAuth & Webmail
        Route::get('/mailboxes', [MailboxController::class, 'index'])->name('mailboxes.index');
        Route::post('/mailboxes/webmail', [MailboxController::class, 'storeWebmail'])->name('mailboxes.webmail');
        Route::get('/oauth/google/redirect', [MailboxController::class, 'connect'])->name('mailboxes.connect');
        Route::get('/oauth/google/callback', [MailboxController::class, 'callback'])->name('mailboxes.callback');
        Route::post('/mailboxes/{mailbox}/toggle-pause', [MailboxController::class, 'togglePause'])->name('mailboxes.toggle-pause');
        Route::post('/mailboxes/{mailbox}/custom-cap', [MailboxController::class, 'updateCustomCap'])->name('mailboxes.custom-cap');
        Route::post('/mailboxes/{mailbox}/signature', [MailboxController::class, 'updateSignature'])->name('mailboxes.signature');
        Route::post('/mailboxes/{mailbox}/test', [MailboxController::class, 'testConnection'])->name('mailboxes.test');
        Route::post('/mailboxes/{mailbox}/check-dns', [MailboxController::class, 'checkDns'])->name('mailboxes.check-dns');
        Route::delete('/mailboxes/{mailbox}', [MailboxController::class, 'destroy'])->name('mailboxes.destroy');

        // Campaigns
        Route::get('/campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
        Route::get('/campaigns/create', [CampaignController::class, 'create'])->name('campaigns.create');
        Route::post('/campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
        Route::post('/campaigns/test-send', [CampaignController::class, 'sendTest'])->name('campaigns.test-send');
        Route::post('/campaigns/check-deliverability', [CampaignController::class, 'checkDeliverability'])->name('campaigns.check-deliverability');
        Route::get('/campaigns/{campaign}', [CampaignController::class, 'show'])->name('campaigns.show');
        Route::get('/campaigns/{campaign}/edit', [CampaignController::class, 'edit'])->name('campaigns.edit');
        Route::put('/campaigns/{campaign}', [CampaignController::class, 'update'])->name('campaigns.update');
        Route::delete('/campaigns/{campaign}', [CampaignController::class, 'destroy'])->name('campaigns.destroy');
        Route::post('/campaigns/{campaign}/toggle', [CampaignController::class, 'toggleStatus'])->name('campaigns.toggle');
        Route::post('/campaigns/{campaign}/enroll', [CampaignController::class, 'enrollList'])->name('campaigns.enroll');
        Route::post('/campaigns/{campaign}/duplicate', [CampaignController::class, 'duplicate'])->name('campaigns.duplicate');

        // Central Replies Feed (Unified Inbox)
        Route::get('/replies', [RepliesController::class, 'index'])->name('replies.index');
        Route::post('/replies/mark-all-read', [RepliesController::class, 'markAllRead'])->name('replies.mark-all-read');
        Route::post('/replies/{emailMessage}/toggle-read', [RepliesController::class, 'toggleRead'])->name('replies.toggle-read');
        Route::post('/replies/{emailMessage}/reply', [RepliesController::class, 'reply'])->name('replies.reply');
        Route::post('/replies/{emailMessage}/stage', [RepliesController::class, 'updateLeadStage'])->name('replies.stage');

        // Templates Library & Analytics
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/templates', [TemplateController::class, 'index'])->name('templates.index');
        Route::post('/templates', [TemplateController::class, 'store'])->name('templates.store');
        Route::delete('/templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');

        // AI Assistant & 1-to-1 AI Personalization Engine
        Route::post('/ai/generate-sequence', [AiController::class, 'generateSequence'])->name('ai.generate-sequence');
        Route::post('/ai/suggest-reply', [AiController::class, 'suggestReply'])->name('ai.suggest-reply');
        Route::get('/campaigns/{campaign}/ai-personalization/status', [AiPersonalizationController::class, 'getAiStatus'])->name('campaigns.ai.status');
        Route::post('/campaigns/{campaign}/ai-personalization/generate', [AiPersonalizationController::class, 'generateCampaignDrafts'])->name('campaigns.ai.generate');
        Route::post('/campaigns/{campaign}/ai-personalization/regenerate-flagged', [AiPersonalizationController::class, 'regenerateFlagged'])->name('campaigns.ai.regenerate-flagged');
        Route::post('/campaigns/{campaign}/ai-personalization/approve-all', [AiPersonalizationController::class, 'approveAll'])->name('campaigns.ai.approve-all');
        Route::post('/ai-personalization/drafts/{draft}/approve', [AiPersonalizationController::class, 'approveDraft'])->name('campaigns.ai.approve-draft');
        Route::post('/ai-personalization/drafts/{draft}/reject', [AiPersonalizationController::class, 'rejectDraft'])->name('campaigns.ai.reject-draft');
        Route::post('/ai-personalization/drafts/{draft}/regenerate', [AiPersonalizationController::class, 'regenerateDraft'])->name('campaigns.ai.regenerate-draft');
        Route::put('/ai-personalization/drafts/{draft}', [AiPersonalizationController::class, 'updateDraft'])->name('campaigns.ai.update-draft');
        Route::post('/contacts/{contact}/find-competitor', [AiPersonalizationController::class, 'findCompetitor'])->name('contacts.find-competitor');

        // Suppressions
        Route::get('/suppressions', [SuppressionController::class, 'index'])->name('suppressions.index');
        Route::post('/suppressions', [SuppressionController::class, 'store'])->name('suppressions.store');
        Route::delete('/suppressions/{suppression}', [SuppressionController::class, 'destroy'])->name('suppressions.destroy');

        // Settings, Alerts & Twilio Master Configuration
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::get('/settings/openrouter-models', [SettingsController::class, 'getOpenRouterFreeModels'])->name('settings.openrouter-models');
        Route::post('/settings/test-notification', [SettingsController::class, 'testNotification'])->name('settings.test-notification');
        Route::post('/settings/test-ai', [SettingsController::class, 'testGemini'])->name('settings.test-ai');
        Route::post('/settings/test-gemini', [SettingsController::class, 'testGemini'])->name('settings.test-gemini');
        Route::post('/system/clear-cache', [SettingsController::class, 'clearCache'])->name('system.clear-cache');
        Route::post('/dialer/settings', [DialerController::class, 'updateSettings'])->name('dialer.settings');
        Route::post('/dialer/settings/autoprovision', [DialerController::class, 'autoProvision'])->name('dialer.settings.autoprovision');
        Route::get('/dialer/test-connection', [DialerController::class, 'testConnection'])->name('dialer.test-connection');
    });
});
