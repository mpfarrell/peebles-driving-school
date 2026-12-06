<?php
// ============================================================================
// api/track.php — Privacy-First, Zero-PII Funnel & Lead Conversion Counter
//
// STRUCTURE:
//   1. Request Method, Bot Filter & JSON Payload Validation
//   2. Response, Sanitisation & Atomic File-Locked JSON Persistence Helpers
//   3. Branch A (category: "lead")             -> api/site-metrics.json
//   4. Branch B (category: "mock_funnel")      -> api/site-metrics.json
//   5. Branch C (category: "readiness_funnel") -> api/site-metrics.json
//   6. Branch D (category: "offer")            -> api/offer-metrics.json
// ============================================================================
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

const SITE_METRICS_PATH  = __DIR__ . '/site-metrics.json';
const OFFER_METRICS_PATH = __DIR__ . '/offer-metrics.json';

// ============================================================================
// 1. Request Method, Bot Filter & JSON Payload Validation
// ============================================================================
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed']);
    exit;
}

// Silently drop requests from empty User-Agents or common search/social bots
$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
if ($userAgent === '' || preg_match('/bot|crawl|spider|slurp|facebookexternalhit|bingpreview/i', $userAgent)) {
    http_response_code(204);
    exit;
}

$rawPayload = file_get_contents('php://input');
$data       = is_string($rawPayload) ? json_decode($rawPayload, true) : null;

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload']);
    exit;
}

// ============================================================================
// 2. Response, Sanitisation & Atomic JSON Persistence Helpers
// ============================================================================

/**
 * Strip unsafe characters from incoming tracking tokens so JSON keys stay clean.
 */
function cleanToken(mixed $value, string $default = '', bool $allowDot = false): string
{
    $pattern   = $allowDot ? '/[^a-zA-Z0-9_.-]/' : '/[^a-zA-Z0-9_-]/';
    $sanitised = preg_replace($pattern, '', (string)($value ?? ''));

    return $sanitised !== '' ? $sanitised : $default;
}

/**
 * Send an HTTP status (204 No Content on success, 400 JSON on bad payload) and exit.
 */
function respondAndExit(int $statusCode, string $error = ''): never
{
    http_response_code($statusCode);
    if ($statusCode >= 400) {
        echo json_encode(['ok' => false, 'error' => $error ?: 'Bad Request']);
    }
    exit;
}

/**
 * Perform an atomic read-modify-write on a JSON metrics file under LOCK_EX.
 */
function updateJsonMetrics(string $filePath, callable $mutator): void
{
    $fp = fopen($filePath, 'c+');
    if (!$fp) {
        return;
    }

    if (flock($fp, LOCK_EX)) {
        $contents = stream_get_contents($fp);
        $decoded  = $contents ? json_decode($contents, true) : [];
        if (!is_array($decoded)) {
            $decoded = [];
        }

        $updated = $mutator($decoded);

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($updated, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
        fflush($fp);
        flock($fp, LOCK_UN);
    }

    fclose($fp);
}

/**
 * Shared helper for 3-step conversion funnels stored in api/site-metrics.json
 * (e.g. mock_funnel and readiness_funnel).
 */
function recordThreeStepFunnel(string $bucketKey, string $event, string $segment): void
{
    updateJsonMetrics(SITE_METRICS_PATH, function (array $siteData) use ($bucketKey, $event, $segment): array {
        if (!isset($siteData[$bucketKey]) || !is_array($siteData[$bucketKey])) {
            $siteData[$bucketKey] = [];
        }
        if (!isset($siteData[$bucketKey][$event]) || !is_array($siteData[$bucketKey][$event])) {
            $siteData[$bucketKey][$event] = ['total' => 0];
        }

        $siteData[$bucketKey][$event]['total']   = ($siteData[$bucketKey][$event]['total'] ?? 0) + 1;
        $siteData[$bucketKey][$event][$segment]  = ($siteData[$bucketKey][$event][$segment] ?? 0) + 1;

        return $siteData;
    });
}

$category = cleanToken($data['category'] ?? null, 'offer');
$today    = gmdate('Y-m-d');

// ============================================================================
// 3. BRANCH A: Site-Wide Direct Lead Conversions (WhatsApp, Phone, Form Submit)
// ============================================================================
if ($category === 'lead') {
    $event      = cleanToken($data['event'] ?? null);
    $instructor = cleanToken($data['instructor'] ?? null, 'general');
    $page       = cleanToken($data['page'] ?? null, 'index.html', true);
    $skipPage   = !empty($data['skip_page']);

    if (!in_array($event, ['whatsapp', 'phone', 'form_submit'], true)) {
        respondAndExit(400, 'Invalid lead event');
    }

    updateJsonMetrics(SITE_METRICS_PATH, function (array $siteData) use ($event, $instructor, $page, $skipPage, $today): array {
        $siteData['totals']        = $siteData['totals'] ?? ['whatsapp' => 0, 'phone' => 0, 'form_submit' => 0];
        $siteData['by_instructor'] = $siteData['by_instructor'] ?? [];
        $siteData['by_page']       = $siteData['by_page'] ?? [];
        $siteData['daily']         = $siteData['daily'] ?? [];

        // Always record instructor (or subset tags such as adi_training / mock_test)
        if (!isset($siteData['by_instructor'][$instructor])) {
            $siteData['by_instructor'][$instructor] = ['whatsapp' => 0, 'phone' => 0, 'form_submit' => 0];
        }
        $siteData['by_instructor'][$instructor][$event] = ($siteData['by_instructor'][$instructor][$event] ?? 0) + 1;

        // Only count primary beacons toward site-wide totals, page breakdown, and daily trend
        if (!$skipPage) {
            $siteData['totals'][$event] = ($siteData['totals'][$event] ?? 0) + 1;

            if (!isset($siteData['by_page'][$page])) {
                $siteData['by_page'][$page] = ['whatsapp' => 0, 'phone' => 0, 'form_submit' => 0];
            }
            $siteData['by_page'][$page][$event] = ($siteData['by_page'][$page][$event] ?? 0) + 1;

            if (!isset($siteData['daily'][$today])) {
                $siteData['daily'][$today] = ['whatsapp' => 0, 'phone' => 0, 'form_submit' => 0];
            }
            $siteData['daily'][$today][$event] = ($siteData['daily'][$today][$event] ?? 0) + 1;
        }

        return $siteData;
    });

    respondAndExit(204);
}

// ============================================================================
// 4. BRANCH B: Test Route Spotlight 3-Step Funnel (test-routes.html)
// ============================================================================
if ($category === 'mock_funnel') {
    $event  = cleanToken($data['event'] ?? null);
    $centre = cleanToken($data['instructor'] ?? null, 'general');

    if (!in_array($event, ['spotlight_open', 'cta_click', 'form_submit'], true)) {
        respondAndExit(400, 'Invalid mock_funnel event');
    }

    if (!in_array($centre, ['peebles', 'galashiels', 'general'], true)) {
        $centre = 'general';
    }

    recordThreeStepFunnel('mock_funnel', $event, $centre);
    respondAndExit(204);
}

// ============================================================================
// 5. BRANCH C: Test Readiness Checklist 3-Step Funnel (test-readiness.html)
// ============================================================================
if ($category === 'readiness_funnel') {
    $event = cleanToken($data['event'] ?? null);
    $tier  = cleanToken($data['instructor'] ?? null, 'general');

    if (!in_array($event, ['checklist_engaged', 'cta_click', 'form_submit'], true)) {
        respondAndExit(400, 'Invalid readiness_funnel event');
    }

    recordThreeStepFunnel('readiness_funnel', $event, $tier);
    respondAndExit(204);
}

// ============================================================================
// 6. BRANCH D: Special Offer 3-Step Funnel (read_more -> claim -> form_submit)
// ============================================================================
if ($category === 'offer') {
    $offerId = cleanToken($data['offer_id'] ?? null);
    $event   = cleanToken($data['event'] ?? null);
    $meta    = cleanToken($data['meta'] ?? null);

    if ($offerId === '' || !in_array($event, ['read_more', 'claim', 'form_submit'], true)) {
        respondAndExit(400, 'Invalid offer payload');
    }

    updateJsonMetrics(OFFER_METRICS_PATH, function (array $metrics) use ($offerId, $event, $meta, $today): array {
        if (!isset($metrics[$offerId])) {
            $metrics[$offerId] = [
                'totals'        => ['read_more' => 0, 'claim' => 0, 'form_submit' => 0],
                'by_instructor' => [],
                'daily'         => [],
            ];
        }

        $metrics[$offerId]['totals'][$event] = ($metrics[$offerId]['totals'][$event] ?? 0) + 1;

        if ($event === 'claim' && $meta !== '') {
            $metrics[$offerId]['by_instructor'][$meta] = ($metrics[$offerId]['by_instructor'][$meta] ?? 0) + 1;
        }

        if ($event === 'form_submit' && $meta !== '') {
            if (!isset($metrics[$offerId]['submitted_by_instructor'])) {
                $metrics[$offerId]['submitted_by_instructor'] = [];
            }
            $metrics[$offerId]['submitted_by_instructor'][$meta] = ($metrics[$offerId]['submitted_by_instructor'][$meta] ?? 0) + 1;
        }

        if (!isset($metrics[$offerId]['daily'][$today])) {
            $metrics[$offerId]['daily'][$today] = ['read_more' => 0, 'claim' => 0, 'form_submit' => 0];
        }
        $metrics[$offerId]['daily'][$today][$event] = ($metrics[$offerId]['daily'][$today][$event] ?? 0) + 1;

        return $metrics;
    });

    respondAndExit(204);
}

// Reject unknown categories cleanly
respondAndExit(400, 'Unknown tracking category');