<?php
// api/track.php — Privacy-first, zero-PII offer engagement counter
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

// Sanitise inputs strictly
$offerId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['offer_id'] ?? ''));
$event   = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['event'] ?? ''));
$meta    = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['meta'] ?? ''));

$allowedEvents = ['read_more', 'claim'];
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

    $today = gmdate('Y-m-d');

    if (!isset($metrics[$offerId])) {
        $metrics[$offerId] = [
            'totals' => ['read_more' => 0, 'claim' => 0],
            'by_instructor' => [],
            'daily' => []
        ];
    }

    // Increment overall total
    $metrics[$offerId]['totals'][$event] = ($metrics[$offerId]['totals'][$event] ?? 0) + 1;

    // Track manual vs automatic breakdown on claims
    if ($event === 'claim' && $meta !== '') {
        $metrics[$offerId]['by_instructor'][$meta] = ($metrics[$offerId]['by_instructor'][$meta] ?? 0) + 1;
    }

    // Increment daily count
    if (!isset($metrics[$offerId]['daily'][$today])) {
        $metrics[$offerId]['daily'][$today] = ['read_more' => 0, 'claim' => 0];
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