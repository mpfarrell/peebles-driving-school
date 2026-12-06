<?php
// api/track.php — Privacy-first, zero-PII offer funnel & lead conversion counter
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false]);
    exit;
}

// Ignore common search/social crawlers
$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
if ($ua === '' || preg_match('/bot|crawl|spider|slurp|facebookexternalhit|bingpreview/i', $ua)) {
    http_response_code(204);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false]);
    exit;
}

$category = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['category'] ?? 'offer'));
$today    = gmdate('Y-m-d');

// ============================================================================
// BRANCH A: Site-Wide Direct Lead Conversions (WhatsApp, Phone, Form Submit)
// ============================================================================
if ($category === 'lead') {
    $event      = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['event'] ?? ''));
    $instructor = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['instructor'] ?? 'general'));
    $page       = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string)($data['page'] ?? 'index.html'));
    $offerId    = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['offer_id'] ?? ''));

    $allowedLeadEvents = ['whatsapp', 'phone', 'form_submit'];
    if (!in_array($event, $allowedLeadEvents, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false]);
        exit;
    }

    if ($instructor === '') {
        $instructor = 'general';
    }
    if ($page === '') {
        $page = 'index.html';
    }

    $siteFile = __DIR__ . '/site-metrics.json';
    $fp = fopen($siteFile, 'c+');

    if ($fp && flock($fp, LOCK_EX)) {
        $contents = stream_get_contents($fp);
        $siteData = $contents ? json_decode($contents, true) : [];
        if (!is_array($siteData)) {
            $siteData = [];
        }

        $siteData['totals']        = $siteData['totals'] ?? ['whatsapp' => 0, 'phone' => 0, 'form_submit' => 0];
        $siteData['by_instructor'] = $siteData['by_instructor'] ?? [];
        $siteData['by_page']       = $siteData['by_page'] ?? [];
        $siteData['daily']         = $siteData['daily'] ?? [];

        // Overall channel total
        $siteData['totals'][$event] = ($siteData['totals'][$event] ?? 0) + 1;

        // Instructor breakdown
     if (!isset($siteData['by_instructor'][$instructor])) {
         $siteData['by_instructor'][$instructor] = ['whatsapp' => 0, 'phone' => 0, 'form_submit' => 0];
     }
     $siteData['by_instructor'][$instructor][$event] = ($siteData['by_instructor'][$instructor][$event] ?? 0) + 1;

     // Only count once toward site-wide totals, page totals, and daily totals
     if (empty($data['skip_page'])) {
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

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($siteData, JSON_PRETTY_PRINT));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
    }

    http_response_code(204);
    exit;
}

// ============================================================================
// BRANCH B: Special Offer 3-Step Funnel (read_more -> claim -> form_submit)
// ============================================================================
$offerId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['offer_id'] ?? ''));
$event   = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['event'] ?? ''));
$meta    = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['meta'] ?? ''));

$allowedEvents = ['read_more', 'claim', 'form_submit'];
if ($offerId === '' || !in_array($event, $allowedEvents, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false]);
    exit;
}

$logFile = __DIR__ . '/offer-metrics.json';
$fp = fopen($logFile, 'c+');

if ($fp && flock($fp, LOCK_EX)) {
    $contents = stream_get_contents($fp);
    $metrics = $contents ? json_decode($contents, true) : [];
    if (!is_array($metrics)) {
        $metrics = [];
    }

    if (!isset($metrics[$offerId])) {
        $metrics[$offerId] = [
            'totals'        => ['read_more' => 0, 'claim' => 0, 'form_submit' => 0],
            'by_instructor' => [],
            'daily'         => []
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

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($metrics, JSON_PRETTY_PRINT));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

http_response_code(204);