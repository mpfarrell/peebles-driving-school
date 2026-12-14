<?php
// ==========================================================================
// admin/includes/auth-layout.php — Session Auth Gate, CSRF & Shared Chrome
// ==========================================================================
// CONTENTS & SECTIONS:
//   1. Storage & Secret Config Bootstrap
//   2. Hardened Session & Security Headers (CSP, X-Frame-Options, SameSite=Strict)
//   3. CSRF Helpers & Password Verification
//   4. Session Lifecycle (Logout, 4-Hour Idle Timeout, Login with Brute-Force Lock)
//   5. Shared HTML Chrome & Login Gate Renderer (pds_render_admin_header / footer)
// ==========================================================================

declare(strict_types=1);

require_once __DIR__ . '/storage.php';

// --------------------------------------------------------------------------
// 1. Secret Config Bootstrap
// --------------------------------------------------------------------------
$pdsConfig        = [];
$adminIdleTimeout = 14400; // 4 hours

if (is_file(PDS_CONFIG_FILE)) {
    $loadedConfig = require PDS_CONFIG_FILE;
    if (is_array($loadedConfig)) {
        $pdsConfig = $loadedConfig;
    }
}
define('PDS_LOADED_CONFIG', $pdsConfig);

// --------------------------------------------------------------------------
// 2. Hardened Session & Security Headers
// --------------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string)$adminIdleTimeout);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/admin/',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:;");

if (empty($_SESSION['pds_csrf_token'])) {
    $_SESSION['pds_csrf_token'] = bin2hex(random_bytes(32));
}

// --------------------------------------------------------------------------
// 3. CSRF Helpers & Password Verification
// --------------------------------------------------------------------------
function pds_csrf_token(): string
{
    return $_SESSION['pds_csrf_token'] ?? '';
}

function pds_verify_csrf(?string $token): bool
{
    return is_string($token) && hash_equals(pds_csrf_token(), $token);
}

function pds_verify_admin_password(string $input): bool
{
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

function pds_destroy_admin_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

// --------------------------------------------------------------------------
// 4. Session Lifecycle (Logout, Idle Timeout, Login)
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_logout') {
    if (pds_verify_csrf($_POST['csrf_token'] ?? null)) {
        pds_destroy_admin_session();
        header('Location: index.php');
        exit;
    }
}

if (!empty($_SESSION['pds_admin_authenticated'])) {
    $lastSeen = (int)($_SESSION['pds_admin_last_activity'] ?? $_SESSION['pds_admin_login_time'] ?? 0);
    if ($lastSeen > 0 && (time() - $lastSeen) > $adminIdleTimeout) {
        pds_destroy_admin_session();
        session_start();
        $_SESSION['pds_csrf_token'] = bin2hex(random_bytes(32));
    } else {
        $_SESSION['pds_admin_last_activity'] = time();
    }
}

$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_login') {
    $lockUntil = (int)($_SESSION['pds_login_lock_until'] ?? 0);
    if ($lockUntil > time()) {
        $wait = $lockUntil - time();
        $loginError = "Too many failed attempts. Please wait {$wait} seconds before trying again.";
    } else {
        $pass = (string)($_POST['admin_password'] ?? '');
        if (pds_verify_admin_password($pass)) {
            session_regenerate_id(true);
            $_SESSION['pds_admin_authenticated'] = true;
            $_SESSION['pds_admin_login_time']    = time();
            $_SESSION['pds_admin_last_activity'] = time();
            unset($_SESSION['pds_login_failures'], $_SESSION['pds_login_lock_until']);
            header('Location: ' . $_SERVER['REQUEST_URI'], true, 303);
            exit;
        } else {
            $failures = (int)($_SESSION['pds_login_failures'] ?? 0) + 1;
            $_SESSION['pds_login_failures'] = $failures;
            if ($failures >= 5) {
                $_SESSION['pds_login_lock_until'] = time() + 60;
                $_SESSION['pds_login_failures']   = 0;
                $loginError = 'Too many failed attempts. Please wait 60 seconds before trying again.';
            } else {
                $loginError = 'Incorrect password. Please try again.';
            }
        }
    }
}

$isAuthenticated = !empty($_SESSION['pds_admin_authenticated']);

// --------------------------------------------------------------------------
// 5. Shared HTML Chrome & Login Gate Renderer
// --------------------------------------------------------------------------
function pds_render_admin_header(string $pageTitle, string $activeSection = 'hub', string $activeTab = ''): void
{
    global $isAuthenticated, $loginError;

    $cssRoot     = dirname(__DIR__, 2) . '/css';
    $coreCssPath = $cssRoot . '/core.css';
    $formCssPath = $cssRoot . '/modules/forms.css';
    $adminCssPath = $cssRoot . '/admin.css';

    $coreCssVer  = is_file($coreCssPath)  ? (string) filemtime($coreCssPath)  : '1';
    $formCssVer  = is_file($formCssPath)  ? (string) filemtime($formCssPath)  : '1';
    $adminCssVer = is_file($adminCssPath) ? (string) filemtime($adminCssPath) : '1';
    ?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | PDS Admin</title>
  <link rel="icon" type="image/png" sizes="64x64" href="../images/favicon.png">
  <link rel="apple-touch-icon" sizes="180x180" href="../images/apple-touch-icon.png">
  <link rel="stylesheet" href="../css/core.css?v=<?= htmlspecialchars($coreCssVer, ENT_QUOTES, 'UTF-8') ?>">
  <link rel="stylesheet" href="../css/modules/forms.css?v=<?= htmlspecialchars($formCssVer, ENT_QUOTES, 'UTF-8') ?>">
  <link rel="stylesheet" href="../css/admin.css?v=<?= htmlspecialchars($adminCssVer, ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-body">
  <?php if (!$isAuthenticated): ?>
    <main class="container" style="max-width:440px; margin:5rem auto;">
      <div class="card card-accent-top" style="padding:1.75rem;">
        <div style="display:flex; flex-direction:column; align-items:flex-start; gap:0.65rem; margin-bottom:1.25rem;">
          <img src="../images/PDS-logo-transparent.png" alt="Peebles Driving School" style="max-height:72px; width:auto; display:block;">
          <span style="font-size:1.25rem; font-weight:800; color:var(--text-main); letter-spacing:-0.01em;">Site Management Portal</span>
        </div>
        <?php if ($loginError !== ''): ?>
          <div class="admin-alert admin-alert-error" style="margin-bottom:1rem;"><?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <form method="post">
          <input type="hidden" name="action" value="admin_login">
          <div class="form-group">
            <label for="admin_password">Admin Password</label>
            <div class="admin-password-wrap">
              <input type="password" id="admin_password" name="admin_password" class="form-control" required autofocus autocomplete="current-password">
              <button type="button" class="admin-peek-switch" id="adminPasswordPeek" role="switch" aria-checked="false" aria-label="Show password">
                <span class="admin-peek-track" aria-hidden="true">
                  <span class="admin-peek-thumb"></span>
                </span>
                <span class="admin-peek-label">Show</span>
              </button>
            </div>
          </div>
          <button type="submit" class="btn btn-primary" style="width:100%;">Sign In</button>
        </form>
        <script>
          (function () {
            var toggleBtn = document.getElementById('adminPasswordPeek');
            var passwordInput = document.getElementById('admin_password');
            if (!toggleBtn || !passwordInput) return;
            var labelEl = toggleBtn.querySelector('.admin-peek-label');
            toggleBtn.addEventListener('click', function () {
              var show = passwordInput.type === 'password';
              passwordInput.type = show ? 'text' : 'password';
              toggleBtn.setAttribute('aria-checked', show ? 'true' : 'false');
              toggleBtn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
              if (labelEl) labelEl.textContent = show ? 'Hide' : 'Show';
            });
          })();
        </script>
      </div>
    </main>
    <?php
    pds_render_admin_footer();
    exit;
  endif;

  $navGroups = [
      'Overview' => [
          ['id' => 'hub',   'label' => 'Command Centre',            'href' => 'index.php'],
          ['id' => 'stats', 'label' => 'Conversion & Funnel Stats', 'href' => 'stats.php'],
      ],
      'Site Content' => [
          ['id' => 'offers',      'label' => 'Special Offers',           'href' => 'index.php?tab=offers'],
          ['id' => 'reviews',     'label' => 'Reviews',                  'href' => 'index.php?tab=reviews'],
          ['id' => 'instructors', 'label' => 'Instructors',              'href' => 'index.php?tab=instructors'],
          ['id' => 'tips',        'label' => 'Instructor Tips',          'href' => 'index.php?tab=tips'],
          ['id' => 'pricing',     'label' => 'Pricing & Coverage Areas', 'href' => 'index.php?tab=pricing'],
      ],
      'Appearance' => [
          ['id' => 'theme', 'label' => 'Brand & Theme Swatch', 'href' => 'index.php?tab=theme'],
      ],
  ];
  ?>
  <header class="admin-topbar">
    <div class="container admin-topbar-inner" style="display:flex; align-items:center; justify-content:space-between; gap:1.25rem; flex-wrap:wrap;">
      <div style="display:flex; align-items:center; gap:1.25rem; flex-wrap:wrap;">
        <a href="index.php" class="admin-brand" style="display:inline-flex; align-items:center; text-decoration:none;">
          <img src="../images/PDS-logo-transparent.png" alt="Peebles Driving School" style="max-height:72px; width:auto; display:block;">
        </a>
        <span style="font-size:clamp(1.85rem, 3.2vw, 2.45rem); font-weight:800; color:var(--text-main); letter-spacing:-0.02em; line-height:1.1;">Site Management Portal</span>
      </div>
      <div class="admin-topbar-actions" style="display:inline-flex; align-items:center; gap:0.5rem; margin-left:auto;">
        <a href="../index.html" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-secondary">View Live Site &#8599;</a>
        <form method="post" style="margin:0; display:inline;">
          <input type="hidden" name="action" value="admin_logout">
          <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
          <button type="submit" class="btn btn-sm btn-secondary">Log Out</button>
        </form>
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

function pds_render_admin_footer(string $extraFooterHtml = ''): void
{
    ?>
  </main>
  <?= $extraFooterHtml ?>
</body>
</html>
    <?php
}