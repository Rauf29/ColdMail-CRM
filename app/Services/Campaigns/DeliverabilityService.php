<?php

namespace App\Services\Campaigns;

class DeliverabilityService
{
    protected array $spamWords = [
        'free', 'guaranteed', 'act now', 'urgent', '100% free', 'risk-free',
        'click here', 'make money', 'cash bonus', 'limited time', 'winner',
        'buy now', 'no obligation', 'credit card', 'earn extra', 'miracle',
        'congratulations', 'double your', 'order now', 'cheap',
    ];

    public function analyzeContent(string $subject, string $body, array $availableVariables = []): array
    {
        $score = 100;
        $findings = [];
        $combined = strtolower($subject . "\n" . $body);

        // 1. Check spam trigger words
        $foundSpamWords = [];
        foreach ($this->spamWords as $word) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/i', $combined)) {
                $foundSpamWords[] = $word;
            }
        }
        if (!empty($foundSpamWords)) {
            $penalty = min(30, count($foundSpamWords) * 8);
            $score -= $penalty;
            $findings[] = [
                'level' => count($foundSpamWords) >= 3 ? 'critical' : 'warning',
                'title' => 'Spam trigger words detected: ' . implode(', ', $foundSpamWords),
                'fix' => 'Replace promotional/urgent words with natural conversational phrasing.',
            ];
        }

        // 2. Check excessive exclamation marks
        $exclamations = substr_count($subject . $body, '!');
        if ($exclamations > 2) {
            $score -= 10;
            $findings[] = [
                'level' => 'warning',
                'title' => "Too many exclamation marks ({$exclamations} found)",
                'fix' => 'Keep exclamation marks to 0 or 1 so the email feels like a 1-on-1 message.',
            ];
        }

        // 3. Check ALL CAPS in subject
        if (strlen($subject) > 5 && strtoupper($subject) === $subject && preg_match('/[A-Z]/', $subject)) {
            $score -= 15;
            $findings[] = [
                'level' => 'critical',
                'title' => 'Subject line is ALL CAPS',
                'fix' => 'Use normal sentence case in your subject line (e.g. "quick question about {{ company }}").',
            ];
        }

        // 4. Check excessive links
        preg_match_all('/https?:\/\/[^\s<>"\']+/i', $body, $links);
        $linkCount = count($links[0] ?? []);
        if ($linkCount > 2) {
            $score -= 15;
            $findings[] = [
                'level' => 'warning',
                'title' => "{$linkCount} URLs detected in email body",
                'fix' => 'Cold emails with more than 1-2 links frequently trigger Gmail Promotions or Spam filters.',
            ];
        }

        // 5. Check broken template variables {{ ... }}
        $openBraces = substr_count($subject . $body, '{{');
        $closeBraces = substr_count($subject . $body, '}}');
        if ($openBraces !== $closeBraces) {
            $score -= 20;
            $findings[] = [
                'level' => 'critical',
                'title' => 'Unclosed {{ variable }} braces detected',
                'fix' => 'Check your {{ ... }} placeholders to make sure every opening brace has a closing }}.',
            ];
        } elseif (!empty($availableVariables)) {
            preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)(?:\s*\|[^}]*)?\s*\}\}/', $subject . ' ' . $body, $matches);
            $unknown = [];
            foreach ($matches[1] ?? [] as $varName) {
                if (!in_array($varName, $availableVariables, true)) {
                    $unknown[] = $varName;
                }
            }
            if (!empty($unknown)) {
                $score -= 15;
                $findings[] = [
                    'level' => 'critical',
                    'title' => 'Unknown variable(s): ' . implode(', ', array_unique($unknown)),
                    'fix' => 'These fields do not exist on your selected lead list and will render blank unless given a fallback like {{ var | fallback }}.',
                ];
            }
        }

        // 6. Check word count (cold emails perform best under 150 words)
        $wordCount = str_word_count(strip_tags($body));
        if ($wordCount > 180) {
            $score -= 8;
            $findings[] = [
                'level' => 'info',
                'title' => "Email is {$wordCount} words long",
                'fix' => 'Cold emails between 50–120 words typically get 2x higher reply rates.',
            ];
        }

        $score = max(0, min(100, $score));
        $grade = match (true) {
            $score >= 85 => 'A',
            $score >= 70 => 'B',
            $score >= 55 => 'C',
            $score >= 40 => 'D',
            default => 'F',
        };

        return [
            'score' => $score,
            'grade' => $grade,
            'word_count' => $wordCount,
            'findings' => $findings,
        ];
    }

    public function checkDomainDns(string $emailOrDomain): array
    {
        $domain = str_contains($emailOrDomain, '@')
            ? substr(strrchr($emailOrDomain, '@'), 1)
            : trim($emailOrDomain);

        if (empty($domain) || !preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $domain)) {
            return [
                'domain' => $domain,
                'mx' => ['passed' => false, 'detail' => 'Invalid domain'],
                'spf' => ['passed' => false, 'detail' => 'Invalid domain'],
                'dmarc' => ['passed' => false, 'detail' => 'Invalid domain'],
                'score' => 0,
            ];
        }

        $mxRecords = @dns_get_record($domain, DNS_MX) ?: [];
        $txtRecords = @dns_get_record($domain, DNS_TXT) ?: [];
        $dmarcRecords = @dns_get_record('_dmarc.' . $domain, DNS_TXT) ?: [];

        $mxPassed = count($mxRecords) > 0;
        $spfRecord = null;
        foreach ($txtRecords as $rec) {
            if (isset($rec['txt']) && str_contains(strtolower($rec['txt']), 'v=spf1')) {
                $spfRecord = $rec['txt'];
                break;
            }
        }

        $dmarcRecord = null;
        foreach ($dmarcRecords as $rec) {
            if (isset($rec['txt']) && str_contains(strtolower($rec['txt']), 'v=dmarc1')) {
                $dmarcRecord = $rec['txt'];
                break;
            }
        }

        $score = ($mxPassed ? 30 : 0) + ($spfRecord ? 40 : 0) + ($dmarcRecord ? 30 : 0);

        return [
            'domain' => $domain,
            'mx' => [
                'passed' => $mxPassed,
                'detail' => $mxPassed ? ($mxRecords[0]['target'] ?? 'MX configured') : 'No MX record found',
            ],
            'spf' => [
                'passed' => (bool) $spfRecord,
                'detail' => $spfRecord ?: 'Missing SPF TXT record (add v=spf1 ...)',
            ],
            'dmarc' => [
                'passed' => (bool) $dmarcRecord,
                'detail' => $dmarcRecord ?: 'Missing _dmarc TXT record (add v=DMARC1; p=none;)',
            ],
            'score' => $score,
        ];
    }
}
