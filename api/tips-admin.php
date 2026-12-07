<?php
// ============================================================================
// api/tips-admin.php — Lightweight Tip Rotation & Management Tool
// Shares session auth with api/stats.php and links directly back to metrics.
// ============================================================================
session_start();

$LOGO_PATH  = '../images/PDS-logo-transparent.png';
$hasLogo    = file_exists(__DIR__ . '/' . $LOGO_PATH);
$configFile = __DIR__ . '/config.php';
$config     = file_exists($configFile) ? require $configFile : [];
$STATS_PW   = is_array($config) ? (string)($config['stats_password'] ?? '') : '';

if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: tips-admin.php');
    exit;
}

$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    if ($STATS_PW !== '' && hash_equals($STATS_PW, (string)$_POST['password'])) {
        session_regenerate_id(true);
        $_SESSION['pds_stats_auth'] = true;
        header('Location: tips-admin.php');
        exit;
    } else {
        $loginError = 'Incorrect password.';
    }
}

$isAuthed = !empty($_SESSION['pds_stats_auth']);
$managedTipsFile = __DIR__ . '/managed-tips.json';

$defaultManagedTips = [
    ['id' => 'page-index',           'scope' => 'page',     'target' => 'index.html',           'title' => 'Choosing Between Manual and Automatic in the Scottish Borders', 'body' => 'If hill starts on Peebles High Street or busy roundabouts around Galashiels feel overwhelming in a manual, switching to electric automatic lets you focus 100% on hazard perception and road positioning while keeping all your existing road knowledge.', 'active' => true],
    ['id' => 'page-services',        'scope' => 'page',     'target' => 'services.html',        'title' => 'Consistent Weekly Lessons Beat Cramming Before Your Test', 'body' => 'Regular weekly driving lessons build lasting muscle memory and calm decision-making far more reliably than last-minute intensive blocks — especially on rural Borders A-roads and multi-lane roundabouts.', 'active' => true],
    ['id' => 'page-ian',             'scope' => 'page',     'target' => 'ian.html',             'title' => 'Mastering Clutch Control on Steep Borders Hills', 'body' => 'On steep gradients around Peebles and Innerleithen, set your gas slightly before finding the biting point and keep the handbrake engaged until you feel the bonnet lift gently — preventing rollback without rushing your feet.', 'active' => true],
    ['id' => 'page-martin',          'scope' => 'page',     'target' => 'martin.html',          'title' => 'Using Smooth Regeneration & Early Vision in an Electric Car', 'body' => 'With no gears to change in the Renault Zoe, use your spare mental bandwidth to scan further ahead into bends and roundabouts. Easing off the accelerator early lets regenerative braking slow the car smoothly before you touch the brake pedal.', 'active' => true],
    ['id' => 'page-show-me-tell-me', 'scope' => 'page',     'target' => 'show-me-tell-me.html', 'title' => 'Expect the "Tell Me" Question on the Walk to the Car', 'body' => 'Your examiner may ask your "Tell Me" question while walking out to the car rather than once you are seated inside. Make sure you can safely release, open, prop, and securely close the car bonnet in case you are asked how you would check fluid reservoirs.', 'active' => true],
    ['id' => 'page-test-readiness',  'scope' => 'page',     'target' => 'test-readiness.html',  'title' => 'Test Readiness Means Driving Without Prompting', 'body' => 'You are genuinely ready for your practical test when you can handle unfamiliar junctions, roundabouts, and speed changes safely without your instructor needing to step in verbally or on dual controls.', 'active' => true],
    ['id' => 'page-test-routes',     'scope' => 'page',     'target' => 'test-routes.html',     'title' => 'Focus on Road Signs & Markings — Not Memorising Turns', 'body' => 'DVSA test routes in Peebles and Galashiels change regularly and include 20 minutes of independent sat-nav or sign-following driving. Reading speed-limit repeater signs, lane arrows, and giveaway lines early prepares you for any route.', 'active' => true],
    ['id' => '1.1',                  'scope' => 'test-day', 'target' => 'Stage 1',              'title' => 'Warm-Up Perspective', 'body' => 'Don’t treat the warm-up hour like a mini-test. If you make a silly mistake on the drive to the test centre, let it go—better to get it out of your system before the examiner gets in!', 'active' => true],
    ['id' => '4.1',                  'scope' => 'test-day', 'target' => 'Stage 4',              'title' => 'Observation Over Speed', 'body' => 'During any manoeuvre, observation beats speed every single time. If a pedestrian walks behind you or a car approaches, pause, let them clear, and take a fresh look around before continuing.', 'active' => true],
];

$managedTips = $defaultManagedTips;
if (file_exists($managedTipsFile)) {
    $decodedTips = json_decode((string)file_get_contents($managedTipsFile), true);
    if (is_array($decodedTips) && !empty($decodedTips)) {
        $managedTips = $decodedTips;
    }
}

$statusMessage = '';
if ($isAuthed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'toggle_tip') {
        $targetId = (string)($_POST['tip_id'] ?? '');
        foreach ($managedTips as &$item) {
            if (($item['id'] ?? '') === $targetId) {
                $item['active'] = empty($item['active']);
                break;
            }
        }
        unset($item);
        file_put_contents($managedTipsFile, json_encode($managedTips, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
        $statusMessage = 'Tip rotation status updated.';
    } elseif ($_POST['action'] === 'save_tip') {
        $tipId    = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string)($_POST['tip_id'] ?? ''));
        $scope    = in_array($_POST['scope'] ?? '', ['page', 'test-day'], true) ? $_POST['scope'] : 'page';
        $target   = trim((string)($_POST['target'] ?? 'index.html'));
        $title    = trim((string)($_POST['title'] ?? ''));
        $body     = trim((string)($_POST['body'] ?? ''));
        $active   = !empty($_POST['active']);

        if ($title !== '' && $body !== '') {
            if ($tipId === '') {
                $tipId = 'tip-' . substr(md5($title . microtime(true)), 0, 8);
            }
            $found = false;
            foreach ($managedTips as &$item) {
                if (($item['id'] ?? '') === $tipId) {
                    $item['scope']  = $scope;
                    $item['target'] = $target;
                    $item['title']  = $title;
                    $item['body']   = $body;
                    $item['active'] = $active;
                    $found = true;
                    break;
                }
            }
            unset($item);
            if (!$found) {
                $managedTips[] = [
                    'id'     => $tipId,
                    'scope'  => $scope,
                    'target' => $target,
                    'title'  => $title,
                    'body'   => $body,
                    'active' => $active,
                ];
            }
            file_put_contents($managedTipsFile, json_encode($managedTips, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
            $statusMessage = 'Saved tip "' . $title . '".';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Manage Instructor Tips | Peebles Driving School</title>
  <link rel="icon" type="image/png" sizes="64x64" href="../images/favicon.png">
  <style>
    :root {
      --bg: #F9F8F3;
      --surface: #FFFFFF;
      --tint: #F2EFE7;
      --brown: #4A3B32;
      --sage: #5A725A;
      --sage-dark: #465B46;
      --sage-light: #E6EFE6;
      --terracotta: #C25E3E;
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
    .wrap { max-width: 980px; margin: 0 auto; }
    .topbar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.85rem;
      margin-bottom: 1.25rem;
      padding-bottom: 1rem;
      border-bottom: 2px solid var(--border);
    }
    .brand-group { display: flex; align-items: center; gap: 0.85rem; }
    .brand-logo { height: 46px; width: auto; border-radius: 6px; }
    .brand-sub { display: block; font-size: 0.78rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--sage); }
    h1 { margin: 0; font-size: 1.35rem; color: var(--brown); }
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      padding: 0.48rem 0.9rem;
      font-size: 0.86rem;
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
    .card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-top: 4px solid var(--sage);
      border-radius: 10px;
      padding: 1.2rem 1.3rem;
      margin-bottom: 1.25rem;
    }
    .notice {
      background: var(--sage-light);
      border: 1px solid var(--sage);
      color: var(--brown);
      padding: 0.7rem 1rem;
      border-radius: 8px;
      font-weight: 700;
      margin-bottom: 1rem;
    }
    .form-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 0.85rem;
    }
    @media (min-width: 720px) {
      .form-grid-2 { grid-template-columns: repeat(3, 1fr); }
    }
    label { display: block; font-size: 0.82rem; font-weight: 800; color: var(--brown); margin-bottom: 0.3rem; }
    input[type="text"], input[type="password"], select, textarea {
      width: 100%;
      padding: 0.55rem 0.75rem;
      font-family: inherit;
      font-size: 0.92rem;
      border: 1.5px solid var(--border);
      border-radius: 6px;
      background: var(--bg);
    }
    textarea { min-height: 85px; resize: vertical; }
    table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
    th, td { text-align: left; padding: 0.55rem 0.6rem; border-bottom: 1px solid var(--border); vertical-align: top; }
    th { font-size: 0.76rem; text-transform: uppercase; color: var(--muted); }
    .badge-on { background: var(--sage-light); color: var(--sage-dark); padding: 0.15rem 0.5rem; border-radius: 999px; font-size: 0.75rem; font-weight: 800; }
    .badge-off { background: #EFECE9; color: var(--muted); padding: 0.15rem 0.5rem; border-radius: 999px; font-size: 0.75rem; font-weight: 800; }
  </style>
</head>
<body>
  <div class="wrap">
    <?php if (!$isAuthed): ?>
      <div class="card" style="max-width: 390px; margin: 3rem auto;">
        <h1>Instructor Tips Manager</h1>
        <?php if ($loginError): ?><p style="color: var(--terracotta); font-weight: 700;"><?= htmlspecialchars($loginError) ?></p><?php endif; ?>
        <form method="post">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" required autofocus>
          <button type="submit" class="btn" style="width: 100%; margin-top: 0.85rem;">Sign In</button>
        </form>
      </div>
    <?php else: ?>
      <div class="topbar">
        <div class="brand-group">
          <?php if ($hasLogo): ?>
            <img src="<?= htmlspecialchars($LOGO_PATH) ?>" alt="Peebles Driving School Logo" class="brand-logo">
          <?php endif; ?>
          <div>
            <span class="brand-sub">Site Admin &bull; Tip Rotation</span>
            <h1>Instructor Tips Manager</h1>
          </div>
        </div>
        <div style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
          <a href="stats.php" class="btn">&larr; Back to Conversion Stats</a>
          <a href="tips-admin.php?logout=1" class="btn btn-outline">Log Out</a>
        </div>
      </div>

      <?php if ($statusMessage !== ''): ?>
        <div class="notice"><?= htmlspecialchars($statusMessage) ?></div>
      <?php endif; ?>

      <div class="card">
        <h2 style="margin: 0 0 0.75rem; font-size: 1.08rem; color: var(--brown);">Add or Update Tip</h2>
        <form method="post" class="form-grid">
          <input type="hidden" name="action" value="save_tip">
          <div class="form-grid form-grid-2">
            <div>
              <label for="tip_id">Tip ID (leave blank for new)</label>
              <input type="text" id="tip_id" name="tip_id" placeholder="e.g. page-index or 1.1">
            </div>
            <div>
              <label for="scope">Placement Type</label>
              <select id="scope" name="scope">
                <option value="page">Site-Wide Page Tip</option>
                <option value="test-day">Test Day Stage Tip</option>
              </select>
            </div>
            <div>
              <label for="target">Page or Stage</label>
              <input type="text" id="target" name="target" value="index.html" placeholder="e.g. index.html or Stage 4">
            </div>
          </div>
          <div>
            <label for="title">Tip Title</label>
            <input type="text" id="title" name="title" required placeholder="Short title shown in the tip header">
          </div>
          <div>
            <label for="body">Tip Body</label>
            <textarea id="body" name="body" required placeholder="Practical coaching tip shown when expanded"></textarea>
          </div>
          <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem;">
            <label style="display: inline-flex; align-items: center; gap: 0.45rem; margin: 0; cursor: pointer;">
              <input type="checkbox" name="active" value="1" checked> Active in rotation
            </label>
            <button type="submit" class="btn">Save Tip</button>
          </div>
        </form>
      </div>

      <div class="card">
        <h2 style="margin: 0 0 0.75rem; font-size: 1.08rem; color: var(--brown);">Tip Rotation Library</h2>
        <table>
          <thead>
            <tr>
              <th>ID &amp; Target</th>
              <th>Title &amp; Summary</th>
              <th>Status</th>
              <th>Rotation</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($managedTips as $tip): ?>
              <tr>
                <td>
                  <code><?= htmlspecialchars((string)($tip['id'] ?? '')) ?></code><br>
                  <span style="font-size: 0.82rem; color: var(--muted);"><?= htmlspecialchars((string)($tip['scope'] ?? '')) ?> &bull; <?= htmlspecialchars((string)($tip['target'] ?? '')) ?></span>
                </td>
                <td>
                  <strong><?= htmlspecialchars((string)($tip['title'] ?? '')) ?></strong><br>
                  <span style="font-size: 0.86rem; color: var(--muted);"><?= htmlspecialchars((string)($tip['body'] ?? '')) ?></span>
                </td>
                <td>
                  <?php if (!empty($tip['active'])): ?>
                    <span class="badge-on">Active</span>
                  <?php else: ?>
                    <span class="badge-off">Paused</span>
                  <?php endif; ?>
                </td>
                <td>
                  <form method="post" style="margin: 0;">
                    <input type="hidden" name="action" value="toggle_tip">
                    <input type="hidden" name="tip_id" value="<?= htmlspecialchars((string)($tip['id'] ?? '')) ?>">
                    <button type="submit" class="btn btn-outline" style="padding: 0.3rem 0.65rem; font-size: 0.8rem;">
                      <?= !empty($tip['active']) ? 'Pause' : 'Activate' ?>
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</body>
</html>