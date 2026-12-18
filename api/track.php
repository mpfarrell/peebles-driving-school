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

function pds_inc(?array &$arr, string $key, int $by = 1): void
{
    if ($key === '') {
        return;
    }
    if (!is_array($arr)) {
        $arr = [];
    }
    $arr[$key] = (int)($arr[$key] ?? 0) + $by;
}

function pds_record_dated_bucket(?array &$bucket, string $dayKey, string $event, string $detail = ''): void
{
    if (!is_array($bucket)) {
        $bucket = [];
    }
    pds_inc($bucket['daily'], $dayKey);
    pds_inc($bucket['by_date'][$dayKey], $event);
    if ($detail !== '') {
        pds_inc($bucket['by_date_detail'][$dayKey][$event], $detail);
    }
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
    'services_funnel',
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

if ($category === 'transmission_selector' && !in_array($event, ['choice_select', 'cta_click', 'whatsapp', 'phone', 'form_submit'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unsupported transmission selector event']);
    exit;
}

$funnelLeadOnlyCategories = ['services_funnel', 'smtm_funnel', 'resources_funnel'];
if (in_array($category, $funnelLeadOnlyCategories, true) && !in_array($event, ['whatsapp', 'phone', 'form_submit', 'resource_click', 'book_click', 'filter_select', 'simulate_pair', 'reset_list', 'reveal_answer', 'mark_confident', 'unmark_confident', 'cta_click', 'nav_link'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unsupported funnel event']);
    exit;
}

$todayKey   = gmdate('Y-m-d');
$instructor = pds_clean_key((string)($data['instructor'] ?? 'general'), 48);
$instKey    = $instructor !== '' ? $instructor : 'general';
$isLeadEv   = in_array($event, ['form_submit', 'whatsapp', 'phone'], true);
$skipPage   = !empty($data['skip_page']);

$lockFp = fopen(PDS_PRIVATE_DATA_DIR . '/.metrics.lock', 'c');
if ($lockFp) {
    flock($lockFp, LOCK_EX);
}

if ($category === 'offer') {
    $allowedOfferEvents = ['read_more', 'claim', 'form_submit', 'dismiss', 'whatsapp', 'phone'];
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
    if (!is_array($offerMetrics)) {
        $offerMetrics = [];
    }
    if (!is_array($offerMetrics[$offerId] ?? null)) {
        $offerMetrics[$offerId] = [];
    }

    pds_inc($offerMetrics[$offerId], $event);
    pds_inc($offerMetrics[$offerId]['daily'], $todayKey);
    pds_inc($offerMetrics[$offerId]['by_date'][$todayKey], $event);
    if (!empty($isLeadEv)) {
        pds_inc($offerMetrics[$offerId]['by_instructor'][$event], $instKey);
        pds_inc($offerMetrics[$offerId]['by_date_instructor'][$todayKey][$event], $instKey);
    }
    pds_write_json_atomic(PDS_PRIVATE_OFFER_METRICS_FILE, $offerMetrics);
} elseif ($category === 'services_funnel') {
    $serviceKey  = pds_clean_key((string)($data['service'] ?? 'general'), 64);
    if ($serviceKey === '') {
        $serviceKey = 'general';
    }
    $stepKey     = pds_clean_key((string)($data['step'] ?? ''), 32);
    $sourcePage  = pds_clean_key((string)($data['source_page'] ?? $page), 64);
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);

    pds_inc($siteMetrics['services_funnel'][$event], 'total');
    pds_inc($siteMetrics['services_funnel'][$event]['by_service'], $serviceKey);
    if ($stepKey !== '') {
        pds_inc($siteMetrics['services_funnel']['funnel'], $stepKey);
    }
    if ($sourcePage !== '') {
        pds_inc($siteMetrics['services_funnel']['by_source_page'][$event], $sourcePage);
    }
    if ($isLeadEv) {
        pds_inc($siteMetrics['services_funnel']['by_channel'], $event);
        pds_inc($siteMetrics['services_funnel']['by_instructor'][$event], $instKey);
        pds_inc($siteMetrics['services_funnel']['by_service_instructor'][$event][$serviceKey], $instKey);
        pds_inc($siteMetrics['services_funnel']['by_date_instructor'][$todayKey][$event], $instKey);
    }

    $detailKey = $serviceKey;
    pds_record_dated_bucket($siteMetrics['services_funnel'], $todayKey, $event, $detailKey);

    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'resources_funnel') {
    $targetKey  = pds_clean_key((string)($data['target'] ?? $instructor), 64);
    if ($targetKey === '') {
        $targetKey = 'unknown';
    }
    $sourcePage = pds_clean_key((string)($data['source_page'] ?? $page), 64);
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);

    pds_inc($siteMetrics['resources_funnel'][$event], 'total');
    pds_inc($siteMetrics['resources_funnel'][$event]['by_target'], $targetKey);
    if ($sourcePage !== '') {
        pds_inc($siteMetrics['resources_funnel']['by_source_page'][$event], $sourcePage);
    }
    if ($isLeadEv) {
        pds_inc($siteMetrics['resources_funnel']['by_instructor'][$event], $instKey);
        pds_inc($siteMetrics['resources_funnel']['by_date_instructor'][$todayKey][$event], $instKey);
    }
    pds_record_dated_bucket($siteMetrics['resources_funnel'], $todayKey, $event, $targetKey);

    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'smtm_funnel') {
    $choiceKey   = pds_clean_key((string)($data['choice'] ?? 'general'), 48);
    if ($choiceKey === '') {
        $choiceKey = 'general';
    }
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);

    pds_inc($siteMetrics['smtm_funnel'][$event], 'total');
    pds_inc($siteMetrics['smtm_funnel'][$event]['by_choice'], $choiceKey);
    if ($isLeadEv) {
        pds_inc($siteMetrics['smtm_funnel']['by_channel'], $event);
        pds_inc($siteMetrics['smtm_funnel']['by_instructor'][$event], $instKey);
        pds_inc($siteMetrics['smtm_funnel']['by_choice_instructor'][$event][$choiceKey], $instKey);
        pds_inc($siteMetrics['smtm_funnel']['by_date_instructor'][$todayKey][$event], $instKey);
    }
    pds_record_dated_bucket($siteMetrics['smtm_funnel'], $todayKey, $event, $choiceKey);

    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'online_booking') {
    $durationKey = pds_clean_key((string)($data['duration'] ?? '60'), 16);
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);

    pds_inc($siteMetrics['online_booking'], 'total');
    pds_inc($siteMetrics['online_booking']['by_duration'], $durationKey);
    pds_inc($siteMetrics['online_booking']['by_instructor'], $instKey);
    pds_inc($siteMetrics['online_booking']['by_date_instructor'][$todayKey], $instKey);
    pds_record_dated_bucket($siteMetrics['online_booking'], $todayKey, $event !== '' ? $event : 'click', $durationKey);

    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'adi_coaching') {
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    $step        = pds_clean_key((string)($data['step'] ?? ''), 32);
    $competency  = pds_clean_key((string)($data['competency'] ?? ''), 48);
    $sourcePage  = pds_clean_key((string)($data['source_page'] ?? $page), 64);
    $detailKey   = '';

    if ($event === 'funnel_step') {
        if ($step !== '') {
            pds_inc($siteMetrics['adi_coaching']['funnel'], $step);
            $detailKey = $step;
        }
    } elseif ($isLeadEv) {
        if ($step !== '') {
            pds_inc($siteMetrics['adi_coaching']['funnel'], $step);
        }
        pds_inc($siteMetrics['adi_coaching']['by_channel'], $event);
        pds_inc($siteMetrics['adi_coaching']['by_instructor'][$event], $instKey);
        pds_inc($siteMetrics['adi_coaching']['by_date_instructor'][$todayKey][$event], $instKey);
        if ($sourcePage !== '') {
            pds_inc($siteMetrics['adi_coaching']['by_source_page'][$event], $sourcePage);
        }
        $detailKey = $step !== '' ? $step : $instKey;
    } else {
        pds_inc($siteMetrics['adi_coaching']['toggles'], 'total');
        pds_inc($siteMetrics['adi_coaching']['toggles']['by_event'], $event);
        if ($competency !== '') {
            pds_inc($siteMetrics['adi_coaching']['toggles']['by_competency'], $competency);
            $detailKey = $competency;
        }
    }

    pds_record_dated_bucket($siteMetrics['adi_coaching'], $todayKey, $event, $detailKey);

    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'transmission_selector') {
    $choice      = pds_clean_key((string)($data['choice'] ?? 'unknown'), 32);
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);

    pds_inc($siteMetrics['transmission_selector'][$event], 'total');
    pds_inc($siteMetrics['transmission_selector'][$event]['by_choice'], $choice);
    pds_inc($siteMetrics['transmission_selector']['by_instructor'][$event], $instKey);
    pds_record_dated_bucket($siteMetrics['transmission_selector'], $todayKey, $event, $choice);

    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'mock_funnel') {
    $centre = pds_clean_key((string)($data['centre'] ?? $instructor), 32);
    if (!in_array($centre, ['peebles', 'galashiels', 'general'], true)) {
        $centre = 'general';
    }

    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    pds_inc($siteMetrics['mock_funnel'][$event], 'total');
    pds_inc($siteMetrics['mock_funnel'][$event], $centre);
    pds_inc($siteMetrics['mock_funnel']['by_centre'][$event], $centre);

    if ($isLeadEv) {
        pds_inc($siteMetrics['mock_funnel']['by_instructor'][$event], $instKey);
        pds_inc($siteMetrics['mock_funnel']['by_centre_instructor'][$event][$centre], $instKey);
        pds_inc($siteMetrics['mock_funnel']['by_date_instructor'][$todayKey][$event], $instKey);
    }

    pds_record_dated_bucket($siteMetrics['mock_funnel'], $todayKey, $event, $centre);
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'readiness_funnel') {
    $tierKey        = pds_clean_key((string)($data['tier'] ?? $instructor), 32);
    if ($tierKey === '') {
        $tierKey = 'general';
    }
    $typeKey        = pds_clean_key((string)($data['type'] ?? ''), 32);
    $destinationKey = pds_clean_key((string)($data['destination'] ?? ''), 48);

    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    pds_inc($siteMetrics['readiness_funnel'][$event], 'total');
    pds_inc($siteMetrics['readiness_funnel'][$event], $tierKey);
    pds_inc($siteMetrics['readiness_funnel']['by_tier'][$event], $tierKey);

    if ($typeKey !== '') {
        pds_inc($siteMetrics['readiness_funnel']['by_type'][$event], $typeKey);
    }

    if ($destinationKey !== '') {
        pds_inc($siteMetrics['readiness_funnel']['by_destination'][$event], $destinationKey);
    }

    if ($isLeadEv) {
        pds_inc($siteMetrics['readiness_funnel']['by_instructor'][$event], $instKey);
        pds_inc($siteMetrics['readiness_funnel']['by_tier_instructor'][$event][$tierKey], $instKey);
        pds_inc($siteMetrics['readiness_funnel']['by_date_instructor'][$todayKey][$event], $instKey);
    }

    $detailKey = $typeKey !== '' ? $typeKey : ($destinationKey !== '' ? $destinationKey : $tierKey);
    pds_record_dated_bucket($siteMetrics['readiness_funnel'], $todayKey, $event, $detailKey);
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'test_day_funnel') {
    $stageKey       = pds_clean_key((string)($data['stage'] ?? ''), 32);
    $modeKey        = pds_clean_key((string)($data['mode'] ?? ''), 24);
    $itemKey        = pds_clean_key((string)($data['item'] ?? ''), 32);
    $destinationKey = pds_clean_key((string)($data['destination'] ?? ''), 48);
    $typeKey        = pds_clean_key((string)($data['type'] ?? ''), 32);

    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    pds_inc($siteMetrics['test_day_funnel'][$event], 'total');

    if ($stageKey !== '') {
        pds_inc($siteMetrics['test_day_funnel']['by_stage'][$event], $stageKey);
    }
    if ($modeKey !== '') {
        pds_inc($siteMetrics['test_day_funnel']['by_mode'][$event], $modeKey);
    }
    if ($itemKey !== '') {
        pds_inc($siteMetrics['test_day_funnel']['by_item'][$event], $itemKey);
    }
    if ($destinationKey !== '') {
        pds_inc($siteMetrics['test_day_funnel']['by_destination'][$event], $destinationKey);
    }
    if ($typeKey !== '') {
        pds_inc($siteMetrics['test_day_funnel']['by_type'][$event], $typeKey);
    }
    if ($isLeadEv) {
        pds_inc($siteMetrics['test_day_funnel']['by_instructor'][$event], $instKey);
        pds_inc($siteMetrics['test_day_funnel']['by_date_instructor'][$todayKey][$event], $instKey);
    }

    $detailKey = $itemKey !== '' ? $itemKey : ($destinationKey !== '' ? $destinationKey : ($typeKey !== '' ? $typeKey : ($stageKey !== '' ? $stageKey : $modeKey)));
    pds_record_dated_bucket($siteMetrics['test_day_funnel'], $todayKey, $event, $detailKey);
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} else {
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    if ($category === 'lead') {
        pds_inc($siteMetrics['leads']['by_channel'], $event);
        pds_inc($siteMetrics['leads']['by_instructor'], $instKey);
        pds_inc($siteMetrics['leads']['by_channel_instructor'][$event], $instKey);
        pds_inc($siteMetrics['leads']['daily'], $todayKey);
        pds_inc($siteMetrics['leads']['by_date'][$todayKey], $event);
        pds_inc($siteMetrics['leads']['by_date_instructor'][$todayKey][$instKey], $event);
        if (!$skipPage && $page !== '') {
            pds_inc($siteMetrics['leads']['by_page'], $page);
        }
    } else {
        pds_inc($siteMetrics[$category][$event], 'total');
        pds_inc($siteMetrics[$category][$event], $instKey);
        pds_record_dated_bucket($siteMetrics[$category], $todayKey, $event, $instKey);
    }
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
}

if ($lockFp) {
    flock($lockFp, LOCK_UN);
    fclose($lockFp);
}

echo json_encode(['ok' => true]);