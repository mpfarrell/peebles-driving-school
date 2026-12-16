<?php
// ==========================================================================
// api/track.php — Anonymous Telemetry, Funnel & Tip Vote/Unvote Ingestion
// ==========================================================================
// CONTENTS & SECTIONS:
//   1. Storage Bootstrap, JSON Headers & Request Validation
//   2. Input Sanitisers (pds_clean_key & pds_clean_variant)
//   3. Instructor Tip Telemetry (open, vote, unvote + A/B variant -> tips-metrics.json + public-votes.json)
//   4. Lead, Offer & Interactive Funnel Telemetry (site-metrics.json & offers-metrics.json)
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

function pds_clean_variant(mixed $val): string
{
    $v = strtoupper(trim((string)$val));
    return in_array($v, ['A', 'B'], true) ? $v : 'A';
}

$category = pds_clean_key((string)($data['category'] ?? ''), 32);
$event    = pds_clean_key((string)($data['event'] ?? ''), 32);
$page     = pds_clean_key((string)($data['page'] ?? 'unknown'), 64);

// --------------------------------------------------------------------------
// 3. Instructor Tip Open / Vote / Unvote Handling (with A/B Variant Support)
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

    $variant = pds_clean_variant($data['variant'] ?? 'A');

    $lockFp = fopen(PDS_PRIVATE_DATA_DIR . '/.votes.lock', 'c');
    if ($lockFp) {
        flock($lockFp, LOCK_EX);
    }

    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    $votes       = pds_read_json(PDS_PRIVATE_VOTES_FILE, []);

    if (!isset($votes[$tipId]) || !is_array($votes[$tipId])) {
        $votes[$tipId] = ['opens' => 0, 'good' => 0, 'bad' => 0];
    }

    // Backfill legacy opens from site-metrics.json into tips-metrics.json if needed
    $legacySiteOpens = max(
        (int)($siteMetrics['instructor_tip']['opens'][$tipId] ?? 0),
        (int)($siteMetrics['instructor_tips']['by_tip'][$tipId]['opens'] ?? 0)
    );
    $baseOpens = max((int)($votes[$tipId]['opens'] ?? 0), $legacySiteOpens);
    $votes[$tipId]['opens'] = $baseOpens;
    $votes[$tipId]['good']  = max(0, (int)($votes[$tipId]['good'] ?? 0));
    $votes[$tipId]['bad']   = max(0, (int)($votes[$tipId]['bad'] ?? 0));

    // Initialise variant buckets; attribute any pre-A/B historical totals to Variant A
    if (!isset($votes[$tipId]['variants']) || !is_array($votes[$tipId]['variants'])) {
        $votes[$tipId]['variants'] = [
            'A' => [
                'opens' => $votes[$tipId]['opens'],
                'good'  => $votes[$tipId]['good'],
                'bad'   => $votes[$tipId]['bad'],
            ],
            'B' => [
                'opens' => 0,
                'good'  => 0,
                'bad'   => 0,
            ],
        ];
    } else {
        foreach (['A', 'B'] as $vk) {
            if (!isset($votes[$tipId]['variants'][$vk]) || !is_array($votes[$tipId]['variants'][$vk])) {
                $votes[$tipId]['variants'][$vk] = ['opens' => 0, 'good' => 0, 'bad' => 0];
            } else {
                $votes[$tipId]['variants'][$vk]['opens'] = max(0, (int)($votes[$tipId]['variants'][$vk]['opens'] ?? 0));
                $votes[$tipId]['variants'][$vk]['good']  = max(0, (int)($votes[$tipId]['variants'][$vk]['good'] ?? 0));
                $votes[$tipId]['variants'][$vk]['bad']   = max(0, (int)($votes[$tipId]['variants'][$vk]['bad'] ?? 0));
            }
        }
    }

    if ($event === 'open') {
        $nextTotalOpens = $baseOpens + 1;
        $siteMetrics['instructor_tip']['opens'][$tipId] = $nextTotalOpens;
        $votes[$tipId]['opens'] = $nextTotalOpens;
        $votes[$tipId]['variants'][$variant]['opens']++;

        pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
        pds_write_json_atomic(PDS_PRIVATE_VOTES_FILE, $votes);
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
            $votes[$tipId][$prev] = max(0, (int)$votes[$tipId][$prev] - 1);
            $votes[$tipId]['variants'][$variant][$prev] = max(0, (int)$votes[$tipId]['variants'][$variant][$prev] - 1);
        }

        // Increment new vote if rating is good or bad
        if (($rating === 'good' || $rating === 'bad') && $rating !== $prev) {
            $votes[$tipId][$rating] = max(0, (int)$votes[$tipId][$rating]) + 1;
            $votes[$tipId]['variants'][$variant][$rating] = max(0, (int)$votes[$tipId]['variants'][$variant][$rating]) + 1;
        }

        pds_write_json_atomic(PDS_PRIVATE_VOTES_FILE, $votes);
        pds_publish_public_votes($votes);
    }

    if ($lockFp) {
        flock($lockFp, LOCK_UN);
        fclose($lockFp);
    }

    echo json_encode([
        'ok'      => true,
        'tip_id'  => $tipId,
        'variant' => $variant,
        'counts'  => [
            'good' => (int)$votes[$tipId]['good'],
            'bad'  => (int)$votes[$tipId]['bad'],
        ],
    ]);
    exit;
}

// --------------------------------------------------------------------------
// 4. General Lead, Offer & Funnel Telemetry
// --------------------------------------------------------------------------
$allowedCategories = [
    'lead',
    'mock_funnel',
    'readiness_funnel',
    'test_day_funnel',
    'resources_funnel',
    'offer',
    'online_booking',
    'adi_coaching',
    'smtm_funnel',
    'transmission_selector',
];
if (!in_array($category, $allowedCategories, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unsupported category']);
    exit;
}

if ($category === 'transmission_selector' && !in_array($event, ['choice_select', 'cta_click'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unsupported transmission selector event']);
    exit;
}

$todayKey   = gmdate('Y-m-d');
$instructor = pds_clean_key((string)($data['instructor'] ?? 'general'), 48);
$skipPage   = !empty($data['skip_page']);

$lockFp = fopen(PDS_PRIVATE_DATA_DIR . '/.metrics.lock', 'c');
if ($lockFp) {
    flock($lockFp, LOCK_EX);
}

if ($category === 'offer') {
    $allowedOfferEvents = ['read_more', 'claim', 'form_submit', 'dismiss'];
    if (!in_array($event, $allowedOfferEvents, true)) {
        if ($lockFp) {
            flock($lockFp, LOCK_UN);
            fclose($lockFp);
        }
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Unsupported offer event']);
        exit;
    }
    $offerId      = pds_clean_key((string)($data['offer_id'] ?? 'unknown'), 64);
    $offerMetrics = pds_read_json(PDS_PRIVATE_OFFER_METRICS_FILE, []);
    $offerMetrics[$offerId][$event] = (int)($offerMetrics[$offerId][$event] ?? 0) + 1;
    $offerMetrics[$offerId]['daily'][$todayKey] = (int)($offerMetrics[$offerId]['daily'][$todayKey] ?? 0) + 1;
    pds_write_json_atomic(PDS_PRIVATE_OFFER_METRICS_FILE, $offerMetrics);
} elseif ($category === 'resources_funnel') {
    $targetKey   = $instructor !== '' ? $instructor : 'unknown';
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);

    $siteMetrics['resources_funnel'][$event]['total']                 = (int)($siteMetrics['resources_funnel'][$event]['total'] ?? 0) + 1;
    $siteMetrics['resources_funnel'][$event]['by_target'][$targetKey] = (int)($siteMetrics['resources_funnel'][$event]['by_target'][$targetKey] ?? 0) + 1;
    $siteMetrics['resources_funnel']['daily'][$todayKey]              = (int)($siteMetrics['resources_funnel']['daily'][$todayKey] ?? 0) + 1;

    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'smtm_funnel') {
    $choiceKey   = pds_clean_key((string)($data['choice'] ?? 'general'), 48);
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);

    $siteMetrics['smtm_funnel'][$event]['total']                 = (int)($siteMetrics['smtm_funnel'][$event]['total'] ?? 0) + 1;
    $siteMetrics['smtm_funnel'][$event]['by_choice'][$choiceKey] = (int)($siteMetrics['smtm_funnel'][$event]['by_choice'][$choiceKey] ?? 0) + 1;
    $siteMetrics['smtm_funnel']['daily'][$todayKey]              = (int)($siteMetrics['smtm_funnel']['daily'][$todayKey] ?? 0) + 1;

    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'online_booking') {
    $durationKey = pds_clean_key((string)($data['duration'] ?? '60'), 16);
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);

    $siteMetrics['online_booking']['total']                      = (int)($siteMetrics['online_booking']['total'] ?? 0) + 1;
    $siteMetrics['online_booking']['by_duration'][$durationKey]  = (int)($siteMetrics['online_booking']['by_duration'][$durationKey] ?? 0) + 1;
    $siteMetrics['online_booking']['by_instructor'][$instructor] = (int)($siteMetrics['online_booking']['by_instructor'][$instructor] ?? 0) + 1;
    $siteMetrics['online_booking']['daily'][$todayKey]           = (int)($siteMetrics['online_booking']['daily'][$todayKey] ?? 0) + 1;

    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'adi_coaching') {
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    $step        = pds_clean_key((string)($data['step'] ?? ''), 32);
    $competency  = pds_clean_key((string)($data['competency'] ?? ''), 48);

    if ($event === 'funnel_step' && $step !== '') {
        $siteMetrics['adi_coaching']['funnel'][$step] = (int)($siteMetrics['adi_coaching']['funnel'][$step] ?? 0) + 1;
    } else {
        $siteMetrics['adi_coaching']['toggles']['total'] = (int)($siteMetrics['adi_coaching']['toggles']['total'] ?? 0) + 1;
        $siteMetrics['adi_coaching']['toggles']['by_event'][$event] = (int)($siteMetrics['adi_coaching']['toggles']['by_event'][$event] ?? 0) + 1;
        if ($competency !== '') {
            $siteMetrics['adi_coaching']['toggles']['by_competency'][$competency] = (int)($siteMetrics['adi_coaching']['toggles']['by_competency'][$competency] ?? 0) + 1;
        }
    }
    $siteMetrics['adi_coaching']['daily'][$todayKey] = (int)($siteMetrics['adi_coaching']['daily'][$todayKey] ?? 0) + 1;

    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'transmission_selector') {
    $choice      = pds_clean_key((string)($data['choice'] ?? 'unknown'), 32);
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);

    $siteMetrics['transmission_selector'][$event]['total']             = (int)($siteMetrics['transmission_selector'][$event]['total'] ?? 0) + 1;
    $siteMetrics['transmission_selector'][$event]['by_choice'][$choice] = (int)($siteMetrics['transmission_selector'][$event]['by_choice'][$choice] ?? 0) + 1;
    $siteMetrics['transmission_selector']['daily'][$todayKey]          = (int)($siteMetrics['transmission_selector']['daily'][$todayKey] ?? 0) + 1;

    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'mock_funnel') {
    $centre = pds_clean_key((string)($data['centre'] ?? $instructor), 32);
    if (!in_array($centre, ['peebles', 'galashiels', 'general'], true)) {
        $centre = 'general';
    }
    $instKey = $instructor !== '' ? $instructor : 'general';

    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    $siteMetrics['mock_funnel'][$event]['total']                 = (int)($siteMetrics['mock_funnel'][$event]['total'] ?? 0) + 1;
    $siteMetrics['mock_funnel'][$event][$centre]                 = (int)($siteMetrics['mock_funnel'][$event][$centre] ?? 0) + 1;
    $siteMetrics['mock_funnel']['by_centre'][$event][$centre]    = (int)($siteMetrics['mock_funnel']['by_centre'][$event][$centre] ?? 0) + 1;

    if ($event === 'form_submit') {
        $siteMetrics['mock_funnel']['by_centre_instructor'][$event][$centre][$instKey] =
            (int)($siteMetrics['mock_funnel']['by_centre_instructor'][$event][$centre][$instKey] ?? 0) + 1;
    }

    $siteMetrics['mock_funnel']['daily'][$todayKey] = (int)($siteMetrics['mock_funnel']['daily'][$todayKey] ?? 0) + 1;
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'readiness_funnel') {
    $tierKey        = pds_clean_key((string)($data['tier'] ?? $instructor), 32);
    if ($tierKey === '') {
        $tierKey = 'general';
    }
    $typeKey        = pds_clean_key((string)($data['type'] ?? ''), 32);
    $destinationKey = pds_clean_key((string)($data['destination'] ?? ''), 48);
    $instKey        = $instructor !== '' ? $instructor : 'general';

    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    $siteMetrics['readiness_funnel'][$event]['total']             = (int)($siteMetrics['readiness_funnel'][$event]['total'] ?? 0) + 1;
    $siteMetrics['readiness_funnel'][$event][$tierKey]            = (int)($siteMetrics['readiness_funnel'][$event][$tierKey] ?? 0) + 1;
    $siteMetrics['readiness_funnel']['by_tier'][$event][$tierKey] = (int)($siteMetrics['readiness_funnel']['by_tier'][$event][$tierKey] ?? 0) + 1;

    if ($typeKey !== '') {
        $siteMetrics['readiness_funnel']['by_type'][$event][$typeKey] =
            (int)($siteMetrics['readiness_funnel']['by_type'][$event][$typeKey] ?? 0) + 1;
    }

    if ($destinationKey !== '') {
        $siteMetrics['readiness_funnel']['by_destination'][$event][$destinationKey] =
            (int)($siteMetrics['readiness_funnel']['by_destination'][$event][$destinationKey] ?? 0) + 1;
    }

    if ($event === 'form_submit') {
        $siteMetrics['readiness_funnel']['by_instructor'][$event][$instKey] =
            (int)($siteMetrics['readiness_funnel']['by_instructor'][$event][$instKey] ?? 0) + 1;
        $siteMetrics['readiness_funnel']['by_tier_instructor'][$event][$tierKey][$instKey] =
            (int)($siteMetrics['readiness_funnel']['by_tier_instructor'][$event][$tierKey][$instKey] ?? 0) + 1;
    }

    $siteMetrics['readiness_funnel']['daily'][$todayKey] = (int)($siteMetrics['readiness_funnel']['daily'][$todayKey] ?? 0) + 1;
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'test_day_funnel') {
    $stageKey       = pds_clean_key((string)($data['stage'] ?? ''), 32);
    $modeKey        = pds_clean_key((string)($data['mode'] ?? ''), 24);
    $itemKey        = pds_clean_key((string)($data['item'] ?? ''), 32);
    $destinationKey = pds_clean_key((string)($data['destination'] ?? ''), 48);
    $typeKey        = pds_clean_key((string)($data['type'] ?? ''), 32);
    $instKey        = $instructor !== '' ? $instructor : 'general';

    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    $siteMetrics['test_day_funnel'][$event]['total'] = (int)($siteMetrics['test_day_funnel'][$event]['total'] ?? 0) + 1;

    if ($stageKey !== '') {
        $siteMetrics['test_day_funnel']['by_stage'][$event][$stageKey] =
            (int)($siteMetrics['test_day_funnel']['by_stage'][$event][$stageKey] ?? 0) + 1;
    }
    if ($modeKey !== '') {
        $siteMetrics['test_day_funnel']['by_mode'][$event][$modeKey] =
            (int)($siteMetrics['test_day_funnel']['by_mode'][$event][$modeKey] ?? 0) + 1;
    }
    if ($itemKey !== '') {
        $siteMetrics['test_day_funnel']['by_item'][$event][$itemKey] =
            (int)($siteMetrics['test_day_funnel']['by_item'][$event][$itemKey] ?? 0) + 1;
    }
    if ($destinationKey !== '') {
        $siteMetrics['test_day_funnel']['by_destination'][$event][$destinationKey] =
            (int)($siteMetrics['test_day_funnel']['by_destination'][$event][$destinationKey] ?? 0) + 1;
    }
    if ($typeKey !== '') {
        $siteMetrics['test_day_funnel']['by_type'][$event][$typeKey] =
            (int)($siteMetrics['test_day_funnel']['by_type'][$event][$typeKey] ?? 0) + 1;
    }
    if ($event === 'form_submit') {
        $siteMetrics['test_day_funnel']['by_instructor'][$event][$instKey] =
            (int)($siteMetrics['test_day_funnel']['by_instructor'][$event][$instKey] ?? 0) + 1;
    }

    $siteMetrics['test_day_funnel']['daily'][$todayKey] = (int)($siteMetrics['test_day_funnel']['daily'][$todayKey] ?? 0) + 1;
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} else {
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    if ($category === 'lead') {
        $siteMetrics['leads']['by_channel'][$event]         = (int)($siteMetrics['leads']['by_channel'][$event] ?? 0) + 1;
        $siteMetrics['leads']['by_instructor'][$instructor] = (int)($siteMetrics['leads']['by_instructor'][$instructor] ?? 0) + 1;
        $siteMetrics['leads']['daily'][$todayKey]           = (int)($siteMetrics['leads']['daily'][$todayKey] ?? 0) + 1;
        if (!$skipPage && $page !== '') {
            $siteMetrics['leads']['by_page'][$page] = (int)($siteMetrics['leads']['by_page'][$page] ?? 0) + 1;
        }
    } else {
        $siteMetrics[$category][$event]['total']       = (int)($siteMetrics[$category][$event]['total'] ?? 0) + 1;
        $siteMetrics[$category][$event][$instructor] = (int)($siteMetrics[$category][$event][$instructor] ?? 0) + 1;
        $siteMetrics[$category]['daily'][$todayKey]    = (int)($siteMetrics[$category]['daily'][$todayKey] ?? 0) + 1;
    }
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
}

if ($lockFp) {
    flock($lockFp, LOCK_UN);
    fclose($lockFp);
}

echo json_encode(['ok' => true]);