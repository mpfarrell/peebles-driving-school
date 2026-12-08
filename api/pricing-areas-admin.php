<?php
// ============================================================================
// api/pricing-areas-admin.php — Dedicated Lesson Pricing & Areas Admin
// Reads & writes ../js/site-config.js (window.PDS_PRICES & window.PDS_AREAS)
// ============================================================================
session_start();

$LOGO_PATH  = '../images/PDS-logo-transparent.png';
$hasLogo    = file_exists(__DIR__ . '/' . $LOGO_PATH);
$configFile = __DIR__ . '/config.php';
$config     = file_exists($configFile) ? require $configFile : [];
$ADMIN_PW   = is_array($config) ? (string)($config['stats_password'] ?? '') : '';

if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: pricing-areas-admin.php');
    exit;
}

$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    if ($ADMIN_PW === '') {
        $loginError = 'Admin login is not configured on this server (missing api/config.php).';
    } elseif (hash_equals($ADMIN_PW, (string)$_POST['password'])) {
        session_regenerate_id(true);
        $_SESSION['pds_stats_auth'] = true;
        header('Location: pricing-areas-admin.php');
        exit;
    } else {
        $loginError = 'Incorrect password. Please try again.';
    }
}

$isAuthed = !empty($_SESSION['pds_stats_auth']);

// ----------------------------------------------------------------------------
// Helpers: Read & Write js/site-config.js Safely
// ----------------------------------------------------------------------------
function loadSiteConfigFromJs(string $jsPath): array {
    $defaults = [
        'prices' => [
            'hourly'    => 45,
            'manual'    => 45,
            'automatic' => 45,
            'mockTest'  => 45,
            'refresher' => 45,
            'motorway'  => 45,
            'passPlus'  => 300,
        ],
        'areas' => [
            'Peebles',
            'Cardrona',
            'Innerleithen',
            'Walkerburn',
            'Eddleston',
            'West Linton',
            'Skirling',
            'Galashiels Test Area',
        ],
    ];

    if (!file_exists($jsPath)) {
        return $defaults;
    }

    $raw = (string)file_get_contents($jsPath);
    $noComments = preg_replace('/\/\*[\s\S]*?\*\//', '', $raw);
    $noComments = preg_replace('/\/\/.*$/m', '', $noComments);

    $prices = $defaults['prices'];
    if (preg_match('/window\.PDS_PRICES\s*=\s*\{([\s\S]*?)\};/', $noComments, $pm)) {
        foreach (array_keys($prices) as $key) {
            if (preg_match('/\b' . preg_quote($key, '/') . '\s*:\s*([0-9]+(?:\.[0-9]+)?)/', $pm[1], $km)) {
                $val = (float)$km[1];
                $prices[$key] = (floor($val) == $val) ? (int)$val : $val;
            }
        }
    }

    $areas = $defaults['areas'];
    if (preg_match('/window\.PDS_AREAS\s*=\s*\[([\s\S]*?)\];/', $noComments, $am)) {
        preg_match_all('/([\'"])((?:\\\\.|(?!\1).)*)\1/', $am[1], $items);
        if (!empty($items[2])) {
            $areas = array_values(array_filter(array_map(function ($s) {
                return trim(stripcslashes($s));
            }, $items[2]), fn($s) => $s !== ''));
        }
    }

    return ['prices' => $prices, 'areas' => $areas];
}

function saveSiteConfigToJs(string $jsPath, array $prices, array $areas): bool {
    if (file_exists($jsPath)) {
        @copy($jsPath, __DIR__ . '/site-config.backup.js');
    }

    $fmtNum = function ($n): string {
        $f = (float)$n;
        return (floor($f) == $f) ? (string)(int)$f : rtrim(rtrim(number_format($f, 2, '.', ''), '0'), '.');
    };

    $areasJs = implode(",\n", array_map(function ($area) {
        return "  '" . addslashes((string)$area) . "'";
    }, $areas));

    $content = <<<JS
// ==========================================================================
// js/site-config.js — Centralised Lesson Pricing & Coverage Areas
// Managed via api/pricing-areas-admin.php (or edited directly)
// ==========================================================================

window.PDS_PRICES = {
  hourly: {$fmtNum($prices['hourly'])},          // Standard 60-minute lesson rate (referenced in Terms of Business)
  manual: {$fmtNum($prices['manual'])},          // Manual Driving Lessons (per hour)
  automatic: {$fmtNum($prices['automatic'])},       // Automatic Driving Lessons (per hour)
  mockTest: {$fmtNum($prices['mockTest'])},        // Mock Driving Tests (per hour)
  refresher: {$fmtNum($prices['refresher'])},       // Refresher Sessions (per hour)
  motorway: {$fmtNum($prices['motorway'])},        // Motorway & Dual Carriageway Lessons (per hour)
  passPlus: {$fmtNum($prices['passPlus'])},       // Complete Pass Plus Course (fixed course price)
  get testHire() {     // Practical Test Day Car Hire — automatically 2x standard hourly rate
    return this.hourly * 2;
  }
};

window.PDS_AREAS = [
{$areasJs}
];
JS;

    return file_put_contents($jsPath, $content . "\n", LOCK_EX) !== false;
}

$siteConfigPath = __DIR__ . '/../js/site-config.js';
$statusMessage  = '';
$errorMessage   = '';
$siteConfig     = ['prices' => [], 'areas' => []];

if ($isAuthed) {
    $siteConfig = loadSiteConfigFromJs($siteConfigPath);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_site_config') {
        $priceKeys = ['hourly', 'manual', 'automatic', 'mockTest', 'refresher', 'motorway', 'passPlus'];
        $newPrices = [];
        $valid     = true;

        foreach ($priceKeys as $k) {
            $rawVal = trim((string)($_POST['prices'][$k] ?? ''));
            if ($rawVal === '' || !is_numeric($rawVal) || (float)$rawVal < 0) {
                $valid = false;
                $errorMessage = "Please enter a valid non-negative price for '{$k}'.";
                break;
            }
            $num = (float)$rawVal;
            $newPrices[$k] = (floor($num) == $num) ? (int)$num : round($num, 2);
        }

        $rawAreas = (array)($_POST['areas'] ?? []);
        $cleanAreas = [];
        foreach ($rawAreas as $a) {
            $trimmed = trim(preg_replace('/\s+/', ' ', (string)$a));
            if ($trimmed !== '' && !in_array($trimmed, $cleanAreas, true)) {
                $cleanAreas[] = $trimmed;
            }
        }

        if (empty($cleanAreas)) {
            $valid = false;
            $errorMessage = 'Please keep at least one coverage area listed.';
        }

        if ($valid) {
            if (saveSiteConfigToJs($siteConfigPath, $newPrices, $cleanAreas)) {
                $siteConfig['prices'] = $newPrices;
                $siteConfig['areas']  = $cleanAreas;
                $statusMessage = 'Saved updated lesson prices and coverage areas to js/site-config.js.';
            } else {
                $errorMessage = 'Could not write to js/site-config.js — check server file permissions.';
            }
        }
    }
}

$priceMeta = [
    'hourly'    => ['label' => 'Standard Hourly Rate (Base)', 'hint' => 'Referenced in Terms of Business & auto-calculates Test Day Car Hire (2×)'],
    'manual'    => ['label' => 'Manual Driving Lessons (per hr)', 'hint' => 'data-price="manual" on Services'],
    'automatic' => ['label' => 'Automatic Driving Lessons (per hr)', 'hint' => 'data-price="automatic" on Services'],
    'mockTest'  => ['label' => 'Mock Driving Tests (per hr)', 'hint' => 'data-price="mockTest" on Services'],
    'refresher' => ['label' => 'Refresher Sessions (per hr)', 'hint' => 'data-price="refresher" on Services'],
    'motorway'  => ['label' => 'Motorway & Dual Carriageway (per hr)', 'hint' => 'data-price="motorway" on Services'],
    'passPlus'  => ['label' => 'Complete Pass Plus Course (fixed)', 'hint' => 'data-price="passPlus" on Services'],
];
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Pricing &amp; Coverage Areas Admin | Peebles Driving School</title>
  <link rel="icon" type="image/png" sizes="64x64" href="../images/favicon.png">
  <style>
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
      --amber-bg: #FFF7E6;
      --amber-border: #E5A93C;
      --text: #2C2623;
      --muted: #665D57;
      --border: #E4DFD5;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 1.5rem 1rem 3.5rem;
      font-family: "Nunito", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: var(--bg);
      color: var(--text);
      line-height: 1.5;
    }
    button, input { font-family: inherit; }
    .wrap { max-width: 1040px; margin: 0 auto; }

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
    .brand-logo { height: 46px; width: auto; border-radius: 6px; }
    .brand-sub { display: block; font-size: 0.78rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--sage); }
    h1 { margin: 0; font-size: 1.38rem; color: var(--brown); line-height: 1.2; }
    .topbar-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 0.55rem; }

    .hub-tabs {
      display: flex;
      flex-wrap: wrap;
      gap: 0.45rem;
      background: var(--surface);
      border: 1.5px solid var(--border);
      border-radius: 10px;
      padding: 0.45rem;
      margin-bottom: 1.25rem;
      box-shadow: 0 3px 10px rgba(53, 41, 34, 0.05);
    }
    .hub-tab {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      padding: 0.52rem 1rem;
      font-size: 0.9rem;
      font-weight: 800;
      color: var(--brown);
      background: transparent;
      border-radius: 7px;
      text-decoration: none;
    }
    .hub-tab:hover { background: var(--tint); }
    .hub-tab.is-active { background: var(--brown); color: #FFFFFF; }
    .hub-badge {
      padding: 0.06rem 0.48rem;
      border-radius: 999px;
      font-size: 0.75rem;
      font-weight: 800;
      background: rgba(255, 255, 255, 0.22);
      color: #FFFFFF;
    }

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
    }
    .btn:hover { background: var(--sage-dark); border-color: var(--sage-dark); }
    .btn-outline { background: var(--surface); color: var(--brown); border-color: var(--border); }
    .btn-outline:hover { background: var(--tint); border-color: var(--brown); }
    .btn-sm { padding: 0.34rem 0.68rem; font-size: 0.82rem; }
    .btn-danger { background: #FFF5F2; color: var(--terracotta); border-color: #E7B8A8; }
    .btn-danger:hover { background: var(--terracotta); color: #fff; border-color: var(--terracotta); }

    .card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-top: 4px solid var(--sage);
      border-radius: 10px;
      padding: 1.25rem 1.35rem;
      margin-bottom: 1.25rem;
      box-shadow: 0 2px 6px rgba(0,0,0,0.04);
    }
    .card.is-terracotta { border-top-color: var(--terracotta); }

    .notice {
      background: var(--sage-light);
      border: 1.5px solid var(--sage);
      color: var(--brown);
      padding: 0.75rem 1rem;
      border-radius: 8px;
      font-weight: 700;
      margin-bottom: 1.1rem;
    }
    .notice-warn {
      background: var(--amber-bg);
      border-color: var(--amber-border);
      border-left: 5px solid var(--terracotta);
    }

    .info-callout {
      background: var(--tint);
      border: 1px solid var(--border);
      border-left: 4px solid var(--sage);
      border-radius: 7px;
      padding: 0.7rem 0.9rem;
      margin-bottom: 0.95rem;
      font-size: 0.86rem;
      color: var(--text);
    }
    .info-callout strong { color: var(--brown); }
    .info-callout code {
      background: var(--surface);
      border: 1px solid var(--border);
      padding: 0.08rem 0.35rem;
      border-radius: 4px;
      font-size: 0.82rem;
    }

    .price-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 0.9rem;
    }
    @media (min-width: 720px) {
      .price-grid { grid-template-columns: repeat(2, 1fr); }
    }
    .price-item {
      background: var(--bg);
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 0.8rem 0.95rem;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.85rem;
    }
    .price-item.is-derived {
      background: var(--tint);
      border-style: dashed;
    }
    .price-label { font-weight: 800; color: var(--brown); font-size: 0.94rem; display: block; }
    .price-hint { font-size: 0.78rem; color: var(--muted); display: block; }
    .currency-wrap {
      display: inline-flex;
      align-items: center;
      background: var(--surface);
      border: 1.5px solid var(--border);
      border-radius: 6px;
      padding-left: 0.6rem;
      font-weight: 800;
      color: var(--brown);
    }
    .currency-wrap input {
      width: 84px;
      border: 0;
      background: transparent;
      padding: 0.45rem 0.55rem 0.45rem 0.25rem;
      font-size: 1rem;
      font-weight: 800;
      color: var(--brown);
      text-align: right;
    }
    .derived-badge {
      font-size: 1.05rem;
      font-weight: 800;
      color: var(--sage-dark);
      background: var(--sage-light);
      padding: 0.38rem 0.75rem;
      border-radius: 6px;
      white-space: nowrap;
    }

    .areas-list { display: flex; flex-direction: column; gap: 0.5rem; margin-bottom: 0.9rem; }
    .area-row {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      background: var(--bg);
      border: 1px solid var(--border);
      border-radius: 7px;
      padding: 0.4rem 0.55rem;
    }
    .area-row input[type="text"] {
      flex: 1;
      border: 1px solid transparent;
      background: transparent;
      padding: 0.35rem 0.5rem;
      font-size: 0.95rem;
      font-weight: 700;
      color: var(--brown);
      border-radius: 5px;
    }
    .area-row input[type="text"]:focus {
      background: var(--surface);
      border-color: var(--sage);
      outline: none;
    }
    .add-area-bar {
      display: flex;
      gap: 0.55rem;
      flex-wrap: wrap;
    }
    .add-area-bar input[type="text"] {
      flex: 1;
      min-width: 220px;
      padding: 0.5rem 0.75rem;
      border: 1.5px solid var(--border);
      border-radius: 6px;
      background: var(--bg);
      font-size: 0.94rem;
    }
    .preview-pills {
      display: flex;
      flex-wrap: wrap;
      gap: 0.45rem;
      margin-top: 0.85rem;
      padding-top: 0.85rem;
      border-top: 1px solid var(--border);
    }
    .preview-pill {
      background: var(--tint);
      border: 1px solid var(--border);
      color: var(--brown);
      padding: 0.25rem 0.7rem;
      border-radius: 999px;
      font-size: 0.84rem;
      font-weight: 700;
    }
    .muted { color: var(--muted); font-size: 0.86rem; }
  </style>
</head>
<body>
  <div class="wrap">
    <?php if (!$isAuthed): ?>
      <div class="card" style="max-width: 390px; margin: 3.5rem auto;">
        <div style="display: flex; align-items: center; gap: 0.85rem; margin-bottom: 1rem;">
          <?php if ($hasLogo): ?><img src="<?= htmlspecialchars($LOGO_PATH) ?>" alt="Peebles Driving School" class="brand-logo"><?php endif; ?>
          <div>
            <span class="brand-sub">Peebles Driving School</span>
            <h1>Pricing &amp; Areas Admin</h1>
          </div>
        </div>
        <?php if ($loginError): ?><p style="color: var(--terracotta); font-weight: 700;"><?= htmlspecialchars($loginError) ?></p><?php endif; ?>
        <form method="post">
          <label for="password" style="display:block; font-weight:800; margin-bottom:0.3rem;">Password</label>
          <input type="password" id="password" name="password" required autofocus style="width:100%; padding:0.55rem; border:1.5px solid var(--border); border-radius:6px;">
          <button type="submit" class="btn" style="width: 100%; margin-top: 0.9rem;">Sign In</button>
        </form>
      </div>
    <?php else: ?>
      <div class="topbar">
        <div class="brand-group">
          <?php if ($hasLogo): ?><img src="<?= htmlspecialchars($LOGO_PATH) ?>" alt="Peebles Driving School" class="brand-logo"><?php endif; ?>
          <div>
            <span class="brand-sub">Peebles Driving School &bull; BAU Site Config</span>
            <h1>Lesson Pricing &amp; Coverage Areas</h1>
          </div>
        </div>
        <div class="topbar-actions">
          <a href="../services.html" target="_blank" class="btn btn-outline">Preview Services &nearr;</a>
          <a href="pricing-areas-admin.php?logout=1" class="btn btn-outline">Log Out</a>
        </div>
      </div>

      <nav class="hub-tabs" aria-label="Admin Workspaces">
        <a href="admin.php?tab=analytics" class="hub-tab">1. Analytics &amp; Funnels</a>
        <a href="admin.php?tab=instructors" class="hub-tab">2. Instructors</a>
        <a href="admin.php?tab=tips" class="hub-tab">3. Instructor Tips</a>
        <a href="pricing-areas-admin.php" class="hub-tab is-active">
          4. Pricing &amp; Areas <span class="hub-badge"><?= count($siteConfig['areas']) ?> areas</span>
        </a>
      </nav>

      <?php if ($statusMessage !== ''): ?>
        <div class="notice"><?= htmlspecialchars($statusMessage) ?></div>
      <?php endif; ?>
      <?php if ($errorMessage !== ''): ?>
        <div class="notice notice-warn"><?= htmlspecialchars($errorMessage) ?></div>
      <?php endif; ?>

      <form method="post" id="siteConfigForm">
        <input type="hidden" name="action" value="save_site_config">

        <!-- CARD 1: LESSON PRICING -->
        <div class="card is-terracotta">
          <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:0.5rem; margin-bottom:0.9rem;">
            <h2 style="margin:0; font-size:1.12rem; color:var(--brown);">Lesson &amp; Course Prices (<code>PDS_PRICES</code>)</h2>
            <span class="muted">Writes directly to <code>js/site-config.js</code> (backup saved to <code>api/site-config.backup.js</code>)</span>
          </div>

          <div class="price-grid">
            <?php foreach ($priceMeta as $key => $meta): ?>
              <?php $val = $siteConfig['prices'][$key] ?? 0; ?>
              <div class="price-item">
                <div>
                  <label class="price-label" for="price_<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($meta['label']) ?></label>
                  <span class="price-hint"><?= htmlspecialchars($meta['hint']) ?></span>
                </div>
                <div class="currency-wrap">
                  <span>&pound;</span>
                  <input type="number"
                         step="1"
                         min="0"
                         id="price_<?= htmlspecialchars($key) ?>"
                         name="prices[<?= htmlspecialchars($key) ?>]"
                         value="<?= htmlspecialchars((string)$val) ?>"
                         required>
                </div>
              </div>
            <?php endforeach; ?>

            <div class="price-item is-derived">
              <div>
                <span class="price-label">Practical Test Day Car Hire (Auto-Calculated)</span>
                <span class="price-hint"><code>PDS_PRICES.testHire</code> = 2 &times; Standard Hourly Rate</span>
              </div>
              <span class="derived-badge" id="testHirePreview">&pound;<?= htmlspecialchars((string)(($siteConfig['prices']['hourly'] ?? 45) * 2)) ?></span>
            </div>
          </div>

          <div style="margin-top: 0.85rem; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:0.5rem;">
            <span class="muted">Need to update all 5 standard hourly rates together?</span>
            <button type="button" class="btn btn-outline btn-sm" id="syncAllHourlyBtn">Copy Standard Hourly Rate to Manual, Auto, Mock, Refresher &amp; Motorway</button>
          </div>
        </div>

        <!-- CARD 2: COVERAGE AREAS -->
        <div class="card">
          <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:0.5rem; margin-bottom:0.85rem;">
            <h2 style="margin:0; font-size:1.12rem; color:var(--brown);">Coverage Areas &amp; Test Locations (<code>PDS_AREAS</code>)</h2>
            <div class="info-callout" role="note">
            <strong>SEO &amp; Structured Data Reminder:</strong> Updating this list updates the visible area pills on <code>index.html</code> automatically, but search engines also read the <code>areaServed</code> list inside the <code>&lt;script type="application/ld+json"&gt;</code> block in <code>index.html</code>. When adding or removing towns, mirror those changes in <code>index.html</code>'s JSON-LD schema so local search coverage stays in sync.
          </div>
            <span class="muted">Populates <code>&lt;div class="area-tags"&gt;</code> on <code>index.html</code></span>
          </div>

          <div class="areas-list" id="areasList">
            <?php foreach ($siteConfig['areas'] as $area): ?>
              <div class="area-row">
                <input type="text" name="areas[]" value="<?= htmlspecialchars($area) ?>" required aria-label="Coverage area name">
                <button type="button" class="btn btn-outline btn-sm js-move-up" title="Move up">&uarr;</button>
                <button type="button" class="btn btn-outline btn-sm js-move-down" title="Move down">&darr;</button>
                <button type="button" class="btn btn-danger btn-sm js-remove-area" title="Remove area">Remove</button>
              </div>
            <?php endforeach; ?>
          </div>

          <div class="add-area-bar">
            <input type="text" id="newAreaInput" placeholder="Add new town or area (e.g. Broughton, Biggar, Selkirk)...">
            <button type="button" class="btn btn-outline" id="addAreaBtn">+ Add Area</button>
          </div>

          <div class="preview-pills" id="areaLivePreview" aria-label="Live tag preview"></div>
        </div>

        <div style="display:flex; justify-content:flex-end; gap:0.75rem;">
          <button type="submit" class="btn" style="padding: 0.68rem 1.4rem; font-size: 0.96rem;">Save Prices &amp; Areas to js/site-config.js</button>
        </div>
      </form>

      <script>
        (function () {
          const hourlyInput = document.getElementById('price_hourly');
          const testHireEl = document.getElementById('testHirePreview');
          const syncBtn = document.getElementById('syncAllHourlyBtn');
          const areasList = document.getElementById('areasList');
          const newAreaInput = document.getElementById('newAreaInput');
          const addAreaBtn = document.getElementById('addAreaBtn');
          const previewWrap = document.getElementById('areaLivePreview');

          function updateTestHire() {
            const h = parseFloat(hourlyInput.value) || 0;
            testHireEl.textContent = '£' + (Number.isInteger(h * 2) ? (h * 2) : (h * 2).toFixed(2));
          }

          if (hourlyInput) {
            hourlyInput.addEventListener('input', updateTestHire);
          }

          if (syncBtn && hourlyInput) {
            syncBtn.addEventListener('click', function () {
              const val = hourlyInput.value;
              ['manual', 'automatic', 'mockTest', 'refresher', 'motorway'].forEach(function (k) {
                const el = document.getElementById('price_' + k);
                if (el) el.value = val;
              });
            });
          }

          function refreshAreaPreview() {
            const vals = Array.from(areasList.querySelectorAll('input[name="areas[]"]'))
              .map(i => i.value.trim())
              .filter(Boolean);
            previewWrap.innerHTML = '<span class="muted" style="align-self:center; margin-right:0.25rem;">Live Tag Preview:</span>' +
              vals.map(v => '<span class="preview-pill">' + v.replace(/</g, '&lt;') + '</span>').join('');
          }

          function createAreaRow(value) {
            const row = document.createElement('div');
            row.className = 'area-row';
            row.innerHTML = `
              <input type="text" name="areas[]" required aria-label="Coverage area name">
              <button type="button" class="btn btn-outline btn-sm js-move-up" title="Move up">&uarr;</button>
              <button type="button" class="btn btn-outline btn-sm js-move-down" title="Move down">&darr;</button>
              <button type="button" class="btn btn-danger btn-sm js-remove-area" title="Remove area">Remove</button>
            `;
            row.querySelector('input').value = value;
            return row;
          }

          areasList.addEventListener('click', function (e) {
            const row = e.target.closest('.area-row');
            if (!row) return;
            if (e.target.closest('.js-remove-area')) {
              if (areasList.children.length > 1) {
                row.remove();
                refreshAreaPreview();
              }
            } else if (e.target.closest('.js-move-up') && row.previousElementSibling) {
              areasList.insertBefore(row, row.previousElementSibling);
              refreshAreaPreview();
            } else if (e.target.closest('.js-move-down') && row.nextElementSibling) {
              areasList.insertBefore(row.nextElementSibling, row);
              refreshAreaPreview();
            }
          });

          areasList.addEventListener('input', refreshAreaPreview);

          function addNewArea() {
            const val = newAreaInput.value.trim();
            if (!val) return;
            areasList.appendChild(createAreaRow(val));
            newAreaInput.value = '';
            refreshAreaPreview();
          }

          addAreaBtn.addEventListener('click', addNewArea);
          newAreaInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
              e.preventDefault();
              addNewArea();
            }
          });

          refreshAreaPreview();
        })();
      </script>
    <?php endif; ?>
  </div>
</body>
</html>