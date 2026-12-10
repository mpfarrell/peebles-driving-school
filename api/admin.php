<?php
// ============================================================================
// api/admin.php — Unified Peebles Driving School BAU & Analytics Hub
// Combines:
//   1. Conversion & Funnel Analytics (formerly stats.php)
//   2. Instructor Registry & Skill Matrix Manager (writes ../js/instructors.js)
//   3. Instructor Tip Rotation Manager (writes api/managed-tips.json)
// ============================================================================
session_start();
header('Content-Type: text/html; charset=utf-8');   // Support for emojs in offers

$LOGO_PATH  = '../images/PDS-logo-transparent.png';
$hasLogo    = file_exists(__DIR__ . '/' . $LOGO_PATH);
$configFile = __DIR__ . '/config.php';
$config     = file_exists($configFile) ? require $configFile : [];
$ADMIN_PW   = is_array($config) ? (string)($config['stats_password'] ?? '') : '';

$activeTab = in_array($_GET['tab'] ?? '', ['analytics', 'instructors', 'tips', 'offers'], true)
  ? $_GET['tab']
  : 'analytics';

if (isset($_GET['logout'])) {
  $_SESSION = [];
  session_destroy();
  header('Location: admin.php');
  exit;
}

$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
  if ($ADMIN_PW === '') {
    $loginError = 'Admin login is not configured on this server (missing api/config.php).';
  } elseif (hash_equals($ADMIN_PW, (string)$_POST['password'])) {
    session_regenerate_id(true);
    $_SESSION['pds_stats_auth'] = true;
    header('Location: admin.php?tab=' . urlencode($activeTab));
    exit;
  } else {
    $loginError = 'Incorrect password. Please try again.';
  }
}

$isAuthed = !empty($_SESSION['pds_stats_auth']);

// ----------------------------------------------------------------------------
// Helpers: Read & Write js/instructors.js Safely
// ----------------------------------------------------------------------------
function parseInstructorsFromJs(string $jsPath): array
{
  if (!file_exists($jsPath)) {
    return [];
  }
  $js = (string)file_get_contents($jsPath);
  $jsNoBlockComments = preg_replace('/\/\*[\s\S]*?\*\//', '', $js);

  if (!preg_match('/window\.PDS_INSTRUCTORS\s*=\s*\[([\s\S]*?)\];/', $jsNoBlockComments, $arrayMatch)) {
    return [];
  }

  preg_match_all('/\{[^{}]*(?:\{[^{}]*\}[^{}]*)*\}/', $arrayMatch[1], $blocks);
  $list = [];

  foreach ($blocks[0] as $block) {
    $getStr = function (string $key) use ($block): string {
      if (preg_match('/\b' . preg_quote($key, '/') . '\s*:\s*([\'"])((?:\\\\.|(?!\1).)*)\1/', $block, $m)) {
        return stripcslashes($m[2]);
      }
      return '';
    };

    $id = $getStr('id');
    if ($id === '') {
      continue;
    }

    $active = preg_match('/\bactive\s*:\s*(true|false)/i', $block, $m)
      ? (strtolower($m[1]) === 'true')
      : true;

    $showMobile = preg_match('/\bshowInMobileBar\s*:\s*(true|false)/i', $block, $m)
      ? (strtolower($m[1]) === 'true')
      : false;

    $skills = [];
    if (preg_match('/\bskills\s*:\s*\[([^\]]*)\]/', $block, $m)) {
      preg_match_all('/[\'"]([a-zA-Z0-9_-]+)[\'"]/', $m[1], $sm);
      $skills = $sm[1] ?? [];
    }

    $list[] = [
      'id'                  => $id,
      'name'                => $getStr('name') ?: ucfirst($id),
      'fullName'            => $getStr('fullName') ?: ucfirst($id),
      'active'              => $active,
      'skills'              => $skills,
      'roleLabel'           => $getStr('roleLabel'),
      'shortTag'            => $getStr('shortTag'),
      'car'                 => $getStr('car'),
      'phoneDisplay'        => $getStr('phoneDisplay'),
      'phoneIntl'           => $getStr('phoneIntl'),
      'profileUrl'          => $getStr('profileUrl') ?: ($id . '.html'),
      'defaultWhatsAppText' => $getStr('defaultWhatsAppText'),
      'showInMobileBar'     => $showMobile,
      'mobileBarStyle'      => $getStr('mobileBarStyle') ?: 'mqb-ian',
    ];
  }

  return $list;
}

function saveInstructorsToJs(string $jsPath, array $instructors): bool
{
  if (file_exists($jsPath)) {
    @copy($jsPath, __DIR__ . '/instructors.backup.js');
  }

  $itemsJs = [];
  foreach ($instructors as $inst) {
    $skillsJs = implode(', ', array_map(function ($s) {
      return "'" . addslashes((string)$s) . "'";
    }, $inst['skills'] ?? []));

    $waText = str_replace('"', '\"', (string)($inst['defaultWhatsAppText'] ?? ''));

    $itemsJs[] = "  {\n"
      . "    id: '" . addslashes((string)$inst['id']) . "',\n"
      . "    name: '" . addslashes((string)$inst['name']) . "',\n"
      . "    fullName: '" . addslashes((string)$inst['fullName']) . "',\n"
      . "    active: " . (!empty($inst['active']) ? 'true' : 'false') . ",\n"
      . "    skills: [" . $skillsJs . "], // Options: 'manual', 'automatic', 'adi'\n"
      . "    roleLabel: '" . addslashes((string)$inst['roleLabel']) . "',\n"
      . "    shortTag: '" . addslashes((string)$inst['shortTag']) . "',\n"
      . "    car: '" . addslashes((string)$inst['car']) . "',\n"
      . "    phoneDisplay: '" . addslashes((string)$inst['phoneDisplay']) . "',\n"
      . "    phoneIntl: '" . addslashes((string)$inst['phoneIntl']) . "',\n"
      . "    profileUrl: '" . addslashes((string)$inst['profileUrl']) . "',\n"
      . "    defaultWhatsAppText: \"" . $waText . "\",\n"
      . "    showInMobileBar: " . (!empty($inst['showInMobileBar']) ? 'true' : 'false') . ",\n"
      . "    mobileBarStyle: '" . addslashes((string)$inst['mobileBarStyle']) . "'\n"
      . "  }";
  }

  $output = <<<JS
// ==========================================================================
// js/instructors.js — Central Instructor Registry & Skill Matrix
// Managed via api/admin.php (or edited directly)
// ==========================================================================

window.PDS_INSTRUCTORS = [
%s
];

window.PDS_INSTRUCTOR_HELPERS = {
  getActive() {
    return (window.PDS_INSTRUCTORS || []).filter(i => i.active);
  },
  findById(id) {
    return (window.PDS_INSTRUCTORS || []).find(i => i.id === id) || null;
  },
  findByPhone(href) {
    return (window.PDS_INSTRUCTORS || []).find(i =>
      href.includes(i.phoneIntl) || href.includes(i.phoneDisplay.replace(/\s+/g, ''))
    ) || null;
  },
  getBySkill(skill) {
    return this.getActive().filter(i => Array.isArray(i.skills) && i.skills.includes(skill));
  },
  getWhatsAppUrl(inst, customText) {
    const text = encodeURIComponent(customText || inst.defaultWhatsAppText);
    return `https://wa.me/\${inst.phoneIntl}?text=\${text}`;
  },
  getTelUrl(inst) {
    return `tel:+\${inst.phoneIntl}`;
  }
};
JS;

  $finalContent = sprintf($output, implode(",\n", $itemsJs)) . "\n";
  return file_put_contents($jsPath, $finalContent, LOCK_EX) !== false;
}

function normaliseUkPhone(string $displayInput): array
{
  $digits = preg_replace('/\D+/', '', $displayInput);
  if (str_starts_with($digits, '0')) {
    $intl = '44' . substr($digits, 1);
  } elseif (str_starts_with($digits, '44')) {
    $intl = $digits;
  } else {
    $intl = $digits;
  }
  return ['display' => trim($displayInput), 'intl' => $intl];
}

function loadOffersMetadata(string $jsPath): array
{
  $catalog = [];
  if (!file_exists($jsPath)) {
    return $catalog;
  }
  $jsonPath = __DIR__ . '/offers.json';
  if (file_exists($jsonPath)) {
    $decoded = json_decode((string)file_get_contents($jsonPath), true);
    if (is_array($decoded)) {
      foreach ($decoded as $item) {
        $id = (string)($item['id'] ?? '');
        if ($id !== '') {
          $catalog[$id] = [
            'name'       => (string)($item['name'] ?? $id),
            'startDate'  => (string)($item['startDate'] ?? ''),
            'expiryDate' => (string)($item['expiryDate'] ?? ''),
            'active'     => !empty($item['active']),
          ];
        }
      }
      return $catalog;
    }
  }
  $js = preg_replace('/\/\*[\s\S]*?\*\//', '', (string)file_get_contents($jsPath));
  if (preg_match('/window\.PDS_OFFERS\s*=\s*\[([\s\S]*?)\];/', $js, $arrayMatch)) {
    preg_match_all('/\{[^{}]*(?:\{[^{}]*\}[^{}]*)*\}/', $arrayMatch[1], $blocks);
    foreach ($blocks[0] as $block) {
      $id     = preg_match('/\bid\s*:\s*[\'"]([^\'"]+)[\'"]/', $block, $m) ? $m[1] : '';
      $name   = preg_match('/\bname\s*:\s*[\'"]([^\'"]+)[\'"]/', $block, $m) ? $m[1] : '';
      $start  = preg_match('/\bstartDate\s*:\s*[\'"]([^\'"]*)[\'"]/', $block, $m) ? $m[1] : '';
      $expiry = preg_match('/\bexpiryDate\s*:\s*[\'"]([^\'"]*)[\'"]/', $block, $m) ? $m[1] : '';
      $active = preg_match('/\bactive\s*:\s*(true|false)/i', $block, $m) ? (strtolower($m[1]) === 'true') : true;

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

function loadSmtmTipsFromJs(string $jsPath): array
{
  if (!file_exists($jsPath)) {
    return [];
  }
  $js = preg_replace('/\/\*[\s\S]*?\*\//', '', (string)file_get_contents($jsPath));
  if (!preg_match('/window\.PDS_SMTM_QUESTIONS\s*=\s*\[([\s\S]*?)\];/', $js, $arrayMatch)) {
    return [];
  }

  preg_match_all('/\{[^{}]*(?:\{[^{}]*\}[^{}]*)*\}/', $arrayMatch[1], $blocks);
  $tips = [];

  foreach ($blocks[0] as $block) {
    $getStr = function (string $key) use ($block): string {
      if (preg_match('/\b' . preg_quote($key, '/') . '\s*:\s*([\'"])((?:\\\\.|(?!\1).)*)\1/', $block, $m)) {
        return stripcslashes($m[2]);
      }
      return '';
    };

    $id   = $getStr('id');
    $type = $getStr('type');
    $tip  = $getStr('tip');
    $num  = preg_match('/\bnumber\s*:\s*(\d+)/', $block, $nm) ? (int)$nm[1] : 0;

    if ($id === '' || $tip === '') {
      continue;
    }

    $label = ($type === 'tell' ? 'Tell Me #' : 'Show Me #') . $num;
    $tips[] = [
      'id'     => $id,
      'scope'  => 'show-me-tell-me',
      'target' => $label,
      'title'  => $label . ' — Instructor Tip',
      'body'   => $tip,
      'active' => true,
    ];
  }

  return $tips;
}

function infoTip(string $text): string
{
  $safe = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
  return '<span class="info-tip" tabindex="0" role="img" aria-label="' . $safe . '" data-tip="' . $safe . '">?</span>';
}

function formatHumanDate(string $ymd, string $fallback = ''): string
{
  if ($ymd === '') return $fallback;
  $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new DateTimeZone('UTC'));
  return $dt ? $dt->format('j M Y') : $ymd;
}

// ----------------------------------------------------------------------------
// Authenticated Data Loading & POST Handlers
// ----------------------------------------------------------------------------
$instructorsJsPath = __DIR__ . '/../js/instructors.js';
$managedTipsFile   = __DIR__ . '/managed-tips.json';
$offersJsonFile = __DIR__ . '/offers.json';
$managedOffers = [];
if (file_exists($offersJsonFile)) {
  $decodedOffers = json_decode((string)file_get_contents($offersJsonFile), true);
  if (is_array($decodedOffers)) {
    $managedOffers = $decodedOffers;
  }
}
$statusMessage     = '';
$errorMessage      = '';
$bauChecklist      = [];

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

$instructorsList = [];
$managedTips     = $defaultManagedTips;

if ($isAuthed) {
  $instructorsList = parseInstructorsFromJs($instructorsJsPath);

  if (file_exists($managedTipsFile)) {
    $decodedTips = json_decode((string)file_get_contents($managedTipsFile), true);
    if (is_array($decodedTips) && !empty($decodedTips)) {
      $managedTips = $decodedTips;
    }
  }

  $smtmDefaultTips = loadSmtmTipsFromJs(__DIR__ . '/../js/show-me-tell-me.js');
  $existingTipIds  = array_column($managedTips, 'id');
  foreach ($smtmDefaultTips as $smtmTip) {
    if (!in_array($smtmTip['id'], $existingTipIds, true)) {
      $managedTips[] = $smtmTip;
    }
  }

  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = (string)$_POST['action'];

    // --- INSTRUCTOR ACTIONS ---
    if ($action === 'toggle_instructor') {
      $activeTab = 'instructors';
      $targetId  = (string)($_POST['instructor_id'] ?? '');
      foreach ($instructorsList as &$inst) {
        if ($inst['id'] === $targetId) {
          $inst['active'] = !$inst['active'];
          if (!$inst['active']) {
            $inst['showInMobileBar'] = false;
            $bauChecklist = [
              "Instructor <strong>{$inst['fullName']}</strong> marked <strong>Inactive</strong> (historical stats preserved).",
              "Remove <code>'{$inst['id']}'</code> from <code>\$INSTRUCTOR_ROUTES</code> in <code>send-message.php</code>.",
              "Remove <code>{$inst['profileUrl']}</code> from <code>sitemap.xml</code> and add <code>Redirect 301 /{$inst['profileUrl']} /index.html</code> in <code>.htaccess</code>.",
            ];
          } else {
            $bauChecklist = [
              "Instructor <strong>{$inst['fullName']}</strong> re-activated across site navigation & booking dropdowns.",
              "Verify their entry in <code>send-message.php</code> and <code>sitemap.xml</code> is active.",
            ];
          }
          break;
        }
      }
      unset($inst);

      if (saveInstructorsToJs($instructorsJsPath, $instructorsList)) {
        $statusMessage = 'Updated instructor active status in js/instructors.js.';
      } else {
        $errorMessage = 'Could not write to js/instructors.js — check file permissions.';
      }
    } elseif ($action === 'save_instructor') {
      $activeTab = 'instructors';
      $rawId     = strtolower(trim((string)($_POST['id'] ?? '')));
      $id        = preg_replace('/[^a-z0-9_-]/', '', $rawId);
      $name      = trim((string)($_POST['name'] ?? ''));
      $fullName  = trim((string)($_POST['fullName'] ?? ''));
      $skills    = array_values(array_intersect(['manual', 'automatic', 'adi'], (array)($_POST['skills'] ?? [])));
      $roleLabel = trim((string)($_POST['roleLabel'] ?? ''));
      $shortTag  = trim((string)($_POST['shortTag'] ?? ''));
      $car       = trim((string)($_POST['car'] ?? ''));
      $phoneRaw  = trim((string)($_POST['phoneDisplay'] ?? ''));
      $phoneNorm = normaliseUkPhone($phoneRaw);
      $profile   = trim((string)($_POST['profileUrl'] ?? '')) ?: ($id . '.html');
      $waText    = trim((string)($_POST['defaultWhatsAppText'] ?? ''));
      $active    = !empty($_POST['active']);
      $showMob   = $active && !empty($_POST['showInMobileBar']);
      $mobStyle  = in_array($_POST['mobileBarStyle'] ?? '', ['mqb-ian', 'mqb-martin'], true)
        ? $_POST['mobileBarStyle']
        : 'mqb-sage';

      if ($id === '' || $name === '' || empty($skills)) {
        $errorMessage = 'Instructor ID, First Name, and at least one Skill are required.';
      } else {
        if ($fullName === '') $fullName = $name;
        if ($waText === '') {
          $waText = "Hi {$name}, I'd like to enquire about driving lessons.";
        }

        $isNew = true;
        foreach ($instructorsList as &$inst) {
          if ($inst['id'] === $id) {
            $isNew                       = false;
            $inst['name']                = $name;
            $inst['fullName']            = $fullName;
            $inst['active']              = $active;
            $inst['skills']              = $skills;
            $inst['roleLabel']           = $roleLabel;
            $inst['shortTag']            = $shortTag;
            $inst['car']                 = $car;
            $inst['phoneDisplay']        = $phoneNorm['display'];
            $inst['phoneIntl']           = $phoneNorm['intl'];
            $inst['profileUrl']          = $profile;
            $inst['defaultWhatsAppText'] = $waText;
            $inst['showInMobileBar']     = $showMob;
            $inst['mobileBarStyle']      = $mobStyle;
            break;
          }
        }
        unset($inst);

        if ($isNew) {
          $instructorsList[] = [
            'id'                  => $id,
            'name'                => $name,
            'fullName'            => $fullName,
            'active'              => $active,
            'skills'              => $skills,
            'roleLabel'           => $roleLabel,
            'shortTag'            => $shortTag,
            'car'                 => $car,
            'phoneDisplay'        => $phoneNorm['display'],
            'phoneIntl'           => $phoneNorm['intl'],
            'profileUrl'          => $profile,
            'defaultWhatsAppText' => $waText,
            'showInMobileBar'     => $showMob,
            'mobileBarStyle'      => $mobStyle,
          ];

          $bauChecklist = [
            "<strong>Joiner Checklist for {$fullName}:</strong>",
            "Duplicate <code>martin.html</code> &rarr; <code>{$profile}</code> and update bio, vehicle, canonical URL, and meta tags.",
            "Save a <code>4:5</code> portrait headshot (<code>800 × 1000 px</code>, &lt;150 KB) as <code>images/{$id}.webp</code>.",
            "Add <code>'{$id}'</code> and email routing to <code>\$INSTRUCTOR_ROUTES</code> in <code>send-message.php</code>.",
            "Add <code>https://www.peeblesdrivingschool.co.uk/{$profile}</code> to <code>sitemap.xml</code>.",
          ];
        }

        if (saveInstructorsToJs($instructorsJsPath, $instructorsList)) {
          $statusMessage = ($isNew ? "Added new instructor \"{$fullName}\"" : "Updated instructor \"{$fullName}\"") . ' in js/instructors.js.';
        } else {
          $errorMessage = 'Could not write to js/instructors.js — check file permissions.';
        }
      }
    }

    // --- TIP ACTIONS ---
    if ($action === 'toggle_tip') {
      $activeTab = 'tips';
      $targetId  = (string)($_POST['tip_id'] ?? '');
      foreach ($managedTips as &$item) {
        if (($item['id'] ?? '') === $targetId) {
          $item['active'] = empty($item['active']);
          break;
        }
      }
      unset($item);
      file_put_contents($managedTipsFile, json_encode($managedTips, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
      $statusMessage = 'Tip rotation status updated in api/managed-tips.json.';
    } elseif ($action === 'pause_all_tips' || $action === 'resume_all_tips') {
      $activeTab     = 'tips';
      $newState      = ($action === 'resume_all_tips');
      $filterScope   = in_array($_POST['filter_scope'] ?? '', ['all', 'page', 'test-day', 'show-me-tell-me'], true)
        ? $_POST['filter_scope']
        : 'all';
      $filterStatus  = in_array($_POST['filter_status'] ?? '', ['all', 'active', 'paused'], true)
        ? $_POST['filter_status']
        : 'all';

      $affectedCount = 0;
      foreach ($managedTips as &$item) {
        $itemScope  = (string)($item['scope'] ?? 'page');
        $itemStatus = !empty($item['active']) ? 'active' : 'paused';

        $matchesScope  = ($filterScope === 'all') || ($itemScope === $filterScope);
        $matchesStatus = ($filterStatus === 'all') || ($itemStatus === $filterStatus);

        if ($matchesScope && $matchesStatus) {
          $item['active'] = $newState;
          $affectedCount++;
        }
      }
      unset($item);
      file_put_contents($managedTipsFile, json_encode($managedTips, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);

      $verb = $newState ? 'resumed (Active)' : 'paused';
      $scopeLabel = ($filterScope === 'all' && $filterStatus === 'all')
        ? 'All tips'
        : "{$affectedCount} filtered tip(s)";
      $statusMessage = "{$scopeLabel} in api/managed-tips.json have been {$verb}.";
    } elseif ($action === 'save_tip') {
      $activeTab = 'tips';
      $tipId     = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string)($_POST['tip_id'] ?? ''));
      $scope     = in_array($_POST['scope'] ?? '', ['page', 'test-day', 'show-me-tell-me'], true) ? $_POST['scope'] : 'page';
      $target    = trim((string)($_POST['target'] ?? ''));
      $title     = trim((string)($_POST['title'] ?? ''));
      $body      = trim((string)($_POST['body'] ?? ''));
      $active    = !empty($_POST['active']);

      $validPages = [
        'index.html',
        'services.html',
        'ian.html',
        'martin.html',
        'instructor-training.html',
        'show-me-tell-me.html',
        'test-readiness.html',
        'test-routes.html',
        'resources.html',
        'reviews.html',
        'contact-us.html',
      ];
      $validSmtmIds = array_map(fn($t) => $t['id'], loadSmtmTipsFromJs(__DIR__ . '/../js/show-me-tell-me.js'));

      $isTargetValid = false;
      if ($scope === 'page') {
        $isTargetValid = in_array($target, $validPages, true);
      } elseif ($scope === 'show-me-tell-me') {
        $isTargetValid = in_array($target, $validSmtmIds, true);
      } elseif ($scope === 'test-day') {
        $isTargetValid = (bool)preg_match('/^(Stage\s+[1-6]|\d+\.\d+)$/i', $target);
      }

      if ($title === '' || $body === '') {
        $errorMessage = 'Tip Title and Tip Body cannot be blank.';
      } elseif (!$isTargetValid) {
        $errorMessage = "Invalid target \"{$target}\" for placement type \"{$scope}\". Please pick a valid option from the dropdown.";
      } else {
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
        $statusMessage = 'Saved tip "' . $title . '" (' . $tipId . ') to api/managed-tips.json.';
      }
    } elseif ($action === 'toggle_offer') {
      $activeTab = 'offers';
      $offerId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['offer_id'] ?? ''));
      foreach ($managedOffers as &$off) {
        if (($off['id'] ?? '') === $offerId) {
          $off['active'] = empty($off['active']);
          break;
        }
      }
      unset($off);
      file_put_contents(
        $offersJsonFile,
        json_encode($managedOffers, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL,
        LOCK_EX
      );
      $statusMessage = 'Updated offer visibility in api/offers.json.';
    } elseif ($action === 'save_offer') {
      $activeTab = 'offers';
      $rawId = strtolower(trim((string)($_POST['offer_id'] ?? '')));
      $offerId = preg_replace('/[^a-z0-9_-]/', '', $rawId);
      $name = trim((string)($_POST['name'] ?? ''));
      $offerPrice = trim((string)($_POST['offerPrice'] ?? ''));
      $badge = trim((string)($_POST['badge'] ?? ''));
      $headline = trim((string)($_POST['headline'] ?? ''));
      $text = trim((string)($_POST['text'] ?? ''));
      $moreText = trim(str_replace("\r\n", "\n", (string)($_POST['moreText'] ?? '')));
      $startDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['startDate'] ?? '')) ? $_POST['startDate'] : '';
      $expiryDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['expiryDate'] ?? '')) ? $_POST['expiryDate'] : '';
      $rulesLabel = trim((string)($_POST['rulesLabel'] ?? '')) ?: 'Offer Terms & Rules';
      $active = !empty($_POST['active']);

      $rulesLines = array_values(array_filter(
        array_map('trim', explode("\n", str_replace("\r\n", "\n", (string)($_POST['rules'] ?? '')))),
        fn($line) => $line !== ''
      ));

      $buttons = [];
      if (!empty($_POST['btn_ian_enabled'])) {
        $buttons[] = [
          'label'      => trim((string)($_POST['btn_ian_label'] ?? '')) ?: 'Claim Offer (Manual Lessons)',
          'instructor' => 'ian',
          'style'      => 'sage',
        ];
      }
      if (!empty($_POST['btn_martin_enabled'])) {
        $buttons[] = [
          'label'      => trim((string)($_POST['btn_martin_label'] ?? '')) ?: 'Claim Offer (Automatic Lessons)',
          'instructor' => 'martin',
          'style'      => 'sage',
        ];
      }

      if ($offerId === '' || $name === '' || $headline === '') {
        $errorMessage = 'Offer ID, Offer Name, and Main Headline are required.';
      } else {
        $offerRecord = [
          'active'     => $active,
          'startDate'  => $startDate,
          'expiryDate' => $expiryDate,
          'id'         => $offerId,
          'name'       => $name,
          'offerPrice' => $offerPrice,
          'badge'      => $badge !== '' ? $badge : $name,
          'headline'   => $headline,
          'text'       => $text,
          'moreText'   => $moreText,
          'buttons'    => $buttons,
          'rulesLabel' => $rulesLabel,
          'rules'      => $rulesLines,
        ];

        $found = false;
        foreach ($managedOffers as &$existing) {
          if (($existing['id'] ?? '') === $offerId) {
            $existing = $offerRecord;
            $found = true;
            break;
          }
        }
        unset($existing);
        if (!$found) {
          array_unshift($managedOffers, $offerRecord);
        }

        if (file_put_contents(
          $offersJsonFile,
          json_encode($managedOffers, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL,
          LOCK_EX
        ) !== false) {
          $statusMessage = "Saved special offer '{$name}' to api/offers.json.";
        } else {
          $errorMessage = 'Could not write to api/offers.json — check folder/file permissions.';
        }
      }
    }
  }

  // --- ANALYTICS DATA ---
  $offerCatalog = loadOffersMetadata(__DIR__ . '/../js/offers.js');
  $metricsFile  = __DIR__ . '/offer-metrics.json';
  $siteFile     = __DIR__ . '/site-metrics.json';
  $metrics      = file_exists($metricsFile) ? (json_decode((string)file_get_contents($metricsFile), true) ?: []) : [];
  $siteMetrics  = file_exists($siteFile) ? (json_decode((string)file_get_contents($siteFile), true) ?: []) : [];
  $todayStr     = gmdate('Y-m-d');
  $isDummyOffers = empty($metrics);
  $isDummySite   = empty($siteMetrics);

  if ($isDummySite) {
    $siteMetrics = [
      'totals' => ['whatsapp' => 19, 'phone' => 8, 'form_submit' => 11],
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
          '1.1'        => ['page' => 'test-day.html', 'opens' => 6, 'good' => 4, 'neutral' => 2, 'bad' => 0],
          '4.1'        => ['page' => 'test-day.html', 'opens' => 5, 'good' => 4, 'neutral' => 1, 'bad' => 0],
          'page-index' => ['page' => 'index.html',    'opens' => 3, 'good' => 1, 'neutral' => 2, 'bad' => 0],
        ],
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
  <title>BAU Admin &amp; Conversion Stats | Peebles Driving School</title>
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
      --whatsapp: #1F8B4C;
      --amber-bg: #FFF7E6;
      --amber-border: #E5A93C;
      --text: #2C2623;
      --muted: #665D57;
      --border: #E4DFD5;
    }

    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      padding: 1.5rem 1rem 3.5rem;
      font-family: "Nunito", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: var(--bg);
      color: var(--text);
      line-height: 1.5;
    }

    button,
    input,
    select,
    textarea {
      font-family: inherit;
    }

    .wrap {
      max-width: 1040px;
      margin: 0 auto;
    }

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

    .brand-group {
      display: flex;
      align-items: center;
      gap: 0.85rem;
    }

    .brand-logo {
      height: 46px;
      width: auto;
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

    h1 {
      margin: 0;
      font-size: 1.38rem;
      color: var(--brown);
      line-height: 1.2;
    }

    .topbar-actions {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.55rem;
    }

    /* Primary Workspace Switcher */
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
      border: 1px solid transparent;
      border-radius: 7px;
      text-decoration: none;
      transition: background-color 0.16s ease, color 0.16s ease;
    }

    .hub-tab:hover {
      background: var(--tint);
    }

    .hub-tab.is-active {
      background: var(--brown);
      color: #FFFFFF;
    }

    .hub-badge {
      padding: 0.06rem 0.48rem;
      border-radius: 999px;
      font-size: 0.75rem;
      font-weight: 800;
      background: rgba(90, 114, 90, 0.18);
      color: var(--sage-dark);
    }

    .hub-tab.is-active .hub-badge {
      background: rgba(255, 255, 255, 0.22);
      color: #FFFFFF;
    }

    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.35rem;
      padding: 0.48rem 0.92rem;
      font-size: 0.86rem;
      font-weight: 700;
      color: #fff;
      background: var(--sage);
      border: 1.5px solid var(--sage);
      border-radius: 7px;
      text-decoration: none;
      cursor: pointer;
    }

    .btn:hover {
      background: var(--sage-dark);
      border-color: var(--sage-dark);
    }

    .btn-outline {
      background: var(--surface);
      color: var(--brown);
      border-color: var(--border);
    }

    .btn-outline:hover {
      background: var(--tint);
      border-color: var(--brown);
    }

    .btn-sm {
      padding: 0.32rem 0.68rem;
      font-size: 0.8rem;
    }

    .card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-top: 4px solid var(--sage);
      border-radius: 10px;
      padding: 1.25rem 1.35rem;
      margin-bottom: 1.25rem;
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
    }

    .card.is-terracotta {
      border-top-color: var(--terracotta);
    }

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

    .notice ul {
      margin: 0.45rem 0 0 1.2rem;
      padding: 0;
      font-weight: 600;
      font-size: 0.9rem;
    }

    .kpis {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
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
      font-size: 1.55rem;
      font-weight: 800;
      color: var(--brown);
      margin-top: 0.15rem;
    }

    .kpi-sub {
      font-size: 0.78rem;
      color: var(--muted);
      margin-top: 0.2rem;
    }

    .form-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 0.85rem;
    }

    @media (min-width: 720px) {
      .form-grid-2 {
        grid-template-columns: repeat(2, 1fr);
      }

      .form-grid-3 {
        grid-template-columns: repeat(3, 1fr);
      }
    }

    label {
      display: block;
      font-size: 0.82rem;
      font-weight: 800;
      color: var(--brown);
      margin-bottom: 0.28rem;
    }

    input[type="text"],
    input[type="password"],
    select,
    textarea {
      width: 100%;
      padding: 0.55rem 0.75rem;
      font-size: 0.92rem;
      border: 1.5px solid var(--border);
      border-radius: 6px;
      background: var(--bg);
    }

    textarea {
      min-height: 82px;
      resize: vertical;
    }

    .skill-pills {
      display: flex;
      flex-wrap: wrap;
      gap: 0.65rem;
      padding-top: 0.2rem;
    }

    .skill-check {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      padding: 0.35rem 0.7rem;
      background: var(--bg);
      border: 1.5px solid var(--border);
      border-radius: 999px;
      font-size: 0.85rem;
      font-weight: 700;
      cursor: pointer;
    }

    table {
      width: 100%;
      border-collapse: collapse;
      font-size: 0.9rem;
    }

    th,
    td {
      text-align: left;
      padding: 0.55rem 0.6rem;
      border-bottom: 1px solid var(--border);
      vertical-align: top;
    }

    th {
      font-size: 0.76rem;
      text-transform: uppercase;
      color: var(--muted);
    }

    .badge-on {
      background: var(--sage-light);
      color: var(--sage-dark);
      padding: 0.16rem 0.55rem;
      border-radius: 999px;
      font-size: 0.75rem;
      font-weight: 800;
    }

    .badge-off {
      background: #EFECE9;
      color: var(--muted);
      padding: 0.16rem 0.55rem;
      border-radius: 999px;
      font-size: 0.75rem;
      font-weight: 800;
    }

    .tag-skill {
      display: inline-block;
      background: var(--tint);
      border: 1px solid var(--border);
      border-radius: 999px;
      padding: 0.1rem 0.5rem;
      font-size: 0.76rem;
      font-weight: 700;
      margin-right: 0.25rem;
    }

    .muted {
      color: var(--muted);
      font-size: 0.88rem;
    }

    /* infotip styles */
    .info-tip {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 16px;
      height: 16px;
      margin-left: 0.3rem;
      border-radius: 50%;
      background: var(--tint);
      border: 1px solid var(--brown);
      color: var(--brown);
      font-size: 0.72rem;
      font-weight: 800;
      line-height: 1;
      cursor: help;
      position: relative;
      vertical-align: middle;
    }

    .info-tip:hover::after,
    .info-tip:focus::after {
      content: attr(data-tip);
      position: absolute;
      bottom: calc(100% + 7px);
      left: 50%;
      transform: translateX(-50%);
      width: max-content;
      max-width: 270px;
      padding: 0.5rem 0.65rem;
      background: var(--brown-dark);
      color: #FFFFFF;
      font-size: 0.78rem;
      font-weight: 600;
      line-height: 1.35;
      border-radius: 6px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.18);
      z-index: 50;
      white-space: normal;
      pointer-events: none;
    }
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
            <h1>BAU Admin &amp; Stats</h1>
          </div>
        </div>
        <?php if ($loginError): ?><p style="color: var(--terracotta); font-weight: 700;"><?= htmlspecialchars($loginError) ?></p><?php endif; ?>
        <form method="post">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" required autofocus>
          <button type="submit" class="btn" style="width: 100%; margin-top: 0.9rem;">Sign In</button>
        </form>
      </div>
    <?php else: ?>
      <?php
      $activeInstCount = count(array_filter($instructorsList, fn($i) => !empty($i['active'])));
      $activeTipsCount = count(array_filter($managedTips, fn($t) => !empty($t['active'])));
      $waTotal         = (int)($siteMetrics['totals']['whatsapp'] ?? 0);
      $phoneTotal      = (int)($siteMetrics['totals']['phone'] ?? 0);
      $formTotal       = (int)($siteMetrics['totals']['form_submit'] ?? 0);
      $allLeads        = $waTotal + $phoneTotal + $formTotal;
      ?>
      <div class="topbar">
        <div class="brand-group">
          <?php if ($hasLogo): ?><img src="<?= htmlspecialchars($LOGO_PATH) ?>" alt="Peebles Driving School" class="brand-logo"><?php endif; ?>
          <div>
            <span class="brand-sub">Peebles Driving School &bull; Site Management</span>
            <h1>BAU Admin &amp; Conversion Hub</h1>
          </div>
        </div>
        <div class="topbar-actions">
          <a href="../index.html" target="_blank" class="btn btn-outline">View Live Site &nearr;</a>
          <a href="admin.php?logout=1" class="btn btn-outline">Log Out</a>
        </div>
      </div>

      <nav class="hub-tabs" aria-label="Admin Workspaces">
        <a href="admin.php?tab=analytics" class="hub-tab <?= $activeTab === 'analytics' ? 'is-active' : '' ?>">
          1. Analytics &amp; Funnels <span class="hub-badge"><?= $allLeads ?></span>
        </a>
        <a href="admin.php?tab=instructors" class="hub-tab <?= $activeTab === 'instructors' ? 'is-active' : '' ?>">
          2. Instructors (Joiner / Leaver / Skills) <span class="hub-badge"><?= $activeInstCount ?> active</span>
        </a>
        <a href="admin.php?tab=tips" class="hub-tab <?= $activeTab === 'tips' ? 'is-active' : '' ?>">
          3. Instructor Tips Rotation <span class="hub-badge"><?= $activeTipsCount ?> active</span>
        </a>
        <a href="pricing-areas-admin.php" class="hub-tab">
          4. Pricing &amp; Areas
        </a>
        <a href="admin.php?tab=offers" class="hub-tab <?= $activeTab === 'offers' ? 'is-active' : '' ?>">
          5. Special Offers
        </a>

      </nav>

      <?php if ($statusMessage !== ''): ?>
        <div class="notice">
          <?= htmlspecialchars($statusMessage) ?>
          <?php if (!empty($bauChecklist)): ?>
            <ul>
              <?php foreach ($bauChecklist as $step): ?>
                <li><?= $step ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($errorMessage !== ''): ?>
        <div class="notice notice-warn"><?= htmlspecialchars($errorMessage) ?></div>
      <?php endif; ?>

      <?php if ($activeTab === 'analytics'): ?>
        <!-- ================================================================
             TAB 1: ANALYTICS & FUNNELS (Full stats.php view)
             ================================================================ -->
        <?php if ($isDummyOffers || $isDummySite): ?>
          <div class="notice notice-warn">
            <strong>Preview Mode (Sample Data):</strong> Real visitor interactions replace sample figures automatically as visitors expand offers, use checklists, vote on tips, or contact an instructor.
          </div>
        <?php endif; ?>

        <div class="card is-terracotta">
          <h2 style="margin: 0 0 0.85rem; font-size: 1.1rem; color: var(--brown);">Site-Wide Lead Overview (All Time)</h2>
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

        <div class="card">
          <h2 style="margin: 0 0 0.75rem; font-size: 1.1rem; color: var(--brown);">Leads by Instructor</h2>
          <table>
            <thead>
              <tr>
                <th>Instructor</th>
                <th>Status</th>
                <th>WhatsApp</th>
                <th>Phone</th>
                <th>Form</th>
                <th>Total</th>
              </tr>
            </thead>
            <tbody>
              <?php
              $instLeads = $siteMetrics['by_instructor'] ?? [];
              foreach ($instructorsList as $inst):
                $k = $inst['id'];
                $row = $instLeads[$k] ?? ['whatsapp' => 0, 'phone' => 0, 'form_submit' => 0];
                $w = (int)($row['whatsapp'] ?? 0);
                $p = (int)($row['phone'] ?? 0);
                $f = (int)($row['form_submit'] ?? 0);
              ?>
                <tr>
                  <td><strong><?= htmlspecialchars($inst['fullName']) ?></strong> <span class="muted">(<?= htmlspecialchars($inst['roleLabel']) ?>)</span></td>
                  <td><?= !empty($inst['active']) ? '<span class="badge-on">Active</span>' : '<span class="badge-off">Inactive</span>' ?></td>
                  <td><?= $w ?></td>
                  <td><?= $p ?></td>
                  <td><?= $f ?></td>
                  <td><strong><?= $w + $p + $f ?></strong></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <p class="muted" style="margin: 0.85rem 0 0;">
            Need full offer daily breakdowns or funnel charts? <a href="stats.php">Open full standalone report &rarr;</a>
          </p>
        </div>

        <?php
        $calStats = $siteMetrics['calendly_booking'] ?? [
          'total' => 0,
          'by_duration' => ['60' => 0, '90' => 0, '120' => 0, '180' => 0],
        ];
        $calTotal = (int)($calStats['total'] ?? 0);
        $calDurs  = $calStats['by_duration'] ?? [];
        ?>
        <div class="card">
          <h2 style="margin: 0 0 0.85rem; font-size: 1.1rem; color: var(--brown);">Online Booking Clicks by Lesson Duration (Martin &mdash; Calendly)</h2>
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

      <?php elseif ($activeTab === 'instructors'): ?>
        <!-- ================================================================
             TAB 2: INSTRUCTORS MANAGER (Writes directly to js/instructors.js)
             ================================================================ -->
        <div class="card">
          <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 0.5rem; margin-bottom: 0.85rem;">
            <h2 style="margin: 0; font-size: 1.1rem; color: var(--brown);">Current Instructor Roster (<code>js/instructors.js</code>)</h2>
            <span class="muted">A backup copy is saved to <code>api/instructors.backup.js</code> before every update.</span>
          </div>

          <table>
            <thead>
              <tr>
                <th>Instructor</th>
                <th>Skills &amp; Car</th>
                <th>Contact &amp; Page</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($instructorsList as $inst): ?>
                <tr>
                  <td>
                    <strong><?= htmlspecialchars($inst['fullName']) ?></strong><br>
                    <code>id: <?= htmlspecialchars($inst['id']) ?></code>
                  </td>
                  <td>
                    <?php foreach ($inst['skills'] as $sk): ?>
                      <span class="tag-skill"><?= htmlspecialchars(strtoupper($sk)) ?></span>
                    <?php endforeach; ?>
                    <div class="muted" style="margin-top: 0.25rem;"><?= htmlspecialchars($inst['roleLabel']) ?> &bull; <?= htmlspecialchars($inst['car']) ?></div>
                  </td>
                  <td>
                    <div><?= htmlspecialchars($inst['phoneDisplay']) ?></div>
                    <code><?= htmlspecialchars($inst['profileUrl']) ?></code>
                    <?php if (!empty($inst['showInMobileBar'])): ?>
                      <div class="muted">Shown in mobile bar</div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if (!empty($inst['active'])): ?>
                      <span class="badge-on">Active</span>
                    <?php else: ?>
                      <span class="badge-off">Inactive (Leaver)</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div style="display: flex; flex-wrap: wrap; gap: 0.4rem;">
                      <button type="button"
                        class="btn btn-outline btn-sm js-edit-instructor"
                        data-instructor="<?= htmlspecialchars(json_encode($inst), ENT_QUOTES, 'UTF-8') ?>">
                        Edit
                      </button>
                      <form method="post" style="margin: 0;">
                        <input type="hidden" name="action" value="toggle_instructor">
                        <input type="hidden" name="instructor_id" value="<?= htmlspecialchars($inst['id']) ?>">
                        <button type="submit" class="btn btn-outline btn-sm">
                          <?= !empty($inst['active']) ? 'Mark Leaver' : 'Re-Activate' ?>
                        </button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="card is-terracotta" id="instructorFormCard">
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.85rem;">
            <h2 style="margin: 0; font-size: 1.1rem; color: var(--brown);" id="instFormHeading">Add New Instructor (Joiner) or Edit Existing</h2>
            <button type="button" class="btn btn-outline btn-sm" id="resetInstFormBtn">Clear / New Joiner</button>
          </div>

          <form method="post" class="form-grid" id="instructorForm">
            <input type="hidden" name="action" value="save_instructor">

            <div class="form-grid form-grid-3">
              <div>
                <label for="inst_id">Unique ID (lowercase, no spaces) *</label>
                <input type="text" id="inst_id" name="id" required placeholder="e.g. sarah">
              </div>
              <div>
                <label for="inst_name">First Name (Menus &amp; Buttons) *</label>
                <input type="text" id="inst_name" name="name" required placeholder="e.g. Sarah">
              </div>
              <div>
                <label for="inst_fullName">Full Name (Profiles &amp; Stats) *</label>
                <input type="text" id="inst_fullName" name="fullName" required placeholder="e.g. Sarah Jenkins">
              </div>
            </div>

            <div class="form-grid form-grid-2">
              <div>
                <label>Teaching Skills (Select at least one) *</label>
                <div class="skill-pills">
                  <label class="skill-check"><input type="checkbox" name="skills[]" value="manual" checked> Manual</label>
                  <label class="skill-check"><input type="checkbox" name="skills[]" value="automatic"> Automatic</label>
                  <label class="skill-check"><input type="checkbox" name="skills[]" value="adi"> ADI Training</label>
                </div>
              </div>
              <div>
                <label for="inst_car">Training Vehicle</label>
                <input type="text" id="inst_car" name="car" placeholder="e.g. Ford Fiesta (Manual)">
              </div>
            </div>

            <div class="form-grid form-grid-2">
              <div>
                <label for="inst_roleLabel">Role Label (Dropdowns &amp; Contact Page)</label>
                <input type="text" id="inst_roleLabel" name="roleLabel" placeholder="e.g. Manual Tuition">
              </div>
              <div>
                <label for="inst_shortTag">Short Tag (Mobile Bar Subtitle)</label>
                <input type="text" id="inst_shortTag" name="shortTag" placeholder="e.g. Manual">
              </div>
            </div>

            <div class="form-grid form-grid-3">
              <div>
                <label for="inst_phoneDisplay">UK Mobile Display *</label>
                <input type="text" id="inst_phoneDisplay" name="phoneDisplay" required placeholder="e.g. 07700 900 123">
              </div>
              <div>
                <label for="inst_profileUrl">Profile Page Filename</label>
                <input type="text" id="inst_profileUrl" name="profileUrl" placeholder="e.g. sarah.html">
              </div>
              <div>
                <label for="inst_mobileBarStyle">Mobile Quick-Bar Colour</label>
                <select id="inst_mobileBarStyle" name="mobileBarStyle">
                  <option value="mqb-ian">Earth Brown (mqb-ian)</option>
                  <option value="mqb-martin">Tweed Sage (mqb-martin)</option>
                </select>
              </div>
            </div>

            <div>
              <label for="inst_waText">Default Pre-Filled WhatsApp Message</label>
              <input type="text" id="inst_waText" name="defaultWhatsAppText" placeholder="Hi Sarah, I'd like to enquire about manual driving lessons.">
            </div>

            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding-top: 0.35rem;">
              <div style="display: flex; flex-wrap: wrap; gap: 1.25rem;">
                <label style="display: inline-flex; align-items: center; gap: 0.45rem; margin: 0; cursor: pointer;">
                  <input type="checkbox" id="inst_active" name="active" value="1" checked> Active on website
                </label>
                <label style="display: inline-flex; align-items: center; gap: 0.45rem; margin: 0; cursor: pointer;">
                  <input type="checkbox" id="inst_showInMobileBar" name="showInMobileBar" value="1"> Show button in mobile quick-bar
                </label>
              </div>
              <button type="submit" class="btn">Save Instructor to js/instructors.js</button>
            </div>
          </form>
        </div>

        <script>
          (function() {
            const form = document.getElementById('instructorForm');
            const heading = document.getElementById('instFormHeading');
            const resetBtn = document.getElementById('resetInstFormBtn');

            function fillInstructorForm(inst) {
              document.getElementById('inst_id').value = inst.id || '';
              document.getElementById('inst_name').value = inst.name || '';
              document.getElementById('inst_fullName').value = inst.fullName || '';
              document.getElementById('inst_car').value = inst.car || '';
              document.getElementById('inst_roleLabel').value = inst.roleLabel || '';
              document.getElementById('inst_shortTag').value = inst.shortTag || '';
              document.getElementById('inst_phoneDisplay').value = inst.phoneDisplay || '';
              document.getElementById('inst_profileUrl').value = inst.profileUrl || '';
              document.getElementById('inst_mobileBarStyle').value = inst.mobileBarStyle || 'mqb-ian';
              document.getElementById('inst_waText').value = inst.defaultWhatsAppText || '';
              document.getElementById('inst_active').checked = Boolean(inst.active);
              document.getElementById('inst_showInMobileBar').checked = Boolean(inst.showInMobileBar);

              const skills = Array.isArray(inst.skills) ? inst.skills : [];
              form.querySelectorAll('input[name="skills[]"]').forEach(function(cb) {
                cb.checked = skills.includes(cb.value);
              });

              heading.textContent = 'Editing Instructor: ' + (inst.fullName || inst.name);
              document.getElementById('instructorFormCard').scrollIntoView({
                behavior: 'smooth'
              });
            }

            document.querySelectorAll('.js-edit-instructor').forEach(function(btn) {
              btn.addEventListener('click', function() {
                const raw = btn.getAttribute('data-instructor');
                if (raw) fillInstructorForm(JSON.parse(raw));
              });
            });

            if (resetBtn) {
              resetBtn.addEventListener('click', function() {
                form.reset();
                heading.textContent = 'Add New Instructor (Joiner) or Edit Existing';
              });
            }
          })();
        </script>

      <?php elseif ($activeTab === 'tips'): ?>
        <?php
        $smtmCatalog = loadSmtmTipsFromJs(__DIR__ . '/../js/show-me-tell-me.js');
        $pageTargets = [
          'index.html'               => 'index.html (Home Page)',
          'services.html'            => 'services.html (Lessons & Services)',
          'ian.html'                 => 'ian.html (Ian Profile)',
          'martin.html'              => 'martin.html (Martin Profile)',
          'instructor-training.html' => 'instructor-training.html (ADI Training)',
          'show-me-tell-me.html'     => 'show-me-tell-me.html (Page Footer Tip)',
          'test-readiness.html'      => 'test-readiness.html (Readiness Checklist)',
          'test-routes.html'         => 'test-routes.html (Test Route Guidance)',
          'resources.html'           => 'resources.html (Useful Links & Guides)',
          'reviews.html'             => 'reviews.html (Pupil Reviews)',
          'contact-us.html'          => 'contact-us.html (Contact Us)',
        ];
        $testDayTargets = [
          '1.1'     => '1.1 — Warm-Up & Arrival (Stage 1)',
          '2.1'     => '2.1 — Eyesight & Tell Me Check (Stage 2)',
          '3.1'     => '3.1 — General Drive & Junctions (Stage 3)',
          '4.1'     => '4.1 — Reversing Manoeuvres (Stage 4)',
          '5.1'     => '5.1 — Independent Driving (Stage 5)',
          '6.1'     => '6.1 — Debrief & Result (Stage 6)',
          'Stage 1' => 'Stage 1 (General)',
          'Stage 2' => 'Stage 2 (General)',
          'Stage 3' => 'Stage 3 (General)',
          'Stage 4' => 'Stage 4 (General)',
          'Stage 5' => 'Stage 5 (General)',
          'Stage 6' => 'Stage 6 (General)',
        ];
        $smtmTargets = [];
        foreach ($smtmCatalog as $sq) {
          $cleanBody = preg_replace('/\s+/', ' ', trim($sq['body']));
          $shortBody = preg_match('/^(.{1,52})\b/u', $cleanBody, $m) && strlen($cleanBody) > 55
            ? $m[1] . '...'
            : $cleanBody;
          $smtmTargets[$sq['id']] = strtoupper($sq['id']) . ' (' . $sq['target'] . ') — ' . $shortBody;
        }
        $targetOptionsJson = json_encode([
          'page'            => $pageTargets,
          'test-day'        => $testDayTargets,
          'show-me-tell-me' => $smtmTargets,
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
        ?>

        <div class="card is-terracotta">
          <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 0.5rem; margin-bottom: 0.75rem;">
            <h2 style="margin: 0; font-size: 1.1rem; color: var(--brown);" id="tipFormHeading">Add New Tip Variant</h2>
            <button type="button" class="btn btn-outline btn-sm" id="generateTipIdBtn">+ Generate New Tip ID</button>
          </div>

          <form method="post" class="form-grid" id="tipForm">
            <input type="hidden" name="action" value="save_tip">
            <div class="form-grid form-grid-3">
              <div>
                <label for="tip_scope">
                  Placement Type *
                  <?= infoTip('Choose where this tip appears: the bottom of a standard page, inside a Test Day stage, or inside a specific Show Me, Tell Me question card.') ?>
                </label>
                <select id="tip_scope" name="scope" required>
                  <option value="page">Site-Wide Page Tip</option>
                  <option value="test-day">Test Day Stage Tip</option>
                  <option value="show-me-tell-me">Show Me, Tell Me Question Tip</option>
                </select>
              </div>
              <div>
                <label for="tip_target">
                  Target Page / Question *
                  <?= infoTip('Automatically updates to valid targets for your chosen Placement Type. Adding multiple active tips to the same target rotates them randomly per visitor session.') ?>
                </label>
                <select id="tip_target" name="target" required></select>
              </div>
              <div>
                <label for="tip_id">
                  Tip ID (Protected)
                  <?= infoTip('Read-only identifier used to track opens and Helpful/Not Helpful votes separately for each variant. Click "Edit" on an existing tip below to load its ID, or click "+ Generate New Tip ID" to create a fresh variant.') ?>
                </label>
                <input type="text"
                  id="tip_id"
                  name="tip_id"
                  readonly
                  placeholder="Click '+ Generate New Tip ID'"
                  style="background: var(--tint); color: var(--muted); font-family: monospace; font-weight: 700; cursor: not-allowed;">
              </div>
            </div>

            <div>
              <label for="tip_title">
                Tip Title *
                <?= infoTip('Shown in the clickable header bar of the tip panel before the learner expands it. Cannot be blank.') ?>
              </label>
              <input type="text" id="tip_title" name="title" required placeholder="Short, practical title shown in the tip header">
            </div>

            <div>
              <label for="tip_body">
                Tip Body * (supports <code>[link text](url)</code>)
                <?= infoTip('Shown when expanded. Separate paragraphs with a blank line. Add links using [Link Text](test-routes.html) or [DVSA Guide](https://www.gov.uk/...).') ?>
              </label>
              <textarea id="tip_body" name="body" required placeholder="Practical coaching tip shown when expanded. Example: Book a [mock driving test](test-routes.html) before test day."></textarea>
            </div>

            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem;">
              <label style="display: inline-flex; align-items: center; gap: 0.45rem; margin: 0; cursor: pointer;">
                <input type="checkbox" id="tip_active" name="active" value="1" checked> Active in rotation
                <?= infoTip('Paused tips stay saved here with their historical vote stats intact, but will not be shown to visitors.') ?>
              </label>
              <button type="submit" class="btn">Save Tip</button>
            </div>
          </form>
        </div>

        <div class="card">
          <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 0.75rem; margin-bottom: 0.85rem;">
            <div>
              <h2 style="margin: 0; font-size: 1.1rem; color: var(--brown);">Tip Rotation Library (<code>api/managed-tips.json</code>)</h2>
              <span class="muted" id="tipFilterCount">Showing <?= count($managedTips) ?> of <?= count($managedTips) ?> tips</span>
            </div>

            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem;">
              <form method="post" class="js-bulk-tips-form" style="margin: 0;" data-bulk-verb="Pause">
                <input type="hidden" name="action" value="pause_all_tips">
                <input type="hidden" name="filter_scope" value="all">
                <input type="hidden" name="filter_status" value="all">
                <button type="submit" class="btn btn-outline btn-sm" id="bulkPauseBtn">Pause All</button>
              </form>
              <form method="post" class="js-bulk-tips-form" style="margin: 0;" data-bulk-verb="Resume">
                <input type="hidden" name="action" value="resume_all_tips">
                <input type="hidden" name="filter_scope" value="all">
                <input type="hidden" name="filter_status" value="all">
                <button type="submit" class="btn btn-outline btn-sm" id="bulkResumeBtn">Resume All</button>
              </form>
            </div>
          </div>

          <!-- Filter Bar -->
          <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; background: var(--bg); border: 1px solid var(--border); border-radius: 8px; padding: 0.65rem 0.85rem; margin-bottom: 0.9rem;">
            <div style="min-width: 210px; flex: 1;">
              <label for="filterTipScope" style="margin-bottom: 0.2rem;">Filter by Placement</label>
              <select id="filterTipScope">
                <option value="all">All Placements</option>
                <option value="page">Site-Wide Page Tips</option>
                <option value="test-day">Test Day Stage Tips</option>
                <option value="show-me-tell-me">Show Me, Tell Me Tips</option>
              </select>
            </div>
            <div style="min-width: 180px; flex: 1;">
              <label for="filterTipStatus" style="margin-bottom: 0.2rem;">Filter by Status</label>
              <select id="filterTipStatus">
                <option value="all">All Statuses</option>
                <option value="active">Active Only</option>
                <option value="paused">Paused Only</option>
              </select>
            </div>
          </div>

          <table>
            <thead>
              <tr>
                <th>ID &amp; Target</th>
                <th>Title &amp; Summary</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody id="tipLibraryTbody">
              <?php foreach ($managedTips as $tip): ?>
                <?php
                $rowScope  = (string)($tip['scope'] ?? 'page');
                $rowStatus = !empty($tip['active']) ? 'active' : 'paused';
                ?>
                <tr class="js-tip-row"
                  data-scope="<?= htmlspecialchars($rowScope) ?>"
                  data-status="<?= $rowStatus ?>">
                  <td>
                    <code><?= htmlspecialchars((string)($tip['id'] ?? '')) ?></code><br>
                    <span class="muted"><?= htmlspecialchars($rowScope) ?> &bull; <strong><?= htmlspecialchars((string)($tip['target'] ?? '')) ?></strong></span>
                  </td>
                  <td>
                    <strong><?= htmlspecialchars((string)($tip['title'] ?? '')) ?></strong><br>
                    <span class="muted"><?= htmlspecialchars((string)($tip['body'] ?? '')) ?></span>
                  </td>
                  <td>
                    <?php if (!empty($tip['active'])): ?>
                      <span class="badge-on">Active</span>
                    <?php else: ?>
                      <span class="badge-off">Paused</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div style="display: flex; flex-wrap: wrap; gap: 0.4rem;">
                      <button type="button"
                        class="btn btn-outline btn-sm js-edit-tip"
                        data-tip="<?= htmlspecialchars(json_encode($tip), ENT_QUOTES, 'UTF-8') ?>">
                        Edit
                      </button>
                      <form method="post" style="margin: 0;">
                        <input type="hidden" name="action" value="toggle_tip">
                        <input type="hidden" name="tip_id" value="<?= htmlspecialchars((string)($tip['id'] ?? '')) ?>">
                        <button type="submit" class="btn btn-outline btn-sm">
                          <?= !empty($tip['active']) ? 'Pause' : 'Activate' ?>
                        </button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
              <tr id="noFilteredTipsRow" hidden>
                <td colspan="4" class="muted" style="text-align: center; padding: 1rem;">No tips match the selected placement and status filters.</td>
              </tr>
            </tbody>
          </table>
        </div>

        <script>
          (function() {
            const TARGET_CATALOG = <?= $targetOptionsJson ?>;
            const form = document.getElementById('tipForm');
            const heading = document.getElementById('tipFormHeading');
            const generateBtn = document.getElementById('generateTipIdBtn');
            const scopeSelect = document.getElementById('tip_scope');
            const targetSelect = document.getElementById('tip_target');
            const tipIdInput = document.getElementById('tip_id');
            const titleInput = document.getElementById('tip_title');
            const bodyInput = document.getElementById('tip_body');
            const activeCheck = document.getElementById('tip_active');

            function mintTipId() {
              const rand = Math.random().toString(16).slice(2, 10);
              return 'tip-' + rand.padEnd(8, '0');
            }

            function populateTargetOptions(scope, selectedValue) {
              const map = TARGET_CATALOG[scope] || TARGET_CATALOG['page'] || {};
              targetSelect.innerHTML = '';
              Object.entries(map).forEach(function([val, label]) {
                const opt = document.createElement('option');
                opt.value = val;
                opt.textContent = label;
                targetSelect.appendChild(opt);
              });
              if (selectedValue && Object.prototype.hasOwnProperty.call(map, selectedValue)) {
                targetSelect.value = selectedValue;
              } else if (selectedValue) {
                const customOpt = document.createElement('option');
                customOpt.value = selectedValue;
                customOpt.textContent = selectedValue + ' (Custom)';
                targetSelect.appendChild(customOpt);
                targetSelect.value = selectedValue;
              }
            }

            scopeSelect.addEventListener('change', function() {
              populateTargetOptions(scopeSelect.value, '');
            });

            // Validate placement + target and generate a fresh protected Tip ID
            if (generateBtn) {
              generateBtn.addEventListener('click', function() {
                if (!scopeSelect.value || !targetSelect.value) {
                  alert('Please select both a Placement Type and a Target Page / Question first.');
                  return;
                }
                const newId = mintTipId();
                tipIdInput.value = newId;
                titleInput.value = '';
                bodyInput.value = '';
                activeCheck.checked = true;
                heading.textContent = 'New Tip Variant (' + newId + ')';
                titleInput.focus();
              });
            }

            // Prevent whitespace-only titles/descriptions before POST
            form.addEventListener('submit', function(e) {
              if (!scopeSelect.value || !targetSelect.value) {
                e.preventDefault();
                alert('Please select both a Placement Type and a Target Page / Question.');
                return;
              }
              if (!titleInput.value.trim() || !bodyInput.value.trim()) {
                e.preventDefault();
                alert('Tip Title and Tip Body cannot be blank.');
                return;
              }
              if (!tipIdInput.value.trim()) {
                tipIdInput.value = mintTipId();
              }
            });

            // Load existing tip into locked-ID editor
            document.querySelectorAll('.js-edit-tip').forEach(function(btn) {
              btn.addEventListener('click', function() {
                const tip = JSON.parse(btn.getAttribute('data-tip'));
                const scope = tip.scope || 'page';
                tipIdInput.value = tip.id || '';
                scopeSelect.value = scope;
                populateTargetOptions(scope, tip.target || '');
                titleInput.value = tip.title || '';
                bodyInput.value = tip.body || '';
                activeCheck.checked = Boolean(tip.active);
                heading.textContent = 'Editing Tip: ' + (tip.id || tip.title);
                form.scrollIntoView({
                  behavior: 'smooth'
                });
              });
            });

            // Live library filtering by Placement & Status
            const filterScope = document.getElementById('filterTipScope');
            const filterStatus = document.getElementById('filterTipStatus');
            const tipRows = Array.from(document.querySelectorAll('.js-tip-row'));
            const emptyRow = document.getElementById('noFilteredTipsRow');
            const countLabel = document.getElementById('tipFilterCount');
            const bulkForms = Array.from(document.querySelectorAll('.js-bulk-tips-form'));
            const bulkPauseBtn = document.getElementById('bulkPauseBtn');
            const bulkResumeBtn = document.getElementById('bulkResumeBtn');

            function applyTipFilters() {
              const wantScope = filterScope ? filterScope.value : 'all';
              const wantStatus = filterStatus ? filterStatus.value : 'all';
              let visible = 0;

              tipRows.forEach(function(row) {
                const matchScope = (wantScope === 'all') || (row.getAttribute('data-scope') === wantScope);
                const matchStatus = (wantStatus === 'all') || (row.getAttribute('data-status') === wantStatus);
                const show = matchScope && matchStatus;
                row.hidden = !show;
                if (show) visible++;
              });

              if (emptyRow) emptyRow.hidden = visible > 0;
              if (countLabel) {
                countLabel.textContent = 'Showing ' + visible + ' of ' + tipRows.length + ' tips';
              }

              const isFiltered = (wantScope !== 'all') || (wantStatus !== 'all');
              if (bulkPauseBtn) {
                bulkPauseBtn.textContent = isFiltered ? 'Pause Visible (' + visible + ')' : 'Pause All';
                bulkPauseBtn.disabled = (visible === 0);
              }
              if (bulkResumeBtn) {
                bulkResumeBtn.textContent = isFiltered ? 'Resume Visible (' + visible + ')' : 'Resume All';
                bulkResumeBtn.disabled = (visible === 0);
              }

              bulkForms.forEach(function(f) {
                const sInput = f.querySelector('input[name="filter_scope"]');
                const stInput = f.querySelector('input[name="filter_status"]');
                if (sInput) sInput.value = wantScope;
                if (stInput) stInput.value = wantStatus;
              });
            }

            bulkForms.forEach(function(f) {
              f.addEventListener('submit', function(e) {
                const verb = f.getAttribute('data-bulk-verb') || 'Update';
                const wantScope = filterScope ? filterScope.value : 'all';
                const wantStatus = filterStatus ? filterStatus.value : 'all';
                const isFiltered = (wantScope !== 'all') || (wantStatus !== 'all');
                const visibleCount = tipRows.filter(function(r) {
                  return !r.hidden;
                }).length;

                const msg = isFiltered ?
                  verb + ' the ' + visibleCount + ' currently filtered tip(s)?' :
                  verb + ' ALL ' + tipRows.length + ' tips in rotation?';

                if (!confirm(msg)) {
                  e.preventDefault();
                }
              });
            });

            if (filterScope) filterScope.addEventListener('change', applyTipFilters);
            if (filterStatus) filterStatus.addEventListener('change', applyTipFilters);

            // Initialise default placement + auto-mint an initial ID for a new entry
            populateTargetOptions(scopeSelect.value, 'index.html');
            tipIdInput.value = mintTipId();
          })();
        </script>
      <?php elseif ($activeTab === 'offers'): ?>
        <div class="card is-terracotta" id="offerFormCard">
          <h2 style="margin: 0 0 0.35rem; font-size: 1.1rem; color: var(--brown);">Add or Edit Special Offer</h2>
          <p class="muted" style="margin-top: 0;">Supports full Unicode characters &amp; emojis (e.g. £, 🎉). Never reuse an expired Offer ID so historical funnel stats stay separate.</p>

          <form method="POST" action="admin.php?tab=offers" accept-charset="UTF-8" class="form-grid">
            <input type="hidden" name="action" value="save_offer">

            <div class="form-grid form-grid-2">
              <div>
                <label for="offer_id">Offer ID (unique slug, e.g. <code>spring-2027-offer</code>) *</label>
                <input type="text" name="offer_id" id="offer_id" required pattern="[a-z0-9_-]+" placeholder="spring-2027-offer">
              </div>
              <div>
                <label for="offer_name">Internal / Form Offer Name *</label>
                <input type="text" name="name" id="offer_name" required placeholder="25 Year Anniversary Offer">
              </div>
            </div>

            <div class="form-grid form-grid-2">
              <div>
                <label for="offer_badge">Badge Pill Text</label>
                <input type="text" name="badge" id="offer_badge" placeholder="£50 OFF">
              </div>
              <div>
                <label for="offer_price">Offer Price / Pre-fill Summary (supports emojis)</label>
                <input type="text" name="offerPrice" id="offer_price" placeholder="🎉 25% off a 5-hour January lesson block 🎉">
              </div>
            </div>

            <div>
              <label for="offer_headline">Card Headline *</label>
              <input type="text" name="headline" id="offer_headline" required placeholder="Purchase a 10 hour lesson block and get £50 off">
            </div>

            <div>
              <label for="offer_text">Card Sub-line Text</label>
              <input type="text" name="text" id="offer_text" placeholder="Lessons must be used before 31st March 2027">
            </div>

            <div>
              <label for="offer_moreText">Expandable "Read more…" Copy (blank line separates paragraphs)</label>
              <textarea name="moreText" id="offer_moreText" rows="4"></textarea>
            </div>

            <div class="form-grid form-grid-2">
              <div>
                <label for="offer_startDate">Start Date (optional)</label>
                <input type="date" name="startDate" id="offer_startDate">
              </div>
              <div>
                <label for="offer_expiryDate">Expiry Date (optional)</label>
                <input type="date" name="expiryDate" id="offer_expiryDate">
              </div>
            </div>

            <fieldset style="border: 1.5px solid var(--border); padding: 0.85rem; border-radius: 8px; margin: 0; background: var(--bg);">
              <legend style="font-size: 0.82rem; font-weight: 800; color: var(--brown); padding: 0 0.35rem;">Claim Buttons</legend>
              <div class="form-grid form-grid-2">
                <div>
                  <label style="display: inline-flex; align-items: center; gap: 0.4rem; cursor: pointer;">
                    <input type="checkbox" name="btn_ian_enabled" id="btn_ian_enabled" value="1" checked> Show Ian (Manual) button
                  </label>
                  <input type="text" name="btn_ian_label" id="btn_ian_label" value="Claim Offer (Manual Lessons)">
                </div>
                <div>
                  <label style="display: inline-flex; align-items: center; gap: 0.4rem; cursor: pointer;">
                    <input type="checkbox" name="btn_martin_enabled" id="btn_martin_enabled" value="1" checked> Show Martin (Automatic) button
                  </label>
                  <input type="text" name="btn_martin_label" id="btn_martin_label" value="Claim Offer (Automatic Lessons)">
                </div>
              </div>
            </fieldset>

            <div class="form-grid form-grid-2">
              <div>
                <label for="offer_rulesLabel">Rules Popover Label</label>
                <input type="text" name="rulesLabel" id="offer_rulesLabel" value="Offer Terms &amp; Rules">
              </div>
              <div style="display: flex; align-items: flex-end; padding-bottom: 0.4rem;">
                <label style="display: inline-flex; align-items: center; gap: 0.45rem; margin: 0; cursor: pointer;">
                  <input type="checkbox" name="active" id="offer_active" value="1" checked> Active (enabled)
                </label>
              </div>
            </div>

            <div>
              <label for="offer_rules">Offer Terms &amp; Rules (one bullet per line)</label>
              <textarea name="rules" id="offer_rules" rows="4" placeholder="Valid for new pupils booking their first lesson..."></textarea>
            </div>

            <div style="display: flex; justify-content: flex-end;">
              <button type="submit" class="btn">Save Special Offer</button>
            </div>
          </form>
        </div>

        <div class="card">
          <h2 style="margin: 0 0 0.85rem; font-size: 1.1rem; color: var(--brown);">Existing Special Offers (<?= count($managedOffers) ?>)</h2>
          <?php foreach ($managedOffers as $off): ?>
            <div style="border: 1px solid var(--border); border-radius: 8px; padding: 0.9rem 1rem; margin-bottom: 0.75rem; display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap;">
              <div>
                <strong><?= htmlspecialchars((string)($off['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                <code>(<?= htmlspecialchars((string)($off['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)</code>
                <span style="margin-left: 0.4rem;">
                  <?= !empty($off['active']) ? '<span class="badge-on">Active</span>' : '<span class="badge-off">Paused</span>' ?>
                </span>
                <div class="muted" style="margin-top: 0.25rem;">
                  <?= htmlspecialchars((string)($off['headline'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                  <?php if (!empty($off['startDate']) || !empty($off['expiryDate'])): ?>
                    &bull; Window: <?= htmlspecialchars(($off['startDate'] ?: 'Immediate') . ' &rarr; ' . ($off['expiryDate'] ?: 'No expiry'), ENT_QUOTES, 'UTF-8') ?>
                  <?php endif; ?>
                </div>
              </div>
              <div style="display: flex; gap: 0.45rem;">
                <button type="button"
                  class="btn btn-outline btn-sm js-edit-offer"
                  data-offer="<?= htmlspecialchars(json_encode($off, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>">
                  Edit
                </button>
                <form method="POST" action="admin.php?tab=offers" style="margin: 0;">
                  <input type="hidden" name="action" value="toggle_offer">
                  <input type="hidden" name="offer_id" value="<?= htmlspecialchars((string)($off['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                  <button type="submit" class="btn btn-outline btn-sm"><?= !empty($off['active']) ? 'Pause' : 'Activate' ?></button>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <script>
          (function() {
            const form = document.querySelector('#offerFormCard form');
            const heading = document.getElementById('offerFormHeading');
            const resetBtn = document.getElementById('resetOfferFormBtn');
            const idInput = document.getElementById('offer_id');

            function populateOfferForm(off) {
              idInput.value = off.id || '';
              idInput.readOnly = true;
              idInput.style.background = 'var(--tint)';
              document.getElementById('offer_name').value = off.name || '';
              document.getElementById('offer_badge').value = off.badge || '';
              document.getElementById('offer_price').value = off.offerPrice || '';
              document.getElementById('offer_headline').value = off.headline || '';
              document.getElementById('offer_text').value = off.text || '';
              document.getElementById('offer_moreText').value = off.moreText || '';
              document.getElementById('offer_startDate').value = off.startDate || '';
              document.getElementById('offer_expiryDate').value = off.expiryDate || '';
              document.getElementById('offer_rulesLabel').value = off.rulesLabel || 'Offer Terms & Rules';
              document.getElementById('offer_active').checked = Boolean(off.active);
              document.getElementById('offer_rules').value = Array.isArray(off.rules) ? off.rules.join('\n') : '';

              const btns = Array.isArray(off.buttons) ? off.buttons : [];
              const ianBtn = btns.find(b => b.instructor === 'ian');
              const martinBtn = btns.find(b => b.instructor === 'martin');
              document.getElementById('btn_ian_enabled').checked = Boolean(ianBtn);
              document.getElementById('btn_ian_label').value = ianBtn ? ianBtn.label : 'Claim Offer (Manual Lessons)';
              document.getElementById('btn_martin_enabled').checked = Boolean(martinBtn);
              document.getElementById('btn_martin_label').value = martinBtn ? martinBtn.label : 'Claim Offer (Automatic Lessons)';

              if (heading) {
                heading.textContent = 'Editing Offer: ' + (off.name || off.id);
              }
              document.getElementById('offerFormCard').scrollIntoView({
                behavior: 'smooth'
              });
            }

            document.querySelectorAll('.js-edit-offer').forEach(function(btn) {
              btn.addEventListener('click', function() {
                const raw = btn.getAttribute('data-offer');
                if (raw) {
                  populateOfferForm(JSON.parse(raw));
                }
              });
            });

            if (resetBtn && form) {
              resetBtn.addEventListener('click', function() {
                form.reset();
                idInput.readOnly = false;
                idInput.style.background = 'var(--bg)';
                if (heading) {
                  heading.textContent = 'Add or Edit Special Offer';
                }
              });
            }
          })();
        </script>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</body>

</html>