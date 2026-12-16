<?php
// ==========================================================================
// admin/includes/auth-layout.php — RBAC Session Gate, Reset Links & Chrome
// ==========================================================================
// CONTENTS & SECTIONS:
//   1. Storage & Secret Config Bootstrap
//   2. Hardened Session & Security Headers (CSP, X-Frame-Options, SameSite=Strict)
//   3. RBAC Permission Helpers, Credential Verification & One-Time Reset Flows
//   4. Session Lifecycle (Logout, Idle Timeout, Login & One-Time Password Reset)
//   5. Shared HTML Chrome, Permission Guard & Login/Reset Renderer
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
// 3. RBAC Permission Helpers, Credential Verification & One-Time Reset Flows
// --------------------------------------------------------------------------
function pds_csrf_token(): string
{
  return $_SESSION['pds_csrf_token'] ?? '';
}

function pds_verify_csrf(?string $token): bool
{
  return is_string($token) && hash_equals(pds_csrf_token(), $token);
}

function pds_verify_global_admin_password(string $input): bool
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

/**
- Authenticate a user by username/instructor ID (defaults to 'admin' if left blank
- when matching the legacy global admin password). Returns normalised session user
- array or null on failure.
 */
function pds_authenticate_credentials(string $identifierInput, string $password): ?array
{
  $ident = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($identifierInput)));
  $users = pds_load_rbac_users();

  // Explicit non-admin account login
  if ($ident !== '' && $ident !== 'admin') {
    $user = $users[$ident] ?? null;
    if (!is_array($user) || empty($user['active'])) {
      return null;
    }
    $hash = (string)($user['password_hash'] ?? '');
    if ($hash === '' || !password_verify($password, $hash)) {
      return null;
    }
    $role = (($user['role'] ?? 'instructor') === 'admin') ? 'admin' : 'instructor';
    return [
      'id'          => $ident,
      'name'        => (string)($user['name'] ?? ucfirst($ident)),
      'role'        => $role,
      'permissions' => pds_normalise_permissions($user['permissions'] ?? null, $role),
    ];
  }

  // Admin login: check per-user admin password hash first, then legacy PDS_CONFIG_FILE
  $adminUser = $users['admin'] ?? null;
  $adminHash = is_array($adminUser) ? (string)($adminUser['password_hash'] ?? '') : '';
  $verified  = false;

  if ($adminHash !== '' && password_verify($password, $adminHash)) {
    $verified = true;
  } elseif (pds_verify_global_admin_password($password)) {
    $verified = true;
  }

  if (!$verified) {
    return null;
  }

  return [
    'id'          => 'admin',
    'name'        => (string)($adminUser['name'] ?? 'Site Administrator'),
    'role'        => 'admin',
    'permissions' => pds_admin_permissions(),
  ];
}

function pds_current_user(): ?array
{
  if (empty($_SESSION['pds_admin_authenticated'])) {
    return null;
  }
  $uid  = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($_SESSION['pds_user_id'] ?? 'admin')));
  $users = pds_load_rbac_users();

  if ($uid !== '' && isset($users[$uid]) && is_array($users[$uid])) {
    $u = $users[$uid];
    if (empty($u['active'])) {
      return null;
    }
    $role = (($u['role'] ?? 'instructor') === 'admin') ? 'admin' : 'instructor';
    return [
      'id'          => $uid,
      'name'        => (string)($u['name'] ?? ($_SESSION['pds_user_name'] ?? ucfirst($uid))),
      'role'        => $role,
      'permissions' => pds_normalise_permissions($u['permissions'] ?? null, $role),
    ];
  }

  return [
    'id'          => $uid !== '' ? $uid : 'admin',
    'name'        => (string)($_SESSION['pds_user_name'] ?? 'Site Administrator'),
    'role'        => (($_SESSION['pds_user_role'] ?? 'admin') === 'admin') ? 'admin' : 'instructor',
    'permissions' => is_array($_SESSION['pds_user_permissions'] ?? null)
      ? pds_normalise_permissions($_SESSION['pds_user_permissions'], (string)($_SESSION['pds_user_role'] ?? 'instructor'))
      : pds_admin_permissions(),
  ];
}

function pds_can(string $permission): bool
{
  $user = pds_current_user();
  if ($user === null) {
    return false;
  }
  if (($user['role'] ?? '') === 'admin') {
    return true;
  }
  return in_array($permission, $user['permissions'] ?? [], true);
}

function pds_permission_warning_html(string $permission, string $contextLabel = 'this action'): string
{
  $user = pds_current_user();
  $roleLabel = ucfirst((string)($user['role'] ?? 'instructor'));
  $safePerm  = htmlspecialchars($permission, ENT_QUOTES, 'UTF-8');
  $safeCtx   = htmlspecialchars($contextLabel, ENT_QUOTES, 'UTF-8');
  return "<strong>Access Restricted ({$roleLabel} Role):</strong> Your account does not have the <code>{$safePerm}</code> permission required for {$safeCtx}. Contact an administrator to request access.";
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

function pds_establish_user_session(array $user): void
{
  session_regenerate_id(true);
  $_SESSION['pds_admin_authenticated'] = true;
  $_SESSION['pds_user_id']             = (string)$user['id'];
  $_SESSION['pds_user_name']           = (string)$user['name'];
  $_SESSION['pds_user_role']           = (string)$user['role'];
  $_SESSION['pds_user_permissions']    = array_values($user['permissions'] ?? []);
  $_SESSION['pds_admin_login_time']    = time();
  $_SESSION['pds_admin_last_activity'] = time();
  unset($_SESSION['pds_login_failures'], $_SESSION['pds_login_lock_until']);
}

// --------------------------------------------------------------------------
// 4. Session Lifecycle (Logout, Idle Timeout, Login & One-Time Reset)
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

$passwordError  = '';
$passwordNotice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_own_password') {
  $activeUser = pds_current_user();
  if ($activeUser === null) {
    $passwordError = 'You must be signed in to change your password.';
  } elseif (!pds_verify_csrf($_POST['csrf_token'] ?? null)) {
    $passwordError = 'Invalid security token. Please refresh and try again.';
  } else {
    $currentPass = (string)($_POST['current_password'] ?? '');
    $newPass     = (string)($_POST['new_password'] ?? '');
    $confirmPass = (string)($_POST['confirm_password'] ?? '');

    $users = pds_load_rbac_users();
    $uid   = (string)$activeUser['id'];
    $hash  = (string)($users[$uid]['password_hash'] ?? '');

    $currentValid = ($hash !== '' && password_verify($currentPass, $hash))
      || ($uid === 'admin' && pds_verify_global_admin_password($currentPass));

    if (!$currentValid) {
      $passwordError = 'Current password is incorrect.';
    } elseif (strlen($newPass) < 8) {
      $passwordError = 'New password must be at least 8 characters long.';
    } elseif ($newPass !== $confirmPass) {
      $passwordError = 'New password and confirmation do not match.';
    } elseif (!pds_set_user_password($uid, $newPass)) {
      $passwordError = 'Could not save your new password.';
    } else {
      pds_establish_user_session($activeUser);
      $_SESSION['pds_flash_success'] = 'Your password has been updated.';
      header('Location: ' . ($_SERVER['REQUEST_URI'] ?: 'index.php'), true, 303);
      exit;
    }
  }
}

$loginError  = '';
$resetError  = '';
$resetNotice = '';
$activeResetToken = trim((string)($_GET['reset_token'] ?? $_POST['reset_token'] ?? ''));
$validatedReset   = $activeResetToken !== '' ? pds_validate_password_reset_token($activeResetToken) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'redeem_reset_token') {
  $tokenInput  = (string)($_POST['reset_token'] ?? '');
  $newPass     = (string)($_POST['new_password'] ?? '');
  $confirmPass = (string)($_POST['confirm_password'] ?? '');

  if ($newPass !== $confirmPass) {
    $resetError = 'Passwords do not match. Please enter the same password in both fields.';
  } else {
    $res = pds_consume_password_reset_token($tokenInput, $newPass);
    if (!empty($res['ok']) && is_array($res['user'] ?? null)) {
      $u = $res['user'];
      $role = (($u['role'] ?? 'instructor') === 'admin') ? 'admin' : 'instructor';
      pds_establish_user_session([
        'id'          => (string)$u['id'],
        'name'        => (string)($u['name'] ?? ucfirst((string)$u['id'])),
        'role'        => $role,
        'permissions' => pds_normalise_permissions($u['permissions'] ?? null, $role),
      ]);
      $_SESSION['pds_flash_success'] = 'Your one-time password reset succeeded and your new password is active.';
      $targetUrl = ($role === 'instructor' && !in_array('hub', pds_normalise_permissions($u['permissions'] ?? null, $role), true))
        ? 'stats.php'
        : 'index.php';
      header('Location: ' . $targetUrl, true, 303);
      exit;
    }
    $resetError = (string)($res['error'] ?? 'Unable to complete one-time password reset.');
    $validatedReset = pds_validate_password_reset_token($tokenInput);
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_login') {
  $lockUntil = (int)($_SESSION['pds_login_lock_until'] ?? 0);
  if ($lockUntil > time()) {
    $wait = $lockUntil - time();
    $loginError = "Too many failed attempts. Please wait {$wait} seconds before trying again.";
  } else {
    $ident = (string)($_POST['admin_username'] ?? 'admin');
    $pass  = (string)($_POST['admin_password'] ?? '');
    $authUser = pds_authenticate_credentials($ident, $pass);

    if ($authUser !== null) {
      pds_establish_user_session($authUser);
      $dest = $_SERVER['REQUEST_URI'] ?: 'index.php';
      if ($authUser['role'] === 'instructor' && !in_array('hub', $authUser['permissions'], true)) {
        $scriptBase = basename((string)($_SERVER['PHP_SELF'] ?? 'index.php'));
        if ($scriptBase === 'index.php') {
          $dest = 'stats.php';
        }
      }
      header('Location: ' . $dest, true, 303);
      exit;
    }

    $failures = (int)($_SESSION['pds_login_failures'] ?? 0) + 1;
    $_SESSION['pds_login_failures'] = $failures;
    if ($failures >= 5) {
      $_SESSION['pds_login_lock_until'] = time() + 60;
      $_SESSION['pds_login_failures']   = 0;
      $loginError = 'Too many failed attempts. Please wait 60 seconds before trying again.';
    } else {
      $loginError = 'Incorrect username or password. Please try again.';
    }
  }
}

$currentUser     = pds_current_user();
$isAuthenticated = ($currentUser !== null);

// --------------------------------------------------------------------------
// 5. Shared HTML Chrome, Permission Guard & Login/Reset Renderer
// --------------------------------------------------------------------------
function pds_render_admin_header(string $pageTitle, string $activeSection = 'hub', string $activeTab = ''): void
{
  global $isAuthenticated, $currentUser, $loginError, $resetError, $resetNotice, $activeResetToken, $validatedReset, $passwordError, $passwordNotice;

  $cssRoot      = dirname(__DIR__, 2) . '/css';
  $coreCssPath  = $cssRoot . '/core.css';
  $formCssPath  = $cssRoot . '/modules/forms.css';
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
    <?php if (!$isAuthenticated):
      $allRbacUsers = pds_load_rbac_users();
    ?>
      <main class="container" style="max-width:460px; margin:4rem auto;">
        <div class="card card-accent-top" style="padding:1.75rem;">
          <div style="display:flex; flex-direction:column; align-items:flex-start; gap:0.65rem; margin-bottom:1.25rem;">
            <img src="../images/PDS-logo-transparent.png" alt="Peebles Driving School" style="max-height:72px; width:auto; display:block;">
            <span style="font-size:1.25rem; font-weight:800; color:var(--text-main); letter-spacing:-0.01em;">Site Management Portal</span>
          </div>

          <?php if ($activeResetToken !== ''): ?>
            <h2 style="font-size:1.05rem; margin-top:0; margin-bottom:0.5rem;">One-Time Password Reset</h2>
            <?php if ($resetError !== ''): ?>
              <div class="admin-alert admin-alert-error" style="margin-bottom:1rem;"><?= htmlspecialchars($resetError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if ($validatedReset !== null): ?>
              <p class="text-muted" style="font-size:0.88rem; margin-bottom:1rem;">
                Setting new password for account <strong><?= htmlspecialchars((string)($validatedReset['user']['name'] ?? $validatedReset['user_id']), ENT_QUOTES, 'UTF-8') ?></strong> (<code><?= htmlspecialchars((string)$validatedReset['user_id'], ENT_QUOTES, 'UTF-8') ?></code>). This link expires after one use.
              </p>
              <form method="post">
                <input type="hidden" name="action" value="redeem_reset_token">
                <input type="hidden" name="reset_token" value="<?= htmlspecialchars($activeResetToken, ENT_QUOTES, 'UTF-8') ?>">
                <div class="form-group">
                  <label for="new_password">New Password (min 8 characters)</label>
                  <input type="password" id="new_password" name="new_password" class="form-control" minlength="8" required autofocus autocomplete="new-password">
                </div>
                <div class="form-group">
                  <label for="confirm_password">Confirm New Password</label>
                  <input type="password" id="confirm_password" name="confirm_password" class="form-control" minlength="8" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%;">Set Password &amp; Sign In</button>
              </form>
              <p style="margin-top:0.85rem; margin-bottom:0; font-size:0.85rem;">
                <a href="index.php">Back to Sign In</a>
              </p>
            <?php else: ?>
              <?php if ($resetError === ''): ?>
                <div class="admin-alert admin-alert-error" style="margin-bottom:1rem;">This one-time reset link is invalid, expired, or has already been used. Request a fresh link from an administrator.</div>
              <?php endif; ?>
              <a href="index.php" class="btn btn-secondary btn-sm">Back to Sign In</a>
            <?php endif; ?>
          <?php else: ?>
            <?php if ($loginError !== ''): ?>
              <div class="admin-alert admin-alert-error" style="margin-bottom:1rem;"><?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if ($resetNotice !== ''): ?>
              <div class="admin-alert admin-alert-success" style="margin-bottom:1rem;"><?= htmlspecialchars($resetNotice, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <form method="post">
              <input type="hidden" name="action" value="admin_login">
              <div class="form-group">
                <div class="form-group">
                  <label for="admin_username">Account / Instructor ID</label>
                  <input type="text"
                    id="admin_username"
                    name="admin_username"
                    class="form-control"
                    autocomplete="username"
                    autocapitalize="none"
                    spellcheck="false"
                    placeholder="Enter username or instructor ID">
                </div>
              </div>
              <div class="form-group">
                <label for="admin_password">Password</label>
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
              (function() {
                var toggleBtn = document.getElementById('adminPasswordPeek');
                var passwordInput = document.getElementById('admin_password');
                if (!toggleBtn || !passwordInput) return;
                var labelEl = toggleBtn.querySelector('.admin-peek-label');
                toggleBtn.addEventListener('click', function() {
                  var show = passwordInput.type === 'password';
                  passwordInput.type = show ? 'text' : 'password';
                  toggleBtn.setAttribute('aria-checked', show ? 'true' : 'false');
                  toggleBtn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                  if (labelEl) labelEl.textContent = show ? 'Hide' : 'Show';
                });
              })();
            </script>
          <?php endif; ?>
        </div>
      </main>
    <?php
      pds_render_admin_footer();
      exit;
    endif;

    $navGroups = [
      'Overview' => [
        ['id' => 'hub',   'perm' => 'hub',   'label' => 'Command Centre',            'href' => 'index.php'],
        ['id' => 'stats', 'perm' => 'stats', 'label' => 'Conversion & Funnel Stats', 'href' => 'stats.php'],
      ],
      'Site Content' => [
        ['id' => 'offers',      'perm' => 'offers',      'label' => 'Special Offers',           'href' => 'index.php?tab=offers'],
        ['id' => 'reviews',     'perm' => 'reviews',     'label' => 'Reviews',                  'href' => 'index.php?tab=reviews'],
        ['id' => 'instructors', 'perm' => 'instructors', 'label' => 'Instructors',              'href' => 'index.php?tab=instructors'],
        ['id' => 'tips',        'perm' => 'tips',        'label' => 'Instructor Tips',          'href' => 'index.php?tab=tips'],
        ['id' => 'pricing',     'perm' => 'pricing',     'label' => 'Pricing & Coverage Areas', 'href' => 'index.php?tab=pricing'],
      ],
      'Appearance' => [
        ['id' => 'theme', 'perm' => 'theme', 'label' => 'Brand & Theme Swatch', 'href' => 'index.php?tab=theme'],
      ],
    ];

    $userName = (string)($currentUser['name'] ?? 'Admin');
    $userRole = ucfirst((string)($currentUser['role'] ?? 'instructor'));
    $pwPanelOpen = ($passwordError !== '');
    ?>
    <header class="admin-topbar">
      <div class="container admin-topbar-inner" style="display:flex; align-items:center; justify-content:space-between; gap:1.25rem; flex-wrap:wrap;">
        <div style="display:flex; align-items:center; gap:1.25rem; flex-wrap:wrap;">
          <a href="index.php" class="admin-brand" style="display:inline-flex; align-items:center; text-decoration:none;">
            <img src="../images/PDS-logo-transparent.png" alt="Peebles Driving School" style="max-height:72px; width:auto; display:block;">
          </a>
          <span style="font-size:clamp(1.85rem, 3.2vw, 2.45rem); font-weight:800; color:var(--text-main); letter-spacing:-0.02em; line-height:1.1;">Site Management Portal</span>
        </div>
        <div class="admin-topbar-actions" style="display:inline-flex; align-items:center; gap:0.5rem; margin-left:auto; flex-wrap:wrap;">
          <span class="area-tag" style="margin:0; font-size:0.78rem;">
            <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?> &middot; <?= htmlspecialchars($userRole, ENT_QUOTES, 'UTF-8') ?>
          </span>
          <button type="button"
            class="btn btn-sm btn-secondary"
            id="toggleOwnPasswordBtn"
            aria-expanded="<?= $pwPanelOpen ? 'true' : 'false' ?>"
            aria-controls="ownPasswordPanel">
            Change Password
          </button>
          <a href="../index.html" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-secondary">View Live Site &#8599;</a>
          <form method="post" style="margin:0; display:inline;">
            <input type="hidden" name="action" value="admin_logout">
            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
            <button type="submit" class="btn btn-sm btn-secondary">Log Out</button>
          </form>
        </div>
      </div>

      <div id="ownPasswordPanel"
        class="container"
        style="<?= $pwPanelOpen ? 'display:block;' : 'display:none;' ?> padding:0.75rem 0 1rem; border-top:1px solid var(--border-color, rgba(0,0,0,0.08));">
        <div class="card card-accent-top" style="padding:1rem 1.25rem; max-width:860px;">
          <div style="display:flex; align-items:center; justify-content:space-between; gap:0.75rem; margin-bottom:0.65rem;">
            <strong style="font-size:0.95rem; color:var(--text-main);">
              Change Password &mdash; <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>
            </strong>
            <button type="button" class="btn btn-sm btn-secondary" id="closeOwnPasswordBtn">Close</button>
          </div>

          <?php if ($passwordError !== ''): ?>
            <div class="admin-alert admin-alert-error" style="margin-bottom:0.75rem;">
              <?= htmlspecialchars($passwordError, ENT_QUOTES, 'UTF-8') ?>
            </div>
          <?php endif; ?>
          <?php if ($passwordNotice !== ''): ?>
            <div class="admin-alert admin-alert-success" style="margin-bottom:0.75rem;">
              <?= htmlspecialchars($passwordNotice, ENT_QUOTES, 'UTF-8') ?>
            </div>
          <?php endif; ?>

          <form method="post" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(185px, 1fr)) auto; gap:0.65rem; align-items:end;">
            <input type="hidden" name="action" value="change_own_password">
            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
            <div class="form-group" style="margin:0;">
              <label for="own_current_password">Current Password</label>
              <input type="password" id="own_current_password" name="current_password" class="form-control" required autocomplete="current-password">
            </div>
            <div class="form-group" style="margin:0;">
              <label for="own_new_password">New Password (min 8 chars)</label>
              <input type="password" id="own_new_password" name="new_password" class="form-control" minlength="8" required autocomplete="new-password">
            </div>
            <div class="form-group" style="margin:0;">
              <label for="own_confirm_password">Confirm New Password</label>
              <input type="password" id="own_confirm_password" name="confirm_password" class="form-control" minlength="8" required autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Update Password</button>
          </form>
        </div>
      </div>
      <script>
        (function() {
          var openBtn = document.getElementById('toggleOwnPasswordBtn');
          var closeBtn = document.getElementById('closeOwnPasswordBtn');
          var panel = document.getElementById('ownPasswordPanel');
          var curInput = document.getElementById('own_current_password');
          if (!openBtn || !panel) return;

          function setOpen(isOpen) {
            panel.style.display = isOpen ? 'block' : 'none';
            openBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            if (isOpen && curInput) curInput.focus();
          }
          openBtn.addEventListener('click', function() {
            setOpen(panel.style.display === 'none');
          });
          if (closeBtn) {
            closeBtn.addEventListener('click', function() {
              setOpen(false);
            });
          }
        })();
      </script>

      <nav class="admin-subnav" aria-label="Admin Sections">
        <div class="container admin-subnav-inner">
          <?php foreach ($navGroups as $groupLabel => $items):
            $visibleItems = array_values(array_filter($items, static fn(array $it): bool => pds_can((string)$it['perm'])));
            if (empty($visibleItems)) continue;
          ?>
            <div class="admin-nav-group">
              <span class="admin-nav-group-label"><?= htmlspecialchars($groupLabel, ENT_QUOTES, 'UTF-8') ?></span>
              <div class="admin-nav-pills">
                <?php foreach ($visibleItems as $item):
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
