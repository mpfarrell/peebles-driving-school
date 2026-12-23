<?php
declare(strict_types=1);

/**
 * api/track.php
 * Normalized metrics ingestion endpoint for Peebles Driving School.
 * Enforces allowlists, strips PII, isolates tip utility/A/B metrics,
 * and records multi-touch contact granularity (method x instructor x funnel).
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

$storagePath = dirname(__DIR__) . '/admin/includes/storage.php';
if (!is_file($storagePath)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'storage_missing']);
    exit;
}
require_once $storagePath;

$raw = file_get_contents('php://input');
if ($raw === false || $raw === '' || strlen($raw) > 8192) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid_payload_size']);
    exit;
}

$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid_json']);
    exit;
}

$allowedPages = [
    'index.html',
    'services.html',
    'resources.html',
    'test-day.html',
    'show-me-tell-me.html',
    'test-readiness.html',
    'test-routes.html',
    'instructor-coaching.html',
    'ian.html',
    'martin.html',
    'reviews.html',
    'contact-us.html',
];

// --- Dedicated Tip Utility & A/B Branch (isolated from funnel/lead metrics) ---
$categoryRaw = isset($data['category']) ? strtolower(trim((string) $data['category'])) : '';
if ($categoryRaw === 'tip') {
    $event = strtolower(trim((string) ($data['event'] ?? '')));
    if (!in_array($event, ['open', 'vote', 'unvote'], true)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'unsupported_tip_event']);
        exit;
    }

    $tipId = preg_replace('/[^a-z0-9_.\-]/', '', strtolower(trim((string) ($data['tip_id'] ?? ''))));
    $tipId = substr((string) $tipId, 0, 64);
    if ($tipId === '') {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'missing_tip_id']);
        exit;
    }

    $variantRaw = strtoupper(trim((string) ($data['variant'] ?? '')));
    $variant    = in_array($variantRaw, ['A', 'B'], true) ? $variantRaw : null;

    if (!defined('PDS_PRIVATE_VOTES_FILE')) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'votes_storage_unconfigured']);
        exit;
    }

    pds_ensure_directories();
    $lockPath = (defined('PDS_PRIVATE_DATA_DIR') ? PDS_PRIVATE_DATA_DIR : dirname(PDS_PRIVATE_VOTES_FILE)) . '/.votes.lock';
    $lockFp   = @fopen($lockPath, 'c');
    if ($lockFp !== false) {
        @flock($lockFp, LOCK_EX);
    }

    try {
        $votes = pds_read_json(PDS_PRIVATE_VOTES_FILE, []);
        if (!is_array($votes)) {
            $votes = [];
        }

        if (!isset($votes[$tipId]) || !is_array($votes[$tipId])) {
            $votes[$tipId] = ['opens' => 0, 'good' => 0, 'bad' => 0];
        }
        $votes[$tipId]['opens'] = max(0, (int) ($votes[$tipId]['opens'] ?? 0));
        $votes[$tipId]['good']  = max(0, (int) ($votes[$tipId]['good'] ?? 0));
        $votes[$tipId]['bad']   = max(0, (int) ($votes[$tipId]['bad'] ?? 0));

        if ($variant !== null) {
            if (!isset($votes[$tipId]['variants']) || !is_array($votes[$tipId]['variants'])) {
                $votes[$tipId]['variants'] = [];
            }
            if (!isset($votes[$tipId]['variants'][$variant]) || !is_array($votes[$tipId]['variants'][$variant])) {
                $votes[$tipId]['variants'][$variant] = ['opens' => 0, 'good' => 0, 'bad' => 0];
            }
            $votes[$tipId]['variants'][$variant]['opens'] = max(0, (int) ($votes[$tipId]['variants'][$variant]['opens'] ?? 0));
            $votes[$tipId]['variants'][$variant]['good']  = max(0, (int) ($votes[$tipId]['variants'][$variant]['good'] ?? 0));
            $votes[$tipId]['variants'][$variant]['bad']   = max(0, (int) ($votes[$tipId]['variants'][$variant]['bad'] ?? 0));
        }

        if ($event === 'open') {
            $votes[$tipId]['opens']++;
            if ($variant !== null) {
                $votes[$tipId]['variants'][$variant]['opens']++;
            }
            if (!pds_write_json_atomic(PDS_PRIVATE_VOTES_FILE, $votes)) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'error' => 'persist_failed']);
                exit;
            }
        } else {
            $rating = $event === 'unvote'
                ? 'neutral'
                : preg_replace('/[^a-z0-9_.\-]/', '', strtolower(trim((string) ($data['rating'] ?? 'neutral'))));
            $prev = preg_replace('/[^a-z0-9_.\-]/', '', strtolower(trim((string) ($data['prev'] ?? 'neutral'))));

            $validRatings = ['good', 'bad', 'neutral'];
            if (!in_array($rating, $validRatings, true) || !in_array($prev, $validRatings, true)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'invalid_rating_value']);
                exit;
            }

            if (($prev === 'good' || $prev === 'bad') && $prev !== $rating) {
                $votes[$tipId][$prev] = max(0, (int) $votes[$tipId][$prev] - 1);
                if ($variant !== null) {
                    $votes[$tipId]['variants'][$variant][$prev] = max(0, (int) $votes[$tipId]['variants'][$variant][$prev] - 1);
                }
            }
            if (($rating === 'good' || $rating === 'bad') && $rating !== $prev) {
                $votes[$tipId][$rating] = (int) $votes[$tipId][$rating] + 1;
                if ($variant !== null) {
                    $votes[$tipId]['variants'][$variant][$rating] = (int) $votes[$tipId]['variants'][$variant][$rating] + 1;
                }
            }

            if (!pds_write_json_atomic(PDS_PRIVATE_VOTES_FILE, $votes)) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'error' => 'persist_failed']);
                exit;
            }
            if (function_exists('pds_publish_public_votes')) {
                pds_publish_public_votes($votes);
            }
        }
    } finally {
        if ($lockFp !== false) {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
    }

    $response = [
        'ok'       => true,
        'category' => 'tip',
        'event'    => $event,
        'tip_id'   => $tipId,
        'counts'   => [
            'opens' => (int) $votes[$tipId]['opens'],
            'good'  => (int) $votes[$tipId]['good'],
            'bad'   => (int) $votes[$tipId]['bad'],
        ],
    ];
    if ($variant !== null) {
        $response['variant'] = $variant;
    }

    http_response_code(202);
    echo json_encode($response);
    exit;
}

// --- Funnel Allowlists (server-authoritative) ---
$allowedCategories = [
    'test_day',
    'smtm',
    'test_readiness',
    'test_routes',
    'resources',
    'resources_funnel',
    'adi_coaching',
    'instructor_page',
    'online_booking',
    'services',
    'services_funnel',
    'index',
    'reviews',
    'contact',
    'book',
];

$allowedEvents = [
    'guide_mode',
    'checklist_progress',
    'model_answer_shown',
    'confident_count',
    'readiness_tier',
    'expand_card',
    'expand_competency',
    'resource_click',
    'book_cta_click',
    'dvsa_outbound_click',
    'service_cta_click',
    'cta_click',
    'mock_cta',
    'funnel_step',
    'calendly_invoked',
    'calendly_scheduled',
    'transmission_select',
    'google_review_cta',
    'contact_attempt',
    'contact_whatsapp',
    'contact_tel',
    'contact_form',
    'lead_submitted',
    'divert_whatsapp',
    'divert_tel',
    'click',
];

$allowedInstructors = ['ian', 'martin', 'both', 'unknown'];
$allowedMethods     = ['whatsapp', 'tel', 'form'];
$allowedDurations   = [60, 90, 120, 180];

$category = $categoryRaw;
$event    = isset($data['event']) ? strtolower(trim((string) $data['event'])) : '';
$page     = isset($data['page']) ? basename(trim((string) $data['page'])) : 'index.html';

if (!in_array($category, $allowedCategories, true) || !in_array($event, $allowedEvents, true)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'disallowed_event_or_category']);
    exit;
}

if (!in_array($page, $allowedPages, true)) {
    $page = 'other';
}

$instructor = isset($data['instructor']) ? strtolower(trim((string) $data['instructor'])) : 'unknown';
if (!in_array($instructor, $allowedInstructors, true)) {
    $instructor = 'unknown';
}

$method = null;
if (isset($data['method']) && $data['method'] !== '') {
    $candidateMethod = strtolower(trim((string) $data['method']));
    if (in_array($candidateMethod, $allowedMethods, true)) {
        $method = $candidateMethod;
    }
}

$dimension = null;
if (isset($data['dimension']) && $data['dimension'] !== '') {
    $dimension = preg_replace('/[^a-z0-9_:-]/i', '', substr((string) $data['dimension'], 0, 64));
}

$contextId = null;
if (isset($data['context_id']) && is_string($data['context_id'])) {
    if (preg_match('/^ctx_[a-z0-9_]{4,40}$/i', $data['context_id'])) {
        $contextId = $data['context_id'];
    }
}

// Sanitize safe meta keys only (no PII)
$metaIn = is_array($data['meta'] ?? null) ? $data['meta'] : [];
$meta   = [];

foreach (['origin_funnel', 'origin_page', 'origin_card', 'transmission', 'centre', 'duration_label', 'invocation_mode'] as $k) {
    if (isset($metaIn[$k]) && is_scalar($metaIn[$k])) {
        $meta[$k] = preg_replace('/[^a-z0-9_:-]/i', '', substr((string) $metaIn[$k], 0, 48));
    }
}

if (isset($metaIn['duration']) && is_numeric($metaIn['duration'])) {
    $dur = (int) $metaIn['duration'];
    if (in_array($dur, $allowedDurations, true)) {
        $meta['duration'] = $dur;
    }
}

// Optional numeric value (e.g., checklist count 0..8, readiness 0..6, confident count)
$value = null;
if (isset($data['value']) && is_numeric($data['value'])) {
    $num = (float) $data['value'];
    if (is_finite($num) && $num >= 0 && $num <= 100000) {
        $value = $num;
    }
}

// Lightweight per-IP rate limit (60 req / 60s) via temp file
$ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0') . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? ''));
$rateFile = sys_get_temp_dir() . '/pds_track_rl_' . substr($ipHash, 0, 16) . '.json';
$now = time();
$bucket = ['reset' => $now + 60, 'count' => 0];
if (is_file($rateFile)) {
    $decoded = json_decode((string) file_get_contents($rateFile), true);
    if (is_array($decoded) && isset($decoded['reset'], $decoded['count']) && $decoded['reset'] > $now) {
        $bucket = $decoded;
    }
}
$bucket['count']++;
@file_put_contents($rateFile, json_encode($bucket), LOCK_EX);
if ($bucket['count'] > 60) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'rate_limited']);
    exit;
}

$record = [
    'ts'         => $now,
    'page'       => $page,
    'category'   => $category,
    'event'      => $event,
    'instructor' => $instructor,
    'method'     => $method,
    'dimension'  => $dimension,
    'value'      => $value,
    'context_id' => $contextId,
    'meta'       => $meta,
];

$persisted = false;
if (function_exists('pds_metrics_append')) {
    $persisted = (bool) pds_metrics_append($record);
} else {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'storage_writer_unavailable']);
    exit;
}

if (!$persisted) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'persist_failed']);
    exit;
}

http_response_code(202);
echo json_encode([
    'ok'         => true,
    'category'   => $category,
    'event'      => $event,
    'instructor' => $instructor,
    'method'     => $method,
]);