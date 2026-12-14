<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CallLog;
use App\Models\Contact;
use App\Models\EmailMessage;
use App\Models\Mailbox;
use App\Models\MailboxDailyStat;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $userId = $user->id;
        $today = now()->toDateString();
        $range = in_array((int) $request->get('range', 7), [7, 30], true) ? (int) $request->get('range', 7) : 7;

        // Calling Telemetry - Today (always scoped to logged-in user)
        $todayCalls = CallLog::forUser($userId)->whereDate('started_at', $today)->get();
        $callsTodayCount = $todayCalls->count();
        $connectedCallsTodayCount = $todayCalls->where('duration_seconds', '>', 0)->count();
        $talkTimeTodayMinutes = round($todayCalls->sum('duration_seconds') / 60, 1);
        $interestedCallsTodayCount = $todayCalls->where('disposition', 'interested')->count();

        $startDate = now()->subDays($range - 1)->toDateString();
        $periodCalls = CallLog::forUser($userId)
            ->whereDate('started_at', '>=', $startDate)
            ->get()
            ->groupBy(fn ($c) => ($c->started_at ?? $c->created_at)->toDateString());

        $dailyLabels = [];
        $dailyCallsPlaced = [];
        $dailyCallsConnected = [];

        for ($i = $range - 1; $i >= 0; $i--) {
            $d = now()->subDays($i);
            $dateStr = $d->toDateString();
            $dailyLabels[] = $d->format('M d');

            $dayCalls = $periodCalls->get($dateStr, collect());
            $dailyCallsPlaced[] = $dayCalls->count();
            $dailyCallsConnected[] = $dayCalls->where('duration_seconds', '>', 0)->count();
        }

        $periodTotalCalls = array_sum($dailyCallsPlaced);
        $periodTotalConnected = array_sum($dailyCallsConnected);
        $periodConnectionRate = $periodTotalCalls > 0 ? round(($periodTotalConnected / $periodTotalCalls) * 100, 1) : 0.0;
        $periodTotalTalkTimeMinutes = round(CallLog::forUser($userId)->whereDate('started_at', '>=', $startDate)->sum('duration_seconds') / 60, 1);
        $periodInterestedCalls = CallLog::forUser($userId)->whereDate('started_at', '>=', $startDate)->where('disposition', 'interested')->count();

        $callDispositionsBreakdown = [
            'interested' => CallLog::forUser($userId)->whereDate('started_at', '>=', $startDate)->where('disposition', 'interested')->count(),
            'connected' => CallLog::forUser($userId)->whereDate('started_at', '>=', $startDate)->where('disposition', 'connected')->count(),
            'callback' => CallLog::forUser($userId)->whereDate('started_at', '>=', $startDate)->where('disposition', 'callback')->count(),
            'left_voicemail' => CallLog::forUser($userId)->whereDate('started_at', '>=', $startDate)->where('disposition', 'left_voicemail')->count(),
            'gatekeeper' => CallLog::forUser($userId)->whereDate('started_at', '>=', $startDate)->where('disposition', 'gatekeeper')->count(),
            'no_answer' => CallLog::forUser($userId)->whereDate('started_at', '>=', $startDate)->where('disposition', 'no_answer')->count(),
            'not_interested' => CallLog::forUser($userId)->whereDate('started_at', '>=', $startDate)->where('disposition', 'not_interested')->count(),
            'dnc' => CallLog::forUser($userId)->whereDate('started_at', '>=', $startDate)->where('disposition', 'dnc')->count(),
        ];

        $totalLeadsCount = Contact::visibleTo($user)->count();
        $convertedLeadsCount = Contact::visibleTo($user)->where('lead_status', 'converted')->count();

        // Dedicated Agent Calling & SMS Dashboard
        if (!$user->isAdmin()) {
            $recentCalls = CallLog::forUser($userId)
                ->with('contact')
                ->latest()
                ->take(8)
                ->get();

            $unreadSmsCount = \App\Models\SmsMessage::where('user_id', $userId)
                ->where('direction', 'inbound')
                ->where('is_read', false)
                ->count();

            $assignedPhoneNumber = trim((string) $user->twilio_phone_number);

            return view('dashboard.agent', compact(
                'user',
                'range',
                'dailyLabels',
                'dailyCallsPlaced',
                'dailyCallsConnected',
                'periodTotalCalls',
                'periodTotalConnected',
                'periodConnectionRate',
                'periodTotalTalkTimeMinutes',
                'periodInterestedCalls',
                'callDispositionsBreakdown',
                'callsTodayCount',
                'connectedCallsTodayCount',
                'talkTimeTodayMinutes',
                'interestedCallsTodayCount',
                'totalLeadsCount',
                'convertedLeadsCount',
                'recentCalls',
                'unreadSmsCount',
                'assignedPhoneNumber'
            ));
        }

        // Admin Full Outreach + Team Overview Dashboard
        $todayStats = MailboxDailyStat::whereHas('mailbox', fn ($q) => $q->where('user_id', $userId))
            ->where('date', $today)
            ->get();

        $totalSentToday = $todayStats->sum(fn ($s) => $s->sent_new + $s->sent_followup);
        $totalBouncedToday = $todayStats->sum('bounced');

        $activeMailboxes = Mailbox::where('user_id', $userId)->where('connection_status', 'connected')->get();
        $totalDailyQuota = $activeMailboxes->sum(fn ($m) => $m->effective_daily_limit);
        $remainingQuotaToday = max(0, $totalDailyQuota - $totalSentToday);

        $repliesTodayCount = EmailMessage::whereHas('mailbox', fn ($q) => $q->where('user_id', $userId))
            ->where('classification', 'human_reply')
            ->whereDate('received_at', $today)
            ->count();

        $unreadRepliesCount = EmailMessage::whereHas('mailbox', fn ($q) => $q->where('user_id', $userId))
            ->where('direction', 'incoming')
            ->where('classification', 'human_reply')
            ->where('is_read', false)
            ->count();

        $bounceRate = $totalSentToday > 0 ? round(($totalBouncedToday / $totalSentToday) * 100, 1) : 0.0;

        $periodStats = MailboxDailyStat::whereHas('mailbox', fn ($q) => $q->where('user_id', $userId))
            ->where('date', '>=', $startDate)
            ->get()
            ->groupBy('date');

        $periodReplies = EmailMessage::whereHas('mailbox', fn ($q) => $q->where('user_id', $userId))
            ->where('direction', 'incoming')
            ->where('classification', 'human_reply')
            ->whereDate('received_at', '>=', $startDate)
            ->get()
            ->groupBy(fn ($m) => ($m->received_at ?? $m->created_at)->toDateString());

        $dailySent = [];
        $dailyReplied = [];
        $dailyBounced = [];

        for ($i = $range - 1; $i >= 0; $i--) {
            $d = now()->subDays($i);
            $dateStr = $d->toDateString();
            $dayStats = $periodStats->get($dateStr, collect());
            $dailySent[] = $dayStats->sum(fn ($s) => $s->sent_new + $s->sent_followup);
            $dailyBounced[] = $dayStats->sum('bounced');
            $dailyReplied[] = $periodReplies->get($dateStr, collect())->count();
        }

        $periodTotalSent = array_sum($dailySent);
        $periodTotalReplied = array_sum($dailyReplied);
        $periodReplyRate = $periodTotalSent > 0 ? round(($periodTotalReplied / $periodTotalSent) * 100, 1) : 0.0;

        $campaigns = Campaign::where('user_id', $userId)
            ->withCount(['recipients', 'steps'])
            ->latest()
            ->take(5)
            ->get();

        $mailboxWarnings = Mailbox::where('user_id', $userId)
            ->whereIn('connection_status', ['needs_reauth', 'rate_limited', 'suspended'])
            ->get();

        $killSwitchActive = SystemSetting::isKillSwitchActive();

        $teamMembers = \App\Models\User::where('is_active', true)
            ->withCount([
                'assignedContacts',
                'callLogs as calls_today_count' => fn ($q) => $q->whereDate('started_at', $today),
                'callLogs as interested_today_count' => fn ($q) => $q->whereDate('started_at', $today)->where('disposition', 'interested'),
            ])
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();

        return view('dashboard.index', compact(
            'totalSentToday',
            'remainingQuotaToday',
            'totalDailyQuota',
            'repliesTodayCount',
            'unreadRepliesCount',
            'bounceRate',
            'campaigns',
            'mailboxWarnings',
            'killSwitchActive',
            'activeMailboxes',
            'range',
            'dailyLabels',
            'dailySent',
            'dailyReplied',
            'dailyBounced',
            'dailyCallsPlaced',
            'dailyCallsConnected',
            'periodTotalSent',
            'periodTotalReplied',
            'periodReplyRate',
            'periodTotalCalls',
            'periodTotalConnected',
            'periodConnectionRate',
            'periodTotalTalkTimeMinutes',
            'periodInterestedCalls',
            'callDispositionsBreakdown',
            'callsTodayCount',
            'connectedCallsTodayCount',
            'talkTimeTodayMinutes',
            'interestedCallsTodayCount',
            'totalLeadsCount',
            'convertedLeadsCount',
            'teamMembers'
        ));
    }

    public function toggleKillSwitch(Request $request)
    {
        $currentState = SystemSetting::isKillSwitchActive();
        $newState = !$currentState;

        SystemSetting::set('kill_switch_active', $newState, 'boolean');

        $msg = $newState ? 'EMERGENCY KILL SWITCH ACTIVATED! All sending is halted.' : 'Kill switch deactivated. Normal sending resumed.';
        return back()->with('status', $msg);
    }
}
