<?php
// api/stats.php — Password-protected viewer for api/offer-metrics.json
session_start();

// ============================================================================
// CONFIGURATION — Change this password before uploading to GoDaddy
// ============================================================================
$STATS_PASSWORD = 'ChangeMeToAStrongPassword2026!';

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
    if (hash_equals($STATS_PASSWORD, (string)$_POST['password'])) {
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
// Helper: Parse offer metadata (name, expiryDate, active) from ../js/offers.js
// ============================================================================
function loadOffersMetadata(string $jsPath): array {
    $catalog = [];
    if (!file_exists($jsPath)) {
        return $catalog;
    }

    $js = file_get_contents($jsPath);
    // Strip block comments /* ... */ so commented-out examples are ignored
    $js = preg_replace('/\/\*[\s\S]*?\*\//', '', $js);

    // Match each object block inside window.PDS_OFFERS = [ ... ]
    if (preg_match('/window\.PDS_OFFERS\s*=\s*\[([\s\S]*?)\];/', $js, $arrayMatch)) {
        preg_match_all('/\{[^{}]*(?:\{[^{}]*\}[^{}]*)*\}/', $arrayMatch[1], $blocks);
        foreach ($blocks[0] as $block) {
            $id     = preg_match('/\bid\s*:\s*[\'"]([^\'"]+)[\'"]/', $block, $m) ? $m[1] : '';
            $name   = preg_match('/\bname\s*:\s*[\'"]([^\'"]+)[\'"]/', $block, $m) ? $m[1] : '';
            $expiry = preg_match('/\bexpiryDate\s*:\s*[\'"]([^\'"]*)[\'"]/', $block, $m) ? $m[1] : '';
            $active = preg_match('/\bactive\s*:\s*(true|false)/i', $block, $m)
                ? (strtolower($m[1]) === 'true')
                : true;

            if ($id !== '') {
                $catalog[$id] = [
                    'name'       => $name !== '' ? $name : $id,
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
        $d1 = gmdate('Y-m-d', strtotime('-1 day'));
        $d2 = gmdate('Y-m-d', strtotime('-2 days'));

        if (!empty($offerCatalog)) {
            $seed = 0;
            foreach ($offerCatalog as $id => $meta) {
                $seed++;
                $metrics[$id] = [
                    'totals' => [
                        'read_more' => 14 - ($seed * 3),
                        'claim'     => 6 - $seed,
                    ],
                    'by_instructor' => [
                        'ian'    => $seed === 1 ? 3 : 0,
                        'martin' => 3,
                    ],
                    'daily' => [
                        $todayStr => ['read_more' => 5, 'claim' => 2],
                        $d1       => ['read_more' => 4, 'claim' => 2],
                        $d2       => ['read_more' => 5 - $seed, 'claim' => 1],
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
  <style>
    :root {
      --bg: #F9F8F3;
      --surface: #FFFFFF;
      --brown: #4A3B32;
      --sage: #5A725A;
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
      padding: 1.5rem 1rem 3rem;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: var(--bg);
      color: var(--text);
      line-height: 1.5;
    }
    .wrap { max-width: 880px; margin: 0 auto; }
    .topbar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      margin-bottom: 1.25rem;
      padding-bottom: 1rem;
      border-bottom: 2px solid var(--border);
    }
    .topbar-actions { display: flex; flex-wrap: wrap; gap: 0.5rem; }
    h1 { margin: 0; font-size: 1.45rem; color: var(--brown); }
    .btn {
      display: inline-block;
      padding: 0.5rem 0.95rem;
      font-size: 0.88rem;
      font-weight: 700;
      color: #fff;
      background: var(--sage);
      border: none;
      border-radius: 6px;
      text-decoration: none;
      cursor: pointer;
    }
    .btn-outline {
      background: var(--surface);
      color: var(--brown);
      border: 1.5px solid var(--border);
    }
    .btn-outline.is-active {
      background: var(--brown);
      color: #fff;
      border-color: var(--brown);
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
    .card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-top: 4px solid var(--sage);
      border-radius: 10px;
      padding: 1.25rem 1.4rem;
      margin-bottom: 1.25rem;
      box-shadow: 0 2px 6px rgba(0,0,0,0.04);
    }
    .card.is-expired {
      border-top-color: #A89F99;
      opacity: 0.88;
    }
    .card.is-expired[hidden] { display: none; }
    .login-box { max-width: 380px; margin: 4rem auto; }
    label { display: block; font-weight: 700; margin-bottom: 0.4rem; color: var(--brown); }
    input[type="password"] {
      width: 100%;
      padding: 0.65rem 0.8rem;
      font-size: 1rem;
      border: 1.5px solid var(--border);
      border-radius: 6px;
      margin-bottom: 1rem;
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
      gap: 0.65rem;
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
    .status-expired { background: #EFECE9; color: var(--muted); }
    .kpis {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
      gap: 0.75rem;
      margin-bottom: 1.1rem;
    }
    .kpi {
      background: var(--bg);
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 0.75rem 0.9rem;
    }
    .kpi-label { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.04em; color: var(--muted); font-weight: 700; }
    .kpi-val { font-size: 1.65rem; font-weight: 800; color: var(--brown); margin-top: 0.15rem; }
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
        <h1 style="margin-bottom: 0.4rem;">Offer Metrics</h1>
        <p class="muted" style="margin-top: 0;">Peebles Driving School</p>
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
        $expiredCount = 0;
        $preparedCards = [];

        foreach ($metrics as $offerId => $info) {
            $meta       = $offerCatalog[$offerId] ?? null;
            $offerName  = $meta ? $meta['name'] : $offerId;
            $expiryDate = $meta ? $meta['expiryDate'] : '';
            $isActive   = $meta ? $meta['active'] : false;

            $isExpiredByDate = ($expiryDate !== '' && $expiryDate < $todayStr);
            $isExpired       = (!$meta || !$isActive || $isExpiredByDate);
            if ($isExpired) {
                $expiredCount++;
            }

            $preparedCards[] = [
                'id'         => $offerId,
                'name'       => $offerName,
                'expiryDate' => $expiryDate,
                'isExpired'  => $isExpired,
                'info'       => $info,
            ];
        }
      ?>

      <div class="topbar">
        <h1>Offer Engagement Metrics</h1>
        <div class="topbar-actions">
          <?php if ($expiredCount > 0): ?>
            <button type="button" id="toggleExpiredBtn" class="btn btn-outline" aria-pressed="false">
              Show Expired (<?= $expiredCount ?>)
            </button>
          <?php endif; ?>
          <a href="stats.php" class="btn btn-outline">Refresh</a>
          <a href="stats.php?logout=1" class="btn btn-outline">Log Out</a>
        </div>
      </div>

      <?php if ($isDummyData): ?>
        <div class="dummy-banner" role="status">
          <strong>Preview Mode (Dummy Data):</strong> <code>api/offer-metrics.json</code> does not exist yet, so sample counts are shown below to validate the layout. Real visitor metrics will replace this automatically once someone expands <em>Read more&hellip;</em> or clicks <em>Claim Offer</em> on the live site.
        </div>
      <?php endif; ?>

      <?php if (count($preparedCards) === $expiredCount && $expiredCount > 0): ?>
        <div id="allExpiredNotice" class="card">
          <p style="margin: 0;">All recorded offers are currently expired or inactive. Click <strong>Show Expired (<?= $expiredCount ?>)</strong> above to review historical metrics.</p>
        </div>
      <?php endif; ?>

      <?php foreach ($preparedCards as $card): ?>
        <?php
          $info     = $card['info'];
          $readMore = (int)($info['totals']['read_more'] ?? 0);
          $claims   = (int)($info['totals']['claim'] ?? 0);
          $byInst   = $info['by_instructor'] ?? [];
          $daily    = $info['daily'] ?? [];
          krsort($daily);
        ?>
        <div class="card <?= $card['isExpired'] ? 'is-expired' : '' ?>" <?= $card['isExpired'] ? 'hidden' : '' ?>>
          <div class="offer-header">
            <h2 class="offer-title">
              <span class="field-label">Offer:</span><?= htmlspecialchars((string)$card['name']) ?>
            </h2>
            <div class="offer-meta">
              <?php if ($card['expiryDate'] !== ''): ?>
                <span><span class="field-label">Expiry Date:</span><strong><?= htmlspecialchars((string)$card['expiryDate']) ?></strong></span>
              <?php else: ?>
                <span><span class="field-label">Expiry Date:</span>No expiry set</span>
              <?php endif; ?>
              <span class="status-pill <?= $card['isExpired'] ? 'status-expired' : 'status-live' ?>">
                <?= $card['isExpired'] ? 'Expired / Inactive' : 'Live' ?>
              </span>
            </div>
          </div>

          <div class="kpis">
            <div class="kpi">
              <div class="kpi-label">Read More Toggles</div>
              <div class="kpi-val"><?= $readMore ?></div>
            </div>
            <div class="kpi">
              <div class="kpi-label">Total Claim Clicks</div>
              <div class="kpi-val"><?= $claims ?></div>
            </div>
            <?php foreach ($byInst as $inst => $count): ?>
              <div class="kpi">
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
                  <th>Read More</th>
                  <th>Claim Clicks</th>
                </tr>
              </thead>
              <tbody>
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

      <script>
        (function () {
          const toggleBtn = document.getElementById('toggleExpiredBtn');
          if (!toggleBtn) return;
          const expiredCards = document.querySelectorAll('.card.is-expired');
          const emptyNotice = document.getElementById('allExpiredNotice');
          const totalExpired = expiredCards.length;

          toggleBtn.addEventListener('click', function () {
            const showing = toggleBtn.getAttribute('aria-pressed') === 'true';
            const nextState = !showing;
            expiredCards.forEach(function (card) {
              card.hidden = !nextState;
            });
            if (emptyNotice) {
              emptyNotice.hidden = nextState;
            }
            toggleBtn.setAttribute('aria-pressed', String(nextState));
            toggleBtn.classList.toggle('is-active', nextState);
            toggleBtn.textContent = nextState
              ? `Hide Expired (${totalExpired})`
              : `Show Expired (${totalExpired})`;
          });
        })();
      </script>
    <?php endif; ?>
  </div>
</body>
</html>