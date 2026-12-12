<?php
// ==========================================================================
// admin/index.php — Command Centre, Offers, Instructors, Tips & Theme Swatch
// ==========================================================================

require_once __DIR__ . '/includes/_admin-layout.php';

pds_ensure_directories();

// --------------------------------------------------------------------------
// Default Seed Data (Used when private JSON files are empty or missing)
// --------------------------------------------------------------------------
function pds_default_offers_seed(): array {
    return [
        [
            'active' => true,
            'startDate' => '2026-12-01',
            'expiryDate' => '2027-01-31',
            'id' => 'jan-2027-anniversary-offer',
            'name' => '25 Year Anniversary Offer',
            'offerPrice' => '🎉 25% off a 5-hour January lesson block 🎉',
            'badge' => '🎉25 Year Anniversary Offer🎉',
            'headline' => 'Purchase a 5 hour lesson block for January and get 25% off',
            'text' => 'Lessons must be used in January 2027',
            'moreText' => "Starting the new year with a structured 5-hour block helps build momentum quickly—giving you consistent weekly practice across local Peebles routes and Galashiels test roads while saving 25% off our standard hourly rate.\n\nWhether you are completely new behind the wheel or brushing up ahead of your practical test, we tailor every hour around your pace.",
            'buttons' => [
                ['label' => 'Claim Offer (Manual Lessons)', 'instructor' => 'ian', 'style' => 'sage'],
                ['label' => 'Claim Offer (Automatic Lessons)', 'instructor' => 'martin', 'style' => 'sage'],
            ],
            'rulesLabel' => 'Offer Terms & Rules',
            'rules' => [
                'Valid for new pupils booking their first lesson with Peebles Driving School.',
                'Available for both manual and electric automatic tuition (subject to instructor availability).',
                'One introductory offer per pupil; standard 24-hour cancellation policy applies.',
            ],
        ],
        [
            'active' => true,
            'startDate' => '2026-12-01',
            'expiryDate' => '2027-02-28',
            'id' => 'automatic_block_offer',
            'name' => 'Automatic Lesson Block Offer',
            'offerPrice' => '£50 off a 10-hour lesson block for automatic tuition',
            'badge' => '£50 OFF',
            'headline' => 'Purchase a 10 hour lesson block and get £50 off',
            'text' => 'Lessons must be used before 31st March 2027',
            'moreText' => "Booking a 10-hour block gives you structured, consistent weekly driving in our Renault Zoe electric automatic—without gears or clutch control to worry about, you can focus 100% on hazard perception, road positioning, and junctions right from the start.\n\nIdeal for beginners building solid foundations or learners working towards test readiness across Peebles and the Galashiels test routes, while saving £50 compared to single-hour bookings.",
            'buttons' => [
                ['label' => 'Claim Offer (Automatic Lessons)', 'instructor' => 'martin', 'style' => 'sage'],
            ],
            'rulesLabel' => 'Offer Terms & Rules',
            'rules' => [
                'Valid for new and existing pupils with Peebles Driving School.',
                'Existing pupils with a credit balance must use those hours before the discounted hours are used.',
                'Subject to instructor availability.',
                'Standard 24-hour cancellation policy applies.',
            ],
        ],
    ];
}

function pds_default_tips_seed(): array {
    return [
        // Page Tips (from js/layout.js)
        [
            'id' => 'page-index',
            'scope' => 'page',
            'target' => 'index.html',
            'title' => 'Choosing Between Manual and Automatic in the Scottish Borders',
            'body' => "If tight roundabouts in Peebles or hill starts around Galashiels feel overwhelming in a manual, switching to electric automatic lets you focus 100% on hazard perception and road positioning while keeping all your existing road knowledge.\n\nTake our [Manual vs. Automatic Helper quiz](services.html#transmission-selector) to find the best choice for you.",
            'active' => true,
        ],
        [
            'id' => 'page-services',
            'scope' => 'page',
            'target' => 'services.html',
            'title' => 'Consistent Weekly Lessons Beat Cramming Before Your Test',
            'body' => 'Regular weekly driving lessons build lasting muscle memory and calm decision-making far more reliably than last-minute intensive blocks — especially on rural Borders A-roads and multi-lane roundabouts.',
            'active' => true,
        ],
        [
            'id' => 'page-ian',
            'scope' => 'page',
            'target' => 'ian.html',
            'title' => 'Mastering Clutch Control on Steep Borders Hills',
            'body' => 'On steep gradients around Peebles and Innerleithen, set your gas slightly before finding the biting point and keep the handbrake engaged until you feel the bonnet lift gently — preventing rollback without rushing your feet.',
            'active' => true,
        ],
        [
            'id' => 'page-martin',
            'scope' => 'page',
            'target' => 'martin.html',
            'title' => 'Using Smooth Regeneration & Early Vision in an Electric Car',
            'body' => 'With no gears to change in the Renault Zoe, use your spare mental bandwidth to scan further ahead into bends and roundabouts. Easing off the accelerator early lets regenerative braking slow the car smoothly before you touch the brake pedal.',
            'active' => true,
        ],
        [
            'id' => 'page-instructor-training',
            'scope' => 'page',
            'target' => 'instructor-training.html',
            'title' => 'Client-Centred Coaching for Part 3 & Standards Checks',
            'body' => 'Examiners look for active risk management paired with genuine pupil ownership of learning goals. Instead of lecturing at the roadside, use open questions that help your learner spot the root cause of a fault themselves.',
            'active' => true,
        ],
        [
            'id' => 'page-show-me-tell-me',
            'scope' => 'page',
            'target' => 'show-me-tell-me.html',
            'title' => 'Expect the "Tell Me" Question on the Walk to the Car',
            'body' => 'Your examiner may ask your "Tell Me" question while walking out to the car rather than once you are seated inside. Make sure you can safely release, open, prop, and securely close the car bonnet in case you are asked how you would check fluid reservoirs.',
            'active' => true,
        ],
        [
            'id' => 'page-test-readiness',
            'scope' => 'page',
            'target' => 'test-readiness.html',
            'title' => 'Test Readiness Means Driving Without Prompting',
            'body' => 'You are genuinely ready for your practical test when you can handle unfamiliar junctions, roundabouts, and speed changes safely without your instructor needing to step in verbally or on dual controls.',
            'active' => true,
        ],
        [
            'id' => 'page-test-routes',
            'scope' => 'page',
            'target' => 'test-routes.html',
            'title' => 'Focus on Road Signs & Markings — Not Memorising Turns',
            'body' => 'DVSA test routes in Peebles and Galashiels change regularly and include 20 minutes of independent sat-nav or sign-following driving. Reading speed-limit repeater signs, lane arrows, and giveaway lines early prepares you for any route.',
            'active' => true,
        ],
        [
            'id' => 'page-resources',
            'scope' => 'page',
            'target' => 'resources.html',
            'title' => 'Combine Hazard Perception Practice with Real On-Road Commentary',
            'body' => 'Speaking aloud what you see in the distance — oncoming bends, parked cars, cyclists, or changing speed limits — trains your eyes to scan early and prevents late braking on rural Borders roads.',
            'active' => true,
        ],
        [
            'id' => 'page-reviews',
            'scope' => 'page',
            'target' => 'reviews.html',
            'title' => 'Start Your Lessons with Clear Goals After Every Drive',
            'body' => 'Every pupil progresses fastest when each lesson ends with a clear recap of what went well and one focused priority to practise next time. Ready to get started? Reach out to Ian or Martin directly.',
            'active' => true,
        ],
        [
            'id' => 'page-contact-us',
            'scope' => 'page',
            'target' => 'contact-us.html',
            'title' => 'Include Your Pickup Location & Availability for a Faster Reply',
            'body' => 'Letting us know your home or school/work postcode (e.g., Peebles, Innerleithen, Cardrona, or West Linton) and preferred lesson days helps Ian or Martin match you with the earliest suitable slot.',
            'active' => true,
        ],
        // Test Day Stage Tips
        [
            'id' => '1.1',
            'scope' => 'test-day',
            'target' => 'Stage 1',
            'title' => 'Warm-Up Perspective',
            'body' => 'Don’t treat the warm-up hour like a mini-test. If you make a silly mistake on the drive to the test centre, let it go—better to get it out of your system before the examiner gets in!',
            'active' => true,
        ],
        [
            'id' => '4.1',
            'scope' => 'test-day',
            'target' => 'Stage 4',
            'title' => 'Observation Over Speed',
            'body' => 'During any manoeuvre, observation beats speed every single time. If a pedestrian walks behind you or a car approaches, pause, let them clear, and take a fresh look around before continuing.',
            'active' => true,
        ],
        // Show Me, Tell Me Tips (from js/show-me-tell-me.js)
        [
            'id' => 'tm-01',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #1',
            'title' => 'Tell Me #1 — Instructor Tip',
            'body' => 'On test day, simply explain the check verbally—you do not need to drive forward to demonstrate it unless asked.',
            'active' => true,
        ],
        [
            'id' => 'tm-02',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #2',
            'title' => 'Tell Me #2 — Instructor Tip',
            'body' => 'Electric vehicles like the Renault Zoe often carry slightly higher front/rear pressures due to battery weight—always check the door-pillar plate.',
            'active' => true,
        ],
        [
            'id' => 'tm-03',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #3',
            'title' => 'Tell Me #3 — Instructor Tip',
            'body' => 'Adjust yours during your cockpit drill before starting—the examiner may ask this right after you get settled.',
            'active' => true,
        ],
        [
            'id' => 'tm-04',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #4',
            'title' => 'Tell Me #4 — Instructor Tip',
            'body' => 'You can mention checking the built-in tread wear indicator bars inside the main grooves.',
            'active' => true,
        ],
        [
            'id' => 'tm-05',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #5',
            'title' => 'Tell Me #5 — Instructor Tip',
            'body' => 'Because this is a "Tell Me" question, say what you would do—you do not need to leave your seat.',
            'active' => true,
        ],
        [
            'id' => 'tm-06',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #6',
            'title' => 'Tell Me #6 — Instructor Tip',
            'body' => 'The amber ABS light briefly illuminates during ignition start-up as a bulb check and should go out within a couple of seconds.',
            'active' => true,
        ],
        [
            'id' => 'tm-07',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #7',
            'title' => 'Tell Me #7 — Instructor Tip',
            'body' => 'Using the hazard switch lets you check all four corners in a single walk-around.',
            'active' => true,
        ],
        [
            'id' => 'tm-08',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #8',
            'title' => 'Tell Me #8 — Instructor Tip',
            'body' => 'Remember the ignition must be switched on for brake lights to illuminate on most modern cars.',
            'active' => true,
        ],
        [
            'id' => 'tm-09',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #9',
            'title' => 'Tell Me #9 — Instructor Tip',
            'body' => 'Both methods are equally valid—pick whichever explanation feels easiest for you to remember.',
            'active' => true,
        ],
        [
            'id' => 'tm-10',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #10',
            'title' => 'Tell Me #10 — Instructor Tip',
            'body' => 'Mentioning the 100-metre visibility rule and switching them off afterwards shows full understanding.',
            'active' => true,
        ],
        [
            'id' => 'tm-11',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #11',
            'title' => 'Tell Me #11 — Instructor Tip',
            'body' => 'Be ready to demonstrate pushing or pulling the indicator stalk if asked, then return it to dipped beam immediately.',
            'active' => true,
        ],
        [
            'id' => 'tm-12',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #12',
            'title' => 'Tell Me #12 — Instructor Tip',
            'body' => 'If taking your test in an electric vehicle (like the Renault Zoe), this question won’t be selected as EVs have no engine oil dipstick.',
            'active' => true,
        ],
        [
            'id' => 'tm-13',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #13',
            'title' => 'Tell Me #13 — Instructor Tip',
            'body' => 'Never unscrew the brake fluid cap during the check—point to the MAX/MIN markings on the side of the reservoir.',
            'active' => true,
        ],
        [
            'id' => 'tm-14',
            'scope' => 'show-me-tell-me',
            'target' => 'Tell Me #14',
            'title' => 'Tell Me #14 — Instructor Tip',
            'body' => 'Always emphasise waiting until cold before removing a pressurised coolant cap.',
            'active' => true,
        ],
        [
            'id' => 'sm-01',
            'scope' => 'show-me-tell-me',
            'target' => 'Show Me #1',
            'title' => 'Show Me #1 — Instructor Tip',
            'body' => 'Wait for a straight, clear stretch of road—never rush a Show Me action while approaching a roundabout, junction, or bend.',
            'active' => true,
        ],
        [
            'id' => 'sm-02',
            'scope' => 'show-me-tell-me',
            'target' => 'Show Me #2',
            'title' => 'Show Me #2 — Instructor Tip',
            'body' => 'Keep your eyes on the road ahead—use peripheral vision and muscle memory rather than looking down at the stalk.',
            'active' => true,
        ],
        [
            'id' => 'sm-03',
            'scope' => 'show-me-tell-me',
            'target' => 'Show Me #3',
            'title' => 'Show Me #3 — Instructor Tip',
            'body' => 'If the car is set to AUTO lights, rotate the switch manually to the dipped-beam position so you clearly demonstrate control.',
            'active' => true,
        ],
        [
            'id' => 'sm-04',
            'scope' => 'show-me-tell-me',
            'target' => 'Show Me #4',
            'title' => 'Show Me #4 — Instructor Tip',
            'body' => 'Familiarise yourself with its exact position before test day so you only need a split-second glance when the road ahead is clear.',
            'active' => true,
        ],
        [
            'id' => 'sm-05',
            'scope' => 'show-me-tell-me',
            'target' => 'Show Me #5',
            'title' => 'Show Me #5 — Instructor Tip',
            'body' => 'Avoid sounding the horn near horses, cyclists, pedestrians, or in stationary queues where it could startle someone.',
            'active' => true,
        ],
        [
            'id' => 'sm-06',
            'scope' => 'show-me-tell-me',
            'target' => 'Show Me #6',
            'title' => 'Show Me #6 — Instructor Tip',
            'body' => 'On cars with a dedicated MAX front demist button, pressing that single button sets fan, heat, and airflow automatically.',
            'active' => true,
        ],
        [
            'id' => 'sm-07',
            'scope' => 'show-me-tell-me',
            'target' => 'Show Me #7',
            'title' => 'Show Me #7 — Instructor Tip',
            'body' => 'You only need to open it a couple of inches before closing it again.',
            'active' => true,
        ],
    ];
}

/**
 * Normalise legacy/inconsistent tip target names so Show Me / Tell Me tips
 * always match the exact question title in js/show-me-tell-me.js.
 */
function pds_normalize_tip_item(array $tip): array {
    $id = (string)($tip['id'] ?? '');
    $scope = (string)($tip['scope'] ?? 'page');
    if ($scope === 'show-me-tell-me') {
        if (preg_match('/^tm-(\d{2})$/', $id, $m)) {
            $tip['target'] = 'Tell Me #' . (int)$m[1];
        } elseif (preg_match('/^sm-(\d{2})$/', $id, $m)) {
            $tip['target'] = 'Show Me #' . (int)$m[1];
        }
    }
    return $tip;
}

/**
 * Load offers from private offers.json; if missing/empty, check public-offers.json
 * or seed with the 2 live offers from js/offers.js and persist immediately.
 */
function pds_load_or_seed_offers(): array {
    $offers = pds_read_json(PDS_PRIVATE_OFFERS_FILE, null);
    if (!is_array($offers) || count($offers) === 0) {
        $publicOffers = pds_read_json(PDS_PUBLIC_OFFERS_FILE, null);
        if (is_array($publicOffers) && count($publicOffers) > 0) {
            $offers = $publicOffers;
        } else {
            $offers = pds_default_offers_seed();
        }
        pds_write_json_atomic(PDS_PRIVATE_OFFERS_FILE, $offers);
        pds_publish_public_offers($offers);
    } elseif (!is_file(PDS_PUBLIC_OFFERS_FILE)) {
        pds_publish_public_offers($offers);
    }
    return $offers;
}

/**
 * Load tips from private managed-tips.json, merging any missing baseline tips
 * from js/layout.js & js/show-me-tell-me.js without overwriting existing customisations.
 */
function pds_load_or_seed_tips(): array {
    $existing = pds_read_json(PDS_PRIVATE_TIPS_FILE, null);
    $publicExisting = pds_read_json(PDS_PUBLIC_TIPS_FILE, null);

    if (!is_array($existing) || count($existing) === 0) {
        $existing = (is_array($publicExisting) && count($publicExisting) > 0) ? array_values($publicExisting) : [];
    }

    $seeds = pds_default_tips_seed();
    $byId = [];
    $ordered = [];
    $changed = false;

    foreach ($existing as $item) {
        if (!is_array($item) || empty($item['id'])) {
            continue;
        }
        $norm = pds_normalize_tip_item($item);
        if ($norm !== $item) {
            $changed = true;
        }
        $byId[$norm['id']] = count($ordered);
        $ordered[] = $norm;
    }

    foreach ($seeds as $seed) {
        if (!isset($byId[$seed['id']])) {
            $byId[$seed['id']] = count($ordered);
            $ordered[] = $seed;
            $changed = true;
        }
    }

    if ($changed || !is_file(PDS_PRIVATE_TIPS_FILE) || !is_file(PDS_PUBLIC_TIPS_FILE)) {
        pds_write_json_atomic(PDS_PRIVATE_TIPS_FILE, $ordered);
        pds_publish_public_tips($ordered);
    }

    return $ordered;
}

function pds_default_instructors_seed(): array {
    return [
        [
            'id' => 'ian',
            'name' => 'Ian Cross',
            'role' => 'Manual Tuition & ADI Instructor Training',
            'gearbox' => 'Manual',
            'car' => 'Seat Ibiza (Midnight Black)',
            'phone' => '07957 158379',
            'whatsapp' => '447957158379',
            'active' => true,
            'bio' => 'DVSA Approved Driving Instructor with 20 years of experience teaching learners across Peebles and the Scottish Borders, plus Part 1–3 ADI instructor training.',
        ],
        [
            'id' => 'martin',
            'name' => 'Martin',
            'role' => 'Electric Automatic Tuition',
            'gearbox' => 'Automatic (EV)',
            'car' => 'Renault Zoe (Celadon Blue)',
            'phone' => '07450 461191',
            'whatsapp' => '447450461191',
            'active' => true,
            'bio' => 'DVSA Approved Driving Instructor specialising in calm, structured automatic tuition in our Renault Zoe electric vehicle across Peebles and Galashiels test routes.',
        ],
    ];
}

function pds_load_or_seed_instructors(): array {
    $instructors = pds_read_json(PDS_PRIVATE_INSTRUCTORS_FILE, null);
    if (!is_array($instructors) || count($instructors) === 0) {
        $instructors = pds_default_instructors_seed();
        pds_write_json_atomic(PDS_PRIVATE_INSTRUCTORS_FILE, $instructors);
        pds_publish_public_instructors($instructors);
    } elseif (!is_file(PDS_PUBLIC_INSTRUCTORS_FILE)) {
        pds_publish_public_instructors($instructors);
    }
    return $instructors;
}

function pds_default_theme(): array {
    return [
        'sage' => '#6b8453',
        'sageDark' => '#576d43',
        'sageLight' => '#ebf0e6',
        'terracotta' => '#c84b27',
        'brown' => '#5b432c',
        'cream' => '#f9f8f3',
        'charcoal' => '#2e261f',
        'radiusMd' => 14,
        'accentBorder' => 4,
        'fontSizePct' => 105,
    ];
}

function pds_write_theme_css(array $theme): bool {
    $radiusMd = max(0, min(28, (int)($theme['radiusMd'] ?? 14)));
    $radiusSm = max(0, (int)round($radiusMd * 0.57));
    $radiusLg = max(0, (int)round($radiusMd * 1.43));
    $accentBorder = max(0, min(10, (int)($theme['accentBorder'] ?? 4)));
    $fontSizePct = max(95, min(115, (int)($theme['fontSizePct'] ?? 105)));
    $fontSizeRem = number_format($fontSizePct / 100, 2, '.', '');

    $css = "/* Auto-generated by Peebles Driving School Admin Portal */\n:root {\n"
        . "  /* Primary Design System Tokens */\n"
        . "  --brand-sage: {$theme['sage']};\n"
        . "  --brand-sage-dark: {$theme['sageDark']};\n"
        . "  --brand-sage-light: {$theme['sageLight']};\n"
        . "  --brand-terracotta: {$theme['terracotta']};\n"
        . "  --brand-brown: {$theme['brown']};\n"
        . "  --bg-page: {$theme['cream']};\n"
        . "  --text-main: {$theme['charcoal']};\n"
        . "  --radius-sm: {$radiusSm}px;\n"
        . "  --radius-md: {$radiusMd}px;\n"
        . "  --radius-lg: {$radiusLg}px;\n"
        . "  --accent-border-width: {$accentBorder}px;\n"
        . "  --font-size-base: {$fontSizeRem}rem;\n"
        . "  /* Legacy Admin Aliases */\n"
        . "  --sage: {$theme['sage']};\n"
        . "  --sage-dark: {$theme['sageDark']};\n"
        . "  --sage-light: {$theme['sageLight']};\n"
        . "  --terracotta: {$theme['terracotta']};\n"
        . "  --cream: {$theme['cream']};\n"
        . "  --charcoal: {$theme['charcoal']};\n"
        . "}\n";
    pds_write_json_atomic(PDS_PRIVATE_THEME_FILE, $theme);
    @file_put_contents(PDS_BACKUP_THEME_CSS_FILE, $css, LOCK_EX);
    return @file_put_contents(PDS_PUBLIC_THEME_CSS_FILE, $css, LOCK_EX) !== false;
}

function pds_sanitize_hex(string $val, string $fallback): string {
    $val = trim($val);
    return preg_match('/^#[0-9a-fA-F]{6}$/', $val) ? strtolower($val) : $fallback;
}

// --------------------------------------------------------------------------
// Load Current Stores
// --------------------------------------------------------------------------
$offers = pds_load_or_seed_offers();
$tips = pds_load_or_seed_tips();
$instructors = pds_load_or_seed_instructors();
$theme = array_merge(pds_default_theme(), pds_read_json(PDS_PRIVATE_THEME_FILE, []));
$siteMetrics = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
$offerMetrics = pds_read_json(PDS_PRIVATE_OFFER_METRICS_FILE, []);
$votesData = pds_read_json(PDS_PRIVATE_VOTES_FILE, []);

$allowedTabs = ['hub', 'offers', 'instructors', 'tips', 'theme'];
$initialTab = $_GET['tab'] ?? 'hub';
$activeTab = in_array($initialTab, $allowedTabs, true) ? (string)$initialTab : 'hub';

$flashSuccess = '';
$flashError = '';

// --------------------------------------------------------------------------
// Handle POST Mutations (CSRF Protected)
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'admin_login') {
    $rawPostedTab = $_POST['tab'] ?? $_GET['tab'] ?? 'hub';
    $activeTab = in_array($rawPostedTab, $allowedTabs, true) ? (string)$rawPostedTab : 'hub';

    if (!pds_verify_csrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Security token expired. Please refresh the page and try again.';
    } else {
        $action = (string)($_POST['action'] ?? '');

        // ==================== SPECIAL OFFERS ACTIONS ====================
        if ($action === 'toggle_offer') {
            $targetId = trim((string)($_POST['offer_id'] ?? ''));
            $found = false;
            foreach ($offers as &$offer) {
                if (($offer['id'] ?? '') === $targetId) {
                    $offer['active'] = empty($offer['active']);
                    $found = true;
                    $stateLabel = $offer['active'] ? 'Active' : 'Paused';
                    break;
                }
            }
            unset($offer);

            if ($found && pds_write_json_atomic(PDS_PRIVATE_OFFERS_FILE, $offers) && pds_publish_public_offers($offers)) {
                $flashSuccess = "Offer status updated to {$stateLabel} and published to data/public-offers.json.";
            } else {
                $flashError = 'Could not update offer status. Check file permissions on admin/data/offers.json.';
            }
        } elseif ($action === 'save_offer') {
            $origId = trim((string)($_POST['orig_offer_id'] ?? ''));
            $rawId = trim((string)($_POST['offer_id'] ?? ''));
            $name = trim((string)($_POST['name'] ?? ''));
            $badge = trim((string)($_POST['badge'] ?? ''));
            $offerPrice = trim((string)($_POST['offerPrice'] ?? ''));
            $headline = trim((string)($_POST['headline'] ?? ''));
            $text = trim((string)($_POST['text'] ?? ''));
            $moreText = str_replace("\r\n", "\n", trim((string)($_POST['moreText'] ?? '')));
            $startDate = trim((string)($_POST['startDate'] ?? ''));
            $expiryDate = trim((string)($_POST['expiryDate'] ?? ''));
            $rulesLabel = trim((string)($_POST['rulesLabel'] ?? 'Offer Terms & Rules')) ?: 'Offer Terms & Rules';
            $active = isset($_POST['active']) && $_POST['active'] === '1';

            $rulesRaw = str_replace("\r\n", "\n", (string)($_POST['rules'] ?? ''));
            $rules = array_values(array_filter(array_map('trim', explode("\n", $rulesRaw)), static fn($r) => $r !== ''));

            $buttons = [];
            $btnLabels = $_POST['btn_label'] ?? [];
            $btnInstructors = $_POST['btn_instructor'] ?? [];
            $btnStyles = $_POST['btn_style'] ?? [];
            if (is_array($btnLabels)) {
                foreach ($btnLabels as $i => $lbl) {
                    $lbl = trim((string)$lbl);
                    if ($lbl === '') {
                        continue;
                    }
                    $inst = in_array($btnInstructors[$i] ?? '', ['ian', 'martin', ''], true) ? (string)$btnInstructors[$i] : '';
                    $style = in_array($btnStyles[$i] ?? 'sage', ['sage', 'primary', 'secondary'], true) ? (string)$btnStyles[$i] : 'sage';
                    $buttons[] = [
                        'label' => $lbl,
                        'instructor' => $inst,
                        'style' => $style,
                    ];
                }
            }

            if ($name === '' || $headline === '') {
                $flashError = 'Offer Name and Headline are required.';
            } else {
                $slugSource = $rawId !== '' ? $rawId : ($origId !== '' ? $origId : $name);
                $cleanId = preg_replace('/[^a-zA-Z0-9_-]+/', '-', strtolower($slugSource));
                $cleanId = trim((string)$cleanId, '-');
                if ($cleanId === '') {
                    $cleanId = 'offer-' . bin2hex(random_bytes(3));
                }

                $record = [
                    'active' => $active,
                    'startDate' => $startDate,
                    'expiryDate' => $expiryDate,
                    'id' => $cleanId,
                    'name' => $name,
                    'offerPrice' => $offerPrice,
                    'badge' => $badge !== '' ? $badge : $name,
                    'headline' => $headline,
                    'text' => $text,
                    'moreText' => $moreText,
                    'buttons' => $buttons,
                    'rulesLabel' => $rulesLabel,
                    'rules' => $rules,
                ];

                $updated = false;
                if ($origId !== '') {
                    foreach ($offers as $idx => $existingOffer) {
                        if (($existingOffer['id'] ?? '') === $origId) {
                            $offers[$idx] = $record;
                            $updated = true;
                            break;
                        }
                    }
                }
                if (!$updated) {
                    $offers[] = $record;
                }

                if (pds_write_json_atomic(PDS_PRIVATE_OFFERS_FILE, $offers) && pds_publish_public_offers($offers)) {
                    $flashSuccess = $updated
                        ? "Saved changes to \"{$name}\" and published active offers to data/public-offers.json."
                        : "Created new offer \"{$name}\" and published active offers to data/public-offers.json.";
                } else {
                    $flashError = 'Failed to write offers JSON files. Check directory permissions.';
                }
            }
        } elseif ($action === 'delete_offer') {
            $targetId = trim((string)($_POST['offer_id'] ?? ''));
            $before = count($offers);
            $offers = array_values(array_filter($offers, static fn($o) => ($o['id'] ?? '') !== $targetId));
            if (count($offers) < $before && pds_write_json_atomic(PDS_PRIVATE_OFFERS_FILE, $offers) && pds_publish_public_offers($offers)) {
                $flashSuccess = 'Special offer deleted and live site updated.';
            } else {
                $flashError = 'Could not delete the selected offer.';
            }
        } elseif ($action === 'restore_default_offers') {
            $offers = pds_default_offers_seed();
            if (pds_write_json_atomic(PDS_PRIVATE_OFFERS_FILE, $offers) && pds_publish_public_offers($offers)) {
                $flashSuccess = 'Restored the 2 default Special Offers (25 Year Anniversary Offer & Automatic Lesson Block Offer).';
            } else {
                $flashError = 'Failed to restore default offers.';
            }
        }

        // ==================== INSTRUCTOR TIPS ACTIONS ====================
        elseif ($action === 'toggle_tip') {
            $tipId = trim((string)($_POST['tip_id'] ?? ''));
            $found = false;
            foreach ($tips as &$tip) {
                if (($tip['id'] ?? '') === $tipId) {
                    $tip['active'] = ($tip['active'] ?? true) === false ? true : false;
                    $stateLabel = $tip['active'] ? 'Active' : 'Paused';
                    $found = true;
                    break;
                }
            }
            unset($tip);

            if ($found && pds_write_json_atomic(PDS_PRIVATE_TIPS_FILE, $tips) && pds_publish_public_tips($tips)) {
                $flashSuccess = "Instructor tip \"{$tipId}\" is now {$stateLabel} and synced to data/public-tips.json.";
            } else {
                $flashError = 'Could not update tip status.';
            }
        } elseif ($action === 'save_tip') {
            $origTipId = trim((string)($_POST['orig_tip_id'] ?? ''));
            $scope = in_array($_POST['scope'] ?? 'page', ['page', 'show-me-tell-me', 'test-day'], true)
                ? (string)$_POST['scope']
                : 'page';
            $target = trim((string)($_POST['target'] ?? ''));
            $title = trim((string)($_POST['title'] ?? ''));
            $body = str_replace("\r\n", "\n", trim((string)($_POST['body'] ?? '')));
            $active = isset($_POST['active']) && $_POST['active'] === '1';

            if ($target === '' || $title === '' || $body === '') {
                $flashError = 'Scope Target, Title, and Tip Body are all required.';
            } else {
                $tipId = $origTipId !== '' ? $origTipId : ('tip-' . bin2hex(random_bytes(4)));
                $record = pds_normalize_tip_item([
                    'id' => $tipId,
                    'scope' => $scope,
                    'target' => $target,
                    'title' => $title,
                    'body' => $body,
                    'active' => $active,
                ]);

                $updated = false;
                if ($origTipId !== '') {
                    foreach ($tips as $idx => $existingTip) {
                        if (($existingTip['id'] ?? '') === $origTipId) {
                            $tips[$idx] = $record;
                            $updated = true;
                            break;
                        }
                    }
                }
                if (!$updated) {
                    array_unshift($tips, $record);
                }

                if (pds_write_json_atomic(PDS_PRIVATE_TIPS_FILE, $tips) && pds_publish_public_tips($tips)) {
                    $flashSuccess = $updated
                        ? "Updated tip \"{$title}\" and synced active tips to data/public-tips.json."
                        : "Added new tip \"{$title}\" and synced active tips to data/public-tips.json.";
                } else {
                    $flashError = 'Failed to save managed-tips.json.';
                }
            }
        } elseif ($action === 'delete_tip') {
            $tipId = trim((string)($_POST['tip_id'] ?? ''));
            $before = count($tips);
            $tips = array_values(array_filter($tips, static fn($t) => ($t['id'] ?? '') !== $tipId));
            if (count($tips) < $before && pds_write_json_atomic(PDS_PRIVATE_TIPS_FILE, $tips) && pds_publish_public_tips($tips)) {
                $flashSuccess = 'Instructor tip deleted and data/public-tips.json updated.';
            } else {
                $flashError = 'Could not delete instructor tip.';
            }
        } elseif ($action === 'sync_baseline_tips') {
            $tips = pds_load_or_seed_tips();
            $flashSuccess = 'Verified all baseline tips from js/layout.js and js/show-me-tell-me.js are present in managed-tips.json.';
        }

        // ==================== INSTRUCTORS ACTIONS ====================
        elseif ($action === 'save_instructors') {
            $names = $_POST['inst_name'] ?? [];
            $roles = $_POST['inst_role'] ?? [];
            $gearboxes = $_POST['inst_gearbox'] ?? [];
            $cars = $_POST['inst_car'] ?? [];
            $phones = $_POST['inst_phone'] ?? [];
            $whatsapps = $_POST['inst_whatsapp'] ?? [];
            $bios = $_POST['inst_bio'] ?? [];
            $actives = $_POST['inst_active'] ?? [];

            $nextInstructors = [];
            foreach ($instructors as $inst) {
                $id = $inst['id'];
                $nextInstructors[] = [
                    'id' => $id,
                    'name' => trim((string)($names[$id] ?? $inst['name'])),
                    'role' => trim((string)($roles[$id] ?? $inst['role'])),
                    'gearbox' => trim((string)($gearboxes[$id] ?? $inst['gearbox'])),
                    'car' => trim((string)($cars[$id] ?? $inst['car'])),
                    'phone' => trim((string)($phones[$id] ?? $inst['phone'])),
                    'whatsapp' => preg_replace('/\D+/', '', (string)($whatsapps[$id] ?? $inst['whatsapp'])),
                    'active' => isset($actives[$id]) && $actives[$id] === '1',
                    'bio' => trim((string)($bios[$id] ?? $inst['bio'])),
                ];
            }
            $instructors = $nextInstructors;
            if (pds_write_json_atomic(PDS_PRIVATE_INSTRUCTORS_FILE, $instructors) && pds_publish_public_instructors($instructors)) {
                $flashSuccess = 'Instructor profiles saved and published to js/instructors.js.';
            } else {
                $flashError = 'Could not save instructor profiles.';
            }
        }

        // ==================== THEME SWATCH ACTIONS ====================
        elseif ($action === 'save_theme') {
            $defaults = pds_default_theme();
            $theme = [
                'sage' => pds_sanitize_hex((string)($_POST['sage'] ?? ''), $defaults['sage']),
                'sageDark' => pds_sanitize_hex((string)($_POST['sageDark'] ?? ''), $defaults['sageDark']),
                'sageLight' => pds_sanitize_hex((string)($_POST['sageLight'] ?? ''), $defaults['sageLight']),
                'terracotta' => pds_sanitize_hex((string)($_POST['terracotta'] ?? ''), $defaults['terracotta']),
                'brown' => pds_sanitize_hex((string)($_POST['brown'] ?? ''), $defaults['brown']),
                'cream' => pds_sanitize_hex((string)($_POST['cream'] ?? ''), $defaults['cream']),
                'charcoal' => pds_sanitize_hex((string)($_POST['charcoal'] ?? ''), $defaults['charcoal']),
                'radiusMd' => max(0, min(28, (int)($_POST['radiusMd'] ?? $defaults['radiusMd']))),
                'accentBorder' => max(0, min(10, (int)($_POST['accentBorder'] ?? $defaults['accentBorder']))),
                'fontSizePct' => max(95, min(115, (int)($_POST['fontSizePct'] ?? $defaults['fontSizePct']))),
            ];
            if (pds_write_theme_css($theme)) {
                $flashSuccess = 'Brand & Theme CSS overrides published to css/theme-overrides.css.';
            } else {
                $flashError = 'Could not publish theme overrides.';
            }
        } elseif ($action === 'reset_theme') {
            $theme = pds_default_theme();
            pds_write_json_atomic(PDS_PRIVATE_THEME_FILE, $theme);
            if (is_file(PDS_PUBLIC_THEME_CSS_FILE)) {
                @unlink(PDS_PUBLIC_THEME_CSS_FILE);
            }
            $flashSuccess = 'Theme reset to default Scottish Borders palette.';
        }
    }
}

// --------------------------------------------------------------------------
// Derived Metrics & Editing Lookups
// --------------------------------------------------------------------------
$todayStr = date('Y-m-d');
$activeOffersCount = 0;
foreach ($offers as $o) {
    $isOn = !empty($o['active']);
    $afterStart = empty($o['startDate']) || $todayStr >= $o['startDate'];
    $beforeEnd = empty($o['expiryDate']) || $todayStr <= $o['expiryDate'];
    if ($isOn && $afterStart && $beforeEnd) {
        $activeOffersCount++;
    }
}

$activeTipsCount = count(array_filter($tips, static fn($t) => ($t['active'] ?? true) !== false));
$tipCountsByScope = ['page' => 0, 'show-me-tell-me' => 0, 'test-day' => 0];
foreach ($tips as $t) {
    $sc = $t['scope'] ?? 'page';
    if (isset($tipCountsByScope[$sc])) {
        $tipCountsByScope[$sc]++;
    }
}

$editOffer = null;
if ($activeTab === 'offers' && isset($_GET['edit_offer'])) {
    $editOfferId = (string)$_GET['edit_offer'];
    foreach ($offers as $o) {
        if (($o['id'] ?? '') === $editOfferId) {
            $editOffer = $o;
            break;
        }
    }
}
$showNewOfferForm = ($activeTab === 'offers' && isset($_GET['new_offer']));

$editTip = null;
if ($activeTab === 'tips' && isset($_GET['edit_tip'])) {
    $editTipId = (string)$_GET['edit_tip'];
    foreach ($tips as $t) {
        if (($t['id'] ?? '') === $editTipId) {
            $editTip = $t;
            break;
        }
    }
}
$showNewTipForm = ($activeTab === 'tips' && isset($_GET['new_tip']));

$rawScope = (string)($_GET['scope'] ?? 'all');
$tipScopeFilter = in_array($rawScope, ['all', 'page', 'show-me-tell-me', 'test-day'], true)
    ? $rawScope
    : 'all';
$tipSearchQuery = trim((string)($_GET['q'] ?? ''));

$filteredTips = array_values(array_filter($tips, static function ($tip) use ($tipScopeFilter, $tipSearchQuery) {
    if ($tipScopeFilter !== 'all' && ($tip['scope'] ?? 'page') !== $tipScopeFilter) {
        return false;
    }
    if ($tipSearchQuery !== '') {
        $haystack = strtolower(
            ($tip['id'] ?? '') . ' ' .
            ($tip['target'] ?? '') . ' ' .
            ($tip['title'] ?? '') . ' ' .
            ($tip['body'] ?? '')
        );
        if (strpos($haystack, strtolower($tipSearchQuery)) === false) {
            return false;
        }
    }
    return true;
}));

// Known target presets for Instructor Tips dropdown
$pageTargets = [
    'index.html' => 'index.html (Home)',
    'services.html' => 'services.html (Services & Pricing)',
    'ian.html' => 'ian.html (Ian — Manual & ADI)',
    'martin.html' => 'martin.html (Martin — Automatic EV)',
    'instructor-training.html' => 'instructor-training.html (ADI Training)',
    'show-me-tell-me.html' => 'show-me-tell-me.html (Show Me, Tell Me Page)',
    'test-readiness.html' => 'test-readiness.html (Test Readiness Checklist)',
    'test-day.html' => 'test-day.html (Test Day Guide)',
    'test-routes.html' => 'test-routes.html (Test Route Guidance)',
    'resources.html' => 'resources.html (Useful Links & Guides)',
    'reviews.html' => 'reviews.html (Pupil Reviews)',
    'contact-us.html' => 'contact-us.html (Contact Us)',
    'terms-of-business.html' => 'terms-of-business.html (Terms of Business)',
    'cancellation-and-no-show-policy.html' => 'cancellation-and-no-show-policy.html (Cancellation Policy)',
    'privacy-policy.html' => 'privacy-policy.html (Privacy Policy)',
];

$smtmTargets = [];
for ($i = 1; $i <= 14; $i++) {
    $smtmTargets["Tell Me #{$i}"] = "Tell Me #{$i}";
}
for ($i = 1; $i <= 7; $i++) {
    $smtmTargets["Show Me #{$i}"] = "Show Me #{$i}";
}

$testDayTargets = [
    'Stage 1' => 'Stage 1 (Arrival & Warm-Up)',
    'Stage 2' => 'Stage 2 (Eyesight & Tell Me)',
    'Stage 3' => 'Stage 3 (General Driving & Independent Driving)',
    'Stage 4' => 'Stage 4 (Reversing Manoeuvres)',
    'Stage 5' => 'Stage 5 (Emergency Stop & Debrief)',
];

$totalBookings = (int)($siteMetrics['leads']['by_channel']['calendly'] ?? ($siteMetrics['calendly_booking']['total'] ?? 0));
$totalTipOpens = 0;
if (!empty($siteMetrics['instructor_tip']['opens']) && is_array($siteMetrics['instructor_tip']['opens'])) {
    $totalTipOpens = array_sum(array_map('intval', $siteMetrics['instructor_tip']['opens']));
} else {
    $totalTipOpens = (int)($siteMetrics['instructor_tips']['totals']['opens'] ?? 0);
}

$tabTitles = [
    'hub' => 'Command Centre',
    'offers' => 'Special Offers',
    'instructors' => 'Instructors',
    'tips' => 'Instructor Tips',
    'theme' => 'Brand & Theme Swatch',
];

$resolvedTab = (string)($activeTab ?? 'hub');
pds_render_admin_header($tabTitles[$resolvedTab] ?? 'Admin', $resolvedTab, $resolvedTab);
?>

<style>
  .admin-grid-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
  .admin-stat-card { background: #fff; border: 1px solid var(--border, #dde3de); border-radius: 12px; padding: 1.15rem 1.25rem; }
  .admin-stat-card .stat-num { font-size: 1.75rem; font-weight: 800; color: var(--charcoal, #262b28); line-height: 1.15; margin: 0.25rem 0; }
  .admin-stat-card .stat-label { font-size: 0.82rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--text-muted, #5c6660); }
  .admin-section-header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1.25rem; }
  .admin-pill-badge { display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.22rem 0.65rem; border-radius: 999px; font-size: 0.78rem; font-weight: 700; }
  .admin-pill-active { background: #e3f3e8; color: #1f5c35; }
  .admin-pill-paused { background: #f3ece8; color: #7a4432; }
  .admin-pill-scheduled { background: #e8eef6; color: #274c77; }
  .admin-pill-scope { background: var(--sage-light, #e8efe9); color: var(--sage-dark, #475e50); }
  .offer-admin-card { background: #fff; border: 1px solid var(--border, #dde3de); border-radius: 14px; padding: 1.35rem; margin-bottom: 1.15rem; box-shadow: 0 2px 8px rgba(0,0,0,0.03); }
  .offer-admin-card.is-paused { opacity: 0.82; border-style: dashed; }
  .offer-admin-top { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 1rem; margin-bottom: 0.75rem; }
  .offer-admin-actions { display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center; }
  .offer-meta-row { display: flex; flex-wrap: wrap; gap: 1rem; font-size: 0.86rem; color: var(--text-muted, #5c6660); margin: 0.65rem 0; }
  .admin-form-card { background: #fff; border: 2px solid var(--sage, #5f7a6a); border-radius: 14px; padding: 1.5rem; margin-bottom: 1.5rem; }
  .admin-btn-row-item { display: grid; grid-template-columns: 2fr 1.2fr 1fr auto; gap: 0.5rem; align-items: center; margin-bottom: 0.5rem; }
  .tips-filter-bar { display: flex; flex-wrap: wrap; gap: 0.65rem; align-items: center; justify-content: space-between; background: #fff; padding: 0.9rem 1.1rem; border-radius: 12px; border: 1px solid var(--border, #dde3de); margin-bottom: 1.15rem; }
  .tips-scope-pills { display: flex; flex-wrap: wrap; gap: 0.4rem; }
  .tips-scope-pill { padding: 0.35rem 0.75rem; border-radius: 999px; font-size: 0.84rem; font-weight: 700; text-decoration: none; border: 1px solid var(--border, #dde3de); color: var(--charcoal, #262b28); background: #faf8f4; }
  .tips-scope-pill.is-active { background: var(--sage, #5f7a6a); color: #fff; border-color: var(--sage, #5f7a6a); }
  .tip-admin-row { background: #fff; border: 1px solid var(--border, #dde3de); border-radius: 12px; padding: 1rem 1.2rem; margin-bottom: 0.75rem; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 1rem; align-items: flex-start; }
  .tip-admin-row.is-paused { opacity: 0.75; background: #faf9f7; }
  .tip-admin-main { flex: 1 1 420px; min-width: 0; }
  .tip-admin-body-preview { font-size: 0.9rem; color: var(--text-muted, #4f5853); margin: 0.4rem 0 0; line-height: 1.45; }
  .btn-danger-outline { background: #fff; color: #a63232; border: 1px solid #dfb4b4; }
  .btn-danger-outline:hover { background: #fdf2f2; }
  @media (max-width: 640px) {
    .admin-btn-row-item { grid-template-columns: 1fr; }
  }
</style>

<?php if ($flashSuccess !== ''): ?>
  <div class="admin-alert admin-alert-success" role="status" style="margin-bottom: 1.25rem;">
    <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php endif; ?>

<?php if ($flashError !== ''): ?>
  <div class="admin-alert admin-alert-error" role="alert" style="margin-bottom: 1.25rem;">
    <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php endif; ?>

<?php if ($resolvedTab === 'hub'): ?>
  <!-- ==================================================================== -->
  <!-- TAB 1: COMMAND CENTRE                                                -->
  <!-- ==================================================================== -->
  <div class="admin-section-header">
    <div>
      <span class="eyebrow">Overview</span>
      <h1 style="margin: 0.15rem 0 0;">Command Centre</h1>
    </div>
    <div class="offer-admin-actions">
      <a href="index.php?tab=offers" class="btn btn-primary btn-sm">Manage Offers (<?= count($offers) ?>)</a>
      <a href="index.php?tab=tips" class="btn btn-secondary btn-sm">Manage Tips (<?= count($tips) ?>)</a>
      <a href="stats.php" class="btn btn-secondary btn-sm">View Funnel Stats &rarr;</a>
    </div>
  </div>

  <div class="admin-grid-cards">
    <div class="admin-stat-card">
      <div class="stat-label">Live Special Offers</div>
      <div class="stat-num"><?= $activeOffersCount ?> <span style="font-size: 1rem; font-weight: 600; color: var(--text-muted);">/ <?= count($offers) ?></span></div>
      <a href="index.php?tab=offers" style="font-size: 0.85rem; font-weight: 700;">Edit dates, copy &amp; status &rarr;</a>
    </div>
    <div class="admin-stat-card">
      <div class="stat-label">Instructor Tips</div>
      <div class="stat-num"><?= $activeTipsCount ?> <span style="font-size: 1rem; font-weight: 600; color: var(--text-muted);">/ <?= count($tips) ?></span></div>
      <a href="index.php?tab=tips" style="font-size: 0.85rem; font-weight: 700;">Edit page &amp; Show Me/Tell Me tips &rarr;</a>
    </div>
    <div class="admin-stat-card">
      <div class="stat-label">Calendly Bookings Tracked</div>
      <div class="stat-num"><?= $totalBookings ?></div>
      <a href="stats.php" style="font-size: 0.85rem; font-weight: 700;">Open conversion breakdown &rarr;</a>
    </div>
    <div class="admin-stat-card">
      <div class="stat-label">Instructor Tip Opens</div>
      <div class="stat-num"><?= $totalTipOpens ?></div>
      <a href="stats.php" style="font-size: 0.85rem; font-weight: 700;">See helpfulness votes &rarr;</a>
    </div>
  </div>

  <div class="card card-accent-top">
    <h2 style="font-size: 1.2rem; margin-bottom: 0.5rem;">Quick Content Actions</h2>
    <p class="text-muted" style="margin-bottom: 1rem;">Changes made here write directly to your protected <code>admin/data/*.json</code> stores and publish sanitized active artifacts to <code>data/public-offers.json</code>, <code>data/public-tips.json</code>, and <code>js/instructors.js</code>.</p>
    <div class="offer-admin-actions">
      <a href="index.php?tab=offers" class="btn btn-sage">Special Offers (<?= count($offers) ?>)</a>
      <a href="index.php?tab=tips" class="btn btn-secondary">Instructor Tips (<?= count($tips) ?>)</a>
      <a href="index.php?tab=instructors" class="btn btn-secondary">Instructors</a>
      <a href="pricing-areas.php" class="btn btn-secondary">Pricing &amp; Coverage Areas</a>
      <a href="index.php?tab=theme" class="btn btn-secondary">Brand &amp; Theme Swatch</a>
    </div>
  </div>

<?php elseif ($resolvedTab === 'offers'): ?>
  <!-- ==================================================================== -->
  <!-- TAB 2: SPECIAL OFFERS                                                -->
  <!-- ==================================================================== -->
  <div class="admin-section-header">
    <div>
      <span class="eyebrow">Promotions &amp; Banners</span>
      <h1 style="margin: 0.15rem 0 0;">Special Offers</h1>
      <p class="text-muted" style="margin: 0.35rem 0 0;">Manage promotional banners displayed on <code>index.html</code> and <code>contact-us.html</code>. Master state in <code>admin/data/offers.json</code> &rarr; active offers published to <code>data/public-offers.json</code>.</p>
    </div>
    <div class="offer-admin-actions">
      <?php if (!$showNewOfferForm && !$editOffer): ?>
        <a href="index.php?tab=offers&amp;new_offer=1" class="btn btn-primary">+ Add New Offer</a>
      <?php endif; ?>
      <?php if (count($offers) === 0): ?>
        <form method="post" action="index.php?tab=offers" style="display:inline;">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pds_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="tab" value="offers">
          <input type="hidden" name="action" value="restore_default_offers">
          <button type="submit" class="btn btn-secondary">Restore 2 Default Offers</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($editOffer !== null || $showNewOfferForm):
      $formOffer = $editOffer ?? [
          'id' => '',
          'active' => true,
          'startDate' => date('Y-m-d'),
          'expiryDate' => date('Y-m-d', strtotime('+60 days')),
          'name' => '',
          'badge' => '',
          'offerPrice' => '',
          'headline' => '',
          'text' => '',
          'moreText' => '',
          'buttons' => [
              ['label' => 'Claim Offer (Automatic Lessons)', 'instructor' => 'martin', 'style' => 'sage'],
          ],
          'rulesLabel' => 'Offer Terms & Rules',
          'rules' => [
              'Subject to instructor availability.',
              'Standard 24-hour cancellation policy applies.',
          ],
      ];
      $formButtons = !empty($formOffer['buttons']) && is_array($formOffer['buttons'])
          ? $formOffer['buttons']
          : [['label' => '', 'instructor' => '', 'style' => 'sage']];
      $formRulesText = is_array($formOffer['rules'] ?? null) ? implode("\n", $formOffer['rules']) : '';
  ?>
    <div class="admin-form-card" id="offer-editor">
      <div class="admin-section-header" style="margin-bottom: 1rem;">
        <h2 style="margin: 0; font-size: 1.25rem;">
          <?= $editOffer ? 'Edit Offer: ' . htmlspecialchars($formOffer['name'], ENT_QUOTES, 'UTF-8') : 'Create New Special Offer' ?>
        </h2>
        <a href="index.php?tab=offers" class="btn btn-sm btn-secondary">Cancel</a>
      </div>

      <form method="post" action="index.php?tab=offers">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pds_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="tab" value="offers">
        <input type="hidden" name="action" value="save_offer">
        <input type="hidden" name="orig_offer_id" value="<?= htmlspecialchars((string)($formOffer['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">

        <div class="admin-form-grid">
          <div class="form-group">
            <div class="admin-label-row">
              <label for="offer_name">Offer Name *</label>
              <span class="admin-tip-badge" tabindex="0" data-tip="Internal admin title shown in this Offer list and in Conversion &amp; Funnel Stats reports.">?</span>
            </div>
            <input type="text" id="offer_name" name="name" class="form-control" required
                   value="<?= htmlspecialchars((string)($formOffer['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="e.g. 25 Year Anniversary Offer">
          </div>

          <div class="form-group">
            <div class="admin-label-row">
              <label for="offer_id">Offer Slug ID</label>
              <span class="admin-tip-badge" tabindex="0" data-tip="Unique URL &amp; analytics key (e.g. ?offer=jan-2027-anniversary-offer) used to pre-fill contact-us.html and track clicks/enquiries in stats.php.">?</span>
            </div>
            <input type="text" id="offer_id" name="offer_id" class="form-control"
                   value="<?= htmlspecialchars((string)($formOffer['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="auto-generated-from-name">
          </div>

          <div class="form-group">
            <div class="admin-label-row">
              <label for="offer_startDate">Start Date</label>
              <span class="admin-tip-badge" tabindex="0" data-tip="First date this offer appears on the live website when Active is ticked. Leave blank to go live immediately.">?</span>
            </div>
            <input type="date" id="offer_startDate" name="startDate" class="form-control"
                   value="<?= htmlspecialchars((string)($formOffer['startDate'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
          </div>

          <div class="form-group">
            <div class="admin-label-row">
              <label for="offer_expiryDate">Expiry Date</label>
              <span class="admin-tip-badge" tabindex="0" data-tip="Last date this offer stays visible on the live website. Automatically hides after this date passes.">?</span>
            </div>
            <input type="date" id="offer_expiryDate" name="expiryDate" class="form-control"
                   value="<?= htmlspecialchars((string)($formOffer['expiryDate'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
          </div>
        </div>

        <div class="admin-form-grid">
          <div class="form-group">
            <div class="admin-label-row">
              <label for="offer_badge">Banner Badge Text</label>
              <span class="admin-tip-badge" tabindex="0" data-tip="Short terracotta pill badge shown at the top-left of the promo card on index.html and contact-us.html (e.g. £50 OFF).">?</span>
            </div>
            <input type="text" id="offer_badge" name="badge" class="form-control"
                   value="<?= htmlspecialchars((string)($formOffer['badge'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="e.g. £50 OFF">
          </div>

          <div class="form-group">
            <div class="admin-label-row">
              <label for="offer_price">Enquiry Form Subject</label>
              <span class="admin-tip-badge" tabindex="0" data-tip="Summary phrase passed into the contact-us.html enquiry form dropdown/subject when a pupil clicks a Claim button.">?</span>
            </div>
            <input type="text" id="offer_price" name="offerPrice" class="form-control"
                   value="<?= htmlspecialchars((string)($formOffer['offerPrice'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="e.g. £50 off a 10-hour lesson block">
          </div>
        </div>

        <div class="form-group">
          <div class="admin-label-row">
            <label for="offer_headline">Banner Headline *</label>
            <span class="admin-tip-badge" tabindex="0" data-tip="Main bold heading displayed inside the Special Offer card on the Home page and Contact Us page.">?</span>
          </div>
          <input type="text" id="offer_headline" name="headline" class="form-control" required
                 value="<?= htmlspecialchars((string)($formOffer['headline'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="e.g. Purchase a 10 hour lesson block and get £50 off">
        </div>

        <div class="form-group">
          <div class="admin-label-row">
            <label for="offer_text">Subtitle / Validity Line</label>
            <span class="admin-tip-badge" tabindex="0" data-tip="Supporting subtext directly beneath the headline on the promo card (e.g. deadline or eligibility note).">?</span>
          </div>
          <input type="text" id="offer_text" name="text" class="form-control"
                 value="<?= htmlspecialchars((string)($formOffer['text'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="e.g. Lessons must be used before 31st March 2027">
        </div>

        <div class="form-group">
          <div class="admin-label-row">
            <label for="offer_moreText">Expanded &ldquo;Read more...&rdquo; Copy</label>
            <span class="admin-tip-badge" tabindex="0" data-tip="Revealed when a visitor clicks 'Read more...' on the Home page promo card (also logs a read_more metric in stats.php). Separate paragraphs with a blank line.">?</span>
          </div>
          <textarea id="offer_moreText" name="moreText" rows="5" class="form-control"><?= htmlspecialchars((string)($formOffer['moreText'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <div class="form-group">
          <div class="admin-label-row">
            <label>Claim CTA Buttons</label>
            <span class="admin-tip-badge" tabindex="0" data-tip="Action buttons rendered on the Home page promo card. Selecting Ian or Martin pre-selects that instructor and offer on contact-us.html.">?</span>
          </div>
          <div id="offerButtonsContainer">
            <?php foreach ($formButtons as $btn): ?>
              <div class="admin-btn-row-item">
                <input type="text" name="btn_label[]" class="form-control"
                       value="<?= htmlspecialchars((string)($btn['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="Button label (e.g. Claim Offer (Automatic Lessons))">
                <select name="btn_instructor[]" class="form-control">
                  <option value="" <?= ($btn['instructor'] ?? '') === '' ? 'selected' : '' ?>>General / Any Instructor</option>
                  <option value="ian" <?= ($btn['instructor'] ?? '') === 'ian' ? 'selected' : '' ?>>Ian (Manual)</option>
                  <option value="martin" <?= ($btn['instructor'] ?? '') === 'martin' ? 'selected' : '' ?>>Martin (Automatic)</option>
                </select>
                <select name="btn_style[]" class="form-control">
                  <option value="sage" <?= ($btn['style'] ?? 'sage') === 'sage' ? 'selected' : '' ?>>Sage Green</option>
                  <option value="primary" <?= ($btn['style'] ?? '') === 'primary' ? 'selected' : '' ?>>Terracotta / Primary</option>
                  <option value="secondary" <?= ($btn['style'] ?? '') === 'secondary' ? 'selected' : '' ?>>Secondary Outline</option>
                </select>
                <button type="button" class="btn btn-sm btn-danger-outline" onclick="this.parentElement.remove()">Remove</button>
              </div>
            <?php endforeach; ?>
          </div>
          <button type="button" class="btn btn-sm btn-secondary" onclick="addOfferButtonRow()">+ Add CTA Button</button>
        </div>

        <div class="admin-form-grid">
          <div class="form-group">
            <div class="admin-label-row">
              <label for="offer_rulesLabel">Rules Popover Heading</label>
              <span class="admin-tip-badge" tabindex="0" data-tip="Text shown on the info toggle pill next to the badge (default: 'Offer Terms &amp; Rules') and at the top of the hover/click rules popover.">?</span>
            </div>
            <input type="text" id="offer_rulesLabel" name="rulesLabel" class="form-control"
                   value="<?= htmlspecialchars((string)($formOffer['rulesLabel'] ?? 'Offer Terms & Rules'), ENT_QUOTES, 'UTF-8') ?>">
          </div>

          <div class="form-group">
            <div class="admin-label-row">
              <label for="offer_active_cb" style="display: inline-flex; align-items: center; gap: 0.5rem; cursor: pointer; min-height: 48px;">
                <input type="checkbox" id="offer_active_cb" name="active" value="1" <?= !empty($formOffer['active']) ? 'checked' : '' ?>>
                Active (publish to live site)
              </label>
              <span class="admin-tip-badge" tabindex="0" data-tip="Master switch. Unticked offers stay saved in admin/data/offers.json as drafts/paused and are excluded from public-offers.json.">?</span>
            </div>
          </div>
        </div>

        <div class="form-group">
          <div class="admin-label-row">
            <label for="offer_rules">Offer Terms &amp; Rules (one bullet per line)</label>
            <span class="admin-tip-badge" tabindex="0" data-tip="Bullet points displayed inside the Offer Terms &amp; Rules popover on both index.html and contact-us.html.">?</span>
          </div>
          <textarea id="offer_rules" name="rules" rows="4" class="form-control"><?= htmlspecialchars($formRulesText, ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <div class="offer-admin-actions">
          <button type="submit" class="btn btn-primary">Save &amp; Publish Offer</button>
          <a href="index.php?tab=offers" class="btn btn-secondary">Cancel</a>
        </div>
      </form>
    </div>

    <script>
      function addOfferButtonRow() {
        const wrap = document.getElementById('offerButtonsContainer');
        if (!wrap) return;
        const row = document.createElement('div');
        row.className = 'admin-btn-row-item';
        row.innerHTML = `
          <input type="text" name="btn_label[]" class="form-control" placeholder="Button label">
          <select name="btn_instructor[]" class="form-control">
            <option value="">General / Any Instructor</option>
            <option value="ian">Ian (Manual)</option>
            <option value="martin">Martin (Automatic)</option>
          </select>
          <select name="btn_style[]" class="form-control">
            <option value="sage" selected>Sage Green</option>
            <option value="primary">Terracotta / Primary</option>
            <option value="secondary">Secondary Outline</option>
          </select>
          <button type="button" class="btn btn-sm btn-danger-outline" onclick="this.parentElement.remove()">Remove</button>
        `;
        wrap.appendChild(row);
      }
    </script>
  <?php endif; ?>

  <?php if (count($offers) === 0): ?>
    <div class="card">
      <p>No special offers configured yet. Click <strong>+ Add New Offer</strong> or restore the 2 default offers.</p>
    </div>
  <?php else: ?>
    <?php foreach ($offers as $offer):
        $oid = (string)($offer['id'] ?? '');
        $isActive = !empty($offer['active']);
        $start = (string)($offer['startDate'] ?? '');
        $expiry = (string)($offer['expiryDate'] ?? '');
        $isExpired = ($expiry !== '' && $todayStr > $expiry);
        $isFuture = ($start !== '' && $todayStr < $start);
        $rawStats = $offerMetrics[$oid] ?? [];
        $stats = $rawStats['totals'] ?? [
            'read_more' => (int)($rawStats['read_more'] ?? 0),
            'claim' => (int)($rawStats['claim'] ?? 0),
            'form_submit' => (int)($rawStats['form_submit'] ?? 0),
        ];
    ?>
      <article class="offer-admin-card <?= $isActive ? '' : 'is-paused' ?>">
        <div class="offer-admin-top">
          <div>
            <div style="display: flex; flex-wrap: wrap; gap: 0.45rem; align-items: center; margin-bottom: 0.4rem;">
              <?php if ($isActive && !$isExpired && !$isFuture): ?>
                <span class="admin-pill-badge admin-pill-active">&#9679; Active (Live on Site)</span>
              <?php elseif ($isActive && $isFuture): ?>
                <span class="admin-pill-badge admin-pill-scheduled">&#9679; Active (Scheduled for <?= htmlspecialchars($start, ENT_QUOTES, 'UTF-8') ?>)</span>
              <?php elseif ($isActive && $isExpired): ?>
                <span class="admin-pill-badge admin-pill-paused">&#9679; Active Flagged (Expired <?= htmlspecialchars($expiry, ENT_QUOTES, 'UTF-8') ?>)</span>
              <?php else: ?>
                <span class="admin-pill-badge admin-pill-paused">&#9679; Paused (Hidden from public-offers.json)</span>
              <?php endif; ?>
              <span class="admin-pill-badge admin-pill-scope"><?= htmlspecialchars((string)($offer['badge'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
              <code style="font-size: 0.78rem; color: var(--text-muted);"><?= htmlspecialchars($oid, ENT_QUOTES, 'UTF-8') ?></code>
            </div>
            <h2 style="font-size: 1.2rem; margin: 0 0 0.25rem;"><?= htmlspecialchars((string)($offer['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h2>
            <p style="font-weight: 700; margin: 0 0 0.25rem; color: var(--charcoal);"><?= htmlspecialchars((string)($offer['headline'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
            <p class="text-muted" style="margin: 0; font-size: 0.92rem;"><?= htmlspecialchars((string)($offer['text'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
          </div>

          <div class="offer-admin-actions">
            <form method="post" action="index.php?tab=offers" style="display:inline;">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pds_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="tab" value="offers">
              <input type="hidden" name="action" value="toggle_offer">
              <input type="hidden" name="offer_id" value="<?= htmlspecialchars($oid, ENT_QUOTES, 'UTF-8') ?>">
              <button type="submit" class="btn btn-sm <?= $isActive ? 'btn-secondary' : 'btn-sage' ?>">
                <?= $isActive ? 'Pause Offer' : 'Activate Offer' ?>
              </button>
            </form>

            <a href="index.php?tab=offers&amp;edit_offer=<?= urlencode($oid) ?>#offer-editor" class="btn btn-sm btn-primary">Edit Dates &amp; Copy</a>

            <form method="post" action="index.php?tab=offers" style="display:inline;"
                  onsubmit="return confirm('Delete offer &quot;<?= htmlspecialchars(addslashes((string)($offer['name'] ?? $oid)), ENT_QUOTES, 'UTF-8') ?>&quot;?');">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pds_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="tab" value="offers">
              <input type="hidden" name="action" value="delete_offer">
              <input type="hidden" name="offer_id" value="<?= htmlspecialchars($oid, ENT_QUOTES, 'UTF-8') ?>">
              <button type="submit" class="btn btn-sm btn-danger-outline">Delete</button>
            </form>
          </div>
        </div>

        <div class="offer-meta-row">
          <span><strong>Start:</strong> <?= htmlspecialchars($start !== '' ? $start : 'Immediate', ENT_QUOTES, 'UTF-8') ?></span>
          <span><strong>Expiry:</strong> <?= htmlspecialchars($expiry !== '' ? $expiry : 'No expiry', ENT_QUOTES, 'UTF-8') ?></span>
          <span><strong>CTA Buttons:</strong> <?= count($offer['buttons'] ?? []) ?></span>
          <span><strong>Rules:</strong> <?= count($offer['rules'] ?? []) ?></span>
          <span><strong>Stats:</strong> <?= (int)$stats['read_more'] ?> reads &bull; <?= (int)$stats['claim'] ?> claims &bull; <?= (int)$stats['form_submit'] ?> enquiries</span>
        </div>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>

<?php elseif ($resolvedTab === 'tips'): ?>
  <!-- ==================================================================== -->
  <!-- TAB 3: INSTRUCTOR TIPS                                               -->
  <!-- ==================================================================== -->
  <div class="admin-section-header">
    <div>
      <span class="eyebrow">Contextual Learning Advice</span>
      <h1 style="margin: 0.15rem 0 0;">Instructor Tips (<?= count($tips) ?>)</h1>
      <p class="text-muted" style="margin: 0.35rem 0 0;">Master state stored in <code>admin/data/managed-tips.json</code> and active tips published to <code>data/public-tips.json</code>.</p>
    </div>
    <div class="offer-admin-actions">
      <a href="index.php?tab=tips&amp;new_tip=1#tip-editor" class="btn btn-primary">+ Add New Tip</a>
      <form method="post" action="index.php?tab=tips" style="display:inline;">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pds_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="tab" value="tips">
        <input type="hidden" name="action" value="sync_baseline_tips">
        <button type="submit" class="btn btn-secondary" title="Ensure all default tips from layout.js and show-me-tell-me.js exist in managed-tips.json">Sync Baseline Tips</button>
      </form>
    </div>
  </div>

  <?php if ($editTip !== null || $showNewTipForm):
      $formTip = $editTip ?? [
          'id' => '',
          'scope' => in_array($tipScopeFilter, ['page', 'show-me-tell-me', 'test-day'], true) ? $tipScopeFilter : 'page',
          'target' => 'index.html',
          'title' => '',
          'body' => '',
          'active' => true,
      ];
  ?>
    <div class="admin-form-card" id="tip-editor">
      <div class="admin-section-header" style="margin-bottom: 1rem;">
        <h2 style="margin: 0; font-size: 1.25rem;">
          <?= $editTip ? 'Edit Instructor Tip (' . htmlspecialchars((string)$formTip['id'], ENT_QUOTES, 'UTF-8') . ')' : 'Add New Instructor Tip' ?>
        </h2>
        <a href="index.php?tab=tips&amp;scope=<?= urlencode($tipScopeFilter) ?>" class="btn btn-sm btn-secondary">Cancel</a>
      </div>

      <form method="post" action="index.php?tab=tips&amp;scope=<?= urlencode($tipScopeFilter) ?>">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pds_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="tab" value="tips">
        <input type="hidden" name="action" value="save_tip">
        <input type="hidden" name="orig_tip_id" value="<?= htmlspecialchars((string)($formTip['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">

        <div class="admin-form-grid">
          <div class="form-group">
            <label for="tip_scope">Placement Scope *</label>
            <select id="tip_scope" name="scope" class="form-control">
              <option value="page" <?= ($formTip['scope'] ?? 'page') === 'page' ? 'selected' : '' ?>>Site Page Footer Panel (page)</option>
              <option value="show-me-tell-me" <?= ($formTip['scope'] ?? '') === 'show-me-tell-me' ? 'selected' : '' ?>>Show Me, Tell Me Question (show-me-tell-me)</option>
              <option value="test-day" <?= ($formTip['scope'] ?? '') === 'test-day' ? 'selected' : '' ?>>Test Day Guide Stage (test-day)</option>
            </select>
          </div>

          <div class="form-group">
            <label for="tip_target">Target Page / Question / Stage *</label>
            <input type="text" id="tip_target" name="target" list="tipTargetPresets" class="form-control" required
                   value="<?= htmlspecialchars((string)($formTip['target'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="e.g. index.html, Tell Me #2, Show Me #1, Stage 1">
            <datalist id="tipTargetPresets">
              <?php foreach ($pageTargets as $k => $lbl): ?>
                <option value="<?= htmlspecialchars($k, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8') ?></option>
              <?php endforeach; ?>
              <?php foreach ($smtmTargets as $k => $lbl): ?>
                <option value="<?= htmlspecialchars($k, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8') ?></option>
              <?php endforeach; ?>
              <?php foreach ($testDayTargets as $k => $lbl): ?>
                <option value="<?= htmlspecialchars($k, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8') ?></option>
              <?php endforeach; ?>
            </datalist>
          </div>
        </div>

        <div class="form-group">
          <label for="tip_title">Tip Heading / Title *</label>
          <input type="text" id="tip_title" name="title" class="form-control" required
                 value="<?= htmlspecialchars((string)($formTip['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="e.g. Mastering Clutch Control on Steep Borders Hills">
        </div>

        <div class="form-group">
          <label for="tip_body">Tip Copy * <span class="text-muted" style="font-weight: 400;">(Supports blank lines for paragraphs and <code>[Link Text](page.html)</code>)</span></label>
          <textarea id="tip_body" name="body" rows="5" class="form-control" required><?= htmlspecialchars((string)($formTip['body'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <div class="form-group">
          <label style="display: inline-flex; align-items: center; gap: 0.5rem; cursor: pointer; font-weight: 700;">
            <input type="checkbox" name="active" value="1" <?= ($formTip['active'] ?? true) !== false ? 'checked' : '' ?>>
            Active (published to live site)
          </label>
        </div>

        <div class="offer-admin-actions">
          <button type="submit" class="btn btn-primary">Save &amp; Publish Tip</button>
          <a href="index.php?tab=tips&amp;scope=<?= urlencode($tipScopeFilter) ?>" class="btn btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <div class="tips-filter-bar">
    <div class="tips-scope-pills" role="navigation" aria-label="Filter tips by scope">
      <a href="index.php?tab=tips&amp;scope=all<?= $tipSearchQuery !== '' ? '&amp;q=' . urlencode($tipSearchQuery) : '' ?>"
         class="tips-scope-pill <?= $tipScopeFilter === 'all' ? 'is-active' : '' ?>">
        All Tips (<?= count($tips) ?>)
      </a>
      <a href="index.php?tab=tips&amp;scope=page<?= $tipSearchQuery !== '' ? '&amp;q=' . urlencode($tipSearchQuery) : '' ?>"
         class="tips-scope-pill <?= $tipScopeFilter === 'page' ? 'is-active' : '' ?>">
        Page Tips (<?= $tipCountsByScope['page'] ?>)
      </a>
      <a href="index.php?tab=tips&amp;scope=show-me-tell-me<?= $tipSearchQuery !== '' ? '&amp;q=' . urlencode($tipSearchQuery) : '' ?>"
         class="tips-scope-pill <?= $tipScopeFilter === 'show-me-tell-me' ? 'is-active' : '' ?>">
        Show Me, Tell Me (<?= $tipCountsByScope['show-me-tell-me'] ?>)
      </a>
      <a href="index.php?tab=tips&amp;scope=test-day<?= $tipSearchQuery !== '' ? '&amp;q=' . urlencode($tipSearchQuery) : '' ?>"
         class="tips-scope-pill <?= $tipScopeFilter === 'test-day' ? 'is-active' : '' ?>">
        Test Day Stages (<?= $tipCountsByScope['test-day'] ?>)
      </a>
    </div>

    <form method="get" action="index.php" style="display: flex; gap: 0.45rem; align-items: center;">
      <input type="hidden" name="tab" value="tips">
      <input type="hidden" name="scope" value="<?= htmlspecialchars($tipScopeFilter, ENT_QUOTES, 'UTF-8') ?>">
      <input type="search" name="q" class="form-control" style="padding: 0.4rem 0.7rem; font-size: 0.88rem; min-width: 210px;"
             value="<?= htmlspecialchars($tipSearchQuery, ENT_QUOTES, 'UTF-8') ?>"
             placeholder="Filter by page, question or text...">
      <button type="submit" class="btn btn-sm btn-secondary">Search</button>
      <?php if ($tipSearchQuery !== ''): ?>
        <a href="index.php?tab=tips&amp;scope=<?= urlencode($tipScopeFilter) ?>" class="btn btn-sm btn-secondary">Clear</a>
      <?php endif; ?>
    </form>
  </div>

  <?php if (count($filteredTips) === 0): ?>
    <div class="card">
      <p>No instructor tips matched the current filter.</p>
    </div>
  <?php else: ?>
    <?php foreach ($filteredTips as $tip):
        $tid = (string)($tip['id'] ?? '');
        $tScope = (string)($tip['scope'] ?? 'page');
        $tTarget = (string)($tip['target'] ?? '');
        $tActive = ($tip['active'] ?? true) !== false;
        $vRec = $votesData['tips'][$tid] ?? $votesData[$tid] ?? ['good' => 0, 'bad' => 0];
        $tOpens = (int)($siteMetrics['instructor_tip']['opens'][$tid] ?? ($vRec['opens'] ?? 0));
    ?>
      <article class="tip-admin-row <?= $tActive ? '' : 'is-paused' ?>">
        <div class="tip-admin-main">
          <div style="display: flex; flex-wrap: wrap; gap: 0.4rem; align-items: center; margin-bottom: 0.35rem;">
            <span class="admin-pill-badge <?= $tActive ? 'admin-pill-active' : 'admin-pill-paused' ?>">
              <?= $tActive ? 'Active' : 'Paused' ?>
            </span>
            <span class="admin-pill-badge admin-pill-scope">
              <?= htmlspecialchars($tScope, ENT_QUOTES, 'UTF-8') ?>: <?= htmlspecialchars($tTarget, ENT_QUOTES, 'UTF-8') ?>
            </span>
            <code style="font-size: 0.76rem; color: var(--text-muted);"><?= htmlspecialchars($tid, ENT_QUOTES, 'UTF-8') ?></code>
            <?php if ($tOpens > 0 || !empty($vRec['good']) || !empty($vRec['bad'])): ?>
              <span style="font-size: 0.78rem; color: var(--text-muted); font-weight: 600;">
                &bull; <?= $tOpens ?> opens, &#128077; <?= (int)($vRec['good'] ?? 0) ?>, &#128078; <?= (int)($vRec['bad'] ?? 0) ?>
              </span>
            <?php endif; ?>
          </div>
          <h3 style="font-size: 1.05rem; margin: 0;"><?= htmlspecialchars((string)($tip['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h3>
          <p class="tip-admin-body-preview"><?= nl2br(htmlspecialchars((string)($tip['body'] ?? ''), ENT_QUOTES, 'UTF-8')) ?></p>
        </div>

        <div class="offer-admin-actions">
          <form method="post" action="index.php?tab=tips&amp;scope=<?= urlencode($tipScopeFilter) ?>" style="display:inline;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pds_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="tab" value="tips">
            <input type="hidden" name="action" value="toggle_tip">
            <input type="hidden" name="tip_id" value="<?= htmlspecialchars($tid, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="btn btn-sm <?= $tActive ? 'btn-secondary' : 'btn-sage' ?>">
              <?= $tActive ? 'Pause' : 'Enable' ?>
            </button>
          </form>

          <a href="index.php?tab=tips&amp;scope=<?= urlencode($tipScopeFilter) ?>&amp;edit_tip=<?= urlencode($tid) ?>#tip-editor" class="btn btn-sm btn-primary">Edit</a>

          <form method="post" action="index.php?tab=tips&amp;scope=<?= urlencode($tipScopeFilter) ?>" style="display:inline;"
                onsubmit="return confirm('Delete tip &quot;<?= htmlspecialchars(addslashes((string)($tip['title'] ?? $tid)), ENT_QUOTES, 'UTF-8') ?>&quot;?');">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pds_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="tab" value="tips">
            <input type="hidden" name="action" value="delete_tip">
            <input type="hidden" name="tip_id" value="<?= htmlspecialchars($tid, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="btn btn-sm btn-danger-outline">Delete</button>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>

<?php elseif ($resolvedTab === 'instructors'): ?>
  <!-- ==================================================================== -->
  <!-- TAB 4: INSTRUCTORS                                                   -->
  <!-- ==================================================================== -->
  <div class="admin-section-header">
    <div>
      <span class="eyebrow">Team Roster</span>
      <h1 style="margin: 0.15rem 0 0;">Instructors</h1>
      <p class="text-muted" style="margin: 0.35rem 0 0;">Stored in <code>admin/data/instructors.json</code> and published to <code>js/instructors.js</code>.</p>
    </div>
  </div>

  <form method="post" action="index.php?tab=instructors">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pds_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="tab" value="instructors">
    <input type="hidden" name="action" value="save_instructors">

    <?php foreach ($instructors as $inst):
        $iid = (string)$inst['id'];
    ?>
      <div class="offer-admin-card">
        <div class="admin-section-header" style="margin-bottom: 0.75rem;">
          <h2 style="margin: 0; font-size: 1.2rem;"><?= htmlspecialchars((string)$inst['name'], ENT_QUOTES, 'UTF-8') ?></h2>
          <label style="display: inline-flex; align-items: center; gap: 0.45rem; font-weight: 700; cursor: pointer;">
            <input type="checkbox" name="inst_active[<?= htmlspecialchars($iid, ENT_QUOTES, 'UTF-8') ?>]" value="1" <?= !empty($inst['active']) ? 'checked' : '' ?>>
            Accepting Enquiries
          </label>
        </div>

        <div class="admin-form-grid">
          <div class="form-group">
            <label>Display Name</label>
            <input type="text" name="inst_name[<?= htmlspecialchars($iid, ENT_QUOTES, 'UTF-8') ?>]" class="form-control"
                   value="<?= htmlspecialchars((string)$inst['name'], ENT_QUOTES, 'UTF-8') ?>">
          </div>
          <div class="form-group">
            <label>Role / Specialism</label>
            <input type="text" name="inst_role[<?= htmlspecialchars($iid, ENT_QUOTES, 'UTF-8') ?>]" class="form-control"
                   value="<?= htmlspecialchars((string)$inst['role'], ENT_QUOTES, 'UTF-8') ?>">
          </div>
          <div class="form-group">
            <label>Gearbox</label>
            <input type="text" name="inst_gearbox[<?= htmlspecialchars($iid, ENT_QUOTES, 'UTF-8') ?>]" class="form-control"
                   value="<?= htmlspecialchars((string)$inst['gearbox'], ENT_QUOTES, 'UTF-8') ?>">
          </div>
          <div class="form-group">
            <label>Tuition Vehicle</label>
            <input type="text" name="inst_car[<?= htmlspecialchars($iid, ENT_QUOTES, 'UTF-8') ?>]" class="form-control"
                   value="<?= htmlspecialchars((string)$inst['car'], ENT_QUOTES, 'UTF-8') ?>">
          </div>
          <div class="form-group">
            <label>Phone Number</label>
            <input type="text" name="inst_phone[<?= htmlspecialchars($iid, ENT_QUOTES, 'UTF-8') ?>]" class="form-control"
                   value="<?= htmlspecialchars((string)$inst['phone'], ENT_QUOTES, 'UTF-8') ?>">
          </div>
          <div class="form-group">
            <label>WhatsApp Number (International digits)</label>
            <input type="text" name="inst_whatsapp[<?= htmlspecialchars($iid, ENT_QUOTES, 'UTF-8') ?>]" class="form-control"
                   value="<?= htmlspecialchars((string)$inst['whatsapp'], ENT_QUOTES, 'UTF-8') ?>">
          </div>
        </div>

        <div class="form-group" style="margin-bottom: 0;">
          <label>Summary Bio</label>
          <textarea name="inst_bio[<?= htmlspecialchars($iid, ENT_QUOTES, 'UTF-8') ?>]" rows="3" class="form-control"><?= htmlspecialchars((string)$inst['bio'], ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>
      </div>
    <?php endforeach; ?>

    <button type="submit" class="btn btn-primary">Save Instructor Profiles</button>
  </form>

<?php elseif ($resolvedTab === 'theme'): ?>
  <!-- ==================================================================== -->
  <!-- TAB 5: BRAND & THEME SWATCH                                          -->
  <!-- ==================================================================== -->
  <div class="admin-section-header">
    <div>
      <span class="eyebrow">Appearance</span>
      <h1 style="margin: 0.15rem 0 0;">Brand &amp; Theme Swatch</h1>
      <p class="text-muted" style="margin: 0.35rem 0 0;">Tweak palette tokens, corner radii, and base typography with live preview. Publishes to <code>css/theme-overrides.css</code>.</p>
    </div>
  </div>

  <div class="admin-theme-grid">
    <div class="offer-admin-card" style="margin-bottom: 0;">
      <form method="post" action="index.php?tab=theme" id="themeSwatchForm">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pds_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="tab" value="theme">
        <input type="hidden" name="action" value="save_theme">

        <!-- 3 Pre-loaded Theme Presets -->
        <div class="admin-preset-bar">
          <span class="admin-nav-group-label">Pre-Loaded Themes:</span>
          <button type="button" class="btn btn-sm btn-secondary" data-preset="borders">Scottish Borders (Default)</button>
          <button type="button" class="btn btn-sm btn-secondary" data-preset="highland">Highland Heather &amp; Slate</button>
          <button type="button" class="btn btn-sm btn-secondary" data-preset="coastal">Coastal Berwick &amp; Ochre</button>
        </div>

        <!-- Individual Brand Colours -->
        <h2 style="font-size: 1.05rem; margin: 1.15rem 0 0.25rem;">Brand Palette Colours</h2>
        <div class="admin-swatch-inputs">
          <?php
          $swatches = [
              'sage' => 'Tweed Sage',
              'sageDark' => 'Sage Dark',
              'sageLight' => 'Sage Tint',
              'terracotta' => 'Salmon Terracotta',
              'brown' => 'Earth Brown',
              'cream' => 'Warm Cream Page',
              'charcoal' => 'Body Text',
          ];
          foreach ($swatches as $key => $label): ?>
            <label for="theme_<?= $key ?>">
              <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
              <input type="color" id="theme_<?= $key ?>" name="<?= $key ?>"
                     value="<?= htmlspecialchars((string)$theme[$key], ENT_QUOTES, 'UTF-8') ?>">
              <code id="hex_<?= $key ?>" style="font-size: 0.78rem; color: var(--text-muted);"><?= htmlspecialchars((string)$theme[$key], ENT_QUOTES, 'UTF-8') ?></code>
            </label>
          <?php endforeach; ?>
        </div>

        <!-- Radii, Border & Typography Sliders -->
        <h2 style="font-size: 1.05rem; margin: 1.35rem 0 0.25rem;">Corner Radii, Borders &amp; Scale</h2>
        <div class="admin-range-grid">
          <label for="theme_radiusMd">
            <span>Card Corner Radius: <strong id="val_radiusMd"><?= (int)$theme['radiusMd'] ?>px</strong></span>
            <input type="range" id="theme_radiusMd" name="radiusMd" min="0" max="28" step="2" value="<?= (int)$theme['radiusMd'] ?>">
          </label>
          <label for="theme_accentBorder">
            <span>Accent Top Border: <strong id="val_accentBorder"><?= (int)$theme['accentBorder'] ?>px</strong></span>
            <input type="range" id="theme_accentBorder" name="accentBorder" min="0" max="10" step="1" value="<?= (int)$theme['accentBorder'] ?>">
          </label>
          <label for="theme_fontSizePct">
            <span>Base Text Scale: <strong id="val_fontSizePct"><?= (int)$theme['fontSizePct'] ?>%</strong></span>
            <input type="range" id="theme_fontSizePct" name="fontSizePct" min="95" max="115" step="1" value="<?= (int)$theme['fontSizePct'] ?>">
          </label>
        </div>

        <div class="offer-admin-actions" style="margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid var(--border-subtle);">
          <button type="submit" class="btn btn-primary">Publish Theme Overrides</button>
        </div>
      </form>

      <form method="post" action="index.php?tab=theme" style="margin-top: 0.75rem;">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pds_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="tab" value="theme">
        <input type="hidden" name="action" value="reset_theme">
        <button type="submit" class="btn btn-sm btn-secondary">Reset to Default Palette</button>
      </form>
    </div>

    <!-- Sticky Live Preview Card -->
    <aside class="admin-swatch-preview-wrap" aria-label="Live theme preview">
      <div class="admin-swatch-stage" id="swatchStage">
        <div class="admin-swatch-header">
          <span class="eyebrow" id="prevEyebrow" style="margin-bottom: 0;">Live Theme Preview</span>
          <span style="font-size: 0.8rem; font-weight: 700; color: var(--text-muted);">Peebles Driving School</span>
        </div>

        <div class="admin-swatch-palette-strip">
          <div class="swatch-chip" id="chipSage" style="color: #fff;">Sage</div>
          <div class="swatch-chip" id="chipTerracotta" style="color: #fff;">Accent</div>
          <div class="swatch-chip" id="chipBrown" style="color: #fff;">Brown</div>
          <div class="swatch-chip" id="chipTint" style="border: 1px solid rgba(0,0,0,0.12);">Tint</div>
        </div>

        <div id="prevCard" style="background: #fff; border: 1px solid #e2ddd0; padding: 1.2rem; box-shadow: 0 4px 14px rgba(0,0,0,0.06);">
          <h3 id="prevHeading" style="margin: 0 0 0.4rem;">Automatic &amp; Manual Driving Lessons</h3>
          <p id="prevBody" style="margin: 0 0 1rem; line-height: 1.55;">
            Calm, structured tuition across Peebles, Innerleithen, and Galashiels test routes with DVSA-approved instructors.
          </p>
          <div style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
            <span id="prevBtnPrimary" style="display: inline-block; padding: 0.45rem 0.9rem; font-weight: 800; font-size: 0.88rem; color: #fff;">Book Lesson</span>
            <span id="prevBtnSage" style="display: inline-block; padding: 0.45rem 0.9rem; font-weight: 800; font-size: 0.88rem; color: #fff;">View Pricing</span>
          </div>
        </div>
      </div>
    </aside>
  </div>

  <script>
  (function () {
    const presets = {
      borders: {
        sage: '#6b8453', sageDark: '#576d43', sageLight: '#ebf0e6',
        terracotta: '#c84b27', brown: '#5b432c', cream: '#f9f8f3', charcoal: '#2e261f',
        radiusMd: 14, accentBorder: 4, fontSizePct: 105
      },
      highland: {
        sage: '#4e6e68', sageDark: '#39524d', sageLight: '#e4eeec',
        terracotta: '#8c4a6b', brown: '#2f3a44', cream: '#f6f7f8', charcoal: '#1f262c',
        radiusMd: 10, accentBorder: 4, fontSizePct: 105
      },
      coastal: {
        sage: '#3f6c78', sageDark: '#2e515b', sageLight: '#e3eff2',
        terracotta: '#c97828', brown: '#3b332b', cream: '#fbf9f4', charcoal: '#29241f',
        radiusMd: 18, accentBorder: 5, fontSizePct: 105
      }
    };

    const colorKeys = ['sage', 'sageDark', 'sageLight', 'terracotta', 'brown', 'cream', 'charcoal'];
    const radiusInput = document.getElementById('theme_radiusMd');
    const borderInput = document.getElementById('theme_accentBorder');
    const fontInput = document.getElementById('theme_fontSizePct');

    function updatePreview() {
      const vals = {};
      colorKeys.forEach(k => {
        const el = document.getElementById('theme_' + k);
        const hex = document.getElementById('hex_' + k);
        if (el) {
          vals[k] = el.value;
          if (hex) hex.textContent = el.value;
        }
      });

      const rMd = Number(radiusInput.value);
      const rSm = Math.round(rMd * 0.57);
      const bWidth = Number(borderInput.value);
      const fPct = Number(fontInput.value);

      document.getElementById('val_radiusMd').textContent = rMd + 'px';
      document.getElementById('val_accentBorder').textContent = bWidth + 'px';
      document.getElementById('val_fontSizePct').textContent = fPct + '%';

      const stage = document.getElementById('swatchStage');
      const card = document.getElementById('prevCard');
      const eyebrow = document.getElementById('prevEyebrow');
      const heading = document.getElementById('prevHeading');
      const body = document.getElementById('prevBody');
      const btnPri = document.getElementById('prevBtnPrimary');
      const btnSage = document.getElementById('prevBtnSage');

      stage.style.backgroundColor = vals.cream;
      stage.style.borderRadius = Math.round(rMd * 1.43) + 'px';

      document.getElementById('chipSage').style.backgroundColor = vals.sage;
      document.getElementById('chipTerracotta').style.backgroundColor = vals.terracotta;
      document.getElementById('chipBrown').style.backgroundColor = vals.brown;
      const chipTint = document.getElementById('chipTint');
      chipTint.style.backgroundColor = vals.sageLight;
      chipTint.style.color = vals.brown;

      eyebrow.style.backgroundColor = vals.sageLight;
      eyebrow.style.color = vals.sage;

      card.style.borderRadius = rMd + 'px';
      card.style.borderTop = bWidth + 'px solid ' + vals.sage;

      heading.style.color = vals.brown;
      body.style.color = vals.charcoal;
      body.style.fontSize = (fPct / 100) + 'rem';

      btnPri.style.backgroundColor = vals.terracotta;
      btnPri.style.borderRadius = rSm + 'px';
      btnSage.style.backgroundColor = vals.sage;
      btnSage.style.borderRadius = rSm + 'px';
    }

    colorKeys.forEach(k => {
      const el = document.getElementById('theme_' + k);
      if (el) el.addEventListener('input', updatePreview);
    });
    [radiusInput, borderInput, fontInput].forEach(el => {
      if (el) el.addEventListener('input', updatePreview);
    });

    document.querySelectorAll('[data-preset]').forEach(btn => {
      btn.addEventListener('click', () => {
        const p = presets[btn.dataset.preset];
        if (!p) return;
        colorKeys.forEach(k => {
          const el = document.getElementById('theme_' + k);
          if (el && p[k]) el.value = p[k];
        });
        radiusInput.value = p.radiusMd;
        borderInput.value = p.accentBorder;
        fontInput.value = p.fontSizePct;
        updatePreview();
      });
    });

    updatePreview();
  })();
  </script>
<?php endif; ?>

<?php pds_render_admin_footer(); ?>