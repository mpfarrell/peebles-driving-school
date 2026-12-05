<?php
// api/stats.php — Password-protected viewer for api/offer-metrics.json
session_start();

// ============================================================================
// Sets the path to the logo image used in the stats viewer. 
// ============================================================================
$LOGO_PATH = '../images/PDS-logo-transparent.png'; 

// ============================================================================
// Security — Load password from api/config.php (not in version control)
// ============================================================================
$configFile     = __DIR__ . '/config.php';
$config         = file_exists($configFile) ? require $configFile : [];
$STATS_PASSWORD = is_array($config) ? (string)($config['stats_password'] ?? '') : '';

// Handle logout
if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: stats.php');
    exit;
}

// Handle login form submission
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
// Helper: Parse offer metadata (name, startDate, expiryDate, active) from ../js/offers.js
// ============================================================================
function loadOffersMetadata(string $jsPath): array {
    $catalog = [];
    if (!file_exists($jsPath)) {
        return $catalog;
    }

    $js = file_get_contents($jsPath);
    $js = preg_replace('/\/\*[\s\S]*?\*\//', '', $js);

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

$offerCatalog = [];
$metrics      = [];
$isDummyData  = false;
$todayStr     = gmdate('Y-m-d');
$hasLogo      = file_exists(__DIR__ . '/' . $LOGO_PATH);

if ($isAuthed) {
    $offerCatalog = loadOffersMetadata(__DIR__ . '/../js/offers.js');
    $metricsFile  = __DIR__ . '/offer-metrics.json';

    if (file_exists($metricsFile)) {
        $raw = file_get_contents($metricsFile);
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && !empty($decoded)) {
            $metrics = $decoded;
        }
    }

    // Fallback to realistic dummy data when offer-metrics.json does not exist yet
    if (empty($metrics)) {
        $isDummyData = true;
        $d1  = gmdate('Y-m-d', strtotime('-1 day'));
        $d2  = gmdate('Y-m-d', strtotime('-3 days'));
        $d10 = gmdate('Y-m-d', strtotime('-12 days'));

        if (!empty($offerCatalog)) {
            $seed = 0;
            foreach ($offerCatalog as $id => $meta) {
                $seed++;
                $isScheduled   = ($meta['startDate'] !== '' && $meta['startDate'] > $todayStr);
                $readMoreTotal = $isScheduled ? 0 : ($seed === 1 ? 18 : 11);
                $ianClaims     = $isScheduled ? 0 : ($seed === 1 ? 4 : 0);
                $martinClaims  = $isScheduled ? 0 : ($seed === 1 ? 3 : 5);
                $claimTotal    = $ianClaims + $martinClaims;

                $metrics[$id] = [
                    'totals' => [
                        'read_more' => $readMoreTotal,
                        'claim'     => $claimTotal,
                    ],
                    'by_instructor' => array_filter([
                        'ian'    => $ianClaims,
                        'martin' => $martinClaims,
                    ]),
                    'daily' => $isScheduled ? [] : [
                        $todayStr => ['read_more' => 6, 'claim' => 2],
                        $d1       => ['read_more' => 5, 'claim' => 2],
                        $d2       => ['read_more' => 4, 'claim' => 1],
                        $d10      => ['read_more' => max(1, $readMoreTotal - 15), 'claim' => max(0, $claimTotal - 5)],
                    ],
                ];
            }
        } else {
            $metrics = [
                'sample-live-offer' => [
                    'totals'        => ['read_more' => 14, 'claim' => 5],
                    'by_instructor' => ['ian' => 3, 'martin' => 2],
                    'daily'         => [
                        $todayStr => ['read_more' => 8, 'claim' => 3],
                        $d1       => ['read_more' => 6, 'claim' => 2],
                    ],
                ],
            ];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Offer Engagement Stats | Peebles Driving School</title>
  <link rel="icon" type="image/png" sizes="64x64" href="../images/favicon.png">
  <style>
    /* Self-Hosted Nunito Fonts */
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
      /* Color Palette */
      --bg: #F9F8F3;
      --surface: #FFFFFF;
      --brown: #4A3B32;
      --brown-dark: #352922;
      --sage: #5A725A;
      --sage-dark: #465B46;
      --terracotta: #C25E3E;
      --amber-bg: #FFF7E6;
      --amber-border: #E5A93C;
      --text: #2C2623;
      --muted: #665D57;
      --border: #E4DFD5;
    }

    /* Reset & Base Styles */
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 1.5rem 1rem 3rem;
      font-family: "Nunito", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: var(--bg);
      color: var(--text);
      line-height: 1.5;
    }
    button, input, select {
      font-family: inherit;
    }
    .wrap { max-width: 920px; margin: 0 auto; }
    .topbar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.85rem;
      margin-bottom: 1.1rem;
      padding-bottom: 1rem;
      border-bottom: 2px solid var(--border);
    }
    .brand-group {
      display: flex;
      align-items: center;
      gap: 0.85rem;
    }
    .brand-logo {
      height: 46px;
      width: auto;
      display: block;
      border-radius: 6px;
    }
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

    /* Buttons & Polished Hover States */
    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.35rem;
      padding: 0.52rem 1rem;
      font-size: 0.88rem;
      font-weight: 700;
      color: #fff;
      background: var(--sage);
      border: 1.5px solid var(--sage);
      border-radius: 7px;
      text-decoration: none;
      cursor: pointer;
      user-select: none;
      transition: background-color 0.18s ease, border-color 0.18s ease, color 0.18s ease, transform 0.15s ease, box-shadow 0.18s ease;
    }
    .btn:hover {
      background: var(--sage-dark);
      border-color: var(--sage-dark);
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(74, 59, 50, 0.12);
    }
    .btn:active {
      transform: translateY(0);
      box-shadow: 0 1px 3px rgba(74, 59, 50, 0.1);
    }
    .btn:focus-visible {
      outline: 3px solid rgba(90, 114, 90, 0.35);
      outline-offset: 2px;
    }
    .btn-outline {
      background: var(--surface);
      color: var(--brown);
      border: 1.5px solid var(--border);
    }
    .btn-outline:hover {
      background: #F2EFE7;
      border-color: var(--brown);
      color: var(--brown-dark);
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(74, 59, 50, 0.08);
    }
    .btn-outline:active {
      transform: translateY(0);
      background: #E8E3D8;
    }

    /* Filter, Sort & Sliding Toggle Toolbar */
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
    .controls-group {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.75rem 1.1rem;
    }
    .control-field {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
    }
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
      transition: border-color 0.16s ease, background-color 0.16s ease;
    }
    .control-select:hover,
    .control-select:focus {
      outline: none;
      border-color: var(--sage);
      background: #fff;
    }

    /* Physical Sliding Pill Switch */
    .pill-switch {
      display: inline-flex;
      align-items: center;
      gap: 0.6rem;
      cursor: pointer;
      user-select: none;
      padding: 0.25rem 0.35rem;
      border-radius: 8px;
      transition: background-color 0.16s ease;
    }
    .pill-switch:hover {
      background: #F4F1EA;
    }
    .pill-switch input {
      position: absolute;
      opacity: 0;
      width: 0;
      height: 0;
    }
    .pill-track {
      position: relative;
      width: 44px;
      height: 24px;
      background: #CFC8BC;
      border-radius: 999px;
      transition: background-color 0.22s ease, box-shadow 0.22s ease;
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
    .pill-switch input:checked + .pill-track {
      background: var(--brown);
    }
    .pill-switch input:checked + .pill-track::after {
      transform: translateX(20px);
    }
    .pill-switch input:focus-visible + .pill-track {
      outline: 3px solid rgba(90, 114, 90, 0.4);
      outline-offset: 2px;
    }
    .pill-label {
      font-size: 0.86rem;
      font-weight: 700;
      color: var(--brown);
    }

    .dummy-banner {
      background: var(--amber-bg);
      border: 1.5px solid var(--amber-border);
      border-left: 5px solid var(--terracotta);
      border-radius: 8px;
      padding: 0.9rem 1.1rem;
      margin-bottom: 1.25rem;
      font-size: 0.94rem;
    }
    .dummy-banner strong { color: var(--terracotta); }

    .offers-container {
      display: flex;
      flex-direction: column;
      gap: 1.25rem;
    }
    .card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-top: 4px solid var(--sage);
      border-radius: 10px;
      padding: 1.25rem 1.4rem;
      box-shadow: 0 2px 6px rgba(0,0,0,0.04);
    }
    .card.is-nonlive {
      border-top-color: #A89F99;
      opacity: 0.9;
    }
    .card.is-nonlive[hidden] { display: none; }
    .login-box { max-width: 390px; margin: 3.5rem auto; }
    .login-header {
      display: flex;
      align-items: center;
      gap: 0.85rem;
      margin-bottom: 1.1rem;
      padding-bottom: 0.9rem;
      border-bottom: 1px solid var(--border);
    }
    .login-box label { display: block; font-weight: 700; margin-bottom: 0.4rem; color: var(--brown); }
    input[type="password"] {
      width: 100%;
      padding: 0.65rem 0.8rem;
      font-size: 1rem;
      border: 1.5px solid var(--border);
      border-radius: 6px;
      margin-bottom: 1rem;
    }
    input[type="password"]:focus {
      outline: none;
      border-color: var(--sage);
      box-shadow: 0 0 0 3px rgba(90, 114, 90, 0.18);
    }
    .error { color: var(--terracotta); font-weight: 700; margin-bottom: 0.85rem; }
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
    .offer-title {
      margin: 0;
      font-size: 1.18rem;
      color: var(--brown);
    }
    .offer-title span.field-label,
    .offer-meta span.field-label {
      font-size: 0.78rem;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: var(--muted);
      font-weight: 700;
      margin-right: 0.35rem;
    }
    .offer-meta {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.65rem 0.9rem;
      font-size: 0.9rem;
    }
    .status-pill {
      display: inline-block;
      padding: 0.18rem 0.55rem;
      border-radius: 999px;
      font-size: 0.76rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.03em;
    }
    .status-live { background: #E6EFE6; color: var(--sage); }
    .status-scheduled { background: #FFF2DC; color: #A66500; }
    .status-expired { background: #EFECE9; color: var(--muted); }
    .kpis {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(145px, 1fr));
      gap: 0.75rem;
      margin-bottom: 1.1rem;
    }
    .kpi {
      background: var(--bg);
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 0.75rem 0.9rem;
    }
    .kpi-label { font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.04em; color: var(--muted); font-weight: 700; }
    .kpi-val { font-size: 1.6rem; font-weight: 800; color: var(--brown); margin-top: 0.15rem; }
    table { width: 100%; border-collapse: collapse; font-size: 0.92rem; margin-top: 0.5rem; }
    th, td { text-align: left; padding: 0.55rem 0.65rem; border-bottom: 1px solid var(--border); }
    th { color: var(--muted); font-size: 0.82rem; text-transform: uppercase; }
    .muted { color: var(--muted); font-size: 0.92rem; }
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
            <h1>Offer Metrics</h1>
          </div>
        </div>
        <?php if ($loginError): ?>
          <div class="error"><?= htmlspecialchars($loginError) ?></div>
        <?php endif; ?>
        <form method="post" action="stats.php">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" required autofocus>
          <button type="submit" class="btn" style="width: 100%;">View Stats</button>
        </form>
      </div>
    <?php else: ?>
      <?php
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

        // Default server-side sort: Start Date descending (newest first)
        usort($preparedCards, function (array $a, array $b): int {
            $startA = $a['startDate'] !== '' ? $a['startDate'] : '0000-00-00';
            $startB = $b['startDate'] !== '' ? $b['startDate'] : '0000-00-00';
            return strcmp($startB, $startA);
        });
      ?>

      <div class="topbar">
        <div class="brand-group">
          <?php if ($hasLogo): ?>
            <img src="<?= htmlspecialchars($LOGO_PATH) ?>" alt="Peebles Driving School Logo" class="brand-logo">
          <?php endif; ?>
          <div>
            <span class="brand-sub">Peebles Driving School</span>
            <h1>Offer Engagement Metrics</h1>
          </div>
        </div>
        <div class="topbar-actions">
          <a href="stats.php" class="btn btn-outline">Refresh</a>
          <a href="stats.php?logout=1" class="btn btn-outline">Log Out</a>
        </div>
      </div>

      <!-- Sort, Date Range Filter & Sliding Pill Toggle -->
      <div class="controls-bar" role="region" aria-label="Filter and Sort Controls">
        <div class="controls-group">
          <div class="control-field">
            <label for="sortSelect">Sort By</label>
            <select id="sortSelect" class="control-select">
              <option value="start-desc" selected>Start Date (Newest First)</option>
              <option value="start-asc">Start Date (Oldest First)</option>
              <option value="claimed-desc">Most Claimed (High &rarr; Low)</option>
              <option value="viewed-desc">Most Viewed (High &rarr; Low)</option>
              <option value="expiry-asc">Expiry Date (Soonest First)</option>
              <option value="expiry-desc">Expiry Date (Latest First)</option>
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

      <?php if ($isDummyData): ?>
        <div class="dummy-banner" role="status">
          <strong>Preview Mode (Dummy Data):</strong> <code>api/offer-metrics.json</code> does not exist yet, so sample counts are shown below to validate the layout. Real visitor metrics will replace this automatically once someone expands <em>Read more&hellip;</em> or clicks <em>Claim Offer</em> on the live site.
        </div>
      <?php endif; ?>

      <?php if (count($preparedCards) === $nonLiveCount && $nonLiveCount > 0): ?>
        <div id="allNonLiveNotice" class="card">
          <p style="margin: 0;">No offers are currently live. Flip <strong>Show Scheduled / Expired (<?= $nonLiveCount ?>)</strong> on above to review upcoming or past offers.</p>
        </div>
      <?php endif; ?>

      <div id="offersContainer" class="offers-container">
        <?php foreach ($preparedCards as $card): ?>
          <?php
            $info     = $card['info'];
            $readMore = (int)($info['totals']['read_more'] ?? 0);
            $claims   = (int)($info['totals']['claim'] ?? 0);
            $byInst   = $info['by_instructor'] ?? [];
            $daily    = $info['daily'] ?? [];
            krsort($daily);

            $claimRate = $readMore > 0 ? round(($claims / $readMore) * 100) . '%' : '—';
            $payloadJson = htmlspecialchars(json_encode([
                'totals'        => ['read_more' => $readMore, 'claim' => $claims],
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
               data-metrics="<?= $payloadJson ?>">

            <div class="offer-header">
              <h2 class="offer-title">
                <span class="field-label">Offer:</span><?= htmlspecialchars((string)$card['name']) ?>
              </h2>
              <div class="offer-meta">
                <span>
                  <span class="field-label">Start:</span>
                  <strong><?= $card['startDate'] !== '' ? htmlspecialchars((string)$card['startDate']) : 'Immediate' ?></strong>
                </span>
                <span>
                  <span class="field-label">Expires:</span>
                  <strong><?= $card['expiryDate'] !== '' ? htmlspecialchars((string)$card['expiryDate']) : 'None' ?></strong>
                </span>
                <span class="status-pill <?= $card['statusClass'] ?>">
                  <?= $card['statusLabel'] ?>
                </span>
              </div>
            </div>

            <div class="kpis">
              <div class="kpi">
                <div class="kpi-label">Read More Views</div>
                <div class="kpi-val" data-kpi="viewed"><?= $readMore ?></div>
              </div>
              <div class="kpi">
                <div class="kpi-label">Total Claim Clicks</div>
                <div class="kpi-val" data-kpi="claimed"><?= $claims ?></div>
              </div>
              <div class="kpi">
                <div class="kpi-label">Claim / View Rate</div>
                <div class="kpi-val" data-kpi="rate"><?= $claimRate ?></div>
              </div>
              <?php foreach ($byInst as $inst => $count): ?>
                <div class="kpi" data-kpi-inst="<?= htmlspecialchars((string)$inst) ?>">
                  <div class="kpi-label">Claims (<?= htmlspecialchars(ucfirst((string)$inst)) ?>)</div>
                  <div class="kpi-val"><?= (int)$count ?></div>
                </div>
              <?php endforeach; ?>
            </div>

            <?php if (!empty($daily)): ?>
              <table>
                <thead>
                  <tr>
                    <th>Date (UTC)</th>
                    <th>Read More Views</th>
                    <th>Claim Clicks</th>
                  </tr>
                </thead>
                <tbody data-daily-body>
                  <?php foreach (array_slice($daily, 0, 14, true) as $date => $counts): ?>
                    <tr>
                      <td><?= htmlspecialchars((string)$date) ?></td>
                      <td><?= (int)($counts['read_more'] ?? 0) ?></td>
                      <td><?= (int)($counts['claim'] ?? 0) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <script>
        (function () {
          const container      = document.getElementById('offersContainer');
          const sortSelect     = document.getElementById('sortSelect');
          const dateSelect     = document.getElementById('dateRangeSelect');
          const nonLiveSwitch  = document.getElementById('toggleNonLiveSwitch');
          const emptyNotice    = document.getElementById('allNonLiveNotice');

          // 1. Sliding Pill Toggle for Scheduled / Expired Offers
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

          // 2. Date Window Filter (All Time / 7 Days / 1m / 3m / 6m / 12m)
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
              const filteredDates = [];

              if (rangeVal === 'all') {
                viewed = Number(data.totals?.read_more || 0);
                claimed = Number(data.totals?.claim || 0);
                filteredDates.push(...dates);
              } else {
                dates.forEach(function (d) {
                  if (d >= cutoffStr) {
                    viewed += Number(daily[d].read_more || 0);
                    claimed += Number(daily[d].claim || 0);
                    filteredDates.push(d);
                  }
                });
              }

              card.setAttribute('data-viewed', String(viewed));
              card.setAttribute('data-claimed', String(claimed));

              const viewedEl = card.querySelector('[data-kpi="viewed"]');
              const claimedEl = card.querySelector('[data-kpi="claimed"]');
              const rateEl = card.querySelector('[data-kpi="rate"]');
              if (viewedEl) viewedEl.textContent = String(viewed);
              if (claimedEl) claimedEl.textContent = String(claimed);
              if (rateEl) rateEl.textContent = viewed > 0 ? `${Math.round((claimed / viewed) * 100)}%` : '—';

              card.querySelectorAll('[data-kpi-inst]').forEach(function (box) {
                box.style.opacity = rangeVal === 'all' ? '1' : '0.55';
                box.title = rangeVal === 'all' ? '' : 'Instructor split reflects all-time totals';
              });

              const tbody = card.querySelector('[data-daily-body]');
              if (tbody) {
                const slice = filteredDates.slice(0, 14);
                if (slice.length === 0) {
                  tbody.innerHTML = '<tr><td colspan="3" class="muted">No activity recorded in this date window.</td></tr>';
                } else {
                  tbody.innerHTML = slice.map(function (d) {
                    const row = daily[d] || {};
                    return `<tr><td>${d}</td><td>${Number(row.read_more || 0)}</td><td>${Number(row.claim || 0)}</td></tr>`;
                  }).join('');
                }
              }
            });
          }

          // 3. Sort Campaigns (Default: Start Date Descending)
          function applySort() {
            if (!container || !sortSelect) return;
            const mode = sortSelect.value;
            const cards = Array.from(container.querySelectorAll('.offer-card'));

            cards.sort(function (a, b) {
              if (mode === 'start-desc' || mode === 'start-asc') {
                const startA = a.getAttribute('data-start') || (mode === 'start-desc' ? '0000-00-00' : '9999-12-31');
                const startB = b.getAttribute('data-start') || (mode === 'start-desc' ? '0000-00-00' : '9999-12-31');
                return mode === 'start-desc'
                  ? startB.localeCompare(startA)
                  : startA.localeCompare(startB);
              }
              if (mode === 'claimed-desc') {
                return Number(b.getAttribute('data-claimed')) - Number(a.getAttribute('data-claimed'));
              }
              if (mode === 'viewed-desc') {
                return Number(b.getAttribute('data-viewed')) - Number(a.getAttribute('data-viewed'));
              }
              if (mode === 'expiry-asc' || mode === 'expiry-desc') {
                const expA = a.getAttribute('data-expiry') || '9999-12-31';
                const expB = b.getAttribute('data-expiry') || '9999-12-31';
                return mode === 'expiry-asc'
                  ? expA.localeCompare(expB)
                  : expB.localeCompare(expA);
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