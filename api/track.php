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
//   6. Branch D (category: "instructor_tip")   -> api/site-metrics.json
//   7. Branch E (category: "calendly_booking") -> api/site-metrics.json
//   8. Branch F (category: "offer")            -> api/offer-metrics.json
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

function cleanToken(mixed $value, string $default = '', bool $allowDot = false): string
{
    $pattern   = $allowDot ? '/[^a-zA-Z0-9_.-]/' : '/[^a-zA-Z0-9_-]/';
    $sanitised = preg_replace($pattern, '', (string)($value ?? ''));

    return $sanitised !== '' ? $sanitised : $default;
}

function respondAndExit(int $statusCode, string $error = ''): never
{
    http_response_code($statusCode);
    if ($statusCode >= 400) {
        echo json_encode(['ok' => false, 'error' => $error ?: 'Bad Request']);
    }
    exit;
}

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

        if (!isset($siteData['by_instructor'][$instructor])) {
            $siteData['by_instructor'][$instructor] = ['whatsapp' => 0, 'phone' => 0, 'form_submit' => 0];
        }
        $siteData['by_instructor'][$instructor][$event] = ($siteData['by_instructor'][$instructor][$event] ?? 0) + 1;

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
// 6. BRANCH D: Instructor Tip Feedback (Good / Neutral / Bad per Page & Tip)
// ============================================================================
if ($category === 'instructor_tip') {
    $event  = cleanToken($data['event'] ?? null);
    $page   = cleanToken($data['page'] ?? null, 'index.html', true);
    $tipId  = cleanToken($data['tip_id'] ?? null, 'default', true);
    $rating = cleanToken($data['rating'] ?? null);
    $prev   = cleanToken($data['prev'] ?? null, 'neutral');

    if (!in_array($event, ['open', 'vote'], true)) {
        respondAndExit(400, 'Invalid instructor_tip event');
    }

    if ($event === 'vote' && !in_array($rating, ['good', 'bad', 'neutral'], true)) {
        respondAndExit(400, 'Invalid instructor_tip rating');
    }

    updateJsonMetrics(SITE_METRICS_PATH, function (array $siteData) use ($event, $page, $tipId, $rating, $prev): array {
        if (!isset($siteData['instructor_tips']) || !is_array($siteData['instructor_tips'])) {
            $siteData['instructor_tips'] = [];
        }
        if (!isset($siteData['instructor_tips']['totals']) || !is_array($siteData['instructor_tips']['totals'])) {
            $siteData['instructor_tips']['totals'] = ['opens' => 0, 'good' => 0, 'neutral' => 0, 'bad' => 0];
        }
        if (!isset($siteData['instructor_tips']['by_page']) || !is_array($siteData['instructor_tips']['by_page'])) {
            $siteData['instructor_tips']['by_page'] = [];
        }
        if (!isset($siteData['instructor_tips']['by_page'][$page]) || !is_array($siteData['instructor_tips']['by_page'][$page])) {
            $siteData['instructor_tips']['by_page'][$page] = ['opens' => 0, 'good' => 0, 'neutral' => 0, 'bad' => 0];
        }
        if (!isset($siteData['instructor_tips']['by_tip']) || !is_array($siteData['instructor_tips']['by_tip'])) {
            $siteData['instructor_tips']['by_tip'] = [];
        }
        if (!isset($siteData['instructor_tips']['by_tip'][$tipId]) || !is_array($siteData['instructor_tips']['by_tip'][$tipId])) {
            $siteData['instructor_tips']['by_tip'][$tipId] = ['page' => $page, 'opens' => 0, 'good' => 0, 'neutral' => 0, 'bad' => 0];
        }
        $siteData['instructor_tips']['by_tip'][$tipId]['page'] = $page;

        if ($event === 'open') {
            $siteData['instructor_tips']['totals']['opens']          = ($siteData['instructor_tips']['totals']['opens'] ?? 0) + 1;
            $siteData['instructor_tips']['totals']['neutral']        = ($siteData['instructor_tips']['totals']['neutral'] ?? 0) + 1;

            $siteData['instructor_tips']['by_page'][$page]['opens']   = ($siteData['instructor_tips']['by_page'][$page]['opens'] ?? 0) + 1;
            $siteData['instructor_tips']['by_page'][$page]['neutral'] = ($siteData['instructor_tips']['by_page'][$page]['neutral'] ?? 0) + 1;

            $siteData['instructor_tips']['by_tip'][$tipId]['opens']   = ($siteData['instructor_tips']['by_tip'][$tipId]['opens'] ?? 0) + 1;
            $siteData['instructor_tips']['by_tip'][$tipId]['neutral'] = ($siteData['instructor_tips']['by_tip'][$tipId]['neutral'] ?? 0) + 1;
        } elseif ($event === 'vote') {
            if (in_array($prev, ['neutral', 'good', 'bad'], true)) {
                $siteData['instructor_tips']['totals'][$prev]         = max(0, ($siteData['instructor_tips']['totals'][$prev] ?? 0) - 1);
                $siteData['instructor_tips']['by_page'][$page][$prev] = max(0, ($siteData['instructor_tips']['by_page'][$page][$prev] ?? 0) - 1);
                $siteData['instructor_tips']['by_tip'][$tipId][$prev] = max(0, ($siteData['instructor_tips']['by_tip'][$tipId][$prev] ?? 0) - 1);
            }

            $siteData['instructor_tips']['totals'][$rating]          = ($siteData['instructor_tips']['totals'][$rating] ?? 0) + 1;
            $siteData['instructor_tips']['by_page'][$page][$rating]  = ($siteData['instructor_tips']['by_page'][$page][$rating] ?? 0) + 1;
            $siteData['instructor_tips']['by_tip'][$tipId][$rating]  = ($siteData['instructor_tips']['by_tip'][$tipId][$rating] ?? 0) + 1;
        }

        return $siteData;
    });

    respondAndExit(204);
}

// ============================================================================
// 7. BRANCH E: Calendly Online Booking Clicks by Duration (martin.html)
// ============================================================================
if ($category === 'calendly_booking') {
    $event      = cleanToken($data['event'] ?? null);
    $instructor = cleanToken($data['instructor'] ?? null, 'martin');
    $durKey     = (string)preg_replace('/[^0-9]/', '', (string)($data['duration'] ?? '60'));

    if ($event !== 'click' || !in_array($durKey, ['60', '90', '120', '180'], true)) {
        respondAndExit(400, 'Invalid calendly_booking payload');
    }

    updateJsonMetrics(SITE_METRICS_PATH, function (array $siteData) use ($instructor, $durKey, $today): array {
        if (!isset($siteData['calendly_booking']) || !is_array($siteData['calendly_booking'])) {
            $siteData['calendly_booking'] = [
                'total'       => 0,
                'by_duration' => ['60' => 0, '90' => 0, '120' => 0, '180' => 0],
            ];
        }
        if (!isset($siteData['calendly_booking']['by_duration']) || !is_array($siteData['calendly_booking']['by_duration'])) {
            $siteData['calendly_booking']['by_duration'] = ['60' => 0, '90' => 0, '120' => 0, '180' => 0];
        }

        $siteData['calendly_booking']['total']               = (int)($siteData['calendly_booking']['total'] ?? 0) + 1;
        $siteData['calendly_booking']['by_duration'][$durKey] = (int)($siteData['calendly_booking']['by_duration'][$durKey] ?? 0) + 1;

        if (!isset($siteData['calendly_booking']['by_instructor']) || !is_array($siteData['calendly_booking']['by_instructor'])) {
            $siteData['calendly_booking']['by_instructor'] = [];
        }
        $siteData['calendly_booking']['by_instructor'][$instructor] = (int)($siteData['calendly_booking']['by_instructor'][$instructor] ?? 0) + 1;

        if (!isset($siteData['calendly_booking']['daily']) || !is_array($siteData['calendly_booking']['daily'])) {
            $siteData['calendly_booking']['daily'] = [];
        }
        $siteData['calendly_booking']['daily'][$today] = (int)($siteData['calendly_booking']['daily'][$today] ?? 0) + 1;

        return $siteData;
    });

    respondAndExit(204);
}

// ============================================================================
// 8. BRANCH F: Special Offer 3-Step Funnel (read_more -> claim -> form_submit)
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

respondAndExit(400, 'Unknown tracking category');