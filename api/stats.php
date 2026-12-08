<?php
// ============================================================================
// api/stats.php — Password-Protected Conversion & Funnel Analytics Dashboard
//
// SECTIONS:
//   1. Session Authentication & Config Loading
//   2. Metadata Parsers (Offers, Instructors, Managed & SMTM Tip Catalog)
//   3. UI Formatting Helpers (Hover Tooltips & Human Dates)
//   4. Authenticated Data Hydration & Preview Fallback Seeding
//   5. Dashboard View & Interactive Offer Filtering / Sorting Script
// ============================================================================
session_start();

// ============================================================================
// 1. Session Authentication & Config Loading
// ============================================================================
$LOGO_PATH = '../images/PDS-logo-transparent.png';

$configFile     = __DIR__ . '/config.php';
$config         = file_exists($configFile) ? require $configFile : [];
$STATS_PASSWORD = is_array($config) ? (string)($config['stats_password'] ?? '') : '';

if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: stats.php');
    exit;
}

$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    if ($STATS_PASSWORD === '') {
        $loginError = 'Stats login is not configured on this server (missing api/config.php).';
    } elseif (hash_equals($STATS_PASSWORD, (string)$_POST['password'])) {
        session_regenerate_id(true);
        $_SESSION['pds_stats_auth'] = true;
        header('Location: stats.php');
        exit;
    } else {
        $loginError = 'Incorrect password. Please try again.';
    }
}

$isAuthed = !empty($_SESSION['pds_stats_auth']);

// ============================================================================
// 2. Metadata Parsers (Offers, Instructors, Managed & SMTM Tip Catalog)
// ============================================================================

/**
 * Parse window.PDS_OFFERS from js/offers.js so offer names and live/scheduled
 * date windows stay synchronised with the front end.
 */
function loadOffersMetadata(string $jsPath): array {
    $catalog = [];
    if (!file_exists($jsPath)) {
        return $catalog;
    }

    $js = preg_replace('/\/\*[\s\S]*?\*\//', '', (string)file_get_contents($jsPath));

    if (preg_match('/window\.PDS_OFFERS\s*=\s*\[([\s\S]*?)\];/', $js, $arrayMatch)) {
        preg_match_all('/\{[^{}]*(?:\{[^{}]*\}[^{}]*)*\}/', $arrayMatch[1], $blocks);
        foreach ($blocks[0] as $block) {
            $id     = preg_match('/\bid\s*:\s*[\'"]([^\'"]+)[\'"]/', $block, $m) ? $m[1] : '';
            $name   = preg_match('/\bname\s*:\s*[\'"]([^\'"]+)[\'"]/', $block, $m) ? $m[1] : '';
            $start  = preg_match('/\bstartDate\s*:\s*[\'"]([^\'"]*)[\'"]/', $block, $m) ? $m[1] : '';
            $expiry = preg_match('/\bexpiryDate\s*:\s*[\'"]([^\'"]*)[\'"]/', $block, $m) ? $m[1] : '';
            $active = preg_match('/\bactive\s*:\s*(true|false)/i', $block, $m)
                ? (strtolower($m[1]) === 'true')
                : true;

            if ($id !== '') {
                $catalog[$id] = [
                    'name'       => $name !== '' ? $name : $id,
                    'startDate'  => $start,
                    'expiryDate' => $expiry,
                    'active'     => $active,
                ];
            }
        }
    }
    return $catalog;
}

/**
 * Parse window.PDS_INSTRUCTORS from js/instructors.js for roster labels and
 * active/inactive status.
 */
function loadInstructorsMetadata(string $jsPath): array {
    $catalog = [];
    if (!file_exists($jsPath)) {
        return [
            'ian'    => ['name' => 'Ian',    'roleLabel' => 'Manual Tuition & ADI Training', 'active' => true],
            'martin' => ['name' => 'Martin', 'roleLabel' => 'Automatic Tuition',             'active' => true],
        ];
    }

    $js = preg_replace('/\/\*[\s\S]*?\*\//', '', (string)file_get_contents($jsPath));

    if (preg_match('/window\.PDS_INSTRUCTORS\s*=\s*\[([\s\S]*?)\];/', $js, $arrayMatch)) {
        preg_match_all('/\{[^{}]*(?:\{[^{}]*\}[^{}]*)*\}/', $arrayMatch[1], $blocks);
        foreach ($blocks[0] as $block) {
            $id        = preg_match('/\bid\s*:\s*[\'"]([^\'"]+)[\'"]/', $block, $m) ? $m[1] : '';
            $name      = preg_match('/\bname\s*:\s*[\'"]([^\'"]+)[\'"]/', $block, $m) ? $m[1] : '';
            $roleLabel = preg_match('/\broleLabel\s*:\s*[\'"]([^\'"]+)[\'"]/', $block, $m) ? $m[1] : '';
            $active    = preg_match('/\bactive\s*:\s*(true|false)/i', $block, $m)
                ? (strtolower($m[1]) === 'true')
                : true;

            if ($id !== '') {
                $catalog[$id] = [
                    'name'      => $name !== '' ? $name : ucfirst($id),
                    'roleLabel' => $roleLabel,
                    'active'    => $active,
                ];
            }
        }
    }
    return $catalog;
}

/**
 * Build an ID-indexed lookup catalog of all Instructor Tips across:
 *   1. api/managed-tips.json (including auto-generated A/B variant IDs)
 *   2. js/show-me-tell-me.js (default tm-01..tm-14 & sm-01..sm-07 bank)
 *   3. Built-in site-wide page defaults (page-index, page-services, etc.)
 */
function loadTipCatalog(string $managedJsonPath, string $smtmJsPath): array {
    $catalog = [
        'page-index'               => ['title' => 'Choosing Between Manual and Automatic in the Scottish Borders', 'scope' => 'page', 'target' => 'index.html',               'active' => true],
        'page-services'            => ['title' => 'Consistent Weekly Lessons Beat Cramming Before Your Test',        'scope' => 'page', 'target' => 'services.html',            'active' => true],
        'page-ian'                 => ['title' => 'Mastering Clutch Control on Steep Borders Hills',                 'scope' => 'page', 'target' => 'ian.html',                 'active' => true],
        'page-martin'              => ['title' => 'Using Smooth Regeneration & Early Vision in an Electric Car',      'scope' => 'page', 'target' => 'martin.html',              'active' => true],
        'page-instructor-training' => ['title' => 'Client-Centred Coaching for Part 3 & Standards Checks',          'scope' => 'page', 'target' => 'instructor-training.html', 'active' => true],
        'page-show-me-tell-me'     => ['title' => 'Expect the "Tell Me" Question on the Walk to the Car',            'scope' => 'page', 'target' => 'show-me-tell-me.html',     'active' => true],
        'page-test-readiness'      => ['title' => 'Test Readiness Means Driving Without Prompting',                  'scope' => 'page', 'target' => 'test-readiness.html',      'active' => true],
        'page-test-routes'         => ['title' => 'Focus on Road Signs & Markings — Not Memorising Turns',           'scope' => 'page', 'target' => 'test-routes.html',         'active' => true],
        'page-resources'           => ['title' => 'Combine Hazard Perception Practice with Real On-Road Commentary', 'scope' => 'page', 'target' => 'resources.html',           'active' => true],
        'page-reviews'             => ['title' => 'Start Your Lessons with Clear Goals After Every Drive',           'scope' => 'page', 'target' => 'reviews.html',             'active' => true],
        'page-contact-us'          => ['title' => 'Include Your Pickup Location & Availability for a Faster Reply',  'scope' => 'page', 'target' => 'contact-us.html',          'active' => true],
    ];

    // Seed default Show Me, Tell Me question tips from js/show-me-tell-me.js
    if (file_exists($smtmJsPath)) {
        $js = preg_replace('/\/\*[\s\S]*?\*\//', '', (string)file_get_contents($smtmJsPath));
        if (preg_match('/window\.PDS_SMTM_QUESTIONS\s*=\s*\[([\s\S]*?)\];/', $js, $arrayMatch)) {
            preg_match_all('/\{[^{}]*\}/', $arrayMatch[1], $blocks);
            foreach ($blocks[0] as $block) {
                $id   = preg_match('/\bid\s*:\s*[\'"]([^\'"]+)[\'"]/', $block, $m) ? $m[1] : '';
                $type = preg_match('/\btype\s*:\s*[\'"]([^\'"]+)[\'"]/', $block, $m) ? $m[1] : '';
                $num  = preg_match('/\bnumber\s*:\s*(\d+)/', $block, $nm) ? (int)$nm[1] : 0;
                if ($id !== '') {
                    $label = ($type === 'tell' ? 'Tell Me #' : 'Show Me #') . $num;
                    $catalog[$id] = [
                        'title'  => $label . ' — Examiner & Instructor Tip',
                        'scope'  => 'show-me-tell-me',
                        'target' => $id,
                        'active' => true,
                    ];
                }
            }
        }
    }

    // Layer live managed tips & A/B variants from api/managed-tips.json on top
    if (file_exists($managedJsonPath)) {
        $decoded = json_decode((string)file_get_contents($managedJsonPath), true);
        if (is_array($decoded)) {
            foreach ($decoded as $item) {
                $id = (string)($item['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $catalog[$id] = [
                    'title'  => (string)($item['title'] ?? $id),
                    'scope'  => (string)($item['scope'] ?? 'page'),
                    'target' => (string)($item['target'] ?? '—'),
                    'active' => !empty($item['active']),
                ];
            }
        }
    }

    return $catalog;
}

// ============================================================================
// 3. UI Formatting Helpers (Hover Tooltips & Human Dates)
// ============================================================================
function infoTip(string $text): string {
    $safe = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    return '<span class="info-tip" tabindex="0" role="img" aria-label="' . $safe . '" data-tip="' . $safe . '">?</span>';
}

function formatHumanDate(string $ymd, string $fallback = ''): string {
    if ($ymd === '') {
        return $fallback;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new DateTimeZone('UTC'));
    return $dt ? $dt->format('j M Y') : $ymd;
}

// ============================================================================
// 4. Authenticated Data Hydration & Preview Fallback Seeding
// ============================================================================
$offerCatalog      = [];
$instructorCatalog = [];
$tipCatalog        = [];
$metrics           = [];
$siteMetrics       = [];
$votesByTip        = [];
$isDummyOffers     = false;
$isDummySite       = false;
$todayStr          = gmdate('Y-m-d');
$hasLogo           = file_exists(__DIR__ . '/' . $LOGO_PATH);

if ($isAuthed) {
    $offerCatalog      = loadOffersMetadata(__DIR__ . '/../js/offers.js');
    $instructorCatalog = loadInstructorsMetadata(__DIR__ . '/../js/instructors.js');
    $tipCatalog        = loadTipCatalog(__DIR__ . '/managed-tips.json', __DIR__ . '/../js/show-me-tell-me.js');

    $metricsFile = __DIR__ . '/offer-metrics.json';
    $siteFile    = __DIR__ . '/site-metrics.json';
    $votesFile   = __DIR__ . '/votes.json';

    if (file_exists($metricsFile)) {
        $decoded = json_decode((string)file_get_contents($metricsFile), true);
        if (is_array($decoded) && !empty($decoded)) {
            $metrics = $decoded;
        }
    }

    if (file_exists($siteFile)) {
        $decodedSite = json_decode((string)file_get_contents($siteFile), true);
        if (is_array($decodedSite) && !empty($decodedSite)) {
            $siteMetrics = $decodedSite;
        }
    }

    if (file_exists($votesFile)) {
        $decodedVotes = json_decode((string)file_get_contents($votesFile), true);
        if (is_array($decodedVotes)) {
            $votesByTip = (isset($decodedVotes['tips']) && is_array($decodedVotes['tips']))
                ? $decodedVotes['tips']
                : $decodedVotes;
        }
    }

    $d1  = gmdate('Y-m-d', strtotime('-1 day'));
    $d2  = gmdate('Y-m-d', strtotime('-3 days'));
    $d10 = gmdate('Y-m-d', strtotime('-12 days'));

    if (empty($metrics)) {
        $isDummyOffers = true;
        if (!empty($offerCatalog)) {
            $seed = 0;
            foreach ($offerCatalog as $id => $meta) {
                $seed++;
                $isScheduled   = ($meta['startDate'] !== '' && $meta['startDate'] > $todayStr);
                $readMoreTotal = $isScheduled ? 0 : ($seed === 1 ? 18 : 11);
                $ianClaims     = $isScheduled ? 0 : ($seed === 1 ? 4 : 0);
                $martinClaims  = $isScheduled ? 0 : ($seed === 1 ? 3 : 5);
                $claimTotal    = $ianClaims + $martinClaims;
                $submitTotal   = $isScheduled ? 0 : ($seed === 1 ? 4 : 3);

                $metrics[$id] = [
                    'totals' => [
                        'read_more'   => $readMoreTotal,
                        'claim'       => $claimTotal,
                        'form_submit' => $submitTotal,
                    ],
                    'by_instructor' => array_filter([
                        'ian'    => $ianClaims,
                        'martin' => $martinClaims,
                    ]),
                    'daily' => $isScheduled ? [] : [
                        $todayStr => ['read_more' => 6, 'claim' => 2, 'form_submit' => 1],
                        $d1       => ['read_more' => 5, 'claim' => 2, 'form_submit' => 1],
                        $d2       => ['read_more' => 4, 'claim' => 1, 'form_submit' => 1],
                        $d10      => ['read_more' => max(1, $readMoreTotal - 15), 'claim' => max(0, $claimTotal - 5), 'form_submit' => max(0, $submitTotal - 3)],
                    ],
                ];
            }
        }
    }

    if (empty($siteMetrics)) {
        $isDummySite = true;
        $siteMetrics = [
            'totals' => [
                'whatsapp'    => 19,
                'phone'       => 8,
                'form_submit' => 11,
            ],
            'by_instructor' => [
                'ian'          => ['whatsapp' => 10, 'phone' => 5, 'form_submit' => 5],
                'adi_training' => ['whatsapp' => 2,  'phone' => 1, 'form_submit' => 2],
                'martin'       => ['whatsapp' => 9,  'phone' => 3, 'form_submit' => 6],
                'mock_test'    => ['whatsapp' => 3,  'phone' => 1, 'form_submit' => 4],
            ],
            'by_page' => [
                'contact-us.html'  => ['whatsapp' => 9, 'phone' => 4, 'form_submit' => 11],
                'index.html'       => ['whatsapp' => 4, 'phone' => 2, 'form_submit' => 0],
                'test-routes.html' => ['whatsapp' => 3, 'phone' => 1, 'form_submit' => 0],
                'martin.html'      => ['whatsapp' => 2, 'phone' => 1, 'form_submit' => 0],
                'ian.html'         => ['whatsapp' => 1, 'phone' => 0, 'form_submit' => 0],
            ],
            'mock_funnel' => [
                'spotlight_open' => ['total' => 24, 'peebles' => 14, 'galashiels' => 10],
                'cta_click'      => ['total' => 9,  'peebles' => 5,  'galashiels' => 3, 'general' => 1],
                'form_submit'    => ['total' => 4,  'peebles' => 2,  'galashiels' => 1, 'general' => 1],
            ],
            'readiness_funnel' => [
                'checklist_engaged' => ['total' => 16, 'building' => 6, 'almost_ready' => 7, 'test_ready' => 3],
                'cta_click'         => ['total' => 7,  'building' => 2, 'almost_ready' => 4, 'test_ready' => 1],
                'form_submit'       => ['total' => 3,  'general' => 1,  'mock' => 1,         'testhire' => 1],
            ],
            'instructor_tips' => [
                'totals'  => ['opens' => 28, 'good' => 17, 'neutral' => 9, 'bad' => 2],
                'by_page' => [
                    'test-day.html'        => ['opens' => 11, 'good' => 8, 'neutral' => 3, 'bad' => 0],
                    'show-me-tell-me.html' => ['opens' => 9,  'good' => 6, 'neutral' => 2, 'bad' => 1],
                    'test-routes.html'     => ['opens' => 5,  'good' => 2, 'neutral' => 2, 'bad' => 1],
                    'index.html'           => ['opens' => 3,  'good' => 1, 'neutral' => 2, 'bad' => 0],
                ],
                'by_tip' => [
                    '1.1'         => ['page' => 'test-day.html',        'opens' => 6, 'good' => 4, 'neutral' => 2, 'bad' => 0],
                    '4.1'         => ['page' => 'test-day.html',        'opens' => 5, 'good' => 4, 'neutral' => 1, 'bad' => 0],
                    'tm-02'       => ['page' => 'show-me-tell-me.html', 'opens' => 5, 'good' => 4, 'neutral' => 1, 'bad' => 0],
                    'page-index'  => ['page' => 'index.html',           'opens' => 3, 'good' => 1, 'neutral' => 2, 'bad' => 0],
                ],
            ],
            'calendly_booking' => [
                'total' => 14,
                'by_duration' => ['60' => 7, '90' => 4, '120' => 2, '180' => 1],
            ],
            'daily' => [
                $todayStr => ['whatsapp' => 4, 'phone' => 2, 'form_submit' => 3],
                $d1       => ['whatsapp' => 6, 'phone' => 2, 'form_submit' => 3],
                $d2       => ['whatsapp' => 5, 'phone' => 2, 'form_submit' => 2],
                $d10      => ['whatsapp' => 4, 'phone' => 2, 'form_submit' => 3],
            ],
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Site &amp; Offer Conversion Stats | Peebles Driving School</title>
  <link rel="icon" type="image/png" sizes="64x64" href="../images/favicon.png">
  <style>
    @font-face {
      font-family: 'Nunito';
      font-style: normal;
      font-weight: 500;
      font-display: swap;
      src: url('../fonts/nunito-v32-latin-500.woff2') format('woff2');
    }
    @font-face {
      font-family: 'Nunito';
      font-style: normal;
      font-weight: 600;
      font-display: swap;
      src: url('../fonts/nunito-v32-latin-600.woff2') format('woff2');
    }
    @font-face {
      font-family: 'Nunito';
      font-style: normal;
      font-weight: 700;
      font-display: swap;
      src: url('../fonts/nunito-v32-latin-700.woff2') format('woff2');
    }
    @font-face {
      font-family: 'Nunito';
      font-style: normal;
      font-weight: 800;
      font-display: swap;
      src: url('../fonts/nunito-v32-latin-800.woff2') format('woff2');
    }

    :root {
      --bg: #F9F8F3;
      --surface: #FFFFFF;
      --tint: #F2EFE7;
      --brown: #4A3B32;
      --brown-dark: #352922;
      --sage: #5A725A;
      --sage-dark: #465B46;
      --sage-light: #E6EFE6;
      --terracotta: #C25E3E;
      --whatsapp: #1F8B4C;
      --amber-bg: #FFF7E6;
      --amber-border: #E5A93C;
      --text: #2C2623;
      --muted: #665D57;
      --border: #E4DFD5;
    }

    * { box-sizing: border-box; }
    html { scroll-behavior: smooth; }
    [id] { scroll-margin-top: 76px; }

    body {
      margin: 0;
      padding: 1.5rem 1rem 3.5rem;
      font-family: "Nunito", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: var(--bg);
      color: var(--text);
      line-height: 1.5;
    }
    button, input, select { font-family: inherit; }
    .wrap { max-width: 980px; margin: 0 auto; }

    .topbar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.85rem;
      margin-bottom: 1rem;
      padding-bottom: 1rem;
      border-bottom: 2px solid var(--border);
    }
    .brand-group { display: flex; align-items: center; gap: 0.85rem; }
    .brand-logo { height: 46px; width: auto; display: block; border-radius: 6px; }
    .brand-sub {
      display: block;
      font-size: 0.78rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: var(--sage);
    }
    .topbar-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 0.55rem; }
    h1 { margin: 0; font-size: 1.4rem; color: var(--brown); line-height: 1.2; }

    .section-nav {
      position: sticky;
      top: 0.5rem;
      z-index: 40;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem;
      background: rgba(255, 255, 255, 0.94);
      backdrop-filter: blur(8px);
      border: 1.5px solid var(--border);
      border-radius: 10px;
      padding: 0.45rem 0.6rem;
      margin-bottom: 1.15rem;
      box-shadow: 0 4px 14px rgba(53, 41, 34, 0.07);
    }
    .nav-tabs { display: flex; flex-wrap: wrap; gap: 0.35rem; }
    .nav-tab {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      padding: 0.42rem 0.85rem;
      font-size: 0.86rem;
      font-weight: 700;
      color: var(--brown);
      background: transparent;
      border: 1px solid transparent;
      border-radius: 7px;
      text-decoration: none;
      transition: background-color 0.16s ease, color 0.16s ease;
    }
    .nav-tab:hover { background: var(--tint); }
    .nav-tab.is-active {
      background: var(--brown);
      color: #FFFFFF;
    }
    .nav-badge {
      display: inline-block;
      padding: 0.05rem 0.45rem;
      border-radius: 999px;
      font-size: 0.74rem;
      font-weight: 800;
      background: rgba(90, 114, 90, 0.16);
      color: var(--sage-dark);
    }
    .nav-tab.is-active .nav-badge {
      background: rgba(255, 255, 255, 0.22);
      color: #FFFFFF;
    }

    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.35rem;
      padding: 0.5rem 0.95rem;
      font-size: 0.86rem;
      font-weight: 700;
      color: #fff;
      background: var(--sage);
      border: 1.5px solid var(--sage);
      border-radius: 7px;
      text-decoration: none;
      cursor: pointer;
      transition: background-color 0.18s ease, transform 0.15s ease;
    }
    .btn:hover { background: var(--sage-dark); border-color: var(--sage-dark); transform: translateY(-1px); }
    .btn-outline { background: var(--surface); color: var(--brown); border-color: var(--border); }
    .btn-outline:hover { background: var(--tint); border-color: var(--brown); }

    .info-tip {
      position: relative;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 17px;
      height: 17px;
      margin-left: 0.32rem;
      border-radius: 50%;
      background: #E7E1D5;
      color: var(--brown);
      font-size: 0.72rem;
      font-weight: 800;
      line-height: 1;
      cursor: help;
      vertical-align: middle;
      transition: background-color 0.16s ease, color 0.16s ease;
    }
    .info-tip:hover,
    .info-tip:focus {
      outline: none;
      background: var(--brown);
      color: #FFFFFF;
    }
    .info-tip::after {
      content: attr(data-tip);
      position: absolute;
      bottom: calc(100% + 8px);
      left: 50%;
      transform: translateX(-50%) translateY(4px);
      width: max-content;
      max-width: 260px;
      padding: 0.55rem 0.75rem;
      border-radius: 7px;
      background: var(--brown-dark);
      color: #FFFFFF;
      font-size: 0.78rem;
      font-weight: 600;
      line-height: 1.4;
      text-transform: none;
      letter-spacing: normal;
      white-space: normal;
      box-shadow: 0 6px 18px rgba(0, 0, 0, 0.22);
      opacity: 0;
      pointer-events: none;
      z-index: 100;
      transition: opacity 0.16s ease, transform 0.16s ease;
    }
    .info-tip::before {
      content: "";
      position: absolute;
      bottom: calc(100% + 2px);
      left: 50%;
      transform: translateX(-50%);
      border: 6px solid transparent;
      border-top-color: var(--brown-dark);
      opacity: 0;
      pointer-events: none;
      z-index: 100;
      transition: opacity 0.16s ease;
    }
    .info-tip:hover::after,
    .info-tip:focus::after {
      opacity: 1;
      transform: translateX(-50%) translateY(0);
    }
    .info-tip:hover::before,
    .info-tip:focus::before {
      opacity: 1;
    }

    .controls-bar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.85rem 1.25rem;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 0.8rem 1.1rem;
      margin-bottom: 1.25rem;
      box-shadow: 0 2px 5px rgba(0,0,0,0.03);
    }
    .controls-group { display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem 1.1rem; }
    .control-field { display: inline-flex; align-items: center; gap: 0.45rem; }
    .control-field label {
      margin: 0;
      font-size: 0.8rem;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: var(--muted);
      font-weight: 700;
      white-space: nowrap;
    }
    .control-select {
      padding: 0.42rem 0.7rem;
      font-size: 0.88rem;
      font-weight: 600;
      color: var(--brown);
      background: var(--bg);
      border: 1.5px solid var(--border);
      border-radius: 6px;
      cursor: pointer;
    }

    .pill-switch {
      display: inline-flex;
      align-items: center;
      gap: 0.6rem;
      cursor: pointer;
      user-select: none;
      padding: 0.25rem 0.35rem;
      border-radius: 8px;
    }
    .pill-switch input { position: absolute; opacity: 0; width: 0; height: 0; }
    .pill-track {
      position: relative;
      width: 44px;
      height: 24px;
      background: #CFC8BC;
      border-radius: 999px;
      transition: background-color 0.22s ease;
      flex-shrink: 0;
    }
    .pill-track::after {
      content: "";
      position: absolute;
      top: 3px;
      left: 3px;
      width: 18px;
      height: 18px;
      background: #FFFFFF;
      border-radius: 50%;
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
      transition: transform 0.22s cubic-bezier(0.34, 1.56, 0.64, 1);
    }
    .pill-switch input:checked + .pill-track { background: var(--brown); }
    .pill-switch input:checked + .pill-track::after { transform: translateX(20px); }
    .pill-label { font-size: 0.86rem; font-weight: 700; color: var(--brown); }

    .dummy-banner {
      background: var(--amber-bg);
      border: 1.5px solid var(--amber-border);
      border-left: 5px solid var(--terracotta);
      border-radius: 8px;
      padding: 0.85rem 1.1rem;
      margin-bottom: 1.25rem;
      font-size: 0.92rem;
    }
    .dummy-banner strong { color: var(--terracotta); }

    .section-heading {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem 1rem;
      margin: 1.75rem 0 0.85rem;
    }
    .section-heading h2 {
      margin: 0;
      font-size: 1.18rem;
      color: var(--brown);
    }

    .offers-container { display: flex; flex-direction: column; gap: 1.25rem; }
    .grid-2 {
      display: grid;
      grid-template-columns: 1fr;
      gap: 1.15rem;
    }
    @media (min-width: 768px) {
      .grid-2 { grid-template-columns: repeat(2, 1fr); }
    }
    .card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-top: 4px solid var(--sage);
      border-radius: 10px;
      padding: 1.25rem 1.35rem;
      box-shadow: 0 2px 6px rgba(0,0,0,0.04);
    }
    .card.is-terracotta { border-top-color: var(--terracotta); }
    .card.is-nonlive { border-top-color: #A89F99; opacity: 0.92; }
    .card.is-nonlive[hidden] { display: none; }

    .kpis {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
      gap: 0.75rem;
    }
    .kpi {
      background: var(--bg);
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 0.75rem 0.9rem;
    }
    .kpi-label {
      font-size: 0.76rem;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: var(--muted);
      font-weight: 700;
    }
    .kpi-val {
      font-size: 1.6rem;
      font-weight: 800;
      color: var(--brown);
      margin-top: 0.15rem;
      line-height: 1.15;
    }
    .kpi-sub {
      font-size: 0.78rem;
      color: var(--muted);
      margin-top: 0.2rem;
    }

    .funnel-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 0.7rem;
      margin-bottom: 1rem;
    }
    @media (min-width: 680px) {
      .funnel-grid { grid-template-columns: repeat(3, 1fr); }
    }
    .funnel-step {
      position: relative;
      background: var(--bg);
      border: 1px solid var(--border);
      border-left: 4px solid var(--sage);
      border-radius: 8px;
      padding: 0.75rem 0.9rem;
    }
    .funnel-step.step-2 { border-left-color: var(--amber-border); }
    .funnel-step.step-3 { border-left-color: var(--terracotta); }
    .funnel-step-num {
      font-size: 0.72rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: var(--sage-dark);
    }
    .funnel-step.step-3 .funnel-step-num { color: var(--terracotta); }

    .offer-header {
      display: flex;
      flex-wrap: wrap;
      align-items: baseline;
      justify-content: space-between;
      gap: 0.5rem 1rem;
      margin-bottom: 1rem;
      padding-bottom: 0.75rem;
      border-bottom: 1px solid var(--border);
    }
    .offer-title { margin: 0; font-size: 1.16rem; color: var(--brown); }
    .offer-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 0.65rem 0.9rem; font-size: 0.88rem; }
    .field-label {
      font-size: 0.76rem;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: var(--muted);
      font-weight: 700;
      margin-right: 0.3rem;
    }
    .status-pill {
      display: inline-block;
      padding: 0.18rem 0.55rem;
      border-radius: 999px;
      font-size: 0.75rem;
      font-weight: 800;
      text-transform: uppercase;
    }
    .status-live { background: var(--sage-light); color: var(--sage-dark); }
    .status-scheduled { background: #FFF2DC; color: #A66500; }
    .status-expired { background: #EFECE9; color: var(--muted); }
    .badge-on { background: var(--sage-light); color: var(--sage-dark); padding: 0.16rem 0.55rem; border-radius: 999px; font-size: 0.75rem; font-weight: 800; }
    .badge-off { background: #EFECE9; color: var(--muted); padding: 0.16rem 0.55rem; border-radius: 999px; font-size: 0.75rem; font-weight: 800; }
    .tag-skill { display: inline-block; background: var(--tint); border: 1px solid var(--border); border-radius: 999px; padding: 0.1rem 0.5rem; font-size: 0.74rem; font-weight: 700; }

    table { width: 100%; border-collapse: collapse; font-size: 0.9rem; margin-top: 0.4rem; }
    th, td { text-align: left; padding: 0.52rem 0.6rem; border-bottom: 1px solid var(--border); vertical-align: top; }
    th { color: var(--muted); font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.03em; }
    .muted { color: var(--muted); font-size: 0.88rem; }

    .login-box { max-width: 390px; margin: 3.5rem auto; }
    .login-header { display: flex; align-items: center; gap: 0.85rem; margin-bottom: 1.1rem; padding-bottom: 0.9rem; border-bottom: 1px solid var(--border); }
    .login-box label { display: block; font-weight: 700; margin-bottom: 0.4rem; color: var(--brown); }
    input[type="password"] {
      width: 100%;
      padding: 0.65rem 0.8rem;
      font-size: 1rem;
      border: 1.5px solid var(--border);
      border-radius: 6px;
      margin-bottom: 1rem;
    }
    .error { color: var(--terracotta); font-weight: 700; margin-bottom: 0.85rem; }
  </style>
</head>
<body>
  <div class="wrap">
    <?php if (!$isAuthed): ?>
      <div class="card login-box">
        <div class="login-header">
          <?php if ($hasLogo): ?>
            <img src="<?= htmlspecialchars($LOGO_PATH) ?>" alt="Peebles Driving School Logo" class="brand-logo">
          <?php endif; ?>
          <div>
            <span class="brand-sub">Peebles Driving School</span>
            <h1>Conversion Stats</h1>
          </div>
        </div>
        <?php if ($loginError): ?>
          <div class="error"><?= htmlspecialchars($loginError) ?></div>
        <?php endif; ?>
        <form method="post" action="stats.php">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" required autofocus>
          <button type="submit" class="btn" style="width: 100%;">View Dashboard</button>
        </form>
      </div>
    <?php else: ?>
      <?php
        // --------------------------------------------------------------------
        // Prepare Offer Cards & Status Pills
        // --------------------------------------------------------------------
        $nonLiveCount  = 0;
        $preparedCards = [];

        foreach ($metrics as $offerId => $info) {
            $meta       = $offerCatalog[$offerId] ?? null;
            $offerName  = $meta ? $meta['name'] : $offerId;
            $startDate  = $meta ? $meta['startDate'] : '';
            $expiryDate = $meta ? $meta['expiryDate'] : '';
            $isActive   = $meta ? $meta['active'] : false;

            $isScheduled = ($meta && $isActive && $startDate !== '' && $startDate > $todayStr);
            $isExpired   = (!$meta || !$isActive || ($expiryDate !== '' && $expiryDate < $todayStr));
            $isNonLive   = ($isScheduled || $isExpired);

            if ($isNonLive) {
                $nonLiveCount++;
            }

            $statusLabel = $isScheduled ? 'Scheduled' : ($isExpired ? 'Expired / Inactive' : 'Live');
            $statusClass = $isScheduled ? 'status-scheduled' : ($isExpired ? 'status-expired' : 'status-live');

            $preparedCards[] = [
                'id'          => $offerId,
                'name'        => $offerName,
                'startDate'   => $startDate,
                'expiryDate'  => $expiryDate,
                'isNonLive'   => $isNonLive,
                'statusLabel' => $statusLabel,
                'statusClass' => $statusClass,
                'info'        => $info,
            ];
        }

        usort($preparedCards, function (array $a, array $b): int {
            $startA = $a['startDate'] !== '' ? $a['startDate'] : '0000-00-00';
            $startB = $b['startDate'] !== '' ? $b['startDate'] : '0000-00-00';
            return strcmp($startB, $startA);
        });

        // --------------------------------------------------------------------
        // Prepare Site-Wide Lead Totals & Instructor Rows
        // --------------------------------------------------------------------
        $waTotal    = (int)($siteMetrics['totals']['whatsapp'] ?? 0);
        $phoneTotal = (int)($siteMetrics['totals']['phone'] ?? 0);
        $formTotal  = (int)($siteMetrics['totals']['form_submit'] ?? 0);
        $allLeads   = $waTotal + $phoneTotal + $formTotal;
        $instLeads  = $siteMetrics['by_instructor'] ?? [];
        $pageLeads  = $siteMetrics['by_page'] ?? [];

        $subsetKeys = ['adi_training', 'mock_test'];
        $instructorDisplayRows = [];

        foreach ($instructorCatalog as $instId => $instMeta) {
            $hasRecordedData = isset($instLeads[$instId]);
            if (!$instMeta['active'] && !$hasRecordedData) {
                continue;
            }
            $label = $instMeta['name'];
            if ($instMeta['roleLabel'] !== '') {
                $label .= ' (' . $instMeta['roleLabel'] . ')';
            }
            if (!$instMeta['active']) {
                $label .= ' [Inactive]';
            }
            $instructorDisplayRows[$instId] = [
                'label' => $label,
                'tip'   => '',
            ];
            if ($instId === 'ian') {
                $instructorDisplayRows['adi_training'] = [
                    'label' => '↳ ADI / PDI Training Enquiries',
                    'tip'   => 'Subset of Ian’s leads above that came specifically from the ADI Instructor Training page or ADI enquiry links. Already included in Ian’s main row total.',
                ];
            }
        }

        foreach ($instLeads as $recordedKey => $counts) {
            if (!isset($instructorDisplayRows[$recordedKey]) && !in_array($recordedKey, $subsetKeys, true) && $recordedKey !== 'general') {
                $instructorDisplayRows[$recordedKey] = [
                    'label' => ucfirst((string)$recordedKey) . ' [Historical]',
                    'tip'   => '',
                ];
            }
        }

        $instructorDisplayRows['mock_test'] = [
            'label' => '↳ Mock Test Enquiries (All)',
            'tip'   => 'Subset of instructor leads above that originated from Test Route Guidance or Mock Test enquiry links (WhatsApp, phone, or form). Already included in each instructor’s main row total.',
        ];

        // --------------------------------------------------------------------
        // Prepare Mock Test & Test Readiness Funnel KPIs
        // --------------------------------------------------------------------
        $mockFunnel   = $siteMetrics['mock_funnel'] ?? [];
        $mfOpen       = (int)($mockFunnel['spotlight_open']['total'] ?? 0);
        $mfClick      = (int)($mockFunnel['cta_click']['total'] ?? 0);
        $mfSubmit     = (int)($mockFunnel['form_submit']['total'] ?? 0);
        $mfClickRate  = $mfOpen > 0 ? round(($mfClick / $mfOpen) * 100) . '%' : '—';
        $mfSubmitRate = $mfClick > 0 ? round(($mfSubmit / $mfClick) * 100) . '%' : '—';
        $mfOverall    = $mfOpen > 0 ? round(($mfSubmit / $mfOpen) * 100) . '%' : '—';

        $readyFunnel   = $siteMetrics['readiness_funnel'] ?? [];
        $rfEngaged     = (int)($readyFunnel['checklist_engaged']['total'] ?? 0);
        $rfClick       = (int)($readyFunnel['cta_click']['total'] ?? 0);
        $rfSubmit      = (int)($readyFunnel['form_submit']['total'] ?? 0);
        $rfClickRate   = $rfEngaged > 0 ? round(($rfClick / $rfEngaged) * 100) . '%' : '—';
        $rfSubmitRate  = $rfClick > 0 ? round(($rfSubmit / $rfClick) * 100) . '%' : '—';
        $rfOverall     = $rfEngaged > 0 ? round(($rfSubmit / $rfEngaged) * 100) . '%' : '—';

        // --------------------------------------------------------------------
        // Reconcile Instructor Tip Performance Across site-metrics.json & votes.json
        // --------------------------------------------------------------------
        $tipMetrics = $siteMetrics['instructor_tips'] ?? [];
        $tipByPage  = $tipMetrics['by_page'] ?? [];
        $tipByTip   = $tipMetrics['by_tip'] ?? [];

        $allTrackedTipIds = array_unique(array_merge(
            array_keys($tipByTip),
            array_keys($votesByTip)
        ));

        $resolvedTipRows = [];
        $reconciledOpens = (int)($tipMetrics['totals']['opens'] ?? 0);
        $reconciledGood  = (int)($tipMetrics['totals']['good'] ?? 0);
        $reconciledBad   = (int)($tipMetrics['totals']['bad'] ?? 0);
        $tipNeutral      = (int)($tipMetrics['totals']['neutral'] ?? 0);

        $sumRowOpens = 0;
        $sumRowGood  = 0;
        $sumRowBad   = 0;

        foreach ($allTrackedTipIds as $tid) {
            $mRow = is_array($tipByTip[$tid] ?? null) ? $tipByTip[$tid] : [];
            $vRow = is_array($votesByTip[$tid] ?? null) ? $votesByTip[$tid] : [];
            $meta = $tipCatalog[$tid] ?? null;

            $iOpens = max((int)($mRow['opens'] ?? 0), (int)($vRow['opens'] ?? 0));
            $iGood  = max((int)($mRow['good'] ?? 0),  (int)($vRow['good'] ?? 0));
            $iBad   = max((int)($mRow['bad'] ?? 0),   (int)($vRow['bad'] ?? 0));
            $iRated = $iGood + $iBad;

            $sumRowOpens += $iOpens;
            $sumRowGood  += $iGood;
            $sumRowBad   += $iBad;

            $resolvedTipRows[] = [
                'id'     => (string)$tid,
                'title'  => $meta['title'] ?? (string)$tid,
                'scope'  => $meta['scope'] ?? 'page',
                'target' => $meta['target'] ?? (string)($mRow['page'] ?? '—'),
                'active' => $meta ? !empty($meta['active']) : true,
                'opens'  => $iOpens,
                'good'   => $iGood,
                'bad'    => $iBad,
                'rate'   => $iRated > 0 ? round(($iGood / $iRated) * 100) : null,
            ];
        }

        // Sort most-expanded tips first, breaking ties by Helpful votes
        usort($resolvedTipRows, static function (array $a, array $b): int {
            return ($b['opens'] <=> $a['opens']) ?: ($b['good'] <=> $a['good']);
        });

        $tipOpens      = max($reconciledOpens, $sumRowOpens);
        $tipGood       = max($reconciledGood, $sumRowGood);
        $tipBad        = max($reconciledBad, $sumRowBad);
        $tipRatedTotal = $tipGood + $tipBad;
        $tipGoodPct    = $tipRatedTotal > 0 ? round(($tipGood / $tipRatedTotal) * 100) . '%' : '—';
      ?>

      <div class="topbar">
        <div class="brand-group">
          <?php if ($hasLogo): ?>
            <img src="<?= htmlspecialchars($LOGO_PATH) ?>" alt="Peebles Driving School Logo" class="brand-logo">
          <?php endif; ?>
          <div>
            <span class="brand-sub">Peebles Driving School</span>
            <h1>Conversion &amp; Funnel Metrics</h1>
          </div>
        </div>
        <div class="topbar-actions">
          <a href="admin.php?tab=instructors" class="btn">Manage Instructors &rarr;</a>
          <a href="admin.php?tab=tips" class="btn">Manage Tips &rarr;</a>
          <a href="stats.php" class="btn btn-outline">Refresh</a>
          <a href="stats.php?logout=1" class="btn btn-outline">Log Out</a>
        </div>
      </div>

      <nav class="section-nav" aria-label="Dashboard Sections">
        <div class="nav-tabs">
          <a href="#sec-overview" class="nav-tab is-active">Overview</a>
          <a href="#sec-offers" class="nav-tab">
            Offer Funnels <span class="nav-badge"><?= count($preparedCards) ?></span>
          </a>
          <a href="#sec-mock-funnel" class="nav-tab">
            Mock Test Funnel <span class="nav-badge"><?= $mfOpen ?></span>
          </a>
          <a href="#sec-readiness-funnel" class="nav-tab">
            Readiness Funnel <span class="nav-badge"><?= $rfEngaged ?></span>
          </a>
          <a href="#sec-tips" class="nav-tab">
            Instructor Tips <span class="nav-badge"><?= $tipOpens ?></span>
          </a>
          <a href="#sec-leads" class="nav-tab">
            Direct Leads &amp; Pages <span class="nav-badge"><?= $allLeads ?></span>
          </a>
        </div>
        <span class="muted" style="font-size: 0.8rem; padding-right: 0.4rem;">Hover or tap <strong>?</strong> for metric definitions</span>
      </nav>

      <?php if ($isDummyOffers || $isDummySite): ?>
        <div class="dummy-banner" role="status">
          <strong>Preview Mode (Sample Data):</strong> Real visitor interactions will replace sample figures automatically as soon as visitors expand offers, open test route spotlights, rate tips, tap WhatsApp/phone links, or submit the contact form.
        </div>
      <?php endif; ?>

      <!-- ==================================================================
           SECTION 1: SITE-WIDE LEAD OVERVIEW
           ================================================================== -->
      <div id="sec-overview" class="section-heading">
        <h2>1. Site-Wide Lead Overview (All Time) <?= infoTip('Combined high-intent contact actions recorded across all pages of peeblesdrivingschool.com.') ?></h2>
      </div>

      <div class="card is-terracotta">
        <div class="kpis">
          <div class="kpi">
            <div class="kpi-label">Total Enquiries</div>
            <div class="kpi-val"><?= $allLeads ?></div>
            <div class="kpi-sub">All channels combined</div>
          </div>
          <div class="kpi">
            <div class="kpi-label">WhatsApp Taps</div>
            <div class="kpi-val" style="color: var(--whatsapp);"><?= $waTotal ?></div>
            <div class="kpi-sub"><?= $allLeads > 0 ? round(($waTotal / $allLeads) * 100) . '% of total leads' : '—' ?></div>
          </div>
          <div class="kpi">
            <div class="kpi-label">Phone Call Taps</div>
            <div class="kpi-val"><?= $phoneTotal ?></div>
            <div class="kpi-sub"><?= $allLeads > 0 ? round(($phoneTotal / $allLeads) * 100) . '% of total leads' : '—' ?></div>
          </div>
          <div class="kpi">
            <div class="kpi-label">Email Forms Sent</div>
            <div class="kpi-val"><?= $formTotal ?></div>
            <div class="kpi-sub"><?= $allLeads > 0 ? round(($formTotal / $allLeads) * 100) . '% of total leads' : '—' ?></div>
          </div>
        </div>
      </div>

      <!-- ==================================================================
           SECTION 2: SPECIAL OFFER CONVERSION FUNNELS
           ================================================================== -->
      <div id="sec-offers" class="section-heading">
        <h2>2. Special Offer Conversion Funnels <?= infoTip('Tracks Step 1 (Read more…), Step 2 (Claim Offer), and Step 3 (Form submit).') ?></h2>
      </div>

      <div class="controls-bar" role="region" aria-label="Filter and Sort Offer Funnels">
        <div class="controls-group">
          <div class="control-field">
            <label for="sortSelect">Sort By</label>
            <select id="sortSelect" class="control-select">
              <option value="start-desc" selected>Start Date (Newest First)</option>
              <option value="start-asc">Start Date (Oldest First)</option>
              <option value="submitted-desc">Enquiries Sent (High &rarr; Low)</option>
              <option value="claimed-desc">Most Claimed (High &rarr; Low)</option>
              <option value="viewed-desc">Most Viewed (High &rarr; Low)</option>
            </select>
          </div>

          <div class="control-field">
            <label for="dateRangeSelect">Activity Window</label>
            <select id="dateRangeSelect" class="control-select">
              <option value="all">All Time</option>
              <option value="7">Last 7 Days</option>
              <option value="1m">Last Month</option>
              <option value="3m">Last 3 Months</option>
              <option value="6m">Last 6 Months</option>
              <option value="12m">Last 12 Months</option>
            </select>
          </div>
        </div>

        <?php if ($nonLiveCount > 0): ?>
          <label class="pill-switch" for="toggleNonLiveSwitch">
            <input type="checkbox" id="toggleNonLiveSwitch" role="switch" aria-checked="false">
            <span class="pill-track" aria-hidden="true"></span>
            <span class="pill-label">Show Scheduled / Expired (<?= $nonLiveCount ?>)</span>
          </label>
        <?php endif; ?>
      </div>

      <?php if (count($preparedCards) === $nonLiveCount && $nonLiveCount > 0): ?>
        <div id="allNonLiveNotice" class="card">
          <p style="margin: 0;">No offers are currently live. Flip <strong>Show Scheduled / Expired (<?= $nonLiveCount ?>)</strong> on above to review upcoming or past offers.</p>
        </div>
      <?php endif; ?>

      <div id="offersContainer" class="offers-container">
        <?php foreach ($preparedCards as $card): ?>
          <?php
            $info      = $card['info'];
            $readMore  = (int)($info['totals']['read_more'] ?? 0);
            $claims    = (int)($info['totals']['claim'] ?? 0);
            $submitted = (int)($info['totals']['form_submit'] ?? 0);
            $byInst    = $info['by_instructor'] ?? [];
            $daily     = $info['daily'] ?? [];
            krsort($daily);

            $claimRate   = $readMore > 0 ? round(($claims / $readMore) * 100) . '%' : '—';
            $submitRate  = $claims > 0 ? round(($submitted / $claims) * 100) . '%' : '—';
            $overallRate = $readMore > 0 ? round(($submitted / $readMore) * 100) . '%' : '—';

            $payloadJson = htmlspecialchars(json_encode([
                'totals'        => ['read_more' => $readMore, 'claim' => $claims, 'form_submit' => $submitted],
                'by_instructor' => $byInst,
                'daily'         => $daily,
            ]), ENT_QUOTES, 'UTF-8');
          ?>
          <div class="card offer-card <?= $card['isNonLive'] ? 'is-nonlive' : '' ?>"
               <?= $card['isNonLive'] ? 'hidden' : '' ?>
               data-start="<?= htmlspecialchars((string)$card['startDate']) ?>"
               data-expiry="<?= htmlspecialchars((string)$card['expiryDate']) ?>"
               data-viewed="<?= $readMore ?>"
               data-claimed="<?= $claims ?>"
               data-submitted="<?= $submitted ?>"
               data-metrics="<?= $payloadJson ?>">

            <div class="offer-header">
              <h3 class="offer-title">
                <span class="field-label">Offer:</span><?= htmlspecialchars((string)$card['name']) ?>
              </h3>
              <div class="offer-meta">
                <span>
                  <span class="field-label">Start:</span>
                  <strong><?= htmlspecialchars(formatHumanDate((string)$card['startDate'], 'Immediate')) ?></strong>
                </span>
                <span>
                  <span class="field-label">Expires:</span>
                  <strong><?= htmlspecialchars(formatHumanDate((string)$card['expiryDate'], 'None')) ?></strong>
                </span>
                <span class="status-pill <?= $card['statusClass'] ?>"><?= $card['statusLabel'] ?></span>
              </div>
            </div>

            <div class="funnel-grid">
              <div class="funnel-step step-1">
                <div class="funnel-step-num">Step 1 &bull; Interest</div>
                <div class="kpi-label">Read More Opens</div>
                <div class="kpi-val" data-kpi="viewed"><?= $readMore ?></div>
                <div class="kpi-sub">100% of engaged viewers</div>
              </div>

              <div class="funnel-step step-2">
                <div class="funnel-step-num">Step 2 &bull; Intent</div>
                <div class="kpi-label">Claim Offer Clicks</div>
                <div class="kpi-val" data-kpi="claimed"><?= $claims ?></div>
                <div class="kpi-sub">Read &rarr; Claim rate: <strong data-kpi="claim-rate"><?= $claimRate ?></strong></div>
              </div>

              <div class="funnel-step step-3">
                <div class="funnel-step-num">Step 3 &bull; Conversion</div>
                <div class="kpi-label">Enquiries Sent</div>
                <div class="kpi-val" data-kpi="submitted"><?= $submitted ?></div>
                <div class="kpi-sub">Claim &rarr; Form: <strong data-kpi="submit-rate"><?= $submitRate ?></strong> &bull; Overall: <strong data-kpi="overall-rate"><?= $overallRate ?></strong></div>
              </div>
            </div>

            <?php if (!empty($byInst)): ?>
              <div class="kpis" style="margin-bottom: 1rem;">
                <?php foreach ($byInst as $inst => $count): ?>
                  <?php $instDisplayName = $instructorCatalog[$inst]['name'] ?? ucfirst((string)$inst); ?>
                  <div class="kpi" data-kpi-inst="<?= htmlspecialchars((string)$inst) ?>">
                    <div class="kpi-label">Claims for <?= htmlspecialchars($instDisplayName) ?></div>
                    <div class="kpi-val"><?= (int)$count ?></div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <?php if (!empty($daily)): ?>
              <table>
                <thead>
                  <tr>
                    <th>Date (UTC)</th>
                    <th>Step 1: Read More</th>
                    <th>Step 2: Claim Clicks</th>
                    <th>Step 3: Forms Sent</th>
                  </tr>
                </thead>
                <tbody data-daily-body>
                  <?php foreach (array_slice($daily, 0, 14, true) as $date => $counts): ?>
                    <tr>
                      <td><?= htmlspecialchars(formatHumanDate((string)$date)) ?></td>
                      <td><?= (int)($counts['read_more'] ?? 0) ?></td>
                      <td><?= (int)($counts['claim'] ?? 0) ?></td>
                      <td><?= (int)($counts['form_submit'] ?? 0) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- ==================================================================
           SECTION 3: TEST ROUTE SPOTLIGHT FUNNEL
           ================================================================== -->
      <div id="sec-mock-funnel" class="section-heading">
        <h2>3. Test Route Spotlight Funnel (test-routes.html)</h2>
      </div>

      <div class="card">
        <div class="funnel-grid">
          <div class="funnel-step step-1">
            <div class="funnel-step-num">Step 1 &bull; Engagement</div>
            <div class="kpi-label">Spotlights Opened</div>
            <div class="kpi-val"><?= $mfOpen ?></div>
            <div class="kpi-sub">100% of engaged learners</div>
          </div>

          <div class="funnel-step step-2">
            <div class="funnel-step-num">Step 2 &bull; Intent</div>
            <div class="kpi-label">Mock CTA Clicks</div>
            <div class="kpi-val"><?= $mfClick ?></div>
            <div class="kpi-sub">Open &rarr; CTA rate: <strong><?= $mfClickRate ?></strong></div>
          </div>

          <div class="funnel-step step-3">
            <div class="funnel-step-num">Step 3 &bull; Conversion</div>
            <div class="kpi-label">Mock Enquiries Sent</div>
            <div class="kpi-val"><?= $mfSubmit ?></div>
            <div class="kpi-sub">CTA &rarr; Form: <strong><?= $mfSubmitRate ?></strong> &bull; Overall: <strong><?= $mfOverall ?></strong></div>
          </div>
        </div>

        <table>
          <thead>
            <tr>
              <th>Test Centre / Source</th>
              <th>1. Spotlight Opened</th>
              <th>2. Mock CTA Clicked</th>
              <th>3. Form Submitted</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ([
              'peebles'    => 'Peebles Test Centre',
              'galashiels' => 'Galashiels Test Centre',
              'general'    => 'Bottom Pitch Card (All Centres)',
            ] as $cKey => $cLabel): ?>
              <tr>
                <td><strong><?= htmlspecialchars($cLabel) ?></strong></td>
                <td><?= $cKey === 'general' ? '—' : (int)($mockFunnel['spotlight_open'][$cKey] ?? 0) ?></td>
                <td><?= (int)($mockFunnel['cta_click'][$cKey] ?? 0) ?></td>
                <td><?= (int)($mockFunnel['form_submit'][$cKey] ?? 0) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- ==================================================================
           SECTION 3B: TEST READINESS CHECKLIST FUNNEL
           ================================================================== -->
      <div id="sec-readiness-funnel" class="section-heading">
        <h2>3B. Test Readiness Checklist Funnel (test-readiness.html)</h2>
      </div>

      <div class="card">
        <div class="funnel-grid">
          <div class="funnel-step step-1">
            <div class="funnel-step-num">Step 1 &bull; Engagement</div>
            <div class="kpi-label">Checklists Started</div>
            <div class="kpi-val"><?= $rfEngaged ?></div>
            <div class="kpi-sub">100% of engaged learners</div>
          </div>

          <div class="funnel-step step-2">
            <div class="funnel-step-num">Step 2 &bull; Intent</div>
            <div class="kpi-label">Recommendation CTA Clicks</div>
            <div class="kpi-val"><?= $rfClick ?></div>
            <div class="kpi-sub">Check &rarr; CTA rate: <strong><?= $rfClickRate ?></strong></div>
          </div>

          <div class="funnel-step step-3">
            <div class="funnel-step-num">Step 3 &bull; Conversion</div>
            <div class="kpi-label">Enquiries Sent</div>
            <div class="kpi-val"><?= $rfSubmit ?></div>
            <div class="kpi-sub">CTA &rarr; Form: <strong><?= $rfSubmitRate ?></strong> &bull; Overall: <strong><?= $rfOverall ?></strong></div>
          </div>
        </div>

        <table>
          <thead>
            <tr>
              <th>Readiness Tier</th>
              <th>1. Started in Tier</th>
              <th>2. Clicked Tier CTA</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ([
              'building'     => '1–3 Checkpoints (Building Consistency)',
              'almost_ready' => '4–5 Checkpoints (Almost Ready — Mock Test)',
              'test_ready'   => '6/6 Checkpoints (Test-Ready — Test Day Hire)',
            ] as $tKey => $tLabel): ?>
              <tr>
                <td><strong><?= htmlspecialchars($tLabel) ?></strong></td>
                <td><?= (int)($readyFunnel['checklist_engaged'][$tKey] ?? 0) ?></td>
                <td><?= (int)($readyFunnel['cta_click'][$tKey] ?? 0) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- ==================================================================
           SECTION 3C: INSTRUCTOR TIP ENGAGEMENT & A/B VARIANT VOTES
           ================================================================== -->
      <div id="sec-tips" class="section-heading">
        <h2>3C. Instructor Tip Engagement &amp; Helpfulness (Site-Wide, Test Day &amp; SMTM) <?= infoTip('Reconciles opens and Helpful / Not Helpful votes across site-metrics.json and votes.json, resolving auto-generated variant IDs (tip-xxxxxxxx) to their titles and targets.') ?></h2>
        <a href="admin.php?tab=tips" class="btn btn-outline" style="padding: 0.35rem 0.75rem; font-size: 0.82rem;">Edit / Rotate Tips &rarr;</a>
      </div>

      <div class="card">
        <div class="kpis" style="margin-bottom: 1rem;">
          <div class="kpi">
            <div class="kpi-label">Tips Expanded</div>
            <div class="kpi-val"><?= $tipOpens ?></div>
            <div class="kpi-sub">Approval rate: <strong><?= $tipGoodPct ?></strong></div>
          </div>
          <div class="kpi">
            <div class="kpi-label">Good (&#128077; Helpful)</div>
            <div class="kpi-val" style="color: var(--whatsapp);"><?= $tipGood ?></div>
            <div class="kpi-sub"><?= $tipOpens > 0 ? round(($tipGood / $tipOpens) * 100) . '% of opens' : '—' ?></div>
          </div>
          <div class="kpi">
            <div class="kpi-label">Neutral (No Active Vote)</div>
            <div class="kpi-val"><?= $tipNeutral ?></div>
            <div class="kpi-sub"><?= $tipOpens > 0 ? round(($tipNeutral / $tipOpens) * 100) . '% of opens' : '—' ?></div>
          </div>
          <div class="kpi">
            <div class="kpi-label">Bad (&#128078; Not Helpful)</div>
            <div class="kpi-val" style="color: var(--terracotta);"><?= $tipBad ?></div>
            <div class="kpi-sub"><?= $tipOpens > 0 ? round(($tipBad / $tipOpens) * 100) . '% of opens' : '—' ?></div>
          </div>
        </div>

        <h3 style="margin: 1rem 0 0.4rem; font-size: 0.98rem; color: var(--brown);">By Page</h3>
        <table>
          <thead>
            <tr>
              <th>Page</th>
              <th>Expanded</th>
              <th>Good (&#128077;)</th>
              <th>Neutral</th>
              <th>Bad (&#128078;)</th>
              <th>Helpful %</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($tipByPage)): ?>
              <tr><td colspan="6" class="muted">No Instructor Tip interactions recorded yet.</td></tr>
            <?php else: ?>
              <?php
                uasort($tipByPage, function ($a, $b) {
                    return ((int)($b['opens'] ?? 0)) <=> ((int)($a['opens'] ?? 0));
                });
              ?>
              <?php foreach ($tipByPage as $tPage => $tCounts): ?>
                <?php
                  $tOpen    = (int)($tCounts['opens'] ?? 0);
                  $tGood    = (int)($tCounts['good'] ?? 0);
                  $tNeutral = (int)($tCounts['neutral'] ?? 0);
                  $tBad     = (int)($tCounts['bad'] ?? 0);
                  $tRated   = $tGood + $tBad;
                  $tRate    = $tRated > 0 ? round(($tGood / $tRated) * 100) . '%' : '—';
                ?>
                <tr>
                  <td><code><?= htmlspecialchars((string)$tPage) ?></code></td>
                  <td><?= $tOpen ?></td>
                  <td style="color: var(--whatsapp); font-weight: 700;"><?= $tGood ?></td>
                  <td><?= $tNeutral ?></td>
                  <td style="color: var(--terracotta); font-weight: 700;"><?= $tBad ?></td>
                  <td><strong><?= $tRate ?></strong></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>

        <h3 style="margin: 1.35rem 0 0.4rem; font-size: 0.98rem; color: var(--brown);">By Individual Tip &amp; A/B Variant</h3>
        <table>
          <thead>
            <tr>
              <th>Tip Title &amp; ID</th>
              <th>Placement &amp; Target</th>
              <th>Status</th>
              <th>Expanded</th>
              <th>Good (&#128077;)</th>
              <th>Bad (&#128078;)</th>
              <th>Helpful %</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($resolvedTipRows)): ?>
              <tr><td colspan="7" class="muted">No per-tip vote breakdown recorded yet.</td></tr>
            <?php else: ?>
              <?php foreach ($resolvedTipRows as $tr): ?>
                <tr>
                  <td>
                    <strong><?= htmlspecialchars($tr['title']) ?></strong><br>
                    <code><?= htmlspecialchars($tr['id']) ?></code>
                  </td>
                  <td>
                    <span class="tag-skill"><?= htmlspecialchars($tr['scope']) ?></span><br>
                    <span class="muted"><?= htmlspecialchars($tr['target']) ?></span>
                  </td>
                  <td>
                    <?= $tr['active'] ? '<span class="badge-on">Active</span>' : '<span class="badge-off">Paused</span>' ?>
                  </td>
                  <td><?= $tr['opens'] ?></td>
                  <td style="color: var(--whatsapp); font-weight: 700;"><?= $tr['good'] ?></td>
                  <td style="color: var(--terracotta); font-weight: 700;"><?= $tr['bad'] ?></td>
                  <td><strong><?= $tr['rate'] !== null ? $tr['rate'] . '%' : '—' ?></strong></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- ==================================================================
           SECTION 3D: ONLINE BOOKING CLICKS (CALENDLY)
           ================================================================== -->
      <?php
        $calStats = $siteMetrics['calendly_booking'] ?? [
            'total' => 0,
            'by_duration' => ['60' => 0, '90' => 0, '120' => 0, '180' => 0],
        ];
        $calTotal = (int)($calStats['total'] ?? 0);
        $calDurs  = $calStats['by_duration'] ?? [];
      ?>
      <div class="section-heading">
        <h2>3D. Online Booking Clicks by Lesson Duration (Martin &mdash; Calendly)</h2>
      </div>

      <div class="card">
        <div class="kpis">
          <div class="kpi">
            <div class="kpi-label">Total Calendly Opens</div>
            <div class="kpi-val"><?= $calTotal ?></div>
            <div class="kpi-sub">All durations combined</div>
          </div>
          <div class="kpi">
            <div class="kpi-label">1 Hour (60m)</div>
            <div class="kpi-val"><?= (int)($calDurs['60'] ?? 0) ?></div>
            <div class="kpi-sub"><?= $calTotal > 0 ? round(((int)($calDurs['60'] ?? 0) / $calTotal) * 100) . '% share' : '—' ?></div>
          </div>
          <div class="kpi">
            <div class="kpi-label">1 Hr 30 Mins (90m)</div>
            <div class="kpi-val"><?= (int)($calDurs['90'] ?? 0) ?></div>
            <div class="kpi-sub"><?= $calTotal > 0 ? round(((int)($calDurs['90'] ?? 0) / $calTotal) * 100) . '% share' : '—' ?></div>
          </div>
          <div class="kpi">
            <div class="kpi-label">2 Hours (120m)</div>
            <div class="kpi-val"><?= (int)($calDurs['120'] ?? 0) ?></div>
            <div class="kpi-sub"><?= $calTotal > 0 ? round(((int)($calDurs['120'] ?? 0) / $calTotal) * 100) . '% share' : '—' ?></div>
          </div>
          <div class="kpi">
            <div class="kpi-label">3 Hours (180m)</div>
            <div class="kpi-val"><?= (int)($calDurs['180'] ?? 0) ?></div>
            <div class="kpi-sub"><?= $calTotal > 0 ? round(((int)($calDurs['180'] ?? 0) / $calTotal) * 100) . '% share' : '—' ?></div>
          </div>
        </div>
      </div>

      <!-- ==================================================================
           SECTION 4: DIRECT LEADS & TOP CONVERTING PAGES
           ================================================================== -->
      <div id="sec-leads" class="section-heading">
        <h2>4. Direct Leads &amp; Top Converting Pages</h2>
      </div>

      <div class="grid-2">
        <div class="card">
          <h3 class="offer-title" style="margin-bottom: 0.65rem;">Leads by Instructor</h3>
          <table>
            <thead>
              <tr>
                <th>Instructor</th>
                <th>WhatsApp</th>
                <th>Phone</th>
                <th>Form</th>
                <th>Total</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($instructorDisplayRows as $key => $metaRow): ?>
                <?php
                  $row = $instLeads[$key] ?? ['whatsapp' => 0, 'phone' => 0, 'form_submit' => 0];
                  $w = (int)($row['whatsapp'] ?? 0);
                  $p = (int)($row['phone'] ?? 0);
                  $f = (int)($row['form_submit'] ?? 0);
                ?>
                <tr>
                  <td>
                    <strong><?= htmlspecialchars($metaRow['label']) ?></strong>
                    <?php if ($metaRow['tip'] !== ''): ?>
                      <?= infoTip($metaRow['tip']) ?>
                    <?php endif; ?>
                  </td>
                  <td><?= $w ?></td>
                  <td><?= $p ?></td>
                  <td><?= $f ?></td>
                  <td><strong><?= $w + $p + $f ?></strong></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="card">
          <h3 class="offer-title" style="margin-bottom: 0.65rem;">Top Converting Pages</h3>
          <table>
            <thead>
              <tr>
                <th>Page</th>
                <th>WhatsApp</th>
                <th>Phone</th>
                <th>Form</th>
                <th>Total</th>
              </tr>
            </thead>
            <tbody>
              <?php
                uasort($pageLeads, function ($a, $b) {
                    $sumA = (int)($a['whatsapp'] ?? 0) + (int)($a['phone'] ?? 0) + (int)($a['form_submit'] ?? 0);
                    $sumB = (int)($b['whatsapp'] ?? 0) + (int)($b['phone'] ?? 0) + (int)($b['form_submit'] ?? 0);
                    return $sumB <=> $sumA;
                });
              ?>
              <?php foreach ($pageLeads as $pg => $counts): ?>
                <?php
                  $pw = (int)($counts['whatsapp'] ?? 0);
                  $pp = (int)($counts['phone'] ?? 0);
                  $pf = (int)($counts['form_submit'] ?? 0);
                ?>
                <tr>
                  <td><code><?= htmlspecialchars((string)$pg) ?></code></td>
                  <td><?= $pw ?></td>
                  <td><?= $pp ?></td>
                  <td><?= $pf ?></td>
                  <td><strong><?= $pw + $pp + $pf ?></strong></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- ==================================================================
           5. CLIENT-SIDE OFFER FILTERING & SORTING SCRIPT
           ================================================================== -->
      <script>
        (function () {
          const container     = document.getElementById('offersContainer');
          const sortSelect    = document.getElementById('sortSelect');
          const dateSelect    = document.getElementById('dateRangeSelect');
          const nonLiveSwitch = document.getElementById('toggleNonLiveSwitch');
          const emptyNotice   = document.getElementById('allNonLiveNotice');
          const navTabs       = document.querySelectorAll('.nav-tab');

          navTabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
              navTabs.forEach(t => t.classList.remove('is-active'));
              tab.classList.add('is-active');
            });
          });

          if (nonLiveSwitch) {
            const nonLiveCards = document.querySelectorAll('.card.is-nonlive');
            nonLiveSwitch.addEventListener('change', function () {
              const showNonLive = nonLiveSwitch.checked;
              nonLiveSwitch.setAttribute('aria-checked', String(showNonLive));
              nonLiveCards.forEach(function (card) {
                card.hidden = !showNonLive;
              });
              if (emptyNotice) {
                emptyNotice.hidden = showNonLive;
              }
            });
          }

          const MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
          function formatHumanDate(ymd) {
            const parts = String(ymd).split('-');
            if (parts.length !== 3) return ymd;
            const year = parts[0];
            const monthIdx = parseInt(parts[1], 10) - 1;
            const day = parseInt(parts[2], 10);
            if (isNaN(day) || !MONTHS_SHORT[monthIdx]) return ymd;
            return `${day} ${MONTHS_SHORT[monthIdx]} ${year}`;
          }

          function applyDateFilter() {
            const rangeVal = dateSelect ? dateSelect.value : 'all';
            const cutoff = new Date();
            cutoff.setUTCHours(0, 0, 0, 0);

            if (rangeVal.endsWith('m')) {
              const months = parseInt(rangeVal, 10);
              const originalDay = cutoff.getUTCDate();
              cutoff.setUTCDate(1);
              cutoff.setUTCMonth(cutoff.getUTCMonth() - months);
              const daysInTargetMonth = new Date(Date.UTC(cutoff.getUTCFullYear(), cutoff.getUTCMonth() + 1, 0)).getUTCDate();
              cutoff.setUTCDate(Math.min(originalDay, daysInTargetMonth));
            } else if (rangeVal !== 'all') {
              cutoff.setUTCDate(cutoff.getUTCDate() - (parseInt(rangeVal, 10) - 1));
            }
            const cutoffStr = rangeVal === 'all' ? '' : cutoff.toISOString().slice(0, 10);

            document.querySelectorAll('.offer-card').forEach(function (card) {
              const raw = card.getAttribute('data-metrics');
              if (!raw) return;
              const data = JSON.parse(raw);
              const daily = data.daily || {};
              const dates = Object.keys(daily).sort().reverse();

              let viewed = 0;
              let claimed = 0;
              let submitted = 0;
              const filteredDates = [];

              if (rangeVal === 'all') {
                viewed = Number(data.totals?.read_more || 0);
                claimed = Number(data.totals?.claim || 0);
                submitted = Number(data.totals?.form_submit || 0);
                filteredDates.push(...dates);
              } else {
                dates.forEach(function (d) {
                  if (d >= cutoffStr) {
                    viewed += Number(daily[d].read_more || 0);
                    claimed += Number(daily[d].claim || 0);
                    submitted += Number(daily[d].form_submit || 0);
                    filteredDates.push(d);
                  }
                });
              }

              card.setAttribute('data-viewed', String(viewed));
              card.setAttribute('data-claimed', String(claimed));
              card.setAttribute('data-submitted', String(submitted));

              const viewedEl = card.querySelector('[data-kpi="viewed"]');
              const claimedEl = card.querySelector('[data-kpi="claimed"]');
              const submittedEl = card.querySelector('[data-kpi="submitted"]');
              const claimRateEl = card.querySelector('[data-kpi="claim-rate"]');
              const submitRateEl = card.querySelector('[data-kpi="submit-rate"]');
              const overallRateEl = card.querySelector('[data-kpi="overall-rate"]');

              if (viewedEl) viewedEl.textContent = String(viewed);
              if (claimedEl) claimedEl.textContent = String(claimed);
              if (submittedEl) submittedEl.textContent = String(submitted);
              if (claimRateEl) claimRateEl.textContent = viewed > 0 ? `${Math.round((claimed / viewed) * 100)}%` : '—';
              if (submitRateEl) submitRateEl.textContent = claimed > 0 ? `${Math.round((submitted / claimed) * 100)}%` : '—';
              if (overallRateEl) overallRateEl.textContent = viewed > 0 ? `${Math.round((submitted / viewed) * 100)}%` : '—';

              card.querySelectorAll('[data-kpi-inst]').forEach(function (box) {
                box.style.opacity = rangeVal === 'all' ? '1' : '0.55';
              });

              const tbody = card.querySelector('[data-daily-body]');
              if (tbody) {
                const slice = filteredDates.slice(0, 14);
                if (slice.length === 0) {
                  tbody.innerHTML = '<tr><td colspan="4" class="muted">No activity recorded in this date window.</td></tr>';
                } else {
                  tbody.innerHTML = slice.map(function (d) {
                    const row = daily[d] || {};
                    return `<tr><td>${formatHumanDate(d)}</td><td>${Number(row.read_more || 0)}</td><td>${Number(row.claim || 0)}</td><td>${Number(row.form_submit || 0)}</td></tr>`;
                  }).join('');
                }
              }
            });
          }

          function applySort() {
            if (!container || !sortSelect) return;
            const mode = sortSelect.value;
            const cards = Array.from(container.querySelectorAll('.offer-card'));

            cards.sort(function (a, b) {
              if (mode === 'start-desc' || mode === 'start-asc') {
                const startA = a.getAttribute('data-start') || (mode === 'start-desc' ? '0000-00-00' : '9999-12-31');
                const startB = b.getAttribute('data-start') || (mode === 'start-desc' ? '0000-00-00' : '9999-12-31');
                return mode === 'start-desc' ? startB.localeCompare(startA) : startA.localeCompare(startB);
              }
              if (mode === 'submitted-desc') {
                return Number(b.getAttribute('data-submitted')) - Number(a.getAttribute('data-submitted'));
              }
              if (mode === 'claimed-desc') {
                return Number(b.getAttribute('data-claimed')) - Number(a.getAttribute('data-claimed'));
              }
              if (mode === 'viewed-desc') {
                return Number(b.getAttribute('data-viewed')) - Number(a.getAttribute('data-viewed'));
              }
              return 0;
            });

            cards.forEach(function (card) {
              container.appendChild(card);
            });
          }

          if (dateSelect) {
            dateSelect.addEventListener('change', function () {
              applyDateFilter();
              applySort();
            });
          }
          if (sortSelect) {
            sortSelect.addEventListener('change', applySort);
          }
        })();
      </script>
    <?php endif; ?>
  </div>
</body>
</html>