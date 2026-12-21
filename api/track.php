<?php
// ==========================================================================
// api/track.php — Anonymous Telemetry, Funnel & Tip Vote/Unvote Ingestion
// ==========================================================================
// CONTENTS & SECTIONS:
//   1. Storage Bootstrap, JSON Headers & Request Validation
//   2. Input Sanitisers & Normalisers
//   3. Canonical Metric Writers (Offers by_date & Funnel Helpers)
//   4. Instructor Tip Telemetry (consolidated tips-metrics.json + public-votes.json)
//   5. General Lead, Offer & Funnel Telemetry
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

if (defined('PDS_TRACK_NO_EXECUTE') && PDS_TRACK_NO_EXECUTE) {
    return;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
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
// 2. Input Sanitisers & Normalisers
// --------------------------------------------------------------------------
function pds_clean_key(string $val, int $maxLen = 64): string
{
    $clean = preg_replace('/[^a-zA-Z0-9_.\-]/', '', $val);
    return substr((string)$clean, 0, $maxLen);
}

function pds_clean_variant(mixed $val): ?string
{
    $v = strtoupper(trim((string)$val));
    return in_array($v, ['A', 'B'], true) ? $v : null;
}

function pds_normalize_instructor(string $category, string $instructor): string
{
    $scopedCategories = ['offer', 'adi_coaching'];
    if (!in_array($category, $scopedCategories, true)) {
        return 'general';
    }
    $clean = strtolower(pds_clean_key($instructor, 48));
    return $clean !== '' ? $clean : 'general';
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

// --------------------------------------------------------------------------
// 3. Canonical Metric Writers
// --------------------------------------------------------------------------
function pds_record_offer_event(
    array &$offerMetrics,
    string $offerId,
    string $dayKey,
    string $event,
    string $instructor = 'general'
): void {
    $offerKey = $offerId !== '' ? $offerId : 'unknown';
    $instKey  = pds_normalize_instructor('offer', $instructor);

    if (!isset($offerMetrics[$offerKey]) || !is_array($offerMetrics[$offerKey])) {
        $offerMetrics[$offerKey] = ['by_date' => []];
    }
    if (!isset($offerMetrics[$offerKey]['by_date']) || !is_array($offerMetrics[$offerKey]['by_date'])) {
        $offerMetrics[$offerKey]['by_date'] = [];
    }
    if (!isset($offerMetrics[$offerKey]['by_date'][$dayKey]) || !is_array($offerMetrics[$offerKey]['by_date'][$dayKey])) {
        $offerMetrics[$offerKey]['by_date'][$dayKey] = [];
    }

    $attributedEvents = ['claim', 'whatsapp', 'phone', 'form_submit'];
    if (in_array($event, $attributedEvents, true)) {
        $current = $offerMetrics[$offerKey]['by_date'][$dayKey][$event] ?? null;
        if (!is_array($current)) {
            $current = ['total' => 0, 'by_instructor' => []];
        }
        $current['total'] = (int)($current['total'] ?? 0) + 1;
        if (!isset($current['by_instructor']) || !is_array($current['by_instructor'])) {
            $current['by_instructor'] = [];
        }
        $current['by_instructor'][$instKey] = (int)($current['by_instructor'][$instKey] ?? 0) + 1;
        $offerMetrics[$offerKey]['by_date'][$dayKey][$event] = $current;
        return;
    }

    $offerMetrics[$offerKey]['by_date'][$dayKey][$event] =
        (int)($offerMetrics[$offerKey]['by_date'][$dayKey][$event] ?? 0) + 1;
}

$category = pds_clean_key((string)($data['category'] ?? ''), 32);
$event    = pds_clean_key((string)($data['event'] ?? ''), 32);
$page     = pds_clean_key((string)($data['page'] ?? 'unknown'), 64);

// --------------------------------------------------------------------------
// 4. Instructor Tip Open / Vote / Unvote Handling (Consolidated Store)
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

    // In Section 4 (Instructor Tip Open / Vote / Unvote Handling):
    $variant = pds_clean_variant($data['variant'] ?? null);

    $lockFp = fopen(PDS_PRIVATE_DATA_DIR . '/.votes.lock', 'c');
    if ($lockFp) {
        flock($lockFp, LOCK_EX);
    }

    $votes = pds_read_json(PDS_PRIVATE_VOTES_FILE, []);
    if (!is_array($votes)) {
        $votes = [];
    }

    if (!isset($votes[$tipId]) || !is_array($votes[$tipId])) {
        $votes[$tipId] = ['opens' => 0, 'good' => 0, 'bad' => 0];
    }

    $votes[$tipId]['opens'] = max(0, (int)($votes[$tipId]['opens'] ?? 0));
    $votes[$tipId]['good']  = max(0, (int)($votes[$tipId]['good'] ?? 0));
    $votes[$tipId]['bad']   = max(0, (int)($votes[$tipId]['bad'] ?? 0));

    $ensureVariantBucket = static function (array &$tipEntry, string $vk): void {
        if (!isset($tipEntry['variants']) || !is_array($tipEntry['variants'])) {
            $tipEntry['variants'] = [];
        }
        if (!isset($tipEntry['variants'][$vk]) || !is_array($tipEntry['variants'][$vk])) {
            $tipEntry['variants'][$vk] = ['opens' => 0, 'good' => 0, 'bad' => 0];
        } else {
            $tipEntry['variants'][$vk]['opens'] = max(0, (int)($tipEntry['variants'][$vk]['opens'] ?? 0));
            $tipEntry['variants'][$vk]['good']  = max(0, (int)($tipEntry['variants'][$vk]['good'] ?? 0));
            $tipEntry['variants'][$vk]['bad']   = max(0, (int)($tipEntry['variants'][$vk]['bad'] ?? 0));
        }
    };

    if ($variant !== null) {
        $ensureVariantBucket($votes[$tipId], $variant);
    }

    if ($event === 'open') {
        $votes[$tipId]['opens']++;
        if ($variant !== null) {
            $votes[$tipId]['variants'][$variant]['opens']++;
        }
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

        if (($prev === 'good' || $prev === 'bad') && $prev !== $rating) {
            $votes[$tipId][$prev] = max(0, (int)$votes[$tipId][$prev] - 1);
            if ($variant !== null) {
                $votes[$tipId]['variants'][$variant][$prev] = max(0, (int)$votes[$tipId]['variants'][$variant][$prev] - 1);
            }
        }

        if (($rating === 'good' || $rating === 'bad') && $rating !== $prev) {
            $votes[$tipId][$rating] = max(0, (int)$votes[$tipId][$rating]) + 1;
            if ($variant !== null) {
                $votes[$tipId]['variants'][$variant][$rating] = max(0, (int)$votes[$tipId]['variants'][$variant][$rating]) + 1;
            }
        }

        pds_write_json_atomic(PDS_PRIVATE_VOTES_FILE, $votes);
        pds_publish_public_votes($votes);
    }

    if ($lockFp) {
        flock($lockFp, LOCK_UN);
        fclose($lockFp);
    }

    $response = [
        'ok'     => true,
        'tip_id' => $tipId,
        'counts' => [
            'opens' => (int)$votes[$tipId]['opens'],
            'good'  => (int)$votes[$tipId]['good'],
            'bad'   => (int)$votes[$tipId]['bad'],
        ],
    ];
    if ($variant !== null) {
        $response['variant'] = $variant;
    }

    echo json_encode($response);
    exit;
}

// --------------------------------------------------------------------------
// 5. General Lead, Offer & Funnel Telemetry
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

$todayKey = gmdate('Y-m-d');
$instKey  = pds_normalize_instructor($category, (string)($data['instructor'] ?? 'general'));
$isLeadEv = in_array($event, ['form_submit', 'whatsapp', 'phone'], true);
$skipPage = !empty($data['skip_page']);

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

    pds_record_offer_event($offerMetrics, $offerId, $todayKey, $event, $instKey);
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
        pds_inc($siteMetrics['services_funnel']['by_instructor'][$event], 'general');
        pds_inc($siteMetrics['services_funnel']['by_date_instructor'][$todayKey][$event], 'general');
    }
    pds_record_dated_bucket($siteMetrics['services_funnel'], $todayKey, $event, $serviceKey);
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'resources_funnel') {
    $targetKey   = pds_clean_key((string)($data['target'] ?? 'unknown'), 64);
    if ($targetKey === '') {
        $targetKey = 'unknown';
    }
    $sourcePage  = pds_clean_key((string)($data['source_page'] ?? $page), 64);
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);

    pds_inc($siteMetrics['resources_funnel'][$event], 'total');
    pds_inc($siteMetrics['resources_funnel'][$event]['by_target'], $targetKey);
    if ($sourcePage !== '') {
        pds_inc($siteMetrics['resources_funnel']['by_source_page'][$event], $sourcePage);
    }
    if ($isLeadEv) {
        pds_inc($siteMetrics['resources_funnel']['by_instructor'][$event], 'general');
        pds_inc($siteMetrics['resources_funnel']['by_date_instructor'][$todayKey][$event], 'general');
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
        pds_inc($siteMetrics['smtm_funnel']['by_instructor'][$event], 'general');
        pds_inc($siteMetrics['smtm_funnel']['by_date_instructor'][$todayKey][$event], 'general');
    }
    pds_record_dated_bucket($siteMetrics['smtm_funnel'], $todayKey, $event, $choiceKey);
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'online_booking') {
    $durationKey = pds_clean_key((string)($data['duration'] ?? '60'), 16);
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);

    pds_inc($siteMetrics['online_booking'], 'total');
    pds_inc($siteMetrics['online_booking']['by_duration'], $durationKey);
    pds_inc($siteMetrics['online_booking']['by_instructor'], 'general');
    pds_inc($siteMetrics['online_booking']['by_date_instructor'][$todayKey], 'general');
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
    pds_inc($siteMetrics['transmission_selector']['by_instructor'][$event], 'general');
    pds_record_dated_bucket($siteMetrics['transmission_selector'], $todayKey, $event, $choice);
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'mock_funnel') {
    $centre = pds_clean_key((string)($data['centre'] ?? 'general'), 32);
    if (!in_array($centre, ['peebles', 'galashiels', 'general'], true)) {
        $centre = 'general';
    }

    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    pds_inc($siteMetrics['mock_funnel'][$event], 'total');
    pds_inc($siteMetrics['mock_funnel'][$event], $centre);
    pds_inc($siteMetrics['mock_funnel']['by_centre'][$event], $centre);

    if ($isLeadEv) {
        pds_inc($siteMetrics['mock_funnel']['by_instructor'][$event], 'general');
        pds_inc($siteMetrics['mock_funnel']['by_date_instructor'][$todayKey][$event], 'general');
    }

    pds_record_dated_bucket($siteMetrics['mock_funnel'], $todayKey, $event, $centre);
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} elseif ($category === 'readiness_funnel') {
    $tierKey        = pds_clean_key((string)($data['tier'] ?? 'general'), 32);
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
        pds_inc($siteMetrics['readiness_funnel']['by_instructor'][$event], 'general');
        pds_inc($siteMetrics['readiness_funnel']['by_date_instructor'][$todayKey][$event], 'general');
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
        pds_inc($siteMetrics['test_day_funnel']['by_instructor'][$event], 'general');
        pds_inc($siteMetrics['test_day_funnel']['by_date_instructor'][$todayKey][$event], 'general');
    }

    $detailKey = $itemKey !== '' ? $itemKey : ($destinationKey !== '' ? $destinationKey : ($typeKey !== '' ? $typeKey : ($stageKey !== '' ? $stageKey : $modeKey)));
    pds_record_dated_bucket($siteMetrics['test_day_funnel'], $todayKey, $event, $detailKey);
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
} else {
    $siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    if ($category === 'lead') {
        pds_inc($siteMetrics['leads']['by_channel'], $event);
        pds_inc($siteMetrics['leads']['by_instructor'], 'general');
        pds_inc($siteMetrics['leads']['by_channel_instructor'][$event], 'general');
        pds_inc($siteMetrics['leads']['daily'], $todayKey);
        pds_inc($siteMetrics['leads']['by_date'][$todayKey], $event);
        pds_inc($siteMetrics['leads']['by_date_instructor'][$todayKey]['general'], $event);
        if (!$skipPage && $page !== '') {
            pds_inc($siteMetrics['leads']['by_page'], $page);
        }
    }
    pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, $siteMetrics);
}

if ($lockFp) {
    flock($lockFp, LOCK_UN);
    fclose($lockFp);
}

echo json_encode(['ok' => true]);