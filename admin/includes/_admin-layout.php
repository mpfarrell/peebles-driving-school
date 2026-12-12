<?php
// ==========================================================================
// admin/includes/_admin-layout.php — Auth Gate, CSRF & Shared Admin Chrome
// ==========================================================================

require_once __DIR__ . '/paths.php';
$pdsConfig = [];
if (is_file(PDS_CONFIG_FILE)) {
    $loadedConfig = require PDS_CONFIG_FILE;
    if (is_array($loadedConfig)) {
        $pdsConfig = $loadedConfig;
    }
}
define('PDS_LOADED_CONFIG', $pdsConfig);

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/admin/',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

// Security Headers for Admin Pages
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (empty($_SESSION['pds_csrf_token'])) {
    $_SESSION['pds_csrf_token'] = bin2hex(random_bytes(32));
}

function pds_csrf_token(): string {
    return $_SESSION['pds_csrf_token'] ?? '';
}

function pds_verify_csrf(?string $token): bool {
    return is_string($token) && hash_equals(pds_csrf_token(), $token);
}

function pds_verify_admin_password(string $input): bool {
    $cfg = defined('PDS_LOADED_CONFIG') && is_array(PDS_LOADED_CONFIG) ? PDS_LOADED_CONFIG : [];

    foreach (['admin_password_hash', 'stats_password_hash'] as $hashKey) {
        if (!empty($cfg[$hashKey]) && is_string($cfg[$hashKey])) {
            return password_verify($input, trim($cfg[$hashKey]));
        }
    }
    foreach (['admin_password', 'stats_password'] as $plainKey) {
        if (!empty($cfg[$plainKey]) && is_string($cfg[$plainKey])) {
            return hash_equals($cfg[$plainKey], $input);
        }
    }
    if (defined('PDS_ADMIN_PASSWORD_HASH') && PDS_ADMIN_PASSWORD_HASH !== '') {
        return password_verify($input, PDS_ADMIN_PASSWORD_HASH);
    }
    if (defined('PDS_ADMIN_PASSWORD') && PDS_ADMIN_PASSWORD !== '') {
        return hash_equals((string)PDS_ADMIN_PASSWORD, $input);
    }
    return false;
}

// Handle Logout
if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    header('Location: index.php');
    exit;
}

// Handle Login Submission
$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_login') {
    $pass = (string)($_POST['admin_password'] ?? '');
    if (pds_verify_admin_password($pass)) {
        session_regenerate_id(true);
        $_SESSION['pds_admin_authenticated'] = true;
        $_SESSION['pds_admin_login_time'] = time();
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
        exit;
    } else {
        $loginError = 'Incorrect password. Please try again.';
    }
}

$isAuthenticated = !empty($_SESSION['pds_admin_authenticated']);

function pds_render_admin_header(string $pageTitle, string $activeSection = 'hub', string $activeTab = ''): void {
    $navGroups = [
        'Overview' => [
            ['id' => 'hub', 'label' => 'Command Centre', 'href' => 'index.php'],
            ['id' => 'stats', 'label' => 'Conversion & Funnel Stats', 'href' => 'stats.php'],
        ],
        'Site Content' => [
            ['id' => 'offers', 'label' => 'Special Offers', 'href' => 'index.php?tab=offers'],
            ['id' => 'reviews', 'label' => 'Reviews', 'href' => 'index.php?tab=reviews'],
            ['id' => 'instructors', 'label' => 'Instructors', 'href' => 'index.php?tab=instructors'],
            ['id' => 'tips', 'label' => 'Instructor Tips', 'href' => 'index.php?tab=tips'],
            ['id' => 'pricing', 'label' => 'Pricing & Coverage Areas', 'href' => 'pricing-areas.php'],
        ],
        'Appearance' => [
            ['id' => 'theme', 'label' => 'Brand & Theme Swatch', 'href' => 'index.php?tab=theme'],
        ],
    ];
    ?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | PDS Admin</title>
  <link rel="stylesheet" href="../css/styles.css">
  <?php if (is_file(PDS_PUBLIC_THEME_CSS_FILE)): ?>
  <link rel="stylesheet" href="../css/theme-overrides.css?v=<?= filemtime(PDS_PUBLIC_THEME_CSS_FILE) ?>">
  <?php endif; ?>
</head>
<body class="admin-body">
  <header class="admin-topbar">
    <div class="container admin-topbar-inner">
      <div class="admin-brand">
        <img src="../images/pds-emblem.webp" alt="" width="34" height="34">
        <div>
          <strong>Peebles Driving School</strong>
          <span>Site Management Portal</span>
        </div>
      </div>
      <div class="admin-topbar-actions">
        <a href="../index.html" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-secondary">View Live Site &#8599;</a>
        <a href="?logout=1" class="btn btn-sm btn-secondary">Log Out</a>
      </div>
    </div>
    <nav class="admin-subnav" aria-label="Admin Sections">
      <div class="container admin-subnav-inner">
        <?php foreach ($navGroups as $groupLabel => $items): ?>
          <div class="admin-nav-group">
            <span class="admin-nav-group-label"><?= htmlspecialchars($groupLabel, ENT_QUOTES, 'UTF-8') ?></span>
            <div class="admin-nav-pills">
              <?php foreach ($items as $item):
                $isCurrent = ($activeSection === $item['id']) || ($activeTab !== '' && $activeTab === $item['id']);
              ?>
                <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
                   class="admin-nav-pill<?= $isCurrent ? ' is-active' : '' ?>"
                   <?= $isCurrent ? 'aria-current="page"' : '' ?>>
                  <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </nav>
  </header>
  <main class="container admin-main">
    <?php
}

function pds_render_admin_footer(): void {
    ?>
  </main>
</body>
</html>
    <?php
}

if (!$isAuthenticated) {
    ?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Admin Login | Peebles Driving School</title>
  <link rel="stylesheet" href="../css/styles.css">
</head>
<body class="admin-body">
  <main class="container" style="max-width: 440px; padding-top: 5rem;">
    <div class="card card-accent-top admin-login-card">
      <div class="admin-login-header">
        <div>
          <span class="eyebrow">Restricted Access</span>
          <h1 style="font-size: 1.5rem; margin-bottom: 0.35rem;">Admin Portal</h1>
        </div>
        <img src="../images/pds-emblem.webp"
             alt="Peebles Driving School Emblem"
             class="admin-login-emblem"
             width="64"
             height="64">
      </div>
      <p class="text-muted" style="font-size: 0.92rem;">Sign in to manage offers, reviews, instructors, tips, pricing, coverage areas, and brand theme overrides.</p>
      <?php if ($loginError !== ''): ?>
        <div class="admin-alert admin-alert-error"><?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <form method="post" autocomplete="off" id="adminLoginForm">
        <input type="hidden" name="action" value="admin_login">
        <div class="form-group">
          <label for="admin_password">Admin Password</label>
          <div class="admin-password-wrap">
            <input type="password" id="admin_password" name="admin_password" class="form-control" required autofocus>
            <button type="button"
                    id="togglePasswordPeek"
                    class="admin-peek-switch"
                    role="switch"
                    aria-checked="false"
                    aria-label="Show password">
              <span class="admin-peek-track" aria-hidden="true">
                <span class="admin-peek-thumb"></span>
              </span>
              <span class="admin-peek-text" id="peekBtnLabel">Show</span>
            </button>
          </div>
        </div>
        <button type="submit" class="btn btn-primary" style="width: 100%;">Unlock Admin Portal &rarr;</button>
      </form>
      <script>
      (function () {
        const input = document.getElementById('admin_password');
        const toggle = document.getElementById('togglePasswordPeek');
        const label = document.getElementById('peekBtnLabel');
        const form = document.getElementById('adminLoginForm');
        if (!input || !toggle) return;

        function setVisible(show) {
          input.type = show ? 'text' : 'password';
          toggle.setAttribute('aria-checked', show ? 'true' : 'false');
          toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
          if (label) label.textContent = show ? 'Hide' : 'Show';
        }

        toggle.addEventListener('click', function () {
          setVisible(input.type === 'password');
          input.focus();
        });

        if (form) {
          form.addEventListener('submit', function () {
            setVisible(false);
          });
        }
      })();
      </script>
    </div>
  </main>
</body>
</html>
    <?php
    exit;
}