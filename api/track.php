<?php
// ==========================================================================
// api/track.php — Anonymous Telemetry, Funnel & Tip Vote/Unvote Ingestion
// ==========================================================================
// CONTENTS & SECTIONS:
//   1. Storage Bootstrap, JSON Headers & Request Validation
//   2. Input Sanitisers (pds_clean_key)
//   3. Instructor Tip Telemetry (open, vote, unvote -> votes.json + public-votes.json)
//   4. Lead, Offer & Interactive Funnel Telemetry (site-metrics.json & offer-metrics.json)
// ==========================================================================

declare(strict_types=1);

// --------------------------------------------------------------------------
// 1. Storage Bootstrap, JSON Headers & Request Validation
// --------------------------------------------------------------------------
require_once __DIR__ . '/../admin/includes/storage.php';
pds_ensure_directories();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$rawBody = file_get_contents('php://input');
if (!$rawBody || strlen($rawBody) > 8192) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid payload']);
    exit;
}

$data = json_decode($rawBody, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Malformed JSON']);
    exit;
}

// --------------------------------------------------------------------------
// 2. Input Sanitisers
// --------------------------------------------------------------------------
function pds_clean_key(string $val, int $maxLen = 64): string
{
    $clean = preg_replace('/[^a-zA-Z0-9_.\-]/', '', $val);
    return substr((string)$clean, 0, $maxLen);
}

$category = pds_clean_key((string)($data['category'] ?? ''), 32);
$event    = pds_clean_key((string)($data['event'] ?? ''), 32);
$page     = pds_clean_key((string)($data['page'] ?? 'unknown'), 64);

// --------------------------------------------------------------------------
// 3. Instructor Tip Open / Vote / Unvote Handling
// --------------------------------------------------------------------------
if ($category === 'instructor_tip') {
    $allowedTipEvents = ['open', 'vote', 'unvote'];
    if (!in_array($event, $allowedTipEvents, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Unsupported tip event']);
        exit;
    }

    $tipId = pds_clean_key((string)($data['tip_id'] ?? $page), 64);
    if ($tipId === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Missing tip_id']);
        exit;
    }

    $lockFp = fopen(PDS_PRIVATE_DATA_DIR . '/.votes.lock', 'c');
    if ($lockFp) {
        flock($lockFp, LOCK_EX);
    }

    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    $votes       = pds_read_json(PDS_PRIVATE_VOTES_FILE, []);

    if (!isset($votes[$tipId]) || !is_array($votes[$tipId])) {
        $votes[$tipId] = ['good' => 0, 'bad' => 0];
    }

    if ($event === 'open') {
        // Preserve any legacy open count from older instructor_tips.by_tip schema
        $legacyOpens = (int)($siteMetrics['instructor_tips']['by_tip'][$tipId]['opens'] ?? 0);
        $currentOpens = max((int)($siteMetrics['instructor_tip']['opens'][$tipId] ?? 0), $legacyOpens);
        $siteMetrics['instructor_tip']['opens'][$tipId] = $currentOpens + 1;
        pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
    } else {
        $rating = pds_clean_key((string)($data['rating'] ?? 'neutral'), 16);
        $prev   = pds_clean_key((string)($data['prev'] ?? 'neutral'), 16);

        $validRatings = ['good', 'bad', 'neutral'];
        if (!in_array($rating, $validRatings, true) || !in_array($prev, $validRatings, true)) {
            if ($lockFp) {
                flock($lockFp, LOCK_UN);
                fclose($lockFp);
            }
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid rating value']);
            exit;
        }

        // Decrement previous vote if user changed or toggled off ("unvote")
        if (($prev === 'good' || $prev === 'bad') && $prev !== $rating) {
            $votes[$tipId][$prev] = max(0, (int)($votes[$tipId][$prev] ?? 0) - 1);
        }

        // Increment new vote if rating is good or bad
        if (($rating === 'good' || $rating === 'bad') && $rating !== $prev) {
            $votes[$tipId][$rating] = max(0, (int)($votes[$tipId][$rating] ?? 0)) + 1;
        }

        pds_write_json_atomic(PDS_PRIVATE_VOTES_FILE, $votes);
        pds_publish_public_votes($votes);
    }

    if ($lockFp) {
        flock($lockFp, LOCK_UN);
        fclose($lockFp);
    }

    echo json_encode([
        'ok'     => true,
        'tip_id' => $tipId,
        'counts' => $votes[$tipId],
    ]);
    exit;
}

// --------------------------------------------------------------------------
// 4. General Lead, Offer & Funnel Telemetry
// --------------------------------------------------------------------------
$allowedCategories = ['lead', 'mock_funnel', 'readiness_funnel', 'offer', 'online_booking'];
if (!in_array($category, $allowedCategories, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unsupported category']);
    exit;
}

$instructor = pds_clean_key((string)($data['instructor'] ?? 'general'), 48);
$skipPage   = !empty($data['skip_page']);

$lockFp = fopen(PDS_PRIVATE_DATA_DIR . '/.metrics.lock', 'c');
if ($lockFp) {
    flock($lockFp, LOCK_EX);
}

if ($category === 'offer') {
    $offerId      = pds_clean_key((string)($data['offer_id'] ?? 'unknown'), 64);
    $offerMetrics = pds_read_json(PDS_PRIVATE_OFFER_METRICS_FILE, []);
    $offerMetrics[$offerId][$event] = (int)($offerMetrics[$offerId][$event] ?? 0) + 1;
    pds_write_json_atomic(PDS_PRIVATE_OFFER_METRICS_FILE, $offerMetrics);
} elseif ($category === 'online_booking') {
    $durationKey = pds_clean_key((string)($data['duration'] ?? '60'), 16);
    $todayKey    = gmdate('Y-m-d');
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);

    $siteMetrics['online_booking']['total']                      = (int)($siteMetrics['online_booking']['total'] ?? 0) + 1;
    $siteMetrics['online_booking']['by_duration'][$durationKey]  = (int)($siteMetrics['online_booking']['by_duration'][$durationKey] ?? 0) + 1;
    $siteMetrics['online_booking']['by_instructor'][$instructor] = (int)($siteMetrics['online_booking']['by_instructor'][$instructor] ?? 0) + 1;
    $siteMetrics['online_booking']['daily'][$todayKey]           = (int)($siteMetrics['online_booking']['daily'][$todayKey] ?? 0) + 1;

    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} else {
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    if ($category === 'lead') {
        $siteMetrics['leads']['by_channel'][$event]          = (int)($siteMetrics['leads']['by_channel'][$event] ?? 0) + 1;
        $siteMetrics['leads']['by_instructor'][$instructor]  = (int)($siteMetrics['leads']['by_instructor'][$instructor] ?? 0) + 1;
        if (!$skipPage && $page !== '') {
            $siteMetrics['leads']['by_page'][$page] = (int)($siteMetrics['leads']['by_page'][$page] ?? 0) + 1;
        }
    } else {
        $siteMetrics[$category][$event]['total']       = (int)($siteMetrics[$category][$event]['total'] ?? 0) + 1;
        $siteMetrics[$category][$event][$instructor] = (int)($siteMetrics[$category][$event][$instructor] ?? 0) + 1;
    }
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
}

if ($lockFp) {
    flock($lockFp, LOCK_UN);
    fclose($lockFp);
}

echo json_encode(['ok' => true]);