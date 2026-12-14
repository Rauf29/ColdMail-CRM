<?php

namespace App\Http\Controllers;

use App\Models\CampaignStep;
use App\Models\ContactList;
use App\Models\EmailSend;
use App\Models\Mailbox;
use Illuminate\Support\Facades\Auth;

class AnalyticsController extends Controller
{
    public function index()
    {
        $userId = Auth::id();

        // 1. Step-wise Reply Rate
        $stepStats = [];
        $steps = CampaignStep::whereHas('campaign', fn ($q) => $q->where('user_id', $userId))
            ->select('step_number')
            ->distinct()
            ->orderBy('step_number')
            ->pluck('step_number');

        foreach ($steps as $stepNum) {
            $sent = EmailSend::whereHas('campaignStep', function ($q) use ($userId, $stepNum) {
                $q->where('step_number', $stepNum)
                    ->whereHas('campaign', fn ($cq) => $cq->where('user_id', $userId));
            })->where('status', 'sent')->count();

            $replied = EmailSend::whereHas('campaignStep', function ($q) use ($userId, $stepNum) {
                $q->where('step_number', $stepNum)
                    ->whereHas('campaign', fn ($cq) => $cq->where('user_id', $userId));
            })->where('status', 'sent')
                ->whereHas('campaignRecipient', fn ($rq) => $rq->where('status', 'replied'))
                ->count();

            $stepStats[] = [
                'step_number' => $stepNum,
                'sent' => $sent,
                'replied' => $replied,
                'rate' => $sent > 0 ? round(($replied / $sent) * 100, 1) : 0.0,
            ];
        }

        // 2. Mailbox-wise Bounce & Health
        $mailboxes = Mailbox::where('user_id', $userId)->with('dailyStats')->get()->map(function (Mailbox $m) {
            $sent = $m->dailyStats->sum(fn ($s) => $s->sent_new + $s->sent_followup);
            $bounced = $m->dailyStats->sum('bounced');
            return [
                'email' => $m->email_address,
                'provider' => $m->provider,
                'status' => $m->connection_status,
                'sent' => $sent,
                'bounced' => $bounced,
                'bounce_rate' => $sent > 0 ? round(($bounced / $sent) * 100, 1) : 0.0,
                'health_score' => $m->health_score,
            ];
        });

        // 3. List-wise Results
        $lists = ContactList::where('user_id', $userId)->withCount('contacts')->get()->map(function (ContactList $list) {
            $replied = $list->contacts()->whereIn('lead_status', ['replied', 'interested', 'converted'])->count();
            $interested = $list->contacts()->whereIn('lead_status', ['interested', 'converted'])->count();
            $converted = $list->contacts()->where('lead_status', 'converted')->count();

            return [
                'name' => $list->name,
                'total' => $list->contacts_count,
                'replied' => $replied,
                'interested' => $interested,
                'converted' => $converted,
                'reply_rate' => $list->contacts_count > 0 ? round(($replied / $list->contacts_count) * 100, 1) : 0.0,
            ];
        });

        return view('analytics.index', compact('stepStats', 'mailboxes', 'lists'));
    }
}
