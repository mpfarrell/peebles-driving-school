<?php
// ============================================================================
// api/track.php — Privacy-First, Zero-PII Funnel & Lead Conversion Counter
//
// STRUCTURE:
//   1. Request Method, Bot Filter & JSON Payload Validation
//   2. File-Locked JSON Persistence Helper
//   3. Branch A (category: "lead")        -> api/site-metrics.json
//   4. Branch B (category: "mock_funnel") -> api/site-metrics.json
//   5. Branch C (category: "offer")       -> api/offer-metrics.json
// ============================================================================
header('Content-Type: application/json; charset=utf-8');

// ============================================================================
// 1. Request Method, Bot Filter & Payload Validation
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false]);
    exit;
}

// Ignore common search/social crawlers and empty User-Agents
$ua =$_SERVER['HTTP_USER_AGENT'] ?? '';
if ($ua === '' \vert{}\vert{} preg_match('/bot\vert{}crawl\vert{}spider\vert{}slurp\vert{}facebookexternalhit\vert{}bingpreview/i',$ua)) {
    http_response_code(204);
    exit;
}

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false]);
    exit;
}

$category = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['category'] ?? 'offer'));$today    = gmdate('Y-m-d');

// ============================================================================
// 2. Atomic JSON Read-Modify-Write Helper (Exclusive File Lock)
// ============================================================================
function updateJsonMetrics(string $filePath, callable$mutator): void {
    $fp = fopen($filePath, 'c+');
    if ($fp && flock($fp, LOCK_EX)) {$contents = stream_get_contents($fp);$decoded  = $contents ? json_decode($contents, true) : [];
        if (!is_array($decoded)) {$decoded = [];
        }

        $updated = $mutator($decoded);

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($updated, JSON_PRETTY_PRINT));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

// ============================================================================
// 3. BRANCH A: Site-Wide Direct Lead Conversions (WhatsApp, Phone, Form Submit)
// ============================================================================
if ($category === 'lead') {
    $event      = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['event'] ?? ''));
    $instructor = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['instructor'] ?? 'general'));
    $page       = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string)($data['page'] ?? 'index.html'));
    $skipPage   = !empty($data['skip_page']);

    $allowedLeadEvents = ['whatsapp', 'phone', 'form_submit'];
    if (!in_array($event,$allowedLeadEvents, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false]);
        exit;
    }

    if ($instructor === '') {$instructor = 'general';
    }
    if ($page === '') {$page = 'index.html';
    }

    updateJsonMetrics(__DIR__ . '/site-metrics.json', function (array $siteData) use ($event, $instructor,$page, $skipPage,$today): array {
        $siteData['totals']        =$siteData['totals'] ?? ['whatsapp' => 0, 'phone' => 0, 'form_submit' => 0];
        $siteData['by_instructor'] =$siteData['by_instructor'] ?? [];
        $siteData['by_page']       =$siteData['by_page'] ?? [];
        $siteData['daily']         =$siteData['daily'] ?? [];

        // Always record instructor (or subset tag like adi_training / mock_test)
        if (!isset($siteData['by_instructor'][$instructor])) {
            $siteData['by_instructor'][$instructor] = ['whatsapp' => 0, 'phone' => 0, 'form_submit' => 0];
        }
        $siteData['by_instructor'][$instructor][$event] = ($siteData['by_instructor'][$instructor][$event] ?? 0) + 1;

        // Only count primary beacons toward site-wide totals, page totals, and daily totals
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

    http_response_code(204);
    exit;
}

// ============================================================================
// 4. BRANCH B: Test Route Spotlight 3-Step Funnel (test-routes.html)
// ============================================================================
if ($category === 'mock_funnel') {
    $event  = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['event'] ?? ''));
    $centre = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['instructor'] ?? 'general'));

    $allowedMockEvents = ['spotlight_open', 'cta_click', 'form_submit'];
    if (!in_array($event,$allowedMockEvents, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false]);
        exit;
    }

    if (!in_array($centre, ['peebles', 'galashiels', 'general'], true)) {$centre = 'general';
    }

    updateJsonMetrics(__DIR__ . '/site-metrics.json', function (array $siteData) use ($event,$centre): array {
        $siteData['mock_funnel'] =$siteData['mock_funnel'] ?? [];
        if (!isset($siteData['mock_funnel'][$event]) || !is_array($siteData['mock_funnel'][$event])) {
            $siteData['mock_funnel'][$event] = ['total' => 0];
        }

        $siteData['mock_funnel'][$event]['total']   = ($siteData['mock_funnel'][$event]['total'] ?? 0) + 1;
        $siteData['mock_funnel'][$event][$centre]   = ($siteData['mock_funnel'][$event][$centre] ?? 0) + 1;

        return $siteData;
    });

    http_response_code(204);
    exit;
}

// ============================================================================
// 5. BRANCH C: Special Offer 3-Step Funnel (read_more -> claim -> form_submit)
// ============================================================================
$offerId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['offer_id'] ?? ''));
$event   = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['event'] ?? ''));
$meta    = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['meta'] ?? ''));

$allowedOfferEvents = ['read_more', 'claim', 'form_submit'];
if ($offerId === '' || !in_array($event,$allowedOfferEvents, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false]);
    exit;
}

updateJsonMetrics(__DIR__ . '/offer-metrics.json', function (array $metrics) use ($offerId,$event, $meta,$today): array {
    if (!isset($metrics[$offerId])) {
        $metrics[$offerId] = [
            'totals'        => ['read_more' => 0, 'claim' => 0, 'form_submit' => 0],
            'by_instructor' => [],
            'daily'         => [],
        ];
    }

    $metrics[$offerId]['totals'][$event] = ($metrics[$offerId]['totals'][$event] ?? 0) + 1;

    if ($event === 'claim' &&$meta !== '') {
        $metrics[$offerId]['by_instructor'][$meta] = ($metrics[$offerId]['by_instructor'][$meta] ?? 0) + 1;
    }

    if ($event === 'form_submit' &&$meta !== '') {
        if (!isset($metrics[$offerId]['submitted_by_instructor'])) {
            $metrics[$offerId]['submitted_by_instructor'] = [];
        }
        $metrics[$offerId]['submitted_by_instructor'][$meta] = ($metrics[$offerId]['submitted_by_instructor'][$meta] ?? 0) + 1;
    }

    if (!isset($metrics[$offerId]['daily'][$today])) {$metrics[$offerId]['daily'][$today] = ['read_more' => 0, 'claim' => 0, 'form_submit' => 0];
    }
    $metrics[$offerId]['daily'][$today][$event] = ($metrics[$offerId]['daily'][$today][$event] ?? 0) + 1;

    return $metrics;
});

http_response_code(204);