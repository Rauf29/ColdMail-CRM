<?php

namespace App\Services\Ai;

use App\Models\Contact;
use App\Models\WebsiteAudit;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WebsiteAuditService
{
    /**
     * Audit a contact's website. Returns cached audit if fresh (< 14 days) unless $force is true.
     */
    public function auditContact(Contact $contact, bool $force = false): ?WebsiteAudit
    {
        $rawUrl = trim((string) $contact->website);
        if (empty($rawUrl) || $this->isDirectoryOrMapUrl($rawUrl)) {
            return null;
        }

        // Return fresh cached audit if exists
        if (!$force) {
            $cached = $contact->latestWebsiteAudit;
            if ($cached && $cached->isFresh(14)) {
                return $cached;
            }
        }

        $auditData = $this->auditUrl($rawUrl);
        if (!$auditData['success']) {
            Log::info("Website audit skipped/failed for contact #{$contact->id}: {$auditData['error']}");
            return null;
        }

        return WebsiteAudit::create(array_merge(
            ['contact_id' => $contact->id],
            $auditData['data']
        ));
    }

    public function isDirectoryOrMapUrl(string $url): bool
    {
        $lower = strtolower($url);
        return str_contains($lower, 'google.com/maps')
            || str_contains($lower, 'maps.google.com')
            || str_contains($lower, 'goo.gl/maps')
            || str_contains($lower, 'maps.app.goo.gl');
    }

    /**
     * Core website auditor with SSRF protection, speed timing, and HTML check.
     */
    public function auditUrl(string $url): array
    {
        $normalizedUrl = $this->normalizeUrl($url);
        if (!$normalizedUrl) {
            return ['success' => false, 'error' => 'Invalid URL scheme or format'];
        }

        if ($this->isDirectoryOrMapUrl($normalizedUrl)) {
            return ['success' => false, 'error' => 'Google Maps / directory URL cannot be audited as a business website'];
        }

        // 1. SSRF Protection check
        $host = parse_url($normalizedUrl, PHP_URL_HOST);
        if (!$this->isSafePublicHost($host)) {
            return ['success' => false, 'error' => 'Security: Blocked non-public or private host/IP (SSRF Protection)'];
        }

        // 2. Perform HTTP request with strict timeout & timer
        $startTime = microtime(true);
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36 (Compatible; SiteInspectorBot/1.0)',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            ])->timeout(6)->withOptions([
                'allow_redirects' => [
                    'max' => 3,
                    'strict' => true,
                    'referer' => true,
                    'protocols' => ['http', 'https'],
                    'on_redirect' => function (
                        \Psr\Http\Message\RequestInterface $req,
                        \Psr\Http\Message\ResponseInterface $res,
                        \Psr\Http\Message\UriInterface $uri
                    ) {
                        $redirectHost = $uri->getHost();
                        if (!$this->isSafePublicHost($redirectHost)) {
                            throw new \RuntimeException("SSRF Shield: Blocked redirect to non-public/private host: {$redirectHost}");
                        }
                    },
                ],
                'verify' => true,
            ])->get($normalizedUrl);

            $loadTimeSeconds = round(microtime(true) - $startTime, 2);
            $html = $response->body();
            $statusCode = $response->status();

            if ($statusCode >= 400) {
                return ['success' => false, 'error' => "HTTP status {$statusCode}"];
            }

            // 3. Inspect HTML
            return [
                'success' => true,
                'data' => $this->inspectHtml($normalizedUrl, $html, $loadTimeSeconds),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Crawl failed: ' . $e->getMessage()];
        }
    }

    /**
     * Inspect HTML content for SEO and mobile issues.
     */
    protected function inspectHtml(string $url, string $html, float $loadTimeSeconds): array
    {
        $hasSsl = str_starts_with(strtolower($url), 'https://');
        
        // Speed grading
        $loadGrade = 'moderate';
        if ($loadTimeSeconds <= 1.8) {
            $loadGrade = 'fast';
        } elseif ($loadTimeSeconds > 3.2) {
            $loadGrade = 'slow';
        }

        // 1. Title tag
        $title = null;
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        }

        // 2. Meta description
        $hasMetaDesc = (bool) preg_match('/<meta\s+[^>]*name=["\']description["\'][^>]*content=["\']([^"\']+)["\']/is', $html)
            || (bool) preg_match('/<meta\s+[^>]*content=["\']([^"\']+)["\'][^>]*name=["\']description["\']/is', $html);
        $missingMetaDesc = !$hasMetaDesc;

        // 3. Mobile Viewport
        $hasViewport = (bool) preg_match('/<meta\s+[^>]*name=["\']viewport["\']/is', $html);

        // 4. H1 tag check
        $h1Matches = [];
        preg_match_all('/<h1[^>]*>(.*?)<\/h1>/is', $html, $h1Matches);
        $h1Count = count($h1Matches[0] ?? []);
        $missingH1 = ($h1Count === 0);

        // 5. CMS / Tech Stack Detection
        $cms = 'Custom';
        if (str_contains($html, 'wp-content') || str_contains($html, 'wp-includes')) {
            $cms = 'WordPress';
        } elseif (str_contains($html, 'cdn.shopify.com')) {
            $cms = 'Shopify';
        } elseif (str_contains($html, 'squarespace.com') || str_contains($html, 'static1.squarespace.com')) {
            $cms = 'Squarespace';
        } elseif (str_contains($html, 'wix.com') || str_contains($html, 'wixstatic.com')) {
            $cms = 'Wix';
        } elseif (str_contains($html, 'uploads-ssl.webflow.com') || str_contains($html, 'webflow.js')) {
            $cms = 'Webflow';
        }

        // 6. Confidence Score (JS-heavy SPAs with empty bodies get lower score)
        $bodyLength = strlen(strip_tags($html));
        $confidenceScore = 90;
        if ($bodyLength < 400) {
            $confidenceScore = 50; // likely client-side JS app or cloudflare challenge
        } elseif ($missingMetaDesc && $missingH1) {
            $confidenceScore = 75;
        }

        // 7. Human-friendly, soft-phrased audit summary for Gemini
        $issues = [];
        if ($loadGrade === 'slow') {
            $issues[] = "mobile load clocked around {$loadTimeSeconds}s in our test";
        }
        if ($missingMetaDesc) {
            $issues[] = "homepage is currently missing an SEO meta description";
        }
        if (!$hasViewport) {
            $issues[] = "missing mobile viewport configuration";
        }
        if ($missingH1) {
            $issues[] = "no primary H1 heading identified on the homepage";
        }

        $summary = !empty($issues)
            ? 'Noticed ' . implode(' and ', $issues) . ' (built with ' . $cms . ').'
            : "Website loads in {$loadTimeSeconds}s with solid foundational SEO tags.";

        return [
            'url' => $url,
            'load_time_seconds' => $loadTimeSeconds,
            'load_speed_grade' => $loadGrade,
            'missing_meta_desc' => $missingMetaDesc,
            'missing_h1' => $missingH1,
            'mobile_viewport' => $hasViewport,
            'has_ssl' => $hasSsl,
            'cms' => $cms,
            'confidence_score' => $confidenceScore,
            'title_tag' => $title ? mb_substr($title, 0, 490) : null,
            'audit_summary' => $summary,
            'raw_checks' => [
                'h1_count' => $h1Count,
                'has_viewport' => $hasViewport,
                'has_meta_desc' => $hasMetaDesc,
                'body_text_length' => $bodyLength,
            ],
            'audited_at' => now(),
        ];
    }

    /**
     * Check if a host is safe and not pointing to local/private/internal IP (SSRF Shield).
     */
    public function isSafePublicHost(?string $host): bool
    {
        if (empty($host)) {
            return false;
        }

        $host = strtolower(trim($host));

        // Block obvious host names
        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return false;
        }

        if (str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.lan')) {
            return false;
        }

        // Resolve DNS to IP address
        $ip = gethostbyname($host);
        if ($ip === $host && !filter_var($ip, FILTER_VALIDATE_IP)) {
            // DNS did not resolve
            return false;
        }

        // Check IP against private/reserved ranges
        return $this->isPublicIp($ip);
    }

    /**
     * Ensure IP is public and not RFC1918, loopback, or cloud metadata.
     */
    public function isPublicIp(string $ip): bool
    {
        $ip = trim($ip);
        if (empty($ip)) {
            return false;
        }

        // Explicit check for cloud metadata (AWS, GCP, DigitalOcean 169.254.169.254), loopback, CGNAT, link-local
        if (str_starts_with($ip, '169.254.') || str_starts_with($ip, '127.') || str_starts_with($ip, '10.') || str_starts_with($ip, '192.168.') || str_starts_with($ip, '0.') || $ip === '::1') {
            return false;
        }

        if (preg_match('/^172\.(1[6-9]|2[0-9]|3[0-1])\./', $ip)) {
            return false;
        }

        if (str_starts_with($ip, '100.64.') || str_starts_with($ip, 'fc') || str_starts_with($ip, 'fd') || str_starts_with($ip, 'fe80:')) {
            return false;
        }

        return (bool) filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }

    /**
     * Normalize URL with scheme.
     */
    protected function normalizeUrl(string $url): ?string
    {
        $url = trim($url);
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }

        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }
}
