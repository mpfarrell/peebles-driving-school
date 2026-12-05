<?php
// api/stats.php — Password-protected viewer for api/offer-metrics.json
session_start();

// ============================================================================
// CONFIGURATION — Change this password before uploading to GoDaddy
// ============================================================================
$STATS_PASSWORD = 'SteerGreenHandle!';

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

// Load metrics if authenticated
$metrics = [];
$metricsFile = __DIR__ . '/offer-metrics.json';
if ($isAuthed && file_exists($metricsFile)) {
    $raw = file_get_contents($metricsFile);
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $metrics = $decoded;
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
      margin-bottom: 1.5rem;
      padding-bottom: 1rem;
      border-bottom: 2px solid var(--border);
    }
    h1 { margin: 0; font-size: 1.45rem; color: var(--brown); }
    .btn {
      display: inline-block;
      padding: 0.5rem 1rem;
      font-size: 0.9rem;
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
    .card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-top: 4px solid var(--sage);
      border-radius: 10px;
      padding: 1.25rem 1.4rem;
      margin-bottom: 1.25rem;
      box-shadow: 0 2px 6px rgba(0,0,0,0.04);
    }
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
    .offer-id {
      font-family: monospace;
      font-size: 1.1rem;
      font-weight: 700;
      color: var(--brown);
      margin: 0 0 1rem;
    }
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
      <div class="topbar">
        <h1>Offer Engagement Metrics</h1>
        <div>
          <a href="stats.php" class="btn btn-outline">Refresh</a>
          <a href="stats.php?logout=1" class="btn btn-outline">Log Out</a>
        </div>
      </div>

      <?php if (empty($metrics)): ?>
        <div class="card">
          <p style="margin: 0;"><strong>No metrics recorded yet.</strong> Once a visitor expands <em>Read more&hellip;</em> or clicks <em>Claim Offer</em> on your live site, <code>offer-metrics.json</code> will appear here automatically.</p>
        </div>
      <?php else: ?>
        <?php foreach ($metrics as $offerId => $info): ?>
          <?php
            $readMore = (int)($info['totals']['read_more'] ?? 0);
            $claims   = (int)($info['totals']['claim'] ?? 0);
            $byInst   = $info['by_instructor'] ?? [];
            $daily    = $info['daily'] ?? [];
            krsort($daily); // Most recent dates first
          ?>
          <div class="card">
            <h2 class="offer-id"><?= htmlspecialchars((string)$offerId) ?></h2>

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
      <?php endif; ?>
    <?php endif; ?>
  </div>
</body>
</html>