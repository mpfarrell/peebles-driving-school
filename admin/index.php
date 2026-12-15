<?php
// ==========================================================================
// admin/index.php — Site Management Command Centre & Content Editors
// ==========================================================================
// CONTENTS & SECTIONS:
//   1. Bootstrap, Defaults & Domain Normalisers (Offers, Tips, Reviews, Instructors, Pricing)
//   2. POST Action Handlers (PRG Redirects & Atomic Public Snapshot Publishing)
//      - theme_activate / theme_save_custom / theme_delete_custom
//      - save_tips / toggle_tip / retire_tip / restore_tip
//      - save_offer / toggle_offer / delete_offer
//      - save_instructor / toggle_instructor
//      - save_reviews_settings / save_review / move_review / delete_review
//      - save_rate_intro / save_pricing_areas / save_service / move_service / delete_service
//   3. View Templates by Active Tab:
//      - hub         : Site Management Command Centre (3-Card Overview)
//      - reviews     : Pupil Reviews & Hero Rating Badge Manager
//      - theme       : Modular Theme Library & Swatch Studio
//      - tips        : Instructor Tips Manager (Floating Filter/Sort Bar + Cards)
//      - offers      : Special Offers Manager
//      - instructors : Central Instructor Registry (Collapsible Joiner/Edit Drawer)
//      - pricing     : Default Lesson Rate, Services Roster & Coverage Areas
//   4. Global Unsaved-Changes Guard Script
// ==========================================================================

require_once __DIR__ . '/includes/auth-layout.php';
pds_ensure_directories();

$validTabs = ['hub', 'offers', 'reviews', 'instructors', 'pricing', 'tips', 'theme'];
$rawInitialTab = $_GET['tab'] ?? 'hub';
$activeTab = in_array($rawInitialTab, $validTabs, true) ? (string)$rawInitialTab : 'hub';

function pds_truncate_text(string $text, int $maxChars = 180): string
{
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($text, 'UTF-8') > $maxChars
            ? mb_substr($text, 0, $maxChars, 'UTF-8') . '…'
            : $text;
    }
    if (preg_match_all('/./us', $text, $matches) && count($matches[0]) > $maxChars) {
        return implode('', array_slice($matches[0], 0, $maxChars)) . '…';
    }
    return $text;
}

function pds_slugify_offer_id(string $raw): string
{
    $slug = strtolower(trim($raw));
    $slug = preg_replace('/[^a-z0-9_-]+/', '-', $slug);
    return trim((string)$slug, '-_');
}

function pds_normalise_offer(array $raw): array
{
    $uid = trim((string)($raw['uid'] ?? ''));
    if ($uid === '') {
        $uid = 'off_' . substr(hash('sha256', (string)($raw['id'] ?? uniqid('', true))), 0, 12);
    }

    $buttons = $raw['buttons'] ?? null;
    if (!is_array($buttons)) {
        $buttons = [];
        $legacyLabel = trim((string)($raw['ctaLabel'] ?? ''));
        $legacyInst  = trim((string)($raw['instructor'] ?? 'all'));
        if ($legacyLabel !== '') {
            $buttons[] = [
                'label'      => $legacyLabel,
                'instructor' => $legacyInst !== '' ? $legacyInst : 'all',
                'style'      => 'sage',
            ];
        }
    }

    return [
        'uid'        => $uid,
        'id'         => (string)($raw['id'] ?? ''),
        'active'     => !empty($raw['active']),
        'startDate'  => (string)($raw['startDate'] ?? ''),
        'expiryDate' => (string)($raw['expiryDate'] ?? ($raw['expires'] ?? '')),
        'name'       => (string)($raw['name'] ?? ($raw['title'] ?? '')),
        'badge'      => (string)($raw['badge'] ?? ''),
        'offerPrice' => (string)($raw['offerPrice'] ?? ($raw['price'] ?? '')),
        'original'   => (string)($raw['original'] ?? ''),
        'headline'   => (string)($raw['headline'] ?? ($raw['subtitle'] ?? ($raw['title'] ?? ''))),
        'text'       => (string)($raw['text'] ?? ($raw['description'] ?? '')),
        'moreText'   => (string)($raw['moreText'] ?? ''),
        'buttons'    => array_values($buttons),
        'rulesLabel' => (string)($raw['rulesLabel'] ?? 'Offer Terms & Rules'),
        'rules'      => array_values(is_array($raw['rules'] ?? null) ? $raw['rules'] : (is_array($raw['terms'] ?? null) ? $raw['terms'] : [])),
        'updated_at' => (string)($raw['updated_at'] ?? ''),
    ];
}

function pds_normalise_tip(array $raw, string $fallbackKey = ''): array
{
    $id = trim((string)($raw['id'] ?? $fallbackKey));
    $scope = trim((string)($raw['scope'] ?? ''));

    if (!in_array($scope, ['page', 'test-day', 'show-me-tell-me'], true)) {
        if (str_starts_with($id, 'page-')) {
            $scope = 'page';
        } elseif (str_starts_with($id, 'tm-') || str_starts_with($id, 'sm-')) {
            $scope = 'show-me-tell-me';
        } else {
            $scope = 'test-day';
        }
    }

    $target = trim((string)($raw['target'] ?? ''));
    if ($target === '' && $scope === 'page' && str_starts_with($id, 'page-')) {
        $target = substr($id, 5) . '.html';
    }

    $retired   = !empty($raw['retired']);
    $titleB    = trim((string)($raw['title_b'] ?? ''));
    $bodyB     = str_replace("\r\n", "\n", trim((string)($raw['body_b'] ?? '')));
    $abEnabled = !empty($raw['ab_enabled']) && $titleB !== '' && $bodyB !== '';

    return [
        'id'         => $id,
        'scope'      => $scope,
        'target'     => $target,
        'title'      => trim((string)($raw['title'] ?? '')),
        'body'       => str_replace("\r\n", "\n", trim((string)($raw['body'] ?? ''))),
        'ab_enabled' => $abEnabled,
        'title_b'    => $titleB,
        'body_b'     => $bodyB,
        'active'     => $retired ? false : (array_key_exists('active', $raw) ? (bool)$raw['active'] : true),
        'retired'    => $retired,
        'retired_at' => (string)($raw['retired_at'] ?? ''),
        'updated_at' => (string)($raw['updated_at'] ?? ''),
    ];
}

function pds_load_managed_tips(string $privateFile, string $publicFile): array
{
    $raw = pds_read_json($privateFile, null);

    // Seed from existing data/public-tips.json if private file does not exist yet (zero hardcoded PHP defaults)
    if (!is_array($raw) || empty($raw)) {
        $publicRaw = pds_read_json($publicFile, []);
        if (is_array($publicRaw) && !empty($publicRaw)) {
            $seeded = [];
            foreach ($publicRaw as $k => $item) {
                if (!is_array($item)) continue;
                $norm = pds_normalise_tip($item, is_string($k) ? $k : '');
                if ($norm['id'] !== '') {
                    $seeded[] = $norm;
                }
            }
            if (!empty($seeded)) {
                pds_write_json_atomic($privateFile, $seeded);
                return $seeded;
            }
        }
        return [];
    }

    $list = [];
    foreach ($raw as $k => $item) {
        if (!is_array($item)) continue;
        $norm = pds_normalise_tip($item, is_string($k) ? $k : '');
        if ($norm['id'] !== '') {
            $list[] = $norm;
        }
    }
    return $list;
}

function pds_generate_next_tip_id(string $scope, string $target, string $smtmKind, array $existingTips): string
{
    $usedIds = [];
    foreach ($existingTips as $t) {
        $usedIds[strtolower((string)($t['id'] ?? ''))] = true;
    }

    if ($scope === 'page') {
        $slug = strtolower(trim($target));
        $slug = preg_replace('/\.html$/i', '', $slug);
        $slug = trim((string)preg_replace('/[^a-z0-9-]+/', '-', $slug), '-');
        $base = 'page-' . ($slug !== '' ? $slug : 'custom');
        if (!isset($usedIds[$base])) {
            return $base;
        }
        $n = 2;
        while (isset($usedIds[$base . '-' . $n])) {
            $n++;
        }
        return $base . '-' . $n;
    }

    if ($scope === 'test-day') {
        // Matches Stage N -> N.1, N.2... or td-01, td-02 if no stage number is given
        if (preg_match('/(\d+)/', $target, $m)) {
            $stage = (int)$m[1];
            $minor = 1;
            while (isset($usedIds[$stage . '.' . $minor])) {
                $minor++;
            }
            return $stage . '.' . $minor;
        }
        $n = 1;
        while (isset($usedIds[sprintf('td-%02d', $n)])) {
            $n++;
        }
        return sprintf('td-%02d', $n);
    }

    // show-me-tell-me: prefix tm- or sm-
    $prefix = ($smtmKind === 'sm') ? 'sm-' : 'tm-';
    $maxNum = 0;
    foreach ($existingTips as $t) {
        $tid = strtolower((string)($t['id'] ?? ''));
        if (preg_match('/^' . preg_quote($prefix, '/') . '(\d+)$/', $tid, $m)) {
            $maxNum = max($maxNum, (int)$m[1]);
        }
    }
    $next = max(1, $maxNum + 1);
    while (isset($usedIds[sprintf('%s%02d', $prefix, $next)])) {
        $next++;
    }
    return sprintf('%s%02d', $prefix, $next);
}

function pds_default_reviews_seed(): array
{
    return [
        'active'              => true,
        'rating'              => '5.0',
        'stars'               => 5,
        'reviewCountOverride' => 11,
        'perPage'             => 6,
        'googleProfileUrl'    => 'https://www.google.com/search?q=Peebles+Driving+School',
        'reviewsPageUrl'      => 'reviews.html',
        'items'               => [
            [
                'id'       => 'rev-gill-ross',
                'author'   => 'Gill Ross',
                'date'     => 'December 2026',
                'category' => 'Manual',
                'stars'    => 5,
                'text'     => 'Highly recommend Ian Cross',
            ],
            [
                'id'       => 'rev-ruhan-khan-sunny',
                'author'   => 'Ruhan Khan Sunny',
                'date'     => 'November 2026',
                'category' => 'Automatic',
                'stars'    => 5,
                'text'     => "I would like to say a big thank you to Peebles Driving School and especially my instructor, Martin, for helping me pass my driving test! \nMartin is an excellent instructor – very patient, friendly, supportive and professional. \nHe explained everything clearly, helped me improve my driving skills and gave me the confidence I needed to pass my test.\n I really appreciate all his hard work, guidance and encouragement throughout my lessons.\n Highly recommend Peebles Driving School and Martin to anyone looking to learn to drive.\n Thank you so much, Martin!\n Sunny 🚗🎉",
            ],
            [
                'id'       => 'rev-morty',
                'author'   => 'Morty',
                'date'     => 'July 2026',
                'category' => 'Practice Makes Perfect Book',
                'stars'    => 5,
                'text'     => "I highly recommend Peebles Driving School! I read Ian’s book, 'Practice Makes Perfect,' and it completely changed how I look at the road. \nIt made general driving concepts and positioning so much easier to understand. \nCombining the book's layout advice with excellent local instruction made a massive difference in my confidence. \nIf you are learning to drive in the area, this is absolutely the best place to go.",
            ],
            [
                'id'       => 'rev-viacheslav',
                'author'   => 'Viacheslav',
                'date'     => 'August 2026',
                'category' => 'Automatic',
                'stars'    => 5,
                'text'     => "I couldn’t recommend Martin enough. I started my driving lessons with absolutely ZERO driving experience - I had never properly driven a car before. Today, I passed my practical driving test in Galashiels! Martin is an excellent instructor - patient, calm, professional and brilliant at explaining everything in a simple and understandable way. Starting completely from scratch, he helped me build my confidence step by step and spent extra time working on the things I found most difficult, especially roundabouts and more complicated road situations.\n English is not my first language and my English isn’t perfect, but this was never a problem during our lessons. Martin always made sure I understood everything and explained things clearly and patiently whenever I needed it.\n What I appreciated most was that Martin didn’t just teach me how to pass the test - he taught me how to actually drive safely and confidently on my own. Whenever I was nervous or made mistakes, he stayed calm, explained exactly what went wrong and helped me improve without adding unnecessary pressure.\n I went from Zero driving experience to Passing my practical test in Galashiels, and I’m genuinely very grateful for all the time, patience, help and support Martin gave me throughout the whole process.\n If you’re looking for AUTOMATIC DRIVING LESSONS in PEEBLES, GALASHIELS or the surrounding areas, I absolutely recommend MARTIN. Brilliant instructor and genuinely a great person. Thank you for everything, Martin! 🚗🎉🙌",
            ],
            [
                'id'       => 'rev-ben-khalifah',
                'author'   => 'Ben Khalifah',
                'date'     => 'September 2026',
                'category' => 'Automatic',
                'stars'    => 5,
                'text'     => "I had an excellent experience taking my automatic driving lessons with Martin. He is very friendly and great chat and is a superb instructor. He helped me fix some bad habits I had built up from before and made me feel confident going into my test in Peebles. The service was easy to book and suited my schedule. The car was great- a renault zoe with 30k miles.\n I highly recommend peebles driving school and my instructor Martin.",
            ],
            [
                'id'       => 'rev-matthew',
                'author'   => 'Matthew',
                'date'     => 'December 2026',
                'category' => 'Manual',
                'stars'    => 5,
                'text'     => "Ian at Peebles Driving School was extremely patient, understanding and supportive with our son Harrison, giving him the confidence he needed to pass his driving test. We really appreciate Ian’s guidance, encouragement and calm approach throughout his lessons. We would highly recommend Ian and Peebles Driving School to anyone looking to learn to drive. Thank you, Ian!",
            ],
            [
                'id'       => 'rev-phoebe-black',
                'author'   => 'Phoebe_.Black_.',
                'date'     => 'December 2026',
                'category' => 'automatic',
                'stars'    => 5,
                'text'     => "I couldn’t recommend this driving school enough! The flexibility with lesson times made it so easy to fit lessons around my other commitments like school.\n My instructor was very patient, supportive and encouraging throughout. I’ve always felt comfortable, never pressured, and confident to ask questions and make mistakes while learning. The reassurance and support have made such a difference to my confidence with driving.\n I’ve had such a positive experience and would 100% recommend to anyone looking for a friendly, supportive driving school.",
            ],
            [
                'id'       => 'rev-emma',
                'author'   => 'Emma',
                'date'     => 'December 2026',
                'category' => 'automatic',
                'stars'    => 5,
                'text'     => "I would highly recommend Peebles Driving School and my instructor Martin to anyone looking to learn to drive an automatic.\n Martin is friendly, patient and supportive and always made me feel comfortable asking questions (no matter how silly they seemed!) and learning from my mistakes. Throughout my lessons, he explained everything clearly, gave me helpful advice and demonstrations, and took the time to go over anything I was unsure of. His encouragement and reassurance really helped me build my confidence, not only for my test but also for driving independently in the future.\n Thank you so much for everything Martin!! 🚗",
            ],
            [
                'id'       => 'rev-lidia-tpot',
                'author'   => 'Lidia Tpot',
                'date'     => 'December 2026',
                'category' => 'automatic',
                'stars'    => 5,
                'text'     => "Massive thank you to Martin at Peebles Driving School for helping me pass my test in Galashiels! He is a professional, knowledgeable, genuine and down-to-earth instructor.\n He has loads of patience and a brilliant sense of humour, which took all the stress out of learning and actually made lessons enjoyable.\n What I really liked is that he doesn't just teach you to pass the exam, he teaches you how to drive properly on real roads and be confident.\n He’s completely honest, never drags lessons out, and just wants to see you do well. Couldn't have asked for a better instructor! Highly recommended",
            ],
        ],
    ];
}

function pds_normalise_uk_phone(string $displayInput): array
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

function pds_normalise_instructor(array $raw): array
{
    $id    = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)($raw['id'] ?? ''))));
    $name  = trim((string)($raw['name'] ?? ucfirst($id)));
    $phone = trim((string)($raw['phone'] ?? ($raw['phoneDisplay'] ?? '')));
    $wa    = $phone !== ''
        ? pds_normalise_uk_phone($phone)['intl']
        : preg_replace('/\D+/', '', trim((string)($raw['whatsapp'] ?? ($raw['phoneIntl'] ?? ''))));

    return [
        'id'       => $id,
        'name'     => $name,
        'role'     => trim((string)($raw['role'] ?? ($raw['roleLabel'] ?? ''))),
        'gearbox'  => trim((string)($raw['gearbox'] ?? '')),
        'car'      => trim((string)($raw['car'] ?? '')),
        'phone'    => $phone,
        'whatsapp' => $wa,
        'active'   => array_key_exists('active', $raw) ? (bool)$raw['active'] : true,
    ];
}

function pds_load_instructors(string $privateJsonPath, string $publicJsPath): array
{
    $privateData = pds_read_json($privateJsonPath, null);
    if (is_array($privateData) && !empty($privateData)) {
        return array_values(array_filter(
            array_map('pds_normalise_instructor', $privateData),
            static fn($i) => $i['id'] !== ''
        ));
    }

    if (!is_file($publicJsPath)) {
        return [];
    }
    $js = (string)file_get_contents($publicJsPath);
    if (!preg_match('/window\.PDS_INSTRUCTORS\s*=\s*(\[[\s\S]*?\])\s*;/', $js, $m)) {
        return [];
    }

    $decoded = json_decode($m[1], true);
    if (!is_array($decoded)) {
        return [];
    }

    $list = array_values(array_filter(
        array_map('pds_normalise_instructor', $decoded),
        static fn($i) => $i['id'] !== ''
    ));

    if (!empty($list)) {
        pds_write_json_atomic($privateJsonPath, $list);
    }
    return $list;
}

function pds_load_or_seed_reviews(): array
{
    $data = pds_read_json(PDS_PRIVATE_REVIEWS_FILE, null);
    if (!is_array($data) || !isset($data['items']) || !is_array($data['items'])) {
        $data = pds_default_reviews_seed();
        pds_write_json_atomic(PDS_PRIVATE_REVIEWS_FILE, $data);
        pds_publish_public_reviews($data);
    }
    return $data;
}

function pds_default_site_config_seed(): array
{
    return [
        'hourlyRate'    => 45,
        'servicesIntro' => 'From your very first lesson to mock tests, refresher coaching, and high-speed dual carriageway confidence across Peebles and the Scottish Borders.',
        'services'      => [
            [
                'id'           => 'manual',
                'active'       => true,
                'pill'         => 'Manual Gearbox',
                'heading'      => 'Manual Driving Lessons',
                'description'  => 'Structured, patient manual driving lessons tailored to your pace with DVSA-approved instructors. Build confident clutch control, gear work, and hazard awareness across Peebles and surrounding areas, preparing you thoroughly for both the Peebles and Galashiels test centres.',
                'price'        => 45,
                'perHour'      => true,
                'priceSuffix'  => '',
                'ctaText'      => 'Book Manual Lessons →',
                'instructorId' => 'ian',
                'whatsappText' => "Hi Ian, I'd like to enquire about manual driving lessons with Peebles Driving School.",
            ],
            [
                'id'           => 'automatic',
                'active'       => true,
                'pill'         => 'Electric Automatic',
                'heading'      => 'Automatic Driving Lessons',
                'description'  => 'Learn to drive stress-free in our modern fully-electric automatic car. Ideal for nervous learners or anyone wanting a smoother, faster route to passing without clutch control. Covering Peeblesshire, Galashiels, Selkirk and surrounding villages, with full preparation for Peebles & Galashiels test centres.',
                'price'        => 45,
                'perHour'      => true,
                'priceSuffix'  => '',
                'ctaText'      => 'Book Automatic Lessons →',
                'instructorId' => 'martin',
                'whatsappText' => "Hi Martin, I'd like to enquire about automatic driving lessons with Peebles Driving School.",
            ],
            [
                'id'           => 'mockTest',
                'active'       => true,
                'pill'         => 'Exam Preparation',
                'heading'      => 'Mock Tests',
                'description'  => 'Experience realistic exam conditions before your practical test. Our mock tests follow genuine DVSA test routes, complete with independent driving, manoeuvres, and detailed feedback to pinpoint weak spots and settle test-day nerves before the real thing. Available in both automatic and manual cars.',
                'price'        => 45,
                'perHour'      => true,
                'priceSuffix'  => '',
                'ctaText'      => 'Book a Mock Test →',
                'instructorId' => '',
                'whatsappText' => "Hi Peebles Driving School, I'd like to enquire about booking a DVSA mock driving test.",
            ],
            [
                'id'           => 'refresher',
                'active'       => true,
                'pill'         => 'Full Licence Holders',
                'heading'      => 'Refresher Sessions',
                'description'  => 'Rebuild your confidence behind the wheel if you already hold a licence but feel rusty. Whether you need help with parallel parking, roundabouts, rural Scottish Borders roads, night driving, or dual carriageways, we tailor sessions to your goals in either a manual or automatic vehicle.',
                'price'        => 45,
                'perHour'      => true,
                'priceSuffix'  => '',
                'ctaText'      => 'Enquire About Refresher Lessons →',
                'instructorId' => '',
                'whatsappText' => "Hi Peebles Driving School, I'd like to enquire about refresher driving sessions.",
            ],
            [
                'id'           => 'motorway',
                'active'       => true,
                'pill'         => 'Faster Roads & Post-Test Skills',
                'heading'      => 'Motorway & Dual Carriageway Lessons',
                'description'  => 'Gain real-world confidence on faster roads after passing your test—or build advanced skills as a learner. Covering the A72, A703, Edinburgh City Bypass, and nearby motorways, we focus on safe overtaking, lane discipline, following distance, slip roads, and high-speed hazard perception.',
                'price'        => 45,
                'perHour'      => true,
                'priceSuffix'  => '',
                'ctaText'      => 'Enquire About Motorway Lessons →',
                'instructorId' => '',
                'whatsappText' => "Hi Peebles Driving School, I'd like to enquire about motorway and dual carriageway lessons.",
            ],
            [
                'id'           => 'passPlus',
                'active'       => true,
                'pill'         => 'DVSA Registered Scheme',
                'heading'      => 'Pass Plus',
                'description'  => 'Peebles Driving School is a DVSA Pass Plus registered driving school. Designed for newly qualified drivers in Peebles, Galashiels, and the Scottish Borders, this 6-module practical course builds real-world confidence in town traffic, all-weather conditions, rural A-roads, night driving, dual carriageways, and motorways — and may also help reduce first-year car insurance premiums.',
                'price'        => 300,
                'perHour'      => false,
                'priceSuffix'  => 'full course',
                'ctaText'      => 'Enquire About Pass Plus →',
                'instructorId' => '',
                'whatsappText' => "Hi Peebles Driving School, I'd like to enquire about the 6-module Pass Plus course.",
            ],
        ],
        'areas'         => ['Peebles', 'Innerleithen', 'Walkerburn', 'West Linton', 'Eddleston', 'Cardrona', 'Galashiels', 'Biggar', 'Selkirk'],
        'savedAreas'    => ['Peebles', 'Cardrona', 'Innerleithen', 'Walkerburn', 'Eddleston', 'West Linton', 'Skirling', 'Broughton', 'Biggar', 'Galashiels', 'Galashiels Test Area', 'Melrose', 'Selkirk', 'Penicuik'],
    ];
}

function pds_load_site_config(string $privatePath, string $publicJsPath): array
{
    $seed = pds_default_site_config_seed();
    $data = pds_read_json($privatePath, null);

    if (!is_array($data)) {
        $data = $seed;
        if (is_file($publicJsPath)) {
            $rawJs = (string)@file_get_contents($publicJsPath);
            if (preg_match('/window\.PDS_AREAS\s*=\s*(\[[\s\S]*?\])\s*;/', $rawJs, $am)) {
                $decodedAreas = json_decode($am[1], true);
                if (is_array($decodedAreas) && !empty($decodedAreas)) {
                    $data['areas'] = array_values(array_unique(array_map('trim', $decodedAreas)));
                    $data['savedAreas'] = array_values(array_unique(array_merge($data['areas'], $seed['savedAreas'])));
                }
            }
        }
        pds_write_json_atomic($privatePath, $data);
    }

    $data['hourlyRate']    = max(10, (int)($data['hourlyRate'] ?? 45));
    $data['servicesIntro'] = trim((string)($data['servicesIntro'] ?? $seed['servicesIntro']));
    if ($data['servicesIntro'] === '') {
        $data['servicesIntro'] = $seed['servicesIntro'];
    }
    $data['services']      = is_array($data['services'] ?? null) ? array_values($data['services']) : $seed['services'];
    $data['areas']         = is_array($data['areas'] ?? null) ? array_values($data['areas']) : $seed['areas'];
    $data['savedAreas']    = is_array($data['savedAreas'] ?? null)
        ? array_values(array_unique(array_merge($data['areas'], $data['savedAreas'])))
        : array_values(array_unique(array_merge($data['areas'], $seed['savedAreas'])));

    return $data;
}

function pds_redirect_with_flash(string $url, string $successMsg = '', string $errorMsg = ''): void
{
    if ($successMsg !== '') {
        $_SESSION['pds_flash_success'] = $successMsg;
    }
    if ($errorMsg !== '') {
        $_SESSION['pds_flash_error'] = $errorMsg;
    }
    header('Location: ' . $url, true, 303);
    exit;
}

$flashSuccess = (string)($_SESSION['pds_flash_success'] ?? '');
$flashError   = (string)($_SESSION['pds_flash_error'] ?? '');
unset($_SESSION['pds_flash_success'], $_SESSION['pds_flash_error']);

$bauChecklist    = [];
$privateInstructorsFile = defined('PDS_PRIVATE_INSTRUCTORS_FILE')
    ? PDS_PRIVATE_INSTRUCTORS_FILE
    : (__DIR__ . '/data/instructors.json');
$privateSiteConfigFile = defined('PDS_PRIVATE_SITE_CONFIG_FILE')
    ? PDS_PRIVATE_SITE_CONFIG_FILE
    : (__DIR__ . '/data/services-config.json');

$instructorsList = pds_load_instructors($privateInstructorsFile, PDS_PUBLIC_INSTRUCTORS_FILE);
$reviewsData     = pds_load_or_seed_reviews();
$siteConfig      = pds_load_site_config($privateSiteConfigFile, PDS_PUBLIC_SITE_CONFIG_FILE);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'admin_login') {
    $rawPostedTab = $_POST['tab'] ?? $_GET['tab'] ?? 'hub';
    if (in_array($rawPostedTab, $validTabs, true)) {
        $activeTab = (string)$rawPostedTab;
    }

    if (!pds_verify_csrf($_POST['csrf_token'] ?? '')) {
        $flashError = 'Invalid security token. Please refresh and try again.';
    } else {
        $postAction = $_POST['action'] ?? '';

        // 1a. Activate Preset or Custom Theme
        if ($postAction === 'theme_activate') {
            $activeTab   = 'theme';
            $targetTheme = trim((string)($_POST['theme_id'] ?? ''));
            $res         = pds_activate_theme($targetTheme);
            if (!empty($res['ok'])) {
                $activeMeta = $res['manifest']['themes'][$res['manifest']['activeTheme']] ?? null;
                $safeLabel  = htmlspecialchars((string)($activeMeta['label'] ?? $targetTheme), ENT_QUOTES, 'UTF-8');
                pds_redirect_with_flash('index.php?tab=theme', "Active public theme switched to <strong>{$safeLabel}</strong> and published to <code>data/themes-manifest.json</code>.");
            } else {
                $flashError = htmlspecialchars((string)($res['error'] ?? 'Could not activate theme.'), ENT_QUOTES, 'UTF-8');
            }
        }

        // 1b. Save Custom Theme CSS & Optionally Activate
        if ($postAction === 'theme_save_custom') {
            $activeTab   = 'theme';
            $label       = (string)($_POST['theme_label'] ?? '');
            $slugInput   = (string)($_POST['theme_slug'] ?? '');
            $activateNow = (($_POST['activate_now'] ?? '1') === '1');
            $tokens      = is_array($_POST['tokens'] ?? null) ? $_POST['tokens'] : [];

            $res = pds_save_custom_theme($label, $slugInput, $tokens, $activateNow);
            if (!empty($res['ok'])) {
                $safeLabel = htmlspecialchars((string)$res['label'], ENT_QUOTES, 'UTF-8');
                $safeSlug  = htmlspecialchars((string)$res['slug'], ENT_QUOTES, 'UTF-8');
                $msg = $activateNow
                    ? "Custom theme <strong>{$safeLabel}</strong> saved to <code>css/themes/custom/{$safeSlug}.css</code> and activated on the live website."
                    : "Custom theme <strong>{$safeLabel}</strong> saved to <code>css/themes/custom/{$safeSlug}.css</code> in your theme library.";
                pds_redirect_with_flash('index.php?tab=theme', $msg);
            } else {
                $flashError = htmlspecialchars((string)($res['error'] ?? 'Failed to save custom theme.'), ENT_QUOTES, 'UTF-8');
            }
        }

        // 1c. Delete Custom Theme (Presets Immutable; Active Deletion Falls Back to Base)
        if ($postAction === 'theme_delete_custom') {
            $activeTab  = 'theme';
            $targetSlug = trim((string)($_POST['theme_id'] ?? ''));
            $res        = pds_delete_custom_theme($targetSlug);
            if (!empty($res['ok'])) {
                $msg = !empty($res['fellBackBase'])
                    ? 'Custom theme deleted. Because it was active, the live site automatically reverted to <strong>Scottish Borders (Base)</strong>.'
                    : 'Custom theme deleted from your library.';
                pds_redirect_with_flash('index.php?tab=theme', $msg);
            } else {
                $flashError = htmlspecialchars((string)($res['error'] ?? 'Could not delete custom theme.'), ENT_QUOTES, 'UTF-8');
            }
        }

        // 3a. Save (Create or Update) Instructor Tip & Publish Public Snapshot
        if ($postAction === 'save_tips') {
            $activeTab  = 'tips';
            $tipsList   = pds_load_managed_tips(PDS_PRIVATE_TIPS_FILE, PDS_PUBLIC_TIPS_FILE);
            $origTipId  = trim((string)($_POST['orig_tip_id'] ?? ''));
            $scope      = trim((string)($_POST['tip_scope'] ?? 'page'));
            $smtmKind   = trim((string)($_POST['tip_smtm_kind'] ?? 'tm'));
            $title      = trim((string)($_POST['tip_title'] ?? ''));
            $body       = str_replace("\r\n", "\n", trim((string)($_POST['tip_body'] ?? '')));
            $abEnabled  = isset($_POST['tip_ab_enabled']);
            $titleB     = trim((string)($_POST['tip_title_b'] ?? ''));
            $bodyB      = str_replace("\r\n", "\n", trim((string)($_POST['tip_body_b'] ?? '')));
            $active     = isset($_POST['tip_active']);

            if (!in_array($scope, ['page', 'test-day', 'show-me-tell-me'], true)) {
                $scope = 'page';
            }

            if ($scope === 'page') {
                $target = trim((string)($_POST['tip_target_page'] ?? ''));
            } elseif ($scope === 'test-day') {
                $target = trim((string)($_POST['tip_target_stage'] ?? ''));
            } else {
                $target = trim((string)($_POST['tip_target_smtm'] ?? ''));
            }

            if ($title === '' || $body === '') {
                $flashError = 'Variant A Tip Title and Tip Copy are required.';
            } elseif ($abEnabled && ($titleB === '' || $bodyB === '')) {
                $flashError = 'Variant B Heading and Variant B Copy are both required when A/B Split Testing is enabled.';
            } else {
                $tipId = $origTipId !== ''
                    ? $origTipId
                    : pds_generate_next_tip_id($scope, $target, $smtmKind, $tipsList);

                if ($target === '') {
                    $target = $tipId;
                }

                $record = [
                    'id'         => $tipId,
                    'scope'      => $scope,
                    'target'     => $target,
                    'title'      => $title,
                    'body'       => $body,
                    'ab_enabled' => $abEnabled,
                    'title_b'    => $titleB,
                    'body_b'     => $bodyB,
                    'active'     => $active,
                    'retired'    => false,
                    'retired_at' => '',
                    'updated_at' => gmdate('c'),
                ];

                $updated = false;
                foreach ($tipsList as $idx => $existing) {
                    if (($existing['id'] ?? '') === $tipId) {
                        $tipsList[$idx] = $record;
                        $updated = true;
                        break;
                    }
                }

                if (!$updated) {
                    array_unshift($tipsList, $record);
                }

                if (pds_write_json_atomic(PDS_PRIVATE_TIPS_FILE, $tipsList)) {
                    pds_publish_public_tips($tipsList);
                    $safeId = htmlspecialchars($tipId, ENT_QUOTES, 'UTF-8');
                    $abNote = $abEnabled ? ' (A/B split test active)' : '';
                    $msg = $updated
                        ? "Updated instructor tip <code>{$safeId}</code>{$abNote} and published to <code>data/public-tips.json</code>."
                        : "Created instructor tip <code>{$safeId}</code>{$abNote} and published to <code>data/public-tips.json</code>.";
                    pds_redirect_with_flash('index.php?tab=tips', $msg);
                } else {
                    $flashError = 'Failed to save <code>admin/data/config/tips-config.json</code>. Check permissions.';
                }
            }
        }

        // 3b. Quick Pause / Reactivate Tip
        if ($postAction === 'toggle_tip') {
            $activeTab = 'tips';
            $targetId  = trim((string)($_POST['tip_id'] ?? ''));
            $tipsList  = pds_load_managed_tips(PDS_PRIVATE_TIPS_FILE, PDS_PUBLIC_TIPS_FILE);

            foreach ($tipsList as &$tip) {
                if (($tip['id'] ?? '') === $targetId && empty($tip['retired'])) {
                    $tip['active']     = !($tip['active'] ?? true);
                    $tip['updated_at'] = gmdate('c');
                    break;
                }
            }
            unset($tip);

            if (pds_write_json_atomic(PDS_PRIVATE_TIPS_FILE, $tipsList)) {
                pds_publish_public_tips($tipsList);
                pds_redirect_with_flash('index.php?tab=tips', 'Tip visibility updated and published to <code>data/public-tips.json</code>.');
            } else {
                $flashError = 'Failed to toggle tip status.';
            }
        }

        // 3c. Retire Tip (Logical Delete — kept in managed-tips.json for stats.php)
        if ($postAction === 'retire_tip') {
            $activeTab = 'tips';
            $targetId  = trim((string)($_POST['tip_id'] ?? ''));
            $tipsList  = pds_load_managed_tips(PDS_PRIVATE_TIPS_FILE, PDS_PUBLIC_TIPS_FILE);

            foreach ($tipsList as &$tip) {
                if (($tip['id'] ?? '') === $targetId) {
                    $tip['active']     = false;
                    $tip['retired']    = true;
                    $tip['retired_at'] = gmdate('c');
                    $tip['updated_at'] = gmdate('c');
                    break;
                }
            }
            unset($tip);

            if (pds_write_json_atomic(PDS_PRIVATE_TIPS_FILE, $tipsList)) {
                pds_publish_public_tips($tipsList);
                pds_redirect_with_flash('index.php?tab=tips', 'Tip retired (removed from live site, retained in <code>managed-tips.json</code> for stats).');
            } else {
                $flashError = 'Could not retire the selected tip.';
            }
        }

        // 3d. Restore Retired Tip
        if ($postAction === 'restore_tip') {
            $activeTab = 'tips';
            $targetId  = trim((string)($_POST['tip_id'] ?? ''));
            $tipsList  = pds_load_managed_tips(PDS_PRIVATE_TIPS_FILE, PDS_PUBLIC_TIPS_FILE);

            foreach ($tipsList as &$tip) {
                if (($tip['id'] ?? '') === $targetId) {
                    $tip['retired']    = false;
                    $tip['retired_at'] = '';
                    $tip['active']     = false; // Restores as Paused so you can review before going live
                    $tip['updated_at'] = gmdate('c');
                    break;
                }
            }
            unset($tip);

            if (pds_write_json_atomic(PDS_PRIVATE_TIPS_FILE, $tipsList)) {
                pds_publish_public_tips($tipsList);
                pds_redirect_with_flash('index.php?tab=tips', 'Tip restored as <strong>Paused</strong>. Click Reactivate when ready to publish live.');
            } else {
                $flashError = 'Could not restore the selected tip.';
            }
        }

        // 4. Save Special Offers & Publish Public Snapshot
        if ($postAction === 'save_offer') {
            $activeTab   = 'offers';
            $rawOffers   = pds_read_json(PDS_PRIVATE_OFFERS_FILE, []);
            $offers      = array_map('pds_normalise_offer', is_array($rawOffers) ? $rawOffers : []);

            $origUid     = trim((string)($_POST['orig_offer_uid'] ?? ''));
            $name        = trim((string)($_POST['offer_name'] ?? ''));
            $headline    = trim((string)($_POST['offer_headline'] ?? ''));
            $rawSlug     = trim((string)($_POST['offer_id'] ?? ''));
            $slug        = pds_slugify_offer_id($rawSlug !== '' ? $rawSlug : $name);

            if ($slug === '') {
                $slug = 'offer-' . bin2hex(random_bytes(3));
            }

            if ($name === '' || $headline === '') {
                $flashError = 'Offer Internal Name and Main Headline are required.';
            } else {
                $slugCollision = false;
                foreach ($offers as $existing) {
                    if ($existing['id'] === $slug && $existing['uid'] !== $origUid) {
                        $slugCollision = true;
                        break;
                    }
                }

                if ($slugCollision) {
                    $flashError = 'Duplicate Offer URL Slug <code>' . htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') . '</code> — another offer already uses this ID. Choose a unique slug to prevent overwriting.';
                } else {
                    $btnLabels = (array)($_POST['btn_label'] ?? []);
                    $btnInsts  = (array)($_POST['btn_instructor'] ?? []);
                    $btnStyles = (array)($_POST['btn_style'] ?? []);
                    $buttons   = [];

                    foreach ($btnLabels as $i => $lbl) {
                        $lbl = trim((string)$lbl);
                        if ($lbl === '') continue;
                        $instVal  = trim((string)($btnInsts[$i] ?? 'all'));
                        $styleVal = in_array(($btnStyles[$i] ?? 'sage'), ['sage', 'primary', 'secondary'], true)
                            ? (string)$btnStyles[$i]
                            : 'sage';
                        $buttons[] = [
                            'label'      => $lbl,
                            'instructor' => $instVal !== '' ? $instVal : 'all',
                            'style'      => $styleVal,
                        ];
                    }

                    $rulesRaw = str_replace("\r\n", "\n", (string)($_POST['offer_rules'] ?? ''));
                    $rules    = array_values(array_filter(array_map('trim', explode("\n", $rulesRaw)), static fn($r) => $r !== ''));

                    $record = [
                        'uid'        => $origUid !== '' ? $origUid : ('off_' . bin2hex(random_bytes(6))),
                        'id'         => $slug,
                        'active'     => isset($_POST['offer_active']),
                        'startDate'  => trim((string)($_POST['offer_start_date'] ?? '')),
                        'expiryDate' => trim((string)($_POST['offer_expiry_date'] ?? '')),
                        'name'       => $name,
                        'offerPrice' => trim((string)($_POST['offer_price'] ?? '')),
                        'original'   => trim((string)($_POST['offer_original'] ?? '')),
                        'badge'      => trim((string)($_POST['offer_badge'] ?? '')),
                        'headline'   => $headline,
                        'text'       => trim((string)($_POST['offer_text'] ?? '')),
                        'moreText'   => str_replace("\r\n", "\n", trim((string)($_POST['offer_more_text'] ?? ''))),
                        'buttons'    => $buttons,
                        'rulesLabel' => trim((string)($_POST['offer_rules_label'] ?? '')) ?: 'Offer Terms & Rules',
                        'rules'      => $rules,
                        'updated_at' => gmdate('c'),
                    ];

                    $updated = false;
                    if ($origUid !== '') {
                        foreach ($offers as $idx => $existing) {
                            if ($existing['uid'] === $origUid) {
                                $offers[$idx] = $record;
                                $updated = true;
                                break;
                            }
                        }
                    }

                    if (!$updated) {
                        array_unshift($offers, $record);
                    }

                    if (pds_write_json_atomic(PDS_PRIVATE_OFFERS_FILE, $offers)) {
                        pds_publish_public_offers($offers);
                        $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
                        $msg = $updated
                            ? "Updated offer <strong>{$safeName}</strong> (<code>{$slug}</code>) and published to <code>data/public-offers.json</code>."
                            : "Created new offer <strong>{$safeName}</strong> (<code>{$slug}</code>) and published to <code>data/public-offers.json</code>.";
                        pds_redirect_with_flash('index.php?tab=offers', $msg);
                    } else {
                        $flashError = 'Failed to write <code>admin/data/offers.json</code>. Check file permissions.';
                    }
                }
            }
        }

        // 4b. Quick Toggle Live / Paused Status on an Offer
        if ($postAction === 'toggle_offer') {
            $activeTab = 'offers';
            $targetUid = trim((string)($_POST['offer_uid'] ?? ''));
            $rawOffers = pds_read_json(PDS_PRIVATE_OFFERS_FILE, []);
            $offers    = array_map('pds_normalise_offer', is_array($rawOffers) ? $rawOffers : []);

            foreach ($offers as &$off) {
                if ($off['uid'] === $targetUid) {
                    $off['active']     = !$off['active'];
                    $off['updated_at'] = gmdate('c');
                    break;
                }
            }
            unset($off);

            if (pds_write_json_atomic(PDS_PRIVATE_OFFERS_FILE, $offers)) {
                pds_publish_public_offers($offers);
                pds_redirect_with_flash('index.php?tab=offers', 'Offer live status updated and published to <code>data/public-offers.json</code>.');
            } else {
                $flashError = 'Failed to update offer status.';
            }
        }

        // 4c. Delete Special Offer
        if ($postAction === 'delete_offer') {
            $activeTab = 'offers';
            $targetUid = trim((string)($_POST['offer_uid'] ?? ''));
            $rawOffers = pds_read_json(PDS_PRIVATE_OFFERS_FILE, []);
            $offers    = array_map('pds_normalise_offer', is_array($rawOffers) ? $rawOffers : []);
            $before    = count($offers);

            $offers = array_values(array_filter($offers, static fn($o) => $o['uid'] !== $targetUid));

            if (count($offers) < $before && pds_write_json_atomic(PDS_PRIVATE_OFFERS_FILE, $offers)) {
                pds_publish_public_offers($offers);
                pds_redirect_with_flash('index.php?tab=offers', 'Offer deleted and <code>data/public-offers.json</code> updated.');
            } else {
                $flashError = 'Could not delete the selected offer.';
            }
        }

        // 5. Toggle Instructor Active / Leaver Status
        if ($postAction === 'toggle_instructor') {
            $activeTab = 'instructors';
            $targetId = trim((string)($_POST['instructor_id'] ?? ''));
            foreach ($instructorsList as &$inst) {
                if ($inst['id'] === $targetId) {
                    $inst['active'] = !$inst['active'];
                    $safeName = htmlspecialchars($inst['name'], ENT_QUOTES, 'UTF-8');
                    $safeId   = htmlspecialchars($inst['id'], ENT_QUOTES, 'UTF-8');
                    if (!$inst['active']) {
                        $bauChecklist = [
                            "Instructor <strong>{$safeName}</strong> marked <strong>Inactive</strong> (historical stats preserved).",
                            "Remove <code>'{$safeId}'</code> from <code>\$INSTRUCTOR_ROUTES</code> in <code>send-message.php</code>.",
                            "Remove <code>{$safeId}.html</code> from <code>sitemap.xml</code> and add a 301 redirect in <code>.htaccess</code>.",
                        ];
                    } else {
                        $bauChecklist = [
                            "Instructor <strong>{$safeName}</strong> re-activated across site navigation &amp; booking dropdowns.",
                            "Verify their entry in <code>send-message.php</code> and <code>sitemap.xml</code> is active.",
                        ];
                    }
                    break;
                }
            }
            unset($inst);

            if (pds_publish_public_instructors($instructorsList)) {
                $msg = 'Updated instructor status in <code>admin/data/instructors.json</code> and published to <code>js/instructors.js</code>.';
                if (!empty($bauChecklist)) {
                    $msg .= '<ul style="margin:0.5rem 0 0 1.2rem; padding:0;"><li>' . implode('</li><li>', $bauChecklist) . '</li></ul>';
                }
                pds_redirect_with_flash('index.php?tab=instructors', $msg);
            } else {
                $flashError = 'Could not write instructor files — check permissions on <code>admin/data/</code> and <code>js/</code>.';
            }
        }

        // 6. Add or Edit Instructor
        if ($postAction === 'save_instructor') {
            $activeTab = 'instructors';
            $origId    = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)($_POST['orig_instructor_id'] ?? ''))));
            $rawId     = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)($_POST['id'] ?? ''))));
            $id        = $origId !== '' ? $origId : $rawId;
            $name      = trim((string)($_POST['name'] ?? ''));
            $role      = trim((string)($_POST['role'] ?? ''));
            $gearbox   = trim((string)($_POST['gearbox'] ?? ''));
            $car       = trim((string)($_POST['car'] ?? ''));
            $phoneRaw  = trim((string)($_POST['phone'] ?? ''));
            $phoneNorm = pds_normalise_uk_phone($phoneRaw);
            $active    = !empty($_POST['active']);

            if ($id === '' || $name === '' || $role === '' || $phoneNorm['display'] === '') {
                $flashError = 'Unique ID, Display Name, Tuition Role, and Mobile Number are required.';
            } else {
                $record = [
                    'id'       => $id,
                    'name'     => $name,
                    'role'     => $role,
                    'gearbox'  => $gearbox,
                    'car'      => $car,
                    'phone'    => $phoneNorm['display'],
                    'whatsapp' => $phoneNorm['intl'],
                    'active'   => $active,
                ];

                $isNew = true;
                foreach ($instructorsList as &$inst) {
                    if ($inst['id'] === $id) {
                        $isNew = false;
                        $inst  = $record;
                        break;
                    }
                }
                unset($inst);

                if ($isNew) {
                    $instructorsList[] = $record;
                    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
                    $safeId   = htmlspecialchars($id, ENT_QUOTES, 'UTF-8');
                    $bauChecklist = [
                        "<strong>Joiner Checklist for {$safeName}:</strong>",
                        "Duplicate <code>martin.html</code> &rarr; <code>{$safeId}.html</code> and update bio, vehicle, canonical URL, and meta tags.",
                        "Save a <code>4:5</code> portrait headshot (<code>800 &times; 1000 px</code>, &lt;150 KB) as <code>images/{$safeId}.webp</code>.",
                        "Add <code>'{$safeId}'</code> and email routing to <code>\$INSTRUCTOR_ROUTES</code> in <code>send-message.php</code>.",
                        "Add <code>https://www.peeblesdrivingschool.com/{$safeId}.html</code> to <code>sitemap.xml</code>.",
                    ];
                }

                if (pds_publish_public_instructors($instructorsList)) {
                    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
                    $msg = $isNew
                        ? "Added new instructor <strong>{$safeName}</strong> and published to <code>js/instructors.js</code>."
                        : "Updated instructor <strong>{$safeName}</strong> and published to <code>js/instructors.js</code>.";
                    if (!empty($bauChecklist)) {
                        $msg .= '<ul style="margin:0.5rem 0 0 1.2rem; padding:0;"><li>' . implode('</li><li>', $bauChecklist) . '</li></ul>';
                    }
                    pds_redirect_with_flash('index.php?tab=instructors', $msg);
                } else {
                    $flashError = 'Could not write instructor files — check permissions on <code>admin/data/</code> and <code>js/</code>.';
                }
            }
        }

        // 7. Save Global Pupil Reviews Settings
        if ($postAction === 'save_reviews_settings') {
            $activeTab = 'reviews';
            $ratingRaw = trim((string)($_POST['rating'] ?? '5.0'));
            $ratingClean = is_numeric($ratingRaw)
                ? number_format(max(1.0, min(5.0, (float)$ratingRaw)), 1, '.', '')
                : '5.0';
            $overrideRaw = trim((string)($_POST['reviewCountOverride'] ?? ''));

            $reviewsData['active']              = isset($_POST['active']) && $_POST['active'] === '1';
            $reviewsData['rating']              = $ratingClean;
            $reviewsData['stars']               = max(1, min(5, (int)($_POST['stars'] ?? 5)));
            $reviewsData['reviewCountOverride'] = ($overrideRaw === '') ? null : max(0, (int)$overrideRaw);
            $reviewsData['perPage']             = max(1, min(50, (int)($_POST['perPage'] ?? 6)));
            $reviewsData['googleProfileUrl']    = trim((string)($_POST['googleProfileUrl'] ?? 'https://www.google.com/search?q=Peebles+Driving+School'));

            if (pds_write_json_atomic(PDS_PRIVATE_REVIEWS_FILE, $reviewsData) && pds_publish_public_reviews($reviewsData)) {
                pds_redirect_with_flash('index.php?tab=reviews', 'Review rating &amp; hero badge settings saved and published to <code>js/reviews.js</code>.');
            } else {
                $flashError = 'Failed to write <code>admin/data/reviews.json</code> or <code>js/reviews.js</code>. Check file permissions.';
            }
        }

        // 8. Add or Edit Individual Pupil Review
        if ($postAction === 'save_review') {
            $activeTab = 'reviews';
            $origRevId = trim((string)($_POST['orig_review_id'] ?? ''));
            $author    = trim((string)($_POST['author'] ?? ''));
            $category  = trim((string)($_POST['category'] ?? 'Automatic'));
            if ($category === '') {
                $category = 'Peebles Driving School';
            }
            $stars     = max(1, min(5, (int)($_POST['stars'] ?? 5)));
            $text      = str_replace("\r\n", "\n", trim((string)($_POST['text'] ?? '')));
            $validMonths = [
                'January',
                'February',
                'March',
                'April',
                'May',
                'June',
                'July',
                'August',
                'September',
                'October',
                'November',
                'December'
            ];
            $dateRaw = trim((string)($_POST['date'] ?? ''));
            if (
                preg_match('/^([A-Za-z]+)\s+(\d{4})$/', $dateRaw, $m)
                && in_array(ucfirst(strtolower($m[1])), $validMonths, true)
                && (int)$m[2] >= 2026
                && (int)$m[2] <= 2040
            ) {
                $date = ucfirst(strtolower($m[1])) . ' ' . (int)$m[2];
            } else {
                $date = date('F Y');
            }

            if ($author === '' || $text === '') {
                $flashError = 'Pupil / Reviewer Name and Review Text are required.';
            } else {
                $revId = $origRevId !== '' ? $origRevId : ('rev-' . bin2hex(random_bytes(4)));
                $record = [
                    'id'       => $revId,
                    'author'   => $author,
                    'date'     => $date,
                    'category' => $category !== '' ? $category : 'Learner Review',
                    'stars'    => $stars,
                    'text'     => $text,
                ];

                $updated = false;
                if ($origRevId !== '') {
                    foreach ($reviewsData['items'] as $idx => $existingRev) {
                        if (($existingRev['id'] ?? '') === $origRevId) {
                            $reviewsData['items'][$idx] = $record;
                            $updated = true;
                            break;
                        }
                    }
                }
                if (!$updated) {
                    array_unshift($reviewsData['items'], $record);
                    if (isset($reviewsData['reviewCountOverride']) && is_int($reviewsData['reviewCountOverride'])) {
                        $reviewsData['reviewCountOverride']++;
                    }
                }

                if (pds_write_json_atomic(PDS_PRIVATE_REVIEWS_FILE, $reviewsData) && pds_publish_public_reviews($reviewsData)) {
                    $safeAuthor = htmlspecialchars($author, ENT_QUOTES, 'UTF-8');
                    $msg = $updated
                        ? "Updated review from <strong>{$safeAuthor}</strong> and published to <code>js/reviews.js</code>."
                        : "Added new review from <strong>{$safeAuthor}</strong> to the top of the list and published to <code>js/reviews.js</code>.";
                    pds_redirect_with_flash('index.php?tab=reviews', $msg);
                } else {
                    $flashError = 'Could not save review to <code>js/reviews.js</code> — check file permissions.';
                }
            }
        }

        // 9. Reorder Individual Pupil Review Up / Down / Bottom
        if ($postAction === 'move_review') {
            $activeTab = 'reviews';
            $revId = trim((string)($_POST['review_id'] ?? ''));
            $dir   = (string)($_POST['direction'] ?? 'up');
            $items = $reviewsData['items'];

            foreach ($items as $idx => $item) {
                if (($item['id'] ?? '') === $revId) {
                    $moved = false;

                    if ($dir === 'up' && $idx > 0) {
                        $tmp = $items[$idx - 1];
                        $items[$idx - 1] = $items[$idx];
                        $items[$idx] = $tmp;
                        $moved = true;
                    } elseif ($dir === 'down' && $idx < count($items) - 1) {
                        $tmp = $items[$idx + 1];
                        $items[$idx + 1] = $items[$idx];
                        $items[$idx] = $tmp;
                        $moved = true;
                    } elseif ($dir === 'bottom' && $idx < count($items) - 1) {
                        $targetItem = $items[$idx];
                        array_splice($items, $idx, 1);
                        $items[] = $targetItem;
                        $moved = true;
                    }

                    if ($moved) {
                        $reviewsData['items'] = array_values($items);
                        if (pds_write_json_atomic(PDS_PRIVATE_REVIEWS_FILE, $reviewsData) && pds_publish_public_reviews($reviewsData)) {
                            $flashMsg = ($dir === 'bottom')
                                ? 'Review moved to the bottom and published to <code>js/reviews.js</code>.'
                                : 'Review order updated and published to <code>js/reviews.js</code>.';
                            pds_redirect_with_flash('index.php?tab=reviews', $flashMsg);
                        } else {
                            $flashError = 'Failed to update review order.';
                        }
                    }
                    break;
                }
            }
        }

        // 10. Delete Individual Pupil Review
        if ($postAction === 'delete_review') {
            $activeTab = 'reviews';
            $revId = trim((string)($_POST['review_id'] ?? ''));
            $before = count($reviewsData['items']);
            $reviewsData['items'] = array_values(array_filter(
                $reviewsData['items'],
                static fn($r) => ($r['id'] ?? '') !== $revId
            ));

            if (count($reviewsData['items']) < $before && pds_write_json_atomic(PDS_PRIVATE_REVIEWS_FILE, $reviewsData) && pds_publish_public_reviews($reviewsData)) {
                pds_redirect_with_flash('index.php?tab=reviews', 'Pupil review deleted and <code>js/reviews.js</code> updated.');
            } else {
                $flashError = 'Could not delete the selected review.';
            }
        }

        // 11. Save Standard Hourly Rate & Services Page Intro
        if ($postAction === 'save_rate_intro') {
            $activeTab     = 'pricing';
            $hourlyRate    = max(10, min(500, (int)($_POST['hourly_rate'] ?? 45)));
            $servicesIntro = trim((string)($_POST['services_intro'] ?? ''));

            if ($servicesIntro === '') {
                $flashError = 'Please enter a Services Page Intro description before publishing.';
            } else {
                $siteConfig['hourlyRate']    = $hourlyRate;
                $siteConfig['servicesIntro'] = $servicesIntro;

                if (pds_publish_public_site_config($siteConfig)) {
                    pds_redirect_with_flash('index.php?tab=pricing', 'Published default hourly rate (&pound;' . $hourlyRate . '/hr) and Services page description to <code>js/services-config.js</code>.');
                } else {
                    $flashError = 'Could not write <code>admin/data/services-config.json</code> or <code>js/services-config.js</code>.';
                }
            }
        }

        // 11b. Save Staged Coverage Areas / Postcodes
        if ($postAction === 'save_pricing_areas') {
            $activeTab = 'pricing';
            $areasRaw  = (string)($_POST['coverage_areas'] ?? '');
            $savedRaw  = (string)($_POST['saved_areas_pool'] ?? '');

            $parseUniqueList = static function (string $raw): array {
                $seen = [];
                $out  = [];
                foreach (preg_split('/[\r\n,]+/', $raw) as $item) {
                    $clean = trim(preg_replace('/\s+/', ' ', (string)$item));
                    if ($clean === '') continue;
                    $key = function_exists('mb_strtolower') ? mb_strtolower($clean, 'UTF-8') : strtolower($clean);
                    if (!isset($seen[$key])) {
                        $seen[$key] = true;
                        $out[] = $clean;
                    }
                }
                return $out;
            };

            $liveAreas = $parseUniqueList($areasRaw);
            $poolAreas = $parseUniqueList($savedRaw);

            $poolKeys = [];
            foreach ($poolAreas as $p) {
                $poolKeys[function_exists('mb_strtolower') ? mb_strtolower($p, 'UTF-8') : strtolower($p)] = true;
            }
            foreach ($liveAreas as $la) {
                $lk = function_exists('mb_strtolower') ? mb_strtolower($la, 'UTF-8') : strtolower($la);
                if (!isset($poolKeys[$lk])) {
                    $poolKeys[$lk] = true;
                    $poolAreas[] = $la;
                }
            }

            if (empty($liveAreas)) {
                $flashError = 'Please keep at least one active coverage area/postcode before publishing.';
            } else {
                $siteConfig['areas']      = $liveAreas;
                $siteConfig['savedAreas'] = $poolAreas;

                if (pds_publish_public_site_config($siteConfig)) {
                    pds_redirect_with_flash('index.php?tab=pricing', 'Published coverage areas/postcodes to <code>js/services-config.js</code>.');
                } else {
                    $flashError = 'Could not write <code>admin/data/services-config.json</code> or <code>js/services-config.js</code>.';
                }
            }
        }

        // 12. Add or Edit Service Offering (PRG redirects back to saved/closed state)
        if ($postAction === 'save_service') {
            $activeTab    = 'pricing';
            $origId       = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($_POST['orig_service_id'] ?? '')));
            $heading      = trim((string)($_POST['srv_heading'] ?? ''));
            $pill         = trim((string)($_POST['srv_pill'] ?? ''));
            $description  = trim((string)($_POST['srv_description'] ?? ''));
            $price        = max(0, (float)($_POST['srv_price'] ?? 45));
            $perHour      = !empty($_POST['srv_per_hour']);
            $priceSuffix  = trim((string)($_POST['srv_price_suffix'] ?? ''));
            $ctaText      = trim((string)($_POST['srv_cta_text'] ?? 'Enquire Now →'));
            $instructorId = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)($_POST['srv_instructor_id'] ?? ''))));
            $whatsappText = trim((string)($_POST['srv_whatsapp_text'] ?? ''));
            $active       = !empty($_POST['srv_active']);

            $rawId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($_POST['srv_id'] ?? '')));
            if ($rawId === '' && $heading !== '') {
                $rawId = lcfirst(str_replace(' ', '', ucwords(preg_replace('/[^a-zA-Z0-9]+/', ' ', $heading))));
            }
            $id = $origId !== '' ? $origId : ($rawId !== '' ? $rawId : ('srv_' . bin2hex(random_bytes(3))));

            if ($heading === '' || $description === '') {
                $flashError = 'Service Heading and Description are required.';
            } else {
                $record = [
                    'id'           => $id,
                    'active'       => $active,
                    'pill'         => $pill,
                    'heading'      => $heading,
                    'description'  => $description,
                    'price'        => (fmod($price, 1.0) === 0.0) ? (int)$price : $price,
                    'perHour'      => $perHour,
                    'priceSuffix'  => $perHour ? '' : $priceSuffix,
                    'ctaText'      => $ctaText !== '' ? $ctaText : 'Enquire Now →',
                    'instructorId' => $instructorId,
                    'whatsappText' => $whatsappText,
                ];

                $updated = false;
                foreach ($siteConfig['services'] as $idx => $existing) {
                    if (($existing['id'] ?? '') === $id) {
                        $siteConfig['services'][$idx] = $record;
                        $updated = true;
                        break;
                    }
                }
                if (!$updated) {
                    $siteConfig['services'][] = $record;
                }

                if (pds_publish_public_site_config($siteConfig)) {
                    $safeH = htmlspecialchars($heading, ENT_QUOTES, 'UTF-8');
                    $msg = $updated
                        ? "Updated service <strong>{$safeH}</strong> and published to <code>js/services-config.js</code>."
                        : "Added service <strong>{$safeH}</strong> and published to <code>js/services-config.js</code>.";
                    pds_redirect_with_flash('index.php?tab=pricing', $msg);
                } else {
                    $flashError = 'Could not save service to <code>js/services-config.js</code>.';
                }
            }
        }

        // 13. Reorder Service Offering
        if ($postAction === 'move_service') {
            $activeTab = 'pricing';
            $sid = trim((string)($_POST['service_id'] ?? ''));
            $dir = (string)($_POST['direction'] ?? 'up');
            $services = $siteConfig['services'];

            foreach ($services as $idx => $srv) {
                if (($srv['id'] ?? '') === $sid) {
                    $swapIdx = ($dir === 'up') ? $idx - 1 : $idx + 1;
                    if (isset($services[$swapIdx])) {
                        $tmp = $services[$swapIdx];
                        $services[$swapIdx] = $services[$idx];
                        $services[$idx] = $tmp;
                        $siteConfig['services'] = array_values($services);
                        if (pds_publish_public_site_config($siteConfig)) {
                            pds_redirect_with_flash('index.php?tab=pricing', 'Service display order updated and published to <code>js/services-config.js</code>.');
                        }
                    }
                    break;
                }
            }
        }

        // 14. Delete Service Offering
        if ($postAction === 'delete_service') {
            $activeTab = 'pricing';
            $sid = trim((string)($_POST['service_id'] ?? ''));
            $before = count($siteConfig['services']);
            $siteConfig['services'] = array_values(array_filter(
                $siteConfig['services'],
                static fn($s) => ($s['id'] ?? '') !== $sid
            ));

            if (count($siteConfig['services']) < $before && pds_publish_public_site_config($siteConfig)) {
                pds_redirect_with_flash('index.php?tab=pricing', 'Service deleted and <code>js/services-config.js</code> updated.');
            } else {
                $flashError = 'Could not delete the selected service.';
            }
        }
    }
}

$themesManifest  = pds_get_themes_manifest();
$activeThemeMeta = $themesManifest['themes'][$themesManifest['activeTheme']] ?? ['label' => 'Scottish Borders (Base)', 'type' => 'preset'];
$offersList      = pds_read_json(PDS_PRIVATE_OFFERS_FILE, []);
$tipsList        = pds_load_managed_tips(PDS_PRIVATE_TIPS_FILE, PDS_PUBLIC_TIPS_FILE);
$votesMap        = pds_read_json(PDS_PRIVATE_VOTES_FILE, []);
$displayRevTotal = ($reviewsData['reviewCountOverride'] !== null)
    ? (int)$reviewsData['reviewCountOverride']
    : count($reviewsData['items']);

pds_render_admin_header('Admin Hub', $activeTab === 'hub' ? 'hub' : '', $activeTab);
?>

<?php if ($flashSuccess !== ''): ?>
    <div class="admin-alert admin-alert-success">
        <?= $flashSuccess ?>
        <?php if (!empty($bauChecklist)): ?>
            <ul style="margin:0.5rem 0 0 1.2rem; padding:0;">
                <?php foreach ($bauChecklist as $step): ?>
                    <li><?= $step ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="admin-alert admin-alert-error"><?= $flashError ?></div>
<?php endif; ?>

<?php if ($activeTab === 'hub'): ?>
    <section class="admin-section">
        <div class="admin-section-head">
            <div>
                <span class="eyebrow">Write-Private / Publish-Public Architecture</span>
                <h1>Site Management Command Centre</h1>
                <p class="text-muted">Private state stays locked in <code>admin/data/</code>; public pages load static snapshots from <code>data/</code>, <code>js/</code>, and <code>css/themes/</code>.</p>
            </div>
        </div>

        <div class="grid-3" style="align-items:stretch;">
            <!-- Card 1: Appearance -->
            <div class="card card-accent-top" style="display:flex; flex-direction:column; justify-content:space-between; margin:0;">
                <div>
                    <span class="eyebrow">Appearance</span>
                    <h3 style="margin-bottom:0.45rem;">Brand &amp; Theme Swatch</h3>
                    <p class="text-muted" style="margin:0;">
                        Active: <strong style="color:var(--text-main);"><?= htmlspecialchars((string)$activeThemeMeta['label'], ENT_QUOTES, 'UTF-8') ?></strong>
                        (<?= ucfirst((string)($activeThemeMeta['type'] ?? 'preset')) ?>)
                    </p>
                </div>
                <div style="display:flex; flex-wrap:wrap; gap:0.5rem; margin-top:1.35rem; padding-top:0.9rem; border-top:1px solid var(--border-subtle);">
                    <a href="index.php?tab=theme" class="btn btn-sm btn-primary" style="flex:1 1 auto; text-align:center;">Open Theme Studio &rarr;</a>
                </div>
            </div>

            <!-- Card 2: Content & Social Proof -->
            <div class="card card-accent-top" style="display:flex; flex-direction:column; justify-content:space-between; margin:0;">
                <div>
                    <span class="eyebrow">Content &amp; Social Proof</span>
                    <h3 style="margin-bottom:0.45rem;">Reviews, Offers &amp; Tips</h3>
                    <p class="text-muted" style="margin:0;">
                        <strong style="color:var(--text-main);"><?= htmlspecialchars((string)$reviewsData['rating'], ENT_QUOTES, 'UTF-8') ?>&#9733;</strong> (<?= $displayRevTotal ?> reviews) &bull;
                        <strong style="color:var(--text-main);"><?= count($offersList) ?></strong> offers &bull;
                        <strong style="color:var(--text-main);"><?= count($tipsList) ?></strong> tips
                    </p>
                </div>
                <div style="display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:0.45rem; margin-top:1.35rem; padding-top:0.9rem; border-top:1px solid var(--border-subtle);">
                    <a href="index.php?tab=reviews" class="btn btn-sm btn-secondary" style="text-align:center; padding-left:0.5rem; padding-right:0.5rem;">Reviews</a>
                    <a href="index.php?tab=offers" class="btn btn-sm btn-secondary" style="text-align:center; padding-left:0.5rem; padding-right:0.5rem;">Offers</a>
                    <a href="index.php?tab=tips" class="btn btn-sm btn-secondary" style="text-align:center; padding-left:0.5rem; padding-right:0.5rem;">Tips</a>
                </div>
            </div>

            <!-- Card 3: Operations & Analytics -->
            <div class="card card-accent-top" style="display:flex; flex-direction:column; justify-content:space-between; margin:0;">
                <div>
                    <span class="eyebrow">Operations &amp; Analytics</span>
                    <h3 style="margin-bottom:0.45rem;">Instructors, Services &amp; Stats</h3>
                    <p class="text-muted" style="margin:0;">
                        <strong style="color:var(--text-main);"><?= count(array_filter($instructorsList, fn($i) => !empty($i['active']))) ?></strong> active instructors &bull;
                        <strong style="color:var(--text-main);"><?= count($siteConfig['services']) ?></strong> services &bull;
                        <strong style="color:var(--text-main);"><?= count($siteConfig['areas']) ?></strong> live areas
                    </p>
                </div>
                <div style="display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:0.45rem; margin-top:1.35rem; padding-top:0.9rem; border-top:1px solid var(--border-subtle);">
                    <a href="index.php?tab=instructors" class="btn btn-sm btn-secondary" style="text-align:center; padding-left:0.5rem; padding-right:0.5rem;">Instructors</a>
                    <a href="index.php?tab=pricing" class="btn btn-sm btn-secondary" style="text-align:center; padding-left:0.5rem; padding-right:0.5rem;">Pricing</a>
                    <a href="stats.php" class="btn btn-sm btn-secondary" style="text-align:center; padding-left:0.5rem; padding-right:0.5rem;">Stats</a>
                </div>
            </div>
        </div>
    </section>

<?php elseif ($activeTab === 'reviews'): ?>
    <?php
    $editReview = null;
    if (isset($_GET['edit_review'])) {
        $targetRevId = (string)$_GET['edit_review'];
        foreach ($reviewsData['items'] as $r) {
            if (($r['id'] ?? '') === $targetRevId) {
                $editReview = $r;
                break;
            }
        }
    }
    $showNewReviewForm = isset($_GET['new_review']);
    ?>
    <section class="admin-section">
        <div class="admin-section-head">
            <div>
                <span class="eyebrow">Social Proof &amp; Google Rating</span>
                <h1>Pupil Reviews (<?= $displayRevTotal ?> Total &bull; <?= htmlspecialchars((string)$reviewsData['rating'], ENT_QUOTES, 'UTF-8') ?>&#9733;)</h1>
                <p class="text-muted">Master data stored in <code>admin/data/reviews.json</code> and published safely to <code>js/reviews.js</code> (backs up to <code>admin/data/backups/</code> on every save; quotes and line breaks are escaped automatically).</p>
            </div>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <?php if (!$showNewReviewForm && !$editReview): ?>
                    <a href="index.php?tab=reviews&amp;new_review=1#reviewEditorCard" class="btn btn-sm btn-primary">+ Add New Review</a>
                <?php endif; ?>
                <a href="../reviews.html" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-secondary">Preview Live Reviews Page &#8599;</a>
            </div>
        </div>

        <form method="post" class="card card-accent-top" id="siteReviewManagementForm" style="margin-bottom:1.5rem;">
            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
            <input type="hidden" name="tab" value="reviews">
            <input type="hidden" name="action" value="save_reviews_settings">

            <h3 style="margin-bottom:0.9rem;">Site Review Management</h3>

            <!-- Row 1: Google Score + Google Star Rating + Count Override + Reviews Per Page (Horizontal) -->
            <div style="display:flex; flex-wrap:wrap; gap:1rem; align-items:flex-start;">
                <div class="form-group" style="flex:0 0 135px; min-width:125px; margin-bottom:0.75rem;">
                    <div class="admin-label-row">
                        <label for="rev_rating">Google Score</label>
                        <span class="admin-tip-badge" tabindex="0" data-tip="Displayed on the Home page floating hero badge and the reviews.html top banner (e.g. 5.0 or 4.9).">?</span>
                    </div>
                    <input type="number" id="rev_rating" name="rating" class="form-control" step="0.1" min="1.0" max="5.0" required
                        value="<?= htmlspecialchars((string)$reviewsData['rating'], ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="form-group" style="flex:0 0 220px; min-width:205px; margin-bottom:0.75rem;">
                    <div class="admin-label-row">
                        <label for="rev_stars">Google Star Rating *</label>
                        <span class="admin-tip-badge" tabindex="0" data-tip="Number of solid ★ icons rendered next to the overall rating score on index.html and reviews.html.">?</span>
                    </div>
                    <div class="pds-star-picker" data-star-picker>
                        <select id="rev_stars" name="stars" class="form-control pds-star-native-select" aria-label="Google Star Rating">
                            <?php for ($s = 5; $s >= 1; $s--): ?>
                                <option value="<?= $s ?>" <?= (int)$reviewsData['stars'] === $s ? 'selected' : '' ?>>
                                    <?= $s ?> <?= $s === 1 ? 'Star' : 'Stars' ?> (<?= str_repeat('★', $s) . str_repeat('☆', 5 - $s) ?>)
                                </option>
                            <?php endfor; ?>
                        </select>

                        <div class="pds-star-custom" data-star-custom>
                            <button type="button" class="form-control pds-star-trigger" aria-haspopup="listbox" aria-expanded="false">
                                <span class="pds-star-label" data-star-trigger-label></span>
                                <span class="pds-star-caret" aria-hidden="true">▾</span>
                            </button>
                            <ul class="pds-star-menu" role="listbox" hidden>
                                <?php for ($s = 5; $s >= 1; $s--):
                                    $selected = (int)$reviewsData['stars'] === $s;
                                    $word = $s === 1 ? 'Star' : 'Stars';
                                ?>
                                    <li class="pds-star-option<?= $selected ? ' is-selected' : '' ?>"
                                        role="option"
                                        data-value="<?= $s ?>"
                                        aria-selected="<?= $selected ? 'true' : 'false' ?>">
                                        <span class="pds-star-text"><?= $s ?> <?= $word ?> (</span><span class="pds-star-glyphs"><?= str_repeat('★', $s) . str_repeat('☆', 5 - $s) ?></span><span class="pds-star-text">)</span>
                                    </li>
                                <?php endfor; ?>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="flex:0 0 175px; min-width:160px; margin-bottom:0.75rem;">
                    <div class="admin-label-row">
                        <label for="rev_count_override">Count Override</label>
                        <span class="admin-tip-badge" tabindex="0" data-tip="Set a custom total (e.g. 11) if some Google reviews have no written text, or leave blank to auto-count the written review cards below.">?</span>
                    </div>
                    <input type="number" id="rev_count_override" name="reviewCountOverride" class="form-control" min="0"
                        value="<?= $reviewsData['reviewCountOverride'] !== null ? (int)$reviewsData['reviewCountOverride'] : '' ?>"
                        placeholder="Auto (<?= count($reviewsData['items']) ?>)">
                    <small class="text-muted" style="display:block; margin-top:0.25rem; white-space:nowrap;">Showing <strong><?= $displayRevTotal ?></strong> (<?= count($reviewsData['items']) ?> cards)</small>
                </div>

                <div class="form-group" style="flex:0 0 185px; min-width:185px; margin-bottom:0.75rem;">
                    <div class="admin-label-row">
                        <label for="rev_per_page" style="white-space:nowrap;">Reviews Per Page</label>
                        <span class="admin-tip-badge" tabindex="0" data-tip="Controls how many review cards appear before pagination buttons appear on reviews.html (default: 6).">?</span>
                    </div>
                    <input type="number" id="rev_per_page" name="perPage" class="form-control" min="1" max="50" required
                        value="<?= (int)$reviewsData['perPage'] ?>">
                </div>
            </div>

            <!-- Row 2: Full-width "Leave a Review on Google" URL + Display Rating Badge Checkbox -->
            <div style="display:flex; flex-wrap:wrap; gap:1.25rem; align-items:flex-end; margin-top:0.35rem;">
                <div class="form-group" style="flex:1 1 540px; min-width:280px; margin-bottom:0;">
                    <div class="admin-label-row">
                        <label for="rev_google_url">&ldquo;Leave a Review on Google&rdquo; URL</label>
                        <span class="admin-tip-badge" tabindex="0" data-tip="Destination link for the 'Leave a Review on Google' CTA button at the top of reviews.html.">?</span>
                    </div>
                    <input type="url" id="rev_google_url" name="googleProfileUrl" class="form-control"
                        style="font-size:0.88rem;" required
                        value="<?= htmlspecialchars((string)$reviewsData['googleProfileUrl'], ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="form-group" style="flex:0 0 auto; margin-bottom:0; padding-bottom:0.5rem;">
                    <div class="admin-label-row" style="margin-bottom:0;">
                        <label for="rev_display_badge" style="display:inline-flex; align-items:center; gap:0.5rem; margin:0; cursor:pointer; font-weight:600; color:var(--text-main); white-space:nowrap;">
                            <input type="checkbox" id="rev_display_badge" name="active" value="1"
                                style="accent-color:var(--brand-sage, #3f7a4d); width:16px; height:16px; margin:0; cursor:pointer;"
                                <?= !empty($reviewsData['active']) ? 'checked' : '' ?>>
                            <span>Display Rating Badge</span>
                        </label>
                        <span class="admin-tip-badge" tabindex="0" data-tip="Toggles the floating Google rating card on index.html without deleting any reviews.">?</span>
                    </div>
                </div>
            </div>

            <div style="margin-top:1.15rem;">
                <button type="submit" class="btn btn-primary btn-sm">Save &amp; Publish Rating Settings</button>
            </div>
        </form>

        <style>
            .pds-star-picker {
                position: relative;
            }
            .pds-star-native-select {
                display: none !important;
            }
            .pds-star-custom {
                position: relative;
            }
            .pds-star-trigger {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 0.5rem;
                width: 100%;
                text-align: left;
                cursor: pointer;
                color: var(--text-main, #2E261F);
                background: var(--bg-surface, #FFFFFF);
            }
            .pds-star-text {
                color: var(--text-main, #2E261F);
                font-weight: 500;
            }
            .pds-star-glyphs {
                color: #E5A900;
                text-shadow: 0 0 1px rgba(146, 92, 0, 0.35);
                letter-spacing: 0.04em;
            }
            .pds-star-caret {
                color: var(--text-muted, #5C534B);
                font-size: 0.85rem;
                flex-shrink: 0;
            }
            .pds-star-menu {
                position: absolute;
                top: calc(100% + 4px);
                left: 0;
                right: 0;
                z-index: 50;
                margin: 0;
                padding: 0.25rem 0;
                list-style: none;
                background: var(--bg-surface, #FFFFFF);
                border: 1px solid var(--border-subtle, #D6CFC2);
                border-radius: var(--radius-md, 8px);
                box-shadow: 0 8px 20px rgba(46, 38, 31, 0.14);
            }
            .pds-star-option {
                padding: 0.45rem 0.75rem;
                cursor: pointer;
                display: flex;
                align-items: center;
            }
            .pds-star-option:hover,
            .pds-star-option:focus-visible {
                background: var(--bg-tint, #F3EFE6);
                outline: none;
            }
            .pds-star-option.is-selected {
                background: var(--brand-secondary-tint, #EBF0E6);
            }
        </style>

        <script>
            (function () {
                document.querySelectorAll('[data-star-picker]').forEach(function (picker) {
                    if (picker.dataset.starBound === '1') return;
                    picker.dataset.starBound = '1';

                    var select = picker.querySelector('select');
                    var custom = picker.querySelector('[data-star-custom]');
                    if (!select || !custom) return;

                    var trigger = custom.querySelector('.pds-star-trigger');
                    var triggerLabel = custom.querySelector('[data-star-trigger-label]');
                    var menu = custom.querySelector('.pds-star-menu');
                    var options = Array.from(menu.querySelectorAll('.pds-star-option'));

                    function syncFromSelect() {
                        var val = select.value;
                        var match = options.find(function (opt) { return opt.dataset.value === val; }) || options[0];
                        options.forEach(function (opt) {
                            var isSel = opt === match;
                            opt.classList.toggle('is-selected', isSel);
                            opt.setAttribute('aria-selected', isSel ? 'true' : 'false');
                        });
                        if (match && triggerLabel) {
                            triggerLabel.innerHTML = match.innerHTML;
                        }
                    }

                    function setOpen(open) {
                        menu.hidden = !open;
                        if (trigger) {
                            trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
                        }
                    }

                    if (trigger) {
                        trigger.addEventListener('click', function (e) {
                            e.preventDefault();
                            setOpen(menu.hidden);
                        });
                    }

                    options.forEach(function (opt) {
                        opt.addEventListener('click', function () {
                            select.value = opt.dataset.value;
                            select.dispatchEvent(new Event('change', { bubbles: true }));
                            syncFromSelect();
                            setOpen(false);
                            if (trigger) trigger.focus();
                        });
                    });

                    document.addEventListener('click', function (e) {
                        if (!picker.contains(e.target)) {
                            setOpen(false);
                        }
                    });

                    picker.addEventListener('keydown', function (e) {
                        if (e.key === 'Escape') {
                            setOpen(false);
                            if (trigger) trigger.focus();
                        }
                    });

                    syncFromSelect();
                });
            })();
        </script>

        <?php if ($editReview !== null || $showNewReviewForm):
            $formRev = $editReview ?? [
                'id'       => '',
                'author'   => '',
                'date'     => date('F Y'),
                'category' => 'Automatic',
                'stars'    => 5,
                'text'     => '',
            ];
        ?>
            <div class="card card-accent-top" id="reviewEditorCard" style="margin-bottom:1.5rem; border:2px solid var(--brand-sage);">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:1rem;">
                    <h3 style="margin:0;">
                        <?= $editReview ? 'Editing Review: ' . htmlspecialchars((string)$formRev['author'], ENT_QUOTES, 'UTF-8') : 'Add New Pupil Review' ?>
                    </h3>
                    <a href="index.php?tab=reviews" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                </div>

                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                    <input type="hidden" name="tab" value="reviews">
                    <input type="hidden" name="action" value="save_review">
                    <input type="hidden" name="orig_review_id" value="<?= htmlspecialchars((string)($formRev['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">

                    <div class="grid-2">
                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="rev_author">Pupil / Reviewer Name *</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Shown at the bottom of the review card next to the date and 'Verified on Google'.">?</span>
                            </div>
                            <input type="text" id="rev_author" name="author" class="form-control" required
                                value="<?= htmlspecialchars((string)($formRev['author'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. Sarah M.">
                        </div>

                        <?php
                        $hasExistingRevDate = !empty($formRev['date']);
                        $rawRevDate = trim((string)($formRev['date'] ?? date('F Y')));
                        $revMonths = [
                            'January',
                            'February',
                            'March',
                            'April',
                            'May',
                            'June',
                            'July',
                            'August',
                            'September',
                            'October',
                            'November',
                            'December'
                        ];
                        $selectedRevMonth = date('F');
                        $selectedRevYear  = (int)date('Y');
                        if ($hasExistingRevDate && preg_match('/^([A-Za-z]+)\s+(\d{4})$/', $rawRevDate, $dateMatches)) {
                            $matchedMonth = ucfirst(strtolower($dateMatches[1]));
                            if (in_array($matchedMonth, $revMonths, true)) {
                                $selectedRevMonth = $matchedMonth;
                            }
                            $selectedRevYear = (int)$dateMatches[2];
                        }
                        $minRevYear = min(2026, $selectedRevYear);
                        $maxRevYear = max(2040, $selectedRevYear);
                        ?>
                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="rev_date_month">Month &amp; Year *</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Month and year the review was left on Google (e.g. December 2026).">?</span>
                            </div>
                            <div style="display:grid; grid-template-columns:1.4fr 1fr; gap:0.6rem;">
                                <select id="rev_date_month" name="date_month" class="form-control" aria-label="Review Month" required>
                                    <?php foreach ($revMonths as $mName): ?>
                                        <option value="<?= htmlspecialchars($mName, ENT_QUOTES, 'UTF-8') ?>" <?= $mName === $selectedRevMonth ? ' selected' : '' ?>>
                                            <?= htmlspecialchars($mName, ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <select id="rev_date_year" name="date_year" class="form-control" aria-label="Review Year" required>
                                    <?php for ($y = $maxRevYear; $y >= $minRevYear; $y--): ?>
                                        <option value="<?= $y ?>" <?= $y === $selectedRevYear ? ' selected' : '' ?>>
                                            <?= $y ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <input type="hidden" id="rev_date" name="date"
                                value="<?= htmlspecialchars($selectedRevMonth . ' ' . $selectedRevYear, ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>

                    <div class="grid-2">
                        <?php
                        $revCategoryPresets = [
                            'Automatic',
                            'Manual',
                            'Pass Plus',
                            'Mock Test',
                            'Practice Makes Perfect Book',
                            'Refresher',
                            'Motorway / Dual Carriageway',
                        ];
                        $currentRevCategory = trim((string)($formRev['category'] ?? 'Automatic'));
                        $isPresetCategory = in_array($currentRevCategory, $revCategoryPresets, true);
                        ?>
                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="rev_category_select">Course / Category Tag</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Eyebrow pill shown at the top-left of the review card (choose a preset or enter a custom tag).">?</span>
                            </div>
                            <select id="rev_category_select" class="form-control">
                                <?php foreach ($revCategoryPresets as $preset): ?>
                                    <option value="<?= htmlspecialchars($preset, ENT_QUOTES, 'UTF-8') ?>" <?= ($isPresetCategory && $currentRevCategory === $preset) ? ' selected' : '' ?>>
                                        <?= htmlspecialchars($preset, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                                <option value="__other__" <?= (!$isPresetCategory && $currentRevCategory !== '') ? ' selected' : '' ?>>
                                    Other / Custom...
                                </option>
                            </select>
                            <input type="text" id="rev_category_custom" class="form-control"
                                style="margin-top:0.55rem;<?= (!$isPresetCategory && $currentRevCategory !== '') ? ' display:block;' : ' display:none;' ?>"
                                value="<?= htmlspecialchars(!$isPresetCategory ? $currentRevCategory : '', ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="Enter custom category tag...">
                            <input type="hidden" id="rev_category" name="category"
                                value="<?= htmlspecialchars($currentRevCategory !== '' ? $currentRevCategory : 'Automatic', ENT_QUOTES, 'UTF-8') ?>">
                        </div>

                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="rev_item_stars">Individual Star Rating *</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Star rating shown on this specific review card (1 to 5 stars).">?</span>
                            </div>
                            <div class="pds-star-picker" data-star-picker>
                                <select id="rev_item_stars" name="stars" class="form-control pds-star-native-select" aria-label="Individual Star Rating">
                                    <?php for ($s = 5; $s >= 1; $s--): ?>
                                        <option value="<?= $s ?>" <?= (int)($formRev['stars'] ?? 5) === $s ? 'selected' : '' ?>>
                                            <?= $s ?> <?= $s === 1 ? 'Star' : 'Stars' ?> (<?= str_repeat('★', $s) . str_repeat('☆', 5 - $s) ?>)
                                        </option>
                                    <?php endfor; ?>
                                </select>

                                <div class="pds-star-custom" data-star-custom>
                                    <button type="button" class="form-control pds-star-trigger" aria-haspopup="listbox" aria-expanded="false">
                                        <span class="pds-star-label" data-star-trigger-label></span>
                                        <span class="pds-star-caret" aria-hidden="true">▾</span>
                                    </button>
                                    <ul class="pds-star-menu" role="listbox" hidden>
                                        <?php for ($s = 5; $s >= 1; $s--):
                                            $selected = (int)($formRev['stars'] ?? 5) === $s;
                                            $word = $s === 1 ? 'Star' : 'Stars';
                                        ?>
                                            <li class="pds-star-option<?= $selected ? ' is-selected' : '' ?>"
                                                role="option"
                                                data-value="<?= $s ?>"
                                                aria-selected="<?= $selected ? 'true' : 'false' ?>">
                                                <span class="pds-star-text"><?= $s ?> <?= $word ?> (</span><span class="pds-star-glyphs"><?= str_repeat('★', $s) . str_repeat('☆', 5 - $s) ?></span><span class="pds-star-text">)</span>
                                            </li>
                                        <?php endfor; ?>
                                    </ul>
                                </div>
                            </div>

                            <style>
                                .pds-star-picker {
                                    position: relative;
                                }

                                .pds-star-native-select {
                                    display: none;
                                }

                                .pds-star-custom {
                                    position: relative;
                                }

                                .pds-star-trigger {
                                    display: flex;
                                    align-items: center;
                                    justify-content: space-between;
                                    gap: 0.5rem;
                                    width: 100%;
                                    text-align: left;
                                    cursor: pointer;
                                    color: var(--text-main, #2E261F);
                                }

                                .pds-star-text {
                                    color: var(--text-main, #2E261F);
                                    font-weight: 500;
                                }

                                .pds-star-glyphs {
                                    color: #E5A900;
                                    text-shadow: 0 0 1px rgba(146, 92, 0, 0.35);
                                    letter-spacing: 0.04em;
                                }

                                .pds-star-caret {
                                    color: var(--text-muted, #5C534B);
                                    font-size: 0.85rem;
                                    flex-shrink: 0;
                                }

                                .pds-star-menu {
                                    position: absolute;
                                    top: calc(100% + 4px);
                                    left: 0;
                                    right: 0;
                                    z-index: 50;
                                    margin: 0;
                                    padding: 0.25rem 0;
                                    list-style: none;
                                    background: var(--bg-surface, #FFFFFF);
                                    border: 1px solid var(--border-subtle, #D6CFC2);
                                    border-radius: var(--radius-md, 8px);
                                    box-shadow: 0 8px 20px rgba(46, 38, 31, 0.14);
                                }

                                .pds-star-option {
                                    padding: 0.45rem 0.75rem;
                                    cursor: pointer;
                                    display: flex;
                                    align-items: center;
                                }

                                .pds-star-option:hover,
                                .pds-star-option:focus-visible {
                                    background: var(--bg-tint, #F3EFE6);
                                    outline: none;
                                }

                                .pds-star-option.is-selected {
                                    background: var(--brand-secondary-tint, #EBF0E6);
                                }
                            </style>

                            <script>
                                (function() {
                                    document.querySelectorAll('[data-star-picker]').forEach(function(picker) {
                                        const select = picker.querySelector('select');
                                        const custom = picker.querySelector('[data-star-custom]');
                                        const trigger = custom.querySelector('.pds-star-trigger');
                                        const triggerLabel = custom.querySelector('[data-star-trigger-label]');
                                        const menu = custom.querySelector('.pds-star-menu');
                                        const options = Array.from(menu.querySelectorAll('.pds-star-option'));

                                        function syncFromSelect() {
                                            const val = select.value;
                                            const match = options.find(function(opt) {
                                                return opt.dataset.value === val;
                                            }) || options[0];
                                            options.forEach(function(opt) {
                                                const isSel = opt === match;
                                                opt.classList.toggle('is-selected', isSel);
                                                opt.setAttribute('aria-selected', isSel ? 'true' : 'false');
                                            });
                                            if (match) {
                                                triggerLabel.innerHTML = match.innerHTML;
                                            }
                                        }

                                        function setOpen(open) {
                                            menu.hidden = !open;
                                            trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
                                        }

                                        trigger.addEventListener('click', function(e) {
                                            e.preventDefault();
                                            setOpen(menu.hidden);
                                        });

                                        options.forEach(function(opt) {
                                            opt.addEventListener('click', function() {
                                                select.value = opt.dataset.value;
                                                select.dispatchEvent(new Event('change', {
                                                    bubbles: true
                                                }));
                                                syncFromSelect();
                                                setOpen(false);
                                                trigger.focus();
                                            });
                                        });

                                        document.addEventListener('click', function(e) {
                                            if (!picker.contains(e.target)) {
                                                setOpen(false);
                                            }
                                        });

                                        picker.addEventListener('keydown', function(e) {
                                            if (e.key === 'Escape') {
                                                setOpen(false);
                                                trigger.focus();
                                            }
                                        });

                                        syncFromSelect();
                                    });
                                })();
                            </script>
                        </div>
                    </div>

                    <div class="form-group">
                        <div class="admin-label-row">
                            <label for="rev_text">Review Text *</label>
                            <span class="admin-tip-badge" tabindex="0" data-tip="Paste the full Google review. Single quotes, double quotes, emojis, and multi-line paragraphs are encoded safely into js/reviews.js.">?</span>
                        </div>
                        <textarea id="rev_text" name="text" class="form-control" rows="5" required
                            placeholder="Paste the pupil's Google review here..."><?= htmlspecialchars((string)($formRev['text'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                        <button type="submit" class="btn btn-primary btn-sm">Save &amp; Publish Review</button>
                        <a href="index.php?tab=reviews" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:0.75rem;">
                <h3 style="margin:0;">Published Pupil Reviews (<?= count($reviewsData['items']) ?>)</h3>
                <?php if (!$showNewReviewForm && !$editReview): ?>
                    <a href="index.php?tab=reviews&amp;new_review=1#reviewEditorCard" class="btn btn-sm btn-sage">+ Add Review</a>
                <?php endif; ?>
            </div>

            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Reviewer &amp; Category</th>
                        <th>Review Excerpt</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($reviewsData['items'])): ?>
                        <tr>
                            <td colspan="4" class="text-muted">No written reviews stored yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php $totalRevItems = count($reviewsData['items']); ?>
                        <?php foreach ($reviewsData['items'] as $idx => $rev):
                            $rid = (string)($rev['id'] ?? ('rev-' . $idx));
                            $rStars = max(1, min(5, (int)($rev['stars'] ?? 5)));
                            $excerpt = pds_truncate_text((string)$rev['text'], 180);
                        ?>
                            <tr>
                                <td style="white-space:nowrap;">
                                    <div style="display:flex; gap:0.35rem; align-items:center;">
                                        <strong style="min-width:1.65rem;">#<?= $idx + 1 ?></strong>
                                        <?php if ($idx > 0): ?>
                                            <form method="post" style="margin:0; display:inline-flex;">
                                                <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                                <input type="hidden" name="tab" value="reviews">
                                                <input type="hidden" name="action" value="move_review">
                                                <input type="hidden" name="review_id" value="<?= htmlspecialchars($rid, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="direction" value="up">
                                                <button type="submit" class="pds-order-btn pds-order-up" title="Move up one position" aria-label="Move review up">&uarr;</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($idx < $totalRevItems - 1): ?>
                                            <form method="post" style="margin:0; display:inline-flex;">
                                                <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                                <input type="hidden" name="tab" value="reviews">
                                                <input type="hidden" name="action" value="move_review">
                                                <input type="hidden" name="review_id" value="<?= htmlspecialchars($rid, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="direction" value="down">
                                                <button type="submit" class="pds-order-btn pds-order-down" title="Move down one position" aria-label="Move review down">&darr;</button>
                                            </form>
                                            <form method="post" style="margin:0; display:inline-flex;">
                                                <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                                <input type="hidden" name="tab" value="reviews">
                                                <input type="hidden" name="action" value="move_review">
                                                <input type="hidden" name="review_id" value="<?= htmlspecialchars($rid, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="direction" value="bottom">
                                                <button type="submit" class="pds-order-btn pds-order-bottom" title="Move to bottom of list" aria-label="Move review to bottom">&#8675;</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars((string)$rev['author'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                    <span class="area-tag" style="font-size:0.75rem;"><?= htmlspecialchars((string)($rev['category'] ?? 'Learner Review'), ENT_QUOTES, 'UTF-8') ?></span>
                                    <div style="color:#d97706; font-size:0.85rem; margin-top:0.2rem;"><?= str_repeat('★', $rStars) . str_repeat('☆', 5 - $rStars) ?></div>
                                    <div class="text-muted" style="font-size:0.82rem;"><?= htmlspecialchars((string)$rev['date'], ENT_QUOTES, 'UTF-8') ?></div>
                                </td>
                                <td style="max-width:460px; font-size:0.9rem; line-height:1.45;">
                                    <?= nl2br(htmlspecialchars($excerpt, ENT_QUOTES, 'UTF-8')) ?>
                                </td>
                                <td style="white-space:nowrap;">
                                    <div style="display:flex; gap:0.4rem; flex-wrap:wrap;">
                                        <a href="index.php?tab=reviews&amp;edit_review=<?= urlencode($rid) ?>#reviewEditorCard" class="btn btn-sm btn-secondary">Edit</a>
                                        <form method="post" style="margin:0;"
                                            onsubmit="return confirm('Delete review from &quot;<?= htmlspecialchars(addslashes((string)$rev['author']), ENT_QUOTES, 'UTF-8') ?>&quot;?');">
                                            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                            <input type="hidden" name="tab" value="reviews">
                                            <input type="hidden" name="action" value="delete_review">
                                            <input type="hidden" name="review_id" value="<?= htmlspecialchars($rid, ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="btn btn-sm btn-secondary" style="color:#a63232;">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <script>
        (function() {
            var monthSel = document.getElementById('rev_date_month');
            var yearSel = document.getElementById('rev_date_year');
            var hiddenDate = document.getElementById('rev_date');
            if (monthSel && yearSel && hiddenDate) {
                function syncReviewDate() {
                    hiddenDate.value = monthSel.value + ' ' + yearSel.value;
                    hiddenDate.dispatchEvent(new Event('change', {
                        bubbles: true
                    }));
                }
                monthSel.addEventListener('change', syncReviewDate);
                yearSel.addEventListener('change', syncReviewDate);
                syncReviewDate();
            }

            /* Generates a free text field when "Other / Custom" review category is selected to allow for ad-hoc review types */
            var sel = document.getElementById('rev_category_select');
            var customInput = document.getElementById('rev_category_custom');
            var hiddenCat = document.getElementById('rev_category');
            if (!sel || !customInput || !hiddenCat) return;

            function syncCategory() {
                var isOther = sel.value === '__other__';
                customInput.style.setProperty('display', isOther ? 'block' : 'none', 'important');
                hiddenCat.value = isOther ? customInput.value.trim() : sel.value;
                hiddenCat.dispatchEvent(new Event('change', {
                    bubbles: true
                }));
            }

            sel.addEventListener('change', function() {
                syncCategory();
                if (sel.value === '__other__') {
                    customInput.focus();
                }
            });
            customInput.addEventListener('input', syncCategory);
            syncCategory();
        })();
    </script>

<?php elseif ($activeTab === 'theme'): ?>
    <?php
    $activeThemeId = $themesManifest['activeTheme'];
    $presets       = pds_get_theme_presets();
    $customThemes  = pds_get_custom_themes();

    $editId = trim((string)($_GET['edit_theme'] ?? $activeThemeId));
    if (isset($customThemes[$editId])) {
        $editorSeed     = $customThemes[$editId];
        $editorIsCustom = true;
    } elseif (isset($presets[$editId])) {
        $editorSeed     = $presets[$editId];
        $editorIsCustom = false;
    } else {
        $editorSeed     = $presets['base'];
        $editorIsCustom = false;
    }
    $t = $editorSeed['tokens'];
    $curRadius = $t['radius_style'] ?? 'classic';
    ?>
    <section class="admin-section">
        <div class="admin-section-head">
            <div>
                <span class="eyebrow">Modular Theme Engine</span>
                <h1>Public Theme Library &amp; Swatch Studio</h1>
                <p class="text-muted">Switch instantly between immutable presets or create and save standalone custom themes under <code>css/themes/custom/</code>. The Admin Portal stays pinned to core styles so you can always edit safely.</p>
            </div>
        </div>

        <!-- 1. Theme Catalogue (5 Immutable Presets + Saved Custom Themes) -->
        <div class="card card-accent-top" style="margin-bottom:1.5rem;">
            <h3 style="margin-top:0; margin-bottom:0.85rem;">1. Available Public Themes</h3>
            <div class="grid-3" style="gap:1rem;">
                <?php
                $catalogue = [];
                foreach ($presets as $id => $p) {
                    $catalogue[$id] = $p;
                }
                foreach ($customThemes as $id => $c) {
                    $catalogue[$id] = $c;
                }
                ?>
                <?php foreach ($catalogue as $id => $item):
                    $isActive = ($id === $activeThemeId);
                    $isPreset = (($item['type'] ?? 'preset') === 'preset');
                    $tok      = $item['tokens'];
                ?>
                    <div style="border:2px solid <?= $isActive ? 'var(--brand-sage)' : 'var(--border-subtle)' ?>; border-radius:var(--radius-md); padding:1rem; background:var(--bg-surface); display:flex; flex-direction:column; justify-content:space-between; gap:0.85rem;">
                        <div>
                            <div style="display:flex; align-items:center; justify-content:space-between; gap:0.5rem; margin-bottom:0.5rem;">
                                <strong style="color:var(--text-main); font-size:1rem;">
                                    <?= htmlspecialchars((string)$item['label'], ENT_QUOTES, 'UTF-8') ?>
                                </strong>
                                <?php if ($isActive): ?>
                                    <span style="background:var(--brand-sage); color:#fff; font-size:0.72rem; font-weight:800; padding:0.2rem 0.55rem; border-radius:999px; text-transform:uppercase;">Active</span>
                                <?php elseif ($isPreset): ?>
                                    <span style="background:var(--bg-tint); color:var(--text-muted); font-size:0.72rem; font-weight:800; padding:0.2rem 0.55rem; border-radius:999px; text-transform:uppercase;">Preset</span>
                                <?php else: ?>
                                    <span style="background:#FBE9E3; color:var(--brand-terracotta-dark, #96482B); font-size:0.72rem; font-weight:800; padding:0.2rem 0.55rem; border-radius:999px; text-transform:uppercase;">Custom</span>
                                <?php endif; ?>
                            </div>

                            <!-- Swatch Preview Dots -->
                            <div style="display:flex; align-items:center; gap:0.45rem; margin-bottom:0.45rem;" aria-label="Theme colour swatches">
                                <span title="Primary" style="width:22px; height:22px; border-radius:50%; background:<?= htmlspecialchars((string)$tok['brand_primary'], ENT_QUOTES, 'UTF-8') ?>; border:1px solid rgba(0,0,0,0.15);"></span>
                                <span title="Secondary" style="width:22px; height:22px; border-radius:50%; background:<?= htmlspecialchars((string)$tok['brand_secondary'], ENT_QUOTES, 'UTF-8') ?>; border:1px solid rgba(0,0,0,0.15);"></span>
                                <span title="Accent" style="width:22px; height:22px; border-radius:50%; background:<?= htmlspecialchars((string)$tok['brand_accent'], ENT_QUOTES, 'UTF-8') ?>; border:1px solid rgba(0,0,0,0.15);"></span>
                                <span title="Page Background" style="width:22px; height:22px; border-radius:50%; background:<?= htmlspecialchars((string)$tok['bg_page'], ENT_QUOTES, 'UTF-8') ?>; border:1px solid rgba(0,0,0,0.2);"></span>
                            </div>
                            <small style="color:var(--text-muted); font-family:monospace; font-size:0.76rem; word-break:break-all;">
                                <?= htmlspecialchars((string)$item['href'], ENT_QUOTES, 'UTF-8') ?>
                            </small>
                        </div>

                        <div style="display:flex; flex-wrap:wrap; gap:0.45rem; align-items:center;">
                            <?php if (!$isActive): ?>
                                <form method="post" action="index.php?tab=theme" style="margin:0;">
                                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                    <input type="hidden" name="tab" value="theme">
                                    <input type="hidden" name="action" value="theme_activate">
                                    <input type="hidden" name="theme_id" value="<?= htmlspecialchars((string)$id, ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn btn-primary btn-sm">Activate</button>
                                </form>
                            <?php endif; ?>

                            <a href="index.php?tab=theme&amp;edit_theme=<?= urlencode((string)$id) ?>#swatch-customiser" class="btn btn-secondary btn-sm">
                                <?= $isPreset ? 'Clone &amp; Customise' : 'Edit Swatches' ?>
                            </a>

                            <?php if (!$isPreset): ?>
                                <form method="post" action="index.php?tab=theme" style="margin:0;" onsubmit="return confirm('Delete custom theme &ldquo;<?= htmlspecialchars(addslashes((string)$item['label']), ENT_QUOTES, 'UTF-8') ?>&rdquo;?<?= $isActive ? ' Because it is currently active, the site will automatically revert to Scottish Borders (Base).' : '' ?>');">
                                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                    <input type="hidden" name="tab" value="theme">
                                    <input type="hidden" name="action" value="theme_delete_custom">
                                    <input type="hidden" name="theme_id" value="<?= htmlspecialchars((string)$id, ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn btn-sm btn-secondary" style="color:#a63232;">Delete</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- 2. Swatch Customiser + Live Preview Stage -->
        <div class="admin-theme-grid" id="swatch-customiser">
            <form id="themeForm" method="post" action="index.php?tab=theme" class="card card-accent-top">
                <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                <input type="hidden" name="tab" value="theme">
                <input type="hidden" name="action" value="theme_save_custom">
                <input type="hidden" name="theme_slug" value="<?= $editorIsCustom ? htmlspecialchars((string)$editorSeed['id'], ENT_QUOTES, 'UTF-8') : '' ?>">

                <h3 style="margin-top:0;">
                    <?= $editorIsCustom ? '2. Edit Custom Theme: ' . htmlspecialchars((string)$editorSeed['label'], ENT_QUOTES, 'UTF-8') : '2. Create Custom Theme (Seeded from ' . htmlspecialchars((string)$editorSeed['label'], ENT_QUOTES, 'UTF-8') . ')' ?>
                </h3>
                <p class="text-muted" style="margin-bottom:1rem; font-size:0.88rem;">
                    Built-in presets cannot be overwritten. Saving creates or updates a standalone stylesheet in <code>css/themes/custom/</code>.
                </p>

                <div class="grid-2" style="gap:1rem; margin-bottom:1.15rem;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="theme_label">Theme Name *</label>
                        <input type="text" id="theme_label" name="theme_label" class="form-control" required maxlength="60"
                            value="<?= htmlspecialchars($editorIsCustom ? (string)$editorSeed['label'] : ((string)$editorSeed['label'] . ' Custom'), ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label for="radius_style">Corner &amp; Card Geometry</label>
                        <select id="radius_style" name="tokens[radius_style]" class="form-control">
                            <option value="sharp" <?= $curRadius === 'sharp' ? 'selected' : '' ?>>Sharp &amp; Structured (4px / 6px / 10px)</option>
                            <option value="classic" <?= $curRadius === 'classic' ? 'selected' : '' ?>>Classic Balanced (8px / 12px / 18px)</option>
                            <option value="rounded" <?= $curRadius === 'rounded' ? 'selected' : '' ?>>Soft Rounded (12px / 16px / 24px)</option>
                        </select>
                    </div>
                </div>

                <h4 style="margin-bottom:0.65rem;">Brand Palette</h4>
                <div class="admin-swatch-inputs">
                    <label><span>Primary (Headers/Nav)</span><input type="color" id="tok_brand_primary" name="tokens[brand_primary]" value="<?= htmlspecialchars((string)$t['brand_primary'], ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label><span>Secondary (Buttons/Tags)</span><input type="color" id="tok_brand_secondary" name="tokens[brand_secondary]" value="<?= htmlspecialchars((string)$t['brand_secondary'], ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label><span>Accent (CTAs/Highlights)</span><input type="color" id="tok_brand_accent" name="tokens[brand_accent]" value="<?= htmlspecialchars((string)$t['brand_accent'], ENT_QUOTES, 'UTF-8') ?>"></label>
                </div>

                <h4 style="margin-top:1.15rem; margin-bottom:0.65rem;">Surfaces &amp; Card Gradient</h4>
                <div class="admin-swatch-inputs">
                    <label><span>Page Background</span><input type="color" id="tok_bg_page" name="tokens[bg_page]" value="<?= htmlspecialchars((string)$t['bg_page'], ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label><span>Surface / Card Start</span><input type="color" id="tok_bg_surface" name="tokens[bg_surface]" value="<?= htmlspecialchars((string)$t['bg_surface'], ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label><span>Section Tint / Card End</span><input type="color" id="tok_bg_tint" name="tokens[bg_tint]" value="<?= htmlspecialchars((string)$t['bg_tint'], ENT_QUOTES, 'UTF-8') ?>"></label>
                </div>

                <h4 style="margin-top:1.15rem; margin-bottom:0.65rem;">Typography &amp; Borders</h4>
                <div class="admin-swatch-inputs">
                    <label><span>Main Body Text</span><input type="color" id="tok_text_main" name="tokens[text_main]" value="<?= htmlspecialchars((string)$t['text_main'], ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label><span>Muted Text</span><input type="color" id="tok_text_muted" name="tokens[text_muted]" value="<?= htmlspecialchars((string)$t['text_muted'], ENT_QUOTES, 'UTF-8') ?>"></label>
                    <label><span>Subtle Border</span><input type="color" id="tok_border_subtle" name="tokens[border_subtle]" value="<?= htmlspecialchars((string)$t['border_subtle'], ENT_QUOTES, 'UTF-8') ?>"></label>
                </div>

                <input type="hidden" name="tokens[card_bg_start]" id="tok_card_bg_start" value="<?= htmlspecialchars((string)$t['card_bg_start'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="tokens[card_bg_end]" id="tok_card_bg_end" value="<?= htmlspecialchars((string)$t['card_bg_end'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="tokens[card_gradient_angle]" id="tok_card_angle" value="<?= htmlspecialchars((string)$t['card_gradient_angle'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="tokens[accent_border_width]" id="tok_border_width" value="<?= htmlspecialchars((string)$t['accent_border_width'], ENT_QUOTES, 'UTF-8') ?>">

                <div style="margin-top:1.5rem; display:flex; gap:0.75rem; flex-wrap:wrap;">
                    <button type="submit" name="activate_now" value="1" class="btn btn-primary">Save &amp; Activate Custom Theme</button>
                    <button type="submit" name="activate_now" value="0" class="btn btn-secondary">Save to Library Only</button>
                </div>
            </form>

            <aside class="admin-swatch-preview-wrap">
                <div id="liveSwatchStage" class="admin-swatch-stage">
                    <div class="admin-swatch-header">
                        <span class="eyebrow">Live Swatch Preview</span>
                        <span class="area-tag">Instant Token Preview</span>
                    </div>

                    <div class="admin-swatch-palette-strip">
                        <span id="chipPrimary" class="swatch-chip" style="color:#fff;">Primary</span>
                        <span id="chipSecondary" class="swatch-chip" style="color:#fff;">Secondary</span>
                        <span id="chipAccent" class="swatch-chip" style="color:#fff;">Accent</span>
                        <span id="chipTint" class="swatch-chip">Tint</span>
                    </div>

                    <article id="previewCard" class="card card-accent-top" style="margin-bottom:1rem;">
                        <span class="eyebrow">Peebles &amp; Galashiels</span>
                        <h3 id="previewHeading" style="margin-bottom:0.4rem;">Manual &amp; Electric Automatic Lessons</h3>
                        <p id="previewMuted" style="margin-bottom:0.9rem;">Patient, structured DVSA-approved tuition across the Scottish Borders with calm local test-route preparation.</p>
                        <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                            <span id="btnAccentPreview" class="btn btn-sm btn-primary">Book Lesson &rarr;</span>
                            <span id="btnSecondaryPreview" class="btn btn-sm btn-sage">Readiness Check</span>
                            <span class="btn btn-sm btn-secondary">View Prices</span>
                        </div>
                    </article>

                    <!-- ==========================================================================
                    #previewTipWidget — Self-Contained Live Swatch Preview Styles
                    Strictly scoped to #previewTipWidget; intentionally decoupled from
                    css/modules/tips.css so custom theme tokens, radii, and colours cannot
                    drift into the Admin Portal UI (and vice versa).
                    ========================================================================== -->
                    <style>
                        #previewTipWidget {
                            background: var(--bg-surface, #FFFFFF);
                            border: 1.5px solid var(--brand-secondary-dark, #4E663B);
                            border-radius: var(--radius-lg, 18px);
                            overflow: hidden;
                            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04);
                            transition: border-color 0.15s ease, border-radius 0.15s ease, background-color 0.15s ease;
                        }

                        #previewTipWidget .tip-prev-head {
                            width: 100%;
                            appearance: none;
                            background: transparent;
                            border: 0;
                            font-family: inherit;
                            text-align: left;
                            display: flex;
                            align-items: center;
                            gap: 0.55rem;
                            padding: 0.8rem 1rem;
                            cursor: pointer;
                            border-bottom: 1px solid transparent;
                            transition: background-color 0.15s ease, border-color 0.15s ease;
                        }

                        #previewTipWidget.is-open .tip-prev-head {
                            border-bottom-color: var(--border-subtle, #E2DDD0);
                        }

                        #previewTipWidget .tip-prev-head:hover {
                            background: rgba(0, 0, 0, 0.02);
                        }

                        #previewTipWidget .tip-prev-bulb {
                            width: 28px;
                            height: 28px;
                            border-radius: 50%;
                            background: var(--brand-secondary-tint, #EBF0E6);
                            display: inline-flex;
                            align-items: center;
                            justify-content: center;
                            font-size: 0.9rem;
                            flex-shrink: 0;
                        }

                        #previewTipWidget .tip-prev-pill {
                            background: var(--brand-secondary-tint, #EBF0E6);
                            color: var(--brand-secondary-dark, #4E663B);
                            font-size: 0.68rem;
                            font-weight: 800;
                            letter-spacing: 0.04em;
                            padding: 0.2rem 0.55rem;
                            border-radius: 999px;
                            text-transform: uppercase;
                            white-space: nowrap;
                            flex-shrink: 0;
                        }

                        #previewTipWidget .tip-prev-title {
                            font-size: 0.95rem;
                            font-weight: 700;
                            color: var(--text-main, #2E261F);
                            flex: 1 1 auto;
                            min-width: 0;
                            white-space: nowrap;
                            overflow: hidden;
                            text-overflow: ellipsis;
                        }

                        #previewTipWidget .tip-prev-chevron {
                            width: 26px;
                            height: 26px;
                            border-radius: 50%;
                            background: var(--brand-secondary-dark, #4E663B);
                            color: #FFFFFF;
                            display: inline-flex;
                            align-items: center;
                            justify-content: center;
                            font-size: 0.62rem;
                            flex-shrink: 0;
                            transition: transform 0.18s ease;
                        }

                        #previewTipWidget.is-open .tip-prev-chevron {
                            transform: rotate(180deg);
                        }

                        #previewTipWidget .tip-prev-body {
                            display: none;
                            padding: 0.9rem 1rem 0.95rem;
                            font-size: 0.9rem;
                            line-height: 1.5;
                            color: var(--text-main, #2E261F);
                        }

                        #previewTipWidget.is-open .tip-prev-body {
                            display: block;
                        }

                        #previewTipWidget .tip-prev-link {
                            color: var(--brand-secondary-dark, #4E663B);
                            font-weight: 700;
                            text-decoration: underline;
                            text-underline-offset: 2px;
                            cursor: pointer;
                        }

                        #previewTipWidget .tip-prev-footer {
                            margin-top: 0.85rem;
                            padding-top: 0.75rem;
                            border-top: 1px dashed var(--border-subtle, #E2DDD0);
                            display: flex;
                            align-items: center;
                            justify-content: space-between;
                            flex-wrap: wrap;
                            gap: 0.5rem;
                        }

                        #previewTipWidget .tip-prev-prompt {
                            font-size: 0.82rem;
                            font-weight: 600;
                            color: var(--text-muted, #5C534B);
                        }

                        #previewTipWidget .tip-prev-votes {
                            display: inline-flex;
                            gap: 0.45rem;
                        }

                        #previewTipWidget .tip-prev-vote-btn {
                            appearance: none;
                            border: 1.5px solid var(--border-subtle, #E2DDD0);
                            background: var(--bg-tint, #F1EFE6);
                            color: var(--text-main, #2E261F);
                            font-family: inherit;
                            font-size: 0.8rem;
                            font-weight: 700;
                            padding: 0.32rem 0.75rem;
                            border-radius: 999px;
                            cursor: pointer;
                            display: inline-flex;
                            align-items: center;
                            gap: 0.32rem;
                            transition: transform 0.1s ease, background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
                            user-select: none;
                        }

                        #previewTipWidget .tip-prev-vote-btn:hover {
                            border-color: var(--brand-secondary, #6B8453);
                            transform: translateY(-1px);
                        }

                        #previewTipWidget .tip-prev-vote-btn:active {
                            transform: translateY(1px) scale(0.97);
                        }

                        #previewTipWidget .tip-prev-vote-btn.is-voted {
                            background: var(--brand-secondary-tint, #EBF0E6);
                            border-color: var(--brand-secondary-dark, #4E663B);
                            color: var(--brand-secondary-dark, #4E663B);
                            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
                        }
                    </style>

                    <div id="previewTipWidget" aria-label="Instructor Tip Live Preview">
                        <button type="button" class="tip-prev-head" id="previewTipToggle" aria-expanded="false" aria-controls="previewTipBody">
                            <span class="tip-prev-bulb" aria-hidden="true">💡</span>
                            <span class="tip-prev-pill">Instructor Tip</span>
                            <span class="tip-prev-title">Tip Heading</span>
                            <span class="tip-prev-chevron" aria-hidden="true">▼</span>
                        </button>
                        <div class="tip-prev-body" id="previewTipBody">
                            <p style="margin:0 0 0.5rem 0;">Body text preview on card surface background.</p>
                            <p style="margin:0;">Includes an <span class="tip-prev-link">inline link</span> preview.</p>
                            <div class="tip-prev-footer">
                                <span class="tip-prev-prompt">Was this tip helpful?</span>
                                <div class="tip-prev-votes" role="group" aria-label="Preview vote buttons">
                                    <button type="button" class="tip-prev-vote-btn" data-prev-vote="good" aria-pressed="false">👍 Helpful</button>
                                    <button type="button" class="tip-prev-vote-btn" data-prev-vote="bad" aria-pressed="false">👎 Not Helpful</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
        </div>
        </aside>
        </div>
    </section>

    <script>
        (function() {
            const form = document.getElementById('themeForm');
            const stage = document.getElementById('liveSwatchStage');
            if (!form || !stage) return;

            const inpPrimary = document.getElementById('tok_brand_primary');
            const inpSecondary = document.getElementById('tok_brand_secondary');
            const inpAccent = document.getElementById('tok_brand_accent');
            const inpPage = document.getElementById('tok_bg_page');
            const inpSurface = document.getElementById('tok_bg_surface');
            const inpTint = document.getElementById('tok_bg_tint');
            const inpTextMain = document.getElementById('tok_text_main');
            const inpTextMuted = document.getElementById('tok_text_muted');
            const inpBorder = document.getElementById('tok_border_subtle');
            const selRadius = document.getElementById('radius_style');

            const hidCardStart = document.getElementById('tok_card_bg_start');
            const hidCardEnd = document.getElementById('tok_card_bg_end');
            const hidAngle = document.getElementById('tok_card_angle');
            const hidBorderW = document.getElementById('tok_border_width');

            const radiusSpecs = {
                sharp: {
                    md: '6px',
                    lg: '10px'
                },
                classic: {
                    md: '12px',
                    lg: '18px'
                },
                rounded: {
                    md: '16px',
                    lg: '24px'
                }
            };

            function mixHex(hex, targetHex, weight) {
                const clean = (h) => h.replace('#', '');
                const a = clean(hex),
                    b = clean(targetHex);
                const parse = (s, i) => parseInt(s.substring(i, i + 2), 16);
                const r = Math.round(parse(a, 0) * (1 - weight) + parse(b, 0) * weight);
                const g = Math.round(parse(a, 2) * (1 - weight) + parse(b, 2) * weight);
                const bl = Math.round(parse(a, 4) * (1 - weight) + parse(b, 4) * weight);
                return '#' + [r, g, bl].map((v) => Math.max(0, Math.min(255, v)).toString(16).padStart(2, '0')).join('');
            }

            function syncPreview() {
                if (hidCardStart) hidCardStart.value = inpSurface.value;
                if (hidCardEnd) hidCardEnd.value = inpTint.value;

                const rad = radiusSpecs[selRadius.value] || radiusSpecs.classic;
                const angle = hidAngle ? hidAngle.value : '165deg';
                const borderW = hidBorderW ? hidBorderW.value : '4px';

                stage.style.backgroundColor = inpPage.value;
                stage.style.color = inpTextMain.value;
                stage.style.borderColor = inpBorder.value;

                const chipPrimary = document.getElementById('chipPrimary');
                const chipSecondary = document.getElementById('chipSecondary');
                const chipAccent = document.getElementById('chipAccent');
                const chipTint = document.getElementById('chipTint');

                if (chipPrimary) chipPrimary.style.backgroundColor = inpPrimary.value;
                if (chipSecondary) chipSecondary.style.backgroundColor = inpSecondary.value;
                if (chipAccent) chipAccent.style.backgroundColor = inpAccent.value;
                if (chipTint) {
                    chipTint.style.backgroundColor = inpTint.value;
                    chipTint.style.color = inpTextMain.value;
                    chipTint.style.border = '1px solid ' + inpBorder.value;
                }

                const card = document.getElementById('previewCard');
                if (card) {
                    card.style.background = `linear-gradient(${angle}, ${inpSurface.value} 0%, ${inpTint.value} 100%)`;
                    card.style.borderColor = inpBorder.value;
                    card.style.borderTopWidth = borderW;
                    card.style.borderTopColor = inpAccent.value;
                    card.style.borderRadius = rad.lg;
                }

                const heading = document.getElementById('previewHeading');
                const muted = document.getElementById('previewMuted');
                if (heading) heading.style.color = inpPrimary.value;
                if (muted) muted.style.color = inpTextMuted.value;

                const btnAcc = document.getElementById('btnAccentPreview');
                const btnSec = document.getElementById('btnSecondaryPreview');
                const btnOut = document.getElementById('btnOutlinePreview');
                if (btnAcc) {
                    btnAcc.style.backgroundColor = inpAccent.value;
                    btnAcc.style.borderColor = inpAccent.value;
                    btnAcc.style.borderRadius = rad.md;
                }
                if (btnSec) {
                    btnSec.style.backgroundColor = inpSecondary.value;
                    btnSec.style.borderColor = inpSecondary.value;
                    btnSec.style.borderRadius = rad.md;
                }
                if (btnOut) {
                    btnOut.style.color = inpPrimary.value;
                    btnOut.style.borderColor = inpPrimary.value;
                    btnOut.style.backgroundColor = 'transparent';
                    btnOut.style.borderRadius = rad.md;
                }

                const tipWidget = document.getElementById('previewTipWidget');
                if (tipWidget) {
                    const secTint = mixHex(inpSecondary.value, '#FFFFFF', 0.84);
                    const secDark = mixHex(inpSecondary.value, '#000000', 0.25);
                    tipWidget.style.setProperty('--bg-surface', inpSurface.value);
                    tipWidget.style.setProperty('--bg-tint', inpTint.value);
                    tipWidget.style.setProperty('--brand-primary', inpPrimary.value);
                    tipWidget.style.setProperty('--brand-secondary', inpSecondary.value);
                    tipWidget.style.setProperty('--brand-secondary-tint', secTint);
                    tipWidget.style.setProperty('--brand-secondary-dark', secDark);
                    tipWidget.style.setProperty('--text-main', inpTextMain.value);
                    tipWidget.style.setProperty('--text-muted', inpTextMuted.value);
                    tipWidget.style.setProperty('--border-subtle', inpBorder.value);
                    tipWidget.style.setProperty('--radius-lg', rad.lg);
                    tipWidget.style.setProperty('--radius-md', rad.md);
                }
            }

            // ======================================================================
            // #previewTipWidget Interactive Sandbox (Expand/Collapse & Vote Toggle)
            // Purely client-side UI simulation: mutates local DOM classes and ARIA
            // attributes only. Dispatches zero fetch/beacon requests and writes
            // nothing to track.php, localStorage, or tips-metrics.json.
            // ======================================================================
            const voteBtns = Array.from(document.querySelectorAll('#previewTipWidget .tip-prev-vote-btn'));
            voteBtns.forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const wasVoted = btn.classList.contains('is-voted');
                    voteBtns.forEach(function(b) {
                        b.classList.remove('is-voted');
                        b.setAttribute('aria-pressed', 'false');
                    });
                    if (!wasVoted) {
                        btn.classList.add('is-voted');
                        btn.setAttribute('aria-pressed', 'true');
                    }
                });
            });

            // Expand / Collapse toggle for the tip preview widget
            const tipWidgetEl = document.getElementById('previewTipWidget');
            const tipToggleBtn = document.getElementById('previewTipToggle');
            if (tipWidgetEl && tipToggleBtn) {
                tipToggleBtn.addEventListener('click', function() {
                    const isOpen = tipWidgetEl.classList.toggle('is-open');
                    tipToggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                });
            }

            form.addEventListener('input', syncPreview);
            form.addEventListener('change', syncPreview);
            syncPreview();
        })();
    </script>

<?php elseif ($activeTab === 'tips'): ?>
    <?php
    $siteMetricsForTips = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
    $legacyTipOpensMap  = is_array($siteMetricsForTips['instructor_tip']['opens'] ?? null)
        ? $siteMetricsForTips['instructor_tip']['opens']
        : [];

    $editTip = null;
    if (isset($_GET['edit_tip'])) {
        $targetTipId = (string)$_GET['edit_tip'];
        foreach ($tipsList as $t) {
            if (($t['id'] ?? '') === $targetTipId) {
                $editTip = $t;
                break;
            }
        }
    }
    $showNewTipForm = isset($_GET['new_tip']);

    $scopeMeta = [
        'page'              => ['label' => 'Site-Wide / Page', 'short' => 'Site-Wide',   'bg' => '#ebf0ec', 'color' => '#2f5939'],
        'test-day'          => ['label' => 'Test Day',         'short' => 'Test Day',    'bg' => '#fef3c7', 'color' => '#92400e'],
        'show-me-tell-me'  => ['label' => 'Show Me, Tell Me', 'short' => 'Show / Tell', 'bg' => '#e0e7ff', 'color' => '#3730a3'],
    ];

    $nextAutoIds = [
        'page'     => pds_generate_next_tip_id('page', 'index.html', 'tm', $tipsList),
        'test-day' => pds_generate_next_tip_id('test-day', 'Stage 1', 'tm', $tipsList),
        'tm'       => pds_generate_next_tip_id('show-me-tell-me', '', 'tm', $tipsList),
        'sm'       => pds_generate_next_tip_id('show-me-tell-me', '', 'sm', $tipsList),
    ];

    $btnUniform     = 'display:inline-flex; align-items:center; justify-content:center; height:32px; padding:0 0.85rem; line-height:1; box-sizing:border-box; margin:0;';
    $activeTipCount = count(array_filter($tipsList, static fn($t) => empty($t['retired']) && !empty($t['active'])));
    $abActiveCount  = count(array_filter($tipsList, static fn($t) => empty($t['retired']) && !empty($t['ab_enabled'])));
    $retiredCount   = count(array_filter($tipsList, static fn($t) => !empty($t['retired'])));
    $nonRetiredCnt  = count($tipsList) - $retiredCount;
    ?>

    <style>
        .tips-floating-bar-wrap {
            margin-bottom: 1.25rem;
        }

        .tips-floating-bar {
            position: relative;
            z-index: 90;
            background: rgba(255, 255, 255, 0.97);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            padding: 0.75rem 1rem;
            box-shadow: 0 6px 20px rgba(34, 24, 18, 0.08);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem 1rem;
            box-sizing: border-box;
        }

        .tips-floating-bar.is-docked {
            position: fixed !important;
            z-index: 999 !important;
            background: #ffffff;
            box-shadow: 0 10px 28px rgba(34, 24, 18, 0.16);
            border-color: var(--brand-sage, #3f7a4d);
        }

        .tips-bar-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.45rem;
        }

        .tips-bar-label {
            font-size: 0.74rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--text-muted);
            margin-right: 0.15rem;
        }

        .tips-seg-group {
            display: inline-flex;
            background: var(--bg-tint);
            padding: 3px;
            border-radius: 8px;
            border: 1px solid var(--border-subtle);
            gap: 2px;
        }

        .tips-pill-btn {
            appearance: none;
            border: 0;
            background: transparent;
            color: var(--text-muted);
            font-family: inherit;
            font-size: 0.8rem;
            font-weight: 700;
            padding: 0.34rem 0.7rem;
            border-radius: 6px;
            cursor: pointer;
            transition: background 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
            white-space: nowrap;
        }

        .tips-pill-btn:hover {
            color: var(--text-main);
        }

        .tips-pill-btn.is-selected {
            background: #ffffff;
            color: var(--brand-brown, #4a3525);
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }

        .tips-type-chip {
            appearance: none;
            border: 1px solid var(--border-subtle);
            background: #ffffff;
            color: var(--text-muted);
            font-family: inherit;
            font-size: 0.79rem;
            font-weight: 700;
            padding: 0.34rem 0.7rem;
            border-radius: 999px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            transition: all 0.15s ease;
        }

        .tips-type-chip.is-selected {
            background: #ebf0ec;
            border-color: #9bbfa3;
            color: #2f5939;
        }

        .tips-retired-switch {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            font-size: 0.8rem;
            font-weight: 700;
            color: var(--text-main);
            cursor: pointer;
            user-select: none;
            padding: 0.3rem 0.65rem;
            border-radius: 8px;
            border: 1px solid var(--border-subtle);
            background: #ffffff;
        }

        .tips-retired-switch input {
            accent-color: var(--brand-sage, #3f7a4d);
            width: 15px;
            height: 15px;
            margin: 0;
            cursor: pointer;
        }

        .tips-sort-select {
            height: 33px;
            padding: 0 0.65rem;
            font-size: 0.8rem;
            font-weight: 600;
            border-radius: 8px;
            border: 1px solid var(--border-subtle);
            background: #ffffff;
            color: var(--text-main);
        }

        .tip-ab-panel {
            margin-top: 0.9rem;
            padding: 1rem 1.1rem;
            border-radius: var(--radius-md);
            background: #f5f3ff;
            border: 1.5px dashed #8b5cf6;
        }

        .tip-ab-mini-row {
            margin-top: 0.65rem;
            padding-top: 0.55rem;
            border-top: 1px dashed var(--border-subtle);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem 0.85rem;
            font-size: 0.78rem;
        }
    </style>

    <section class="admin-section" id="tipsTopAnchor">
        <div class="admin-section-head">
            <div>
                <span class="eyebrow">Contextual Learning &amp; A/B Split Testing</span>
                <h1>Instructor Tips Manager (<?= $nonRetiredCnt ?> Current &bull; <?= $activeTipCount ?> Live<?= $abActiveCount > 0 ? " &bull; {$abActiveCount} A/B" : '' ?>)</h1>
                <p class="text-muted">Manage Site-Wide page tips, Test Day stage tips, and Show Me / Tell Me tips—including 50/50 A/B copy experiments. Master records live in <code>admin/data/config/tips-config.json</code> and publish atomically to <code>data/public-tips.json</code>.</p>
            </div>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <?php if (!$showNewTipForm && !$editTip): ?>
                    <a href="index.php?tab=tips&amp;new_tip=1#tipEditorCard" class="btn btn-sm btn-primary">+ Add New Tip</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Add / Edit Tip Form -->
        <?php if ($editTip !== null || $showNewTipForm):
            $formTip = $editTip ?? [
                'id'         => '',
                'scope'      => 'page',
                'target'     => 'index.html',
                'title'      => '',
                'body'       => '',
                'ab_enabled' => false,
                'title_b'    => '',
                'body_b'     => '',
                'active'     => true,
            ];
            $curScope    = (string)($formTip['scope'] ?? 'page');
            $curSmtmKind = str_starts_with((string)($formTip['id'] ?? ''), 'sm-') ? 'sm' : 'tm';
            $isAbChecked = !empty($formTip['ab_enabled']);
        ?>
            <div class="card card-accent-top" id="tipEditorCard" style="margin-bottom:1.5rem; border:2px solid var(--brand-sage);">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:1rem;">
                    <h3 style="margin:0;">
                        <?= $editTip ? 'Editing Tip: <code>' . htmlspecialchars($formTip['id'], ENT_QUOTES, 'UTF-8') . '</code>' : 'Create New Instructor Tip' ?>
                    </h3>
                    <a href="index.php?tab=tips" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                </div>

                <form method="post" id="tipEditorForm">
                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                    <input type="hidden" name="tab" value="tips">
                    <input type="hidden" name="action" value="save_tips">
                    <input type="hidden" name="orig_tip_id" value="<?= htmlspecialchars((string)($formTip['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">

                    <div class="grid-3">
                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="tip_scope">Tip Type (Scope) *</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Determines where the tip appears and sets the ID prefix (page-, Stage/td-, tm-, or sm-).">?</span>
                            </div>
                            <select id="tip_scope" name="tip_scope" class="form-control" <?= $editTip ? 'disabled' : '' ?>>
                                <option value="page" <?= $curScope === 'page' ? 'selected' : '' ?>>Site-Wide / Page (page-*)</option>
                                <option value="test-day" <?= $curScope === 'test-day' ? 'selected' : '' ?>>Test Day Guide (stage.minor)</option>
                                <option value="show-me-tell-me" <?= $curScope === 'show-me-tell-me' ? 'selected' : '' ?>>Show Me, Tell Me (tm-* / sm-*)</option>
                            </select>
                            <?php if ($editTip): ?>
                                <input type="hidden" name="tip_scope" value="<?= htmlspecialchars($curScope, ENT_QUOTES, 'UTF-8') ?>">
                            <?php endif; ?>
                        </div>

                        <div class="form-group js-scope-field" data-for-scope="page" style="<?= $curScope !== 'page' ? 'display:none;' : '' ?>">
                            <label for="tip_target_page">Target Page *</label>
                            <input type="text" id="tip_target_page" name="tip_target_page" class="form-control" list="pageTargetPresets"
                                value="<?= $curScope === 'page' ? htmlspecialchars((string)$formTip['target'], ENT_QUOTES, 'UTF-8') : 'index.html' ?>"
                                placeholder="e.g. index.html, services.html">
                            <datalist id="pageTargetPresets">
                                <option value="index.html">
                                <option value="services.html">
                                <option value="ian.html">
                                <option value="martin.html">
                                <option value="instructor-training.html">
                                <option value="show-me-tell-me.html">
                                <option value="test-readiness.html">
                                <option value="test-routes.html">
                                <option value="resources.html">
                                <option value="reviews.html">
                                <option value="contact-us.html">
                            </datalist>
                        </div>

                        <div class="form-group js-scope-field" data-for-scope="test-day" style="<?= $curScope !== 'test-day' ? 'display:none;' : '' ?>">
                            <label for="tip_target_stage">Test Day Stage *</label>
                            <input type="text" id="tip_target_stage" name="tip_target_stage" class="form-control" list="stageTargetPresets"
                                value="<?= $curScope === 'test-day' ? htmlspecialchars((string)$formTip['target'], ENT_QUOTES, 'UTF-8') : 'Stage 1' ?>"
                                placeholder="e.g. Stage 1, Stage 4">
                            <datalist id="stageTargetPresets">
                                <option value="Stage 1">
                                <option value="Stage 2">
                                <option value="Stage 3">
                                <option value="Stage 4">
                                <option value="Stage 5">
                                <option value="Stage 6">
                            </datalist>
                        </div>

                        <div class="form-group js-scope-field" data-for-scope="show-me-tell-me" style="<?= $curScope !== 'show-me-tell-me' ? 'display:none;' : '' ?>">
                            <label for="tip_smtm_kind">Question Category &amp; Label *</label>
                            <div style="display:grid; grid-template-columns: 1fr 1.2fr; gap:0.45rem;">
                                <select id="tip_smtm_kind" name="tip_smtm_kind" class="form-control" <?= $editTip ? 'disabled' : '' ?>>
                                    <option value="tm" <?= $curSmtmKind === 'tm' ? 'selected' : '' ?>>Tell Me (tm-)</option>
                                    <option value="sm" <?= $curSmtmKind === 'sm' ? 'selected' : '' ?>>Show Me (sm-)</option>
                                </select>
                                <input type="text" id="tip_target_smtm" name="tip_target_smtm" class="form-control"
                                    value="<?= $curScope === 'show-me-tell-me' ? htmlspecialchars((string)$formTip['target'], ENT_QUOTES, 'UTF-8') : '' ?>"
                                    placeholder="e.g. Tell Me #15">
                            </div>
                        </div>

                        <div class="form-group">
                            <div class="admin-label-row">
                                <label>Generated Tip ID</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Auto-assigned on save using the selected type prefix so existing IDs and vote tallies are never overwritten.">?</span>
                            </div>
                            <div id="tipIdPreviewBox" style="height:40px; display:flex; align-items:center; padding:0 0.75rem; background:var(--bg-tint); border:1px solid var(--border-subtle); border-radius:var(--radius-md); font-family:monospace; font-size:0.9rem; font-weight:700;">
                                <?= $editTip ? htmlspecialchars((string)$formTip['id'], ENT_QUOTES, 'UTF-8') : htmlspecialchars($nextAutoIds['page'], ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </div>
                    </div>

                    <div class="grid-2" style="grid-template-columns: minmax(0, 1fr) auto; align-items:end;">
                        <div class="form-group">
                            <label for="tip_title">Variant A — Tip Heading (Control) *</label>
                            <input type="text" id="tip_title" name="tip_title" class="form-control" required
                                value="<?= htmlspecialchars((string)($formTip['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. Tell Me #15 — Instructor Tip">
                        </div>

                        <div class="form-group">
                            <label style="display:inline-flex; align-items:center; gap:0.5rem; height:40px; cursor:pointer; font-weight:600;">
                                <input type="checkbox" name="tip_active" <?= !empty($formTip['active']) ? 'checked' : '' ?>> Active on Live Site
                            </label>
                        </div>
                    </div>

                    <div class="form-group">
                        <div class="admin-label-row">
                            <label for="tip_body">Variant A — Tip Copy (Control) *</label>
                            <span class="admin-tip-badge" tabindex="0" data-tip="Supports blank lines for paragraphs and Markdown-style internal links like [Show Me Trainer](show-me-tell-me.html).">?</span>
                        </div>
                        <textarea id="tip_body" name="tip_body" class="form-control" rows="4" required
                            placeholder="Write clear, practical instructor advice..."><?= htmlspecialchars((string)($formTip['body'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <!-- A/B Split Testing Toggle & Variant B Fields -->
                    <div class="form-group" style="margin-top:0.5rem;">
                        <label style="display:inline-flex; align-items:center; gap:0.55rem; cursor:pointer; font-weight:700; color:#5b21b6;">
                            <input type="checkbox" id="tip_ab_enabled" name="tip_ab_enabled" <?= $isAbChecked ? 'checked' : '' ?>>
                            <span>Enable 50/50 A/B Split Test (Test Variant B against Variant A)</span>
                        </label>

                        <div id="tipAbVariantPanel" class="tip-ab-panel" style="<?= $isAbChecked ? '' : 'display:none;' ?>">
                            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:0.75rem;">
                                <strong style="color:#5b21b6; font-size:0.9rem;">Variant B (Challenger Copy)</strong>
                                <span class="text-muted" style="font-size:0.8rem;">Visitors are sticky-assigned 50/50 per session; opens &amp; votes are tracked per variant in <code>stats.php</code>.</span>
                            </div>

                            <div class="form-group">
                                <label for="tip_title_b">Variant B — Tip Heading *</label>
                                <input type="text" id="tip_title_b" name="tip_title_b" class="form-control"
                                    value="<?= htmlspecialchars((string)($formTip['title_b'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                    placeholder="Alternative heading to test against Variant A...">
                            </div>

                            <div class="form-group" style="margin-bottom:0;">
                                <label for="tip_body_b">Variant B — Tip Copy *</label>
                                <textarea id="tip_body_b" name="tip_body_b" class="form-control" rows="4"
                                    placeholder="Alternative tip copy (supports blank lines and [label](url) links)..."><?= htmlspecialchars((string)($formTip['body_b'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                            </div>
                        </div>
                    </div>

                    <div style="display:flex; gap:0.5rem; flex-wrap:wrap; margin-top:1rem;">
                        <button type="submit" class="btn btn-primary btn-sm">Save &amp; Publish Tip</button>
                        <a href="index.php?tab=tips" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- Sticky Floating Control Bar -->
        <div class="tips-floating-bar-wrap" id="tipsFloatingBarWrap">
            <div class="tips-floating-bar" id="tipsFloatingBar" role="region" aria-label="Tip Filters and Sorting">
                <!-- Left: Status Toggle + Multi-Select Type Chips -->
                <div class="tips-bar-group" style="gap:0.85rem;">
                    <div class="tips-bar-group">
                        <span class="tips-bar-label">Status</span>
                        <div class="tips-seg-group" id="tipStatusToggleGroup" role="group" aria-label="Filter by status">
                            <button type="button" class="tips-pill-btn is-selected" data-status-val="all">All</button>
                            <button type="button" class="tips-pill-btn" data-status-val="active">Active</button>
                            <button type="button" class="tips-pill-btn" data-status-val="paused">Paused</button>
                            <button type="button" class="tips-pill-btn" data-status-val="ab">A/B Only</button>
                        </div>
                    </div>

                    <div class="tips-bar-group" id="tipScopeChipGroup" role="group" aria-label="Filter by tip type">
                        <span class="tips-bar-label">Types</span>
                        <button type="button" class="tips-type-chip is-selected" data-scope-chip="page">&#10003; Site-Wide</button>
                        <button type="button" class="tips-type-chip is-selected" data-scope-chip="test-day">&#10003; Test Day</button>
                        <button type="button" class="tips-type-chip is-selected" data-scope-chip="show-me-tell-me">&#10003; Show / Tell</button>
                    </div>
                </div>

                <!-- Right: Show Retired Toggle, Sort, Counter & Quick Actions -->
                <div class="tips-bar-group" style="gap:0.65rem;">
                    <label class="tips-retired-switch" title="Include retired tips kept in JSON for historical stats">
                        <input type="checkbox" id="tipShowRetiredToggle">
                        <span>Show Retired (<?= $retiredCount ?>)</span>
                    </label>

                    <select id="tipSortSelect" class="tips-sort-select" aria-label="Sort tips">
                        <option value="default">Sort: Default Order</option>
                        <option value="engagement_desc">Engagement (Most Expanded)</option>
                        <option value="helpful_count_desc">Most Helpful (Count)</option>
                        <option value="helpful_pct_desc">Most Helpful (%)</option>
                        <option value="unhelpful_count_desc">Least Helpful (Count)</option>
                        <option value="unhelpful_pct_desc">Least Helpful (%)</option>
                    </select>

                    <span id="tipVisibleCount" class="text-muted" style="font-size:0.79rem; font-weight:700; min-width:92px; text-align:right;">
                        Showing <?= $nonRetiredCnt ?> of <?= $nonRetiredCnt ?>
                    </span>

                    <a href="index.php?tab=tips&amp;new_tip=1#tipEditorCard" class="btn btn-sm btn-primary" style="height:33px; padding:0 0.75rem; font-size:0.8rem;">+ Tip</a>
                    <a href="#tipsTopAnchor" class="btn btn-sm btn-secondary" title="Back to top" style="height:33px; padding:0 0.6rem; font-size:0.8rem;">&uarr;</a>
                </div>
            </div>
        </div>

        <!-- Card-Based Tip List (1 Tip Per Card) -->
        <div id="tipsCardList" style="display:flex; flex-direction:column; gap:0.9rem;">
            <?php if (empty($tipsList)): ?>
                <div class="card text-muted">No instructor tips found in <code>admin/data/config/tips-config.json</code> or <code>data/public-tips.json</code>.</div>
            <?php else: ?>
                <?php foreach ($tipsList as $idx => $t):
                    $id        = (string)$t['id'];
                    $scope     = (string)$t['scope'];
                    $target    = (string)$t['target'];
                    $isRetired = !empty($t['retired']);
                    $isActive  = !$isRetired && !empty($t['active']);
                    $isAb      = !empty($t['ab_enabled']);
                    $meta      = $scopeMeta[$scope] ?? $scopeMeta['page'];

                    $v        = $votesMap[$id] ?? [];
                    $opens    = max((int)($v['opens'] ?? 0), (int)($legacyTipOpensMap[$id] ?? 0));
                    $good     = (int)($v['good'] ?? 0);
                    $bad      = (int)($v['bad'] ?? 0);
                    $denom    = $opens > 0 ? $opens : ($good + $bad);
                    $goodPct  = $denom > 0 ? round(($good / $denom) * 100, 1) : 0;
                    $badPct   = $denom > 0 ? round(($bad / $denom) * 100, 1) : 0;

                    $varA     = $v['variants']['A'] ?? ['opens' => $opens, 'good' => $good, 'bad' => $bad];
                    $varB     = $v['variants']['B'] ?? ['opens' => 0, 'good' => 0, 'bad' => 0];
                    $aOpens   = (int)($varA['opens'] ?? 0);
                    $aGood    = (int)($varA['good'] ?? 0);
                    $aDenom   = $aOpens > 0 ? $aOpens : ($aGood + (int)($varA['bad'] ?? 0));
                    $aGoodPct = $aDenom > 0 ? round(($aGood / $aDenom) * 100, 1) : 0;

                    $bOpens   = (int)($varB['opens'] ?? 0);
                    $bGood    = (int)($varB['good'] ?? 0);
                    $bDenom   = $bOpens > 0 ? $bOpens : ($bGood + (int)($varB['bad'] ?? 0));
                    $bGoodPct = $bDenom > 0 ? round(($bGood / $bDenom) * 100, 1) : 0;

                    $statusKey = $isRetired ? 'retired' : ($isActive ? 'active' : 'paused');
                ?>
                    <article class="card js-tip-card"
                        data-index="<?= $idx ?>"
                        data-status="<?= $statusKey ?>"
                        data-retired="<?= $isRetired ? '1' : '0' ?>"
                        data-ab="<?= $isAb ? '1' : '0' ?>"
                        data-scope="<?= htmlspecialchars($scope, ENT_QUOTES, 'UTF-8') ?>"
                        data-opens="<?= $opens ?>"
                        data-good="<?= $good ?>"
                        data-bad="<?= $bad ?>"
                        data-good-pct="<?= $goodPct ?>"
                        data-bad-pct="<?= $badPct ?>"
                        style="display:<?= $isRetired ? 'none' : 'grid' ?>; grid-template-columns: minmax(0, 1fr) auto; align-items:start; gap:1.35rem; padding:1.15rem 1.35rem; margin:0; opacity:<?= $isActive ? '1' : ($isRetired ? '0.62' : '0.78') ?>; <?= $isRetired ? 'border-style:dashed;' : '' ?>">

                        <!-- Left: Metadata Pills, Title & Excerpt -->
                        <div>
                            <div style="display:flex; align-items:center; flex-wrap:wrap; gap:0.45rem; margin-bottom:0.6rem;">
                                <?php if ($isRetired): ?>
                                    <span style="display:inline-flex; align-items:center; gap:0.35rem; padding:0.2rem 0.65rem; border-radius:999px; font-size:0.76rem; font-weight:700; background:#fee2e2; color:#991b1b;">
                                        <span style="width:7px; height:7px; border-radius:50%; background:#dc2626;"></span>
                                        Retired (Stats Only)
                                    </span>
                                <?php else: ?>
                                    <span style="display:inline-flex; align-items:center; gap:0.35rem; padding:0.2rem 0.65rem; border-radius:999px; font-size:0.76rem; font-weight:700; background:<?= $isActive ? '#ebf0ec' : '#f3f4f6' ?>; color:<?= $isActive ? '#2f5939' : '#4b5563' ?>;">
                                        <span style="width:7px; height:7px; border-radius:50%; background:<?= $isActive ? '#3f7a4d' : '#9ca3af' ?>;"></span>
                                        <?= $isActive ? 'Active' : 'Inactive (Paused)' ?>
                                    </span>
                                <?php endif; ?>

                                <?php if ($isAb): ?>
                                    <span style="padding:0.2rem 0.6rem; border-radius:999px; font-size:0.74rem; font-weight:800; background:#ede9fe; color:#5b21b6; border:1px solid #c4b5fd;">
                                        A/B Test
                                    </span>
                                <?php endif; ?>

                                <span style="padding:0.2rem 0.6rem; border-radius:999px; font-size:0.75rem; font-weight:700; background:<?= $meta['bg'] ?>; color:<?= $meta['color'] ?>;">
                                    <?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8') ?>
                                </span>

                                <code style="font-size:0.78rem; font-weight:700; color:var(--text-main); background:var(--bg-tint); padding:0.18rem 0.55rem; border-radius:6px;">
                                    <?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>
                                </code>

                                <?php if ($target !== '' && $target !== $id): ?>
                                    <span class="text-muted" style="font-size:0.78rem;">
                                        &rarr; <?= htmlspecialchars($target, ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <h3 style="font-size:1.06rem; margin:0 0 0.3rem 0;">
                                <?= htmlspecialchars((string)$t['title'], ENT_QUOTES, 'UTF-8') ?>
                            </h3>
                            <p class="text-muted" style="margin:0; font-size:0.86rem; line-height:1.45;">
                                <?= htmlspecialchars(pds_truncate_text((string)$t['body'], 210), ENT_QUOTES, 'UTF-8') ?>
                            </p>

                            <?php if ($isAb): ?>
                                <div class="tip-ab-mini-row">
                                    <span style="font-weight:700; color:#5b21b6;">Variant B:</span>
                                    <span style="color:var(--text-main); font-weight:600;"><?= htmlspecialchars(pds_truncate_text((string)$t['title_b'], 75), ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="text-muted">&bull;</span>
                                    <span style="font-weight:600; color:#2f5939;">A: <?= $aOpens ?> opens, <?= $aGood ?> &#128077; (<?= $aGoodPct ?>%)</span>
                                    <span class="text-muted">vs</span>
                                    <span style="font-weight:600; color:#5b21b6;">B: <?= $bOpens ?> opens, <?= $bGood ?> &#128077; (<?= $bGoodPct ?>%)</span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Right: Actions, Engagement & Emoji Vote Tallies -->
                        <div style="display:flex; flex-direction:column; align-items:flex-end; text-align:right; gap:0.6rem;">
                            <div style="display:flex; align-items:center; justify-content:flex-end; gap:0.4rem;">
                                <?php if ($isRetired): ?>
                                    <form method="post" style="margin:0; display:inline-flex;">
                                        <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                        <input type="hidden" name="tab" value="tips">
                                        <input type="hidden" name="action" value="restore_tip">
                                        <input type="hidden" name="tip_id" value="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>">
                                        <button type="submit" class="btn btn-sm btn-secondary" style="<?= $btnUniform ?> color:#2f5939;">Restore</button>
                                    </form>
                                <?php else: ?>
                                    <a href="index.php?tab=tips&amp;edit_tip=<?= urlencode($id) ?>#tipEditorCard"
                                        class="btn btn-sm btn-secondary"
                                        style="<?= $btnUniform ?>">Edit</a>

                                    <form method="post" style="margin:0; display:inline-flex;">
                                        <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                        <input type="hidden" name="tab" value="tips">
                                        <input type="hidden" name="action" value="toggle_tip">
                                        <input type="hidden" name="tip_id" value="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>">
                                        <button type="submit" class="btn btn-sm btn-secondary" style="<?= $btnUniform ?>">
                                            <?= $isActive ? 'Pause' : 'Reactivate' ?>
                                        </button>
                                    </form>

                                    <form method="post" style="margin:0; display:inline-flex;"
                                        onsubmit="return confirm('Retire tip &quot;<?= htmlspecialchars(addslashes((string)$t['title']), ENT_QUOTES, 'UTF-8') ?>&quot; (<?= htmlspecialchars(addslashes($id), ENT_QUOTES, 'UTF-8') ?>)?\n\nIt will be removed from the live website and hidden from this list, while keeping its vote history in tips-config.json for Stats.');">
                                        <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                        <input type="hidden" name="tab" value="tips">
                                        <input type="hidden" name="action" value="retire_tip">
                                        <input type="hidden" name="tip_id" value="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>">
                                        <button type="submit" class="btn btn-sm btn-secondary" style="<?= $btnUniform ?> color:#a63232;">Retire</button>
                                    </form>
                                <?php endif; ?>
                            </div>

                            <!-- Engagement & Vote Tally Pills -->
                            <div style="display:flex; align-items:center; justify-content:flex-end; flex-wrap:wrap; gap:0.4rem; font-size:0.8rem;">
                                <span title="Visitor expansions (opens)"
                                    style="display:inline-flex; align-items:center; gap:0.3rem; padding:0.22rem 0.6rem; border-radius:6px; background:var(--bg-tint); border:1px solid var(--border-subtle); font-weight:600;">
                                    <span aria-hidden="true">&#128065;&#65039;</span>
                                    <span><?= $opens ?></span>
                                    <span class="text-muted" style="font-weight:400;">opens</span>
                                </span>

                                <span title="Helpful votes (<?= $goodPct ?>% of engagements)"
                                    style="display:inline-flex; align-items:center; gap:0.3rem; padding:0.22rem 0.6rem; border-radius:6px; background:#ebf0ec; color:#2f5939; border:1px solid #cde0d1; font-weight:700;">
                                    <span aria-hidden="true">&#128077;</span>
                                    <span><?= $good ?></span>
                                    <?php if ($denom > 0): ?>
                                        <span style="font-weight:500; opacity:0.85;">(<?= $goodPct ?>%)</span>
                                    <?php endif; ?>
                                </span>

                                <span title="Not helpful votes (<?= $badPct ?>% of engagements)"
                                    style="display:inline-flex; align-items:center; gap:0.3rem; padding:0.22rem 0.6rem; border-radius:6px; background:#fef2f2; color:#991b1b; border:1px solid #fecaca; font-weight:700;">
                                    <span aria-hidden="true">&#128078;</span>
                                    <span><?= $bad ?></span>
                                    <?php if ($denom > 0): ?>
                                        <span style="font-weight:500; opacity:0.85;">(<?= $badPct ?>%)</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <script>
        (function() {
            // 0. Toggle Variant B Panel in Editor
            const abChk = document.getElementById('tip_ab_enabled');
            const abPanel = document.getElementById('tipAbVariantPanel');
            const titleBInput = document.getElementById('tip_title_b');
            const bodyBInput = document.getElementById('tip_body_b');

            function syncAbPanel() {
                if (!abChk || !abPanel) return;
                const on = abChk.checked;
                abPanel.style.display = on ? '' : 'none';
                if (titleBInput) titleBInput.required = on;
                if (bodyBInput) bodyBInput.required = on;
            }
            if (abChk) {
                abChk.addEventListener('change', syncAbPanel);
                syncAbPanel();
            }

            // 1. Dynamic Form Fields & Auto-Generated ID Preview
            const scopeSelect = document.getElementById('tip_scope');
            const smtmSelect = document.getElementById('tip_smtm_kind');
            const pageInput = document.getElementById('tip_target_page');
            const stageInput = document.getElementById('tip_target_stage');
            const idPreview = document.getElementById('tipIdPreviewBox');
            const isEditing = <?= $editTip ? 'true' : 'false' ?>;
            const existingIds = new Set(<?= json_encode(array_map(static fn($t) => strtolower((string)$t['id']), $tipsList), JSON_UNESCAPED_SLASHES) ?>);
            const fallbackIds = <?= json_encode($nextAutoIds, JSON_UNESCAPED_SLASHES) ?>;

            function computePreviewId() {
                if (isEditing || !scopeSelect || !idPreview) return;
                const scope = scopeSelect.value;

                if (scope === 'page') {
                    const raw = (pageInput ? pageInput.value : '').trim().toLowerCase().replace(/\.html$/i, '');
                    const slug = raw.replace(/[^a-z0-9-]+/g, '-').replace(/^-+|-+$/g, '') || 'custom';
                    const base = 'page-' + slug;
                    if (!existingIds.has(base)) {
                        idPreview.textContent = base;
                        return;
                    }
                    let n = 2;
                    while (existingIds.has(base + '-' + n)) n++;
                    idPreview.textContent = base + '-' + n;
                    return;
                }

                if (scope === 'test-day') {
                    const raw = stageInput ? stageInput.value : '';
                    const m = raw.match(/(\d+)/);
                    if (m) {
                        const stg = parseInt(m[1], 10);
                        let minor = 1;
                        while (existingIds.has(stg + '.' + minor)) minor++;
                        idPreview.textContent = stg + '.' + minor;
                    } else {
                        idPreview.textContent = fallbackIds['test-day'];
                    }
                    return;
                }

                const kind = smtmSelect ? smtmSelect.value : 'tm';
                idPreview.textContent = fallbackIds[kind] || fallbackIds.tm;
            }

            function syncScopeFields() {
                if (!scopeSelect) return;
                const current = scopeSelect.value;
                document.querySelectorAll('.js-scope-field').forEach(function(el) {
                    el.style.display = (el.getAttribute('data-for-scope') === current) ? '' : 'none';
                });
                computePreviewId();
            }

            if (scopeSelect) {
                scopeSelect.addEventListener('change', syncScopeFields);
                if (smtmSelect) smtmSelect.addEventListener('change', computePreviewId);
                if (pageInput) pageInput.addEventListener('input', computePreviewId);
                if (stageInput) stageInput.addEventListener('input', computePreviewId);
                syncScopeFields();
            }

            // 2. Floating Bar Filter & Sort Controls
            const listEl = document.getElementById('tipsCardList');
            const statusBtns = Array.from(document.querySelectorAll('#tipStatusToggleGroup .tips-pill-btn'));
            const scopeChips = Array.from(document.querySelectorAll('#tipScopeChipGroup .tips-type-chip'));
            const showRetiredChk = document.getElementById('tipShowRetiredToggle');
            const sortSelect = document.getElementById('tipSortSelect');
            const countLabel = document.getElementById('tipVisibleCount');

            if (!listEl || !sortSelect) return;

            let activeStatusFilter = 'all';
            const selectedScopes = new Set(['page', 'test-day', 'show-me-tell-me']);

            function applyTipFiltersAndSort() {
                const showRetired = showRetiredChk ? showRetiredChk.checked : false;
                const sortVal = sortSelect.value;
                const cards = Array.from(listEl.querySelectorAll('.js-tip-card'));

                cards.sort(function(a, b) {
                    if (sortVal === 'engagement_desc') {
                        return Number(b.dataset.opens) - Number(a.dataset.opens);
                    }
                    if (sortVal === 'helpful_count_desc') {
                        return Number(b.dataset.good) - Number(a.dataset.good);
                    }
                    if (sortVal === 'helpful_pct_desc') {
                        return Number(b.dataset.goodPct) - Number(a.dataset.goodPct) || Number(b.dataset.good) - Number(a.dataset.good);
                    }
                    if (sortVal === 'unhelpful_count_desc') {
                        return Number(b.dataset.bad) - Number(a.dataset.bad);
                    }
                    if (sortVal === 'unhelpful_pct_desc') {
                        return Number(b.dataset.badPct) - Number(a.dataset.badPct) || Number(b.dataset.bad) - Number(a.dataset.bad);
                    }
                    return Number(a.dataset.index) - Number(b.dataset.index);
                });

                let visible = 0;
                let poolTotal = 0;

                cards.forEach(function(card) {
                    const isRetired = card.dataset.retired === '1';
                    if (isRetired && !showRetired) {
                        card.style.display = 'none';
                        listEl.appendChild(card);
                        return;
                    }

                    poolTotal++;
                    let matchStatus = true;
                    if (!isRetired) {
                        if (activeStatusFilter === 'ab') {
                            matchStatus = card.dataset.ab === '1';
                        } else if (activeStatusFilter !== 'all') {
                            matchStatus = card.dataset.status === activeStatusFilter;
                        }
                    }
                    const matchScope = selectedScopes.has(card.dataset.scope);

                    const show = matchStatus && matchScope;
                    card.style.display = show ? 'grid' : 'none';
                    if (show) visible++;
                    listEl.appendChild(card);
                });

                if (countLabel) {
                    countLabel.textContent = 'Showing ' + visible + ' of ' + poolTotal;
                }
            }

            statusBtns.forEach(function(btn) {
                btn.addEventListener('click', function() {
                    activeStatusFilter = btn.getAttribute('data-status-val') || 'all';
                    statusBtns.forEach(function(b) {
                        b.classList.toggle('is-selected', b === btn);
                    });
                    applyTipFiltersAndSort();
                });
            });

            scopeChips.forEach(function(chip) {
                chip.addEventListener('click', function() {
                    const sc = chip.getAttribute('data-scope-chip');
                    if (!sc) return;
                    if (selectedScopes.has(sc)) {
                        if (selectedScopes.size === 1) return;
                        selectedScopes.delete(sc);
                        chip.classList.remove('is-selected');
                        chip.innerHTML = chip.textContent.replace(/^✓\s*/, '');
                    } else {
                        selectedScopes.add(sc);
                        chip.classList.add('is-selected');
                        chip.innerHTML = '&#10003; ' + chip.textContent.trim();
                    }
                    applyTipFiltersAndSort();
                });
            });

            if (showRetiredChk) {
                showRetiredChk.addEventListener('change', applyTipFiltersAndSort);
            }
            sortSelect.addEventListener('change', applyTipFiltersAndSort);

            applyTipFiltersAndSort();

            // 3. Reliable Viewport Docking below sticky .admin-topbar
            const barWrap = document.getElementById('tipsFloatingBarWrap');
            const barEl = document.getElementById('tipsFloatingBar');
            const topbarEl = document.querySelector('.admin-topbar');

            function getDockTop() {
                if (!topbarEl) return 12;
                const tbRect = topbarEl.getBoundingClientRect();
                return tbRect.bottom > 0 ? Math.round(tbRect.bottom) + 10 : 12;
            }

            function syncFloatingBar() {
                if (!barWrap || !barEl) return;
                const wrapRect = barWrap.getBoundingClientRect();
                const dockTop = getDockTop();

                if (wrapRect.top <= dockTop) {
                    if (!barEl.classList.contains('is-docked')) {
                        barWrap.style.height = barEl.offsetHeight + 'px';
                        document.body.appendChild(barEl);
                        barEl.classList.add('is-docked');
                    }
                    barEl.style.top = dockTop + 'px';
                    barEl.style.left = wrapRect.left + 'px';
                    barEl.style.width = wrapRect.width + 'px';
                } else if (barEl.classList.contains('is-docked')) {
                    barEl.classList.remove('is-docked');
                    barEl.style.top = '';
                    barEl.style.left = '';
                    barEl.style.width = '';
                    barWrap.appendChild(barEl);
                    barWrap.style.height = '';
                }
            }

            window.addEventListener('scroll', syncFloatingBar, {
                passive: true
            });
            window.addEventListener('resize', syncFloatingBar, {
                passive: true
            });
            syncFloatingBar();
        })();
    </script>

<?php elseif ($activeTab === 'offers'): ?>
    <?php
    $normalisedOffers = array_map('pds_normalise_offer', is_array($offersList) ? $offersList : []);
    $editOffer = null;
    if (isset($_GET['edit_offer'])) {
        $targetUid = (string)$_GET['edit_offer'];
        foreach ($normalisedOffers as $o) {
            if ($o['uid'] === $targetUid || $o['id'] === $targetUid) {
                $editOffer = $o;
                break;
            }
        }
    }
    $showNewOfferForm = isset($_GET['new_offer']);
    $todayIso = gmdate('Y-m-d');
    ?>
    <section class="admin-section">
        <div class="admin-section-head">
            <div>
                <span class="eyebrow">Promotions</span>
                <h1>Special Offers Manager (<?= count($normalisedOffers) ?>)</h1>
                <p class="text-muted">Master records stored in <code>admin/data/offers.json</code> with immutable primary keys and published atomically to <code>data/public-offers.json</code>.</p>
            </div>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <?php if (!$showNewOfferForm && !$editOffer): ?>
                    <a href="index.php?tab=offers&amp;new_offer=1#offerEditorCard" class="btn btn-sm btn-primary">+ Create New Offer</a>
                <?php endif; ?>
                <a href="../index.html#offers" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-secondary">Preview Live Offers &#8599;</a>
            </div>
        </div>

        <div style="display:flex; flex-direction:column; gap:1rem; margin-bottom:1.5rem;">
            <?php if (empty($normalisedOffers)): ?>
                <div class="card text-muted">No offers found in <code>admin/data/offers.json</code>.</div>
            <?php else: ?>
                <?php
                $actionBtnStyle = 'display:inline-flex; align-items:center; justify-content:center; height:32px; padding:0 0.85rem; line-height:1; box-sizing:border-box; margin:0;';
                foreach ($normalisedOffers as $off):
                    $isExpired   = ($off['expiryDate'] !== '' && $off['expiryDate'] < $todayIso);
                    $isScheduled = ($off['startDate'] !== '' && $off['startDate'] > $todayIso);
                    if (!$off['active']) {
                        $statusLabel = 'Paused';
                        $statusBg = '#f3f4f6';
                        $statusColor = '#4b5563';
                        $dotColor = '#9ca3af';
                    } elseif ($isExpired) {
                        $statusLabel = 'Expired';
                        $statusBg = '#fef2f2';
                        $statusColor = '#991b1b';
                        $dotColor = '#dc2626';
                    } elseif ($isScheduled) {
                        $statusLabel = 'Scheduled';
                        $statusBg = '#fffbeb';
                        $statusColor = '#92400e';
                        $dotColor = '#d97706';
                    } else {
                        $statusLabel = 'Live on Site';
                        $statusBg = '#ebf0ec';
                        $statusColor = '#2f5939';
                        $dotColor = '#3f7a4d';
                    }

                    $startFmt = $off['startDate'] !== '' ? date('d M Y', strtotime($off['startDate'])) : 'Now';
                    $endFmt   = $off['expiryDate'] !== '' ? date('d M Y', strtotime($off['expiryDate'])) : 'No expiry';

                    $cleanBadge = preg_replace('/[^a-z0-9]/i', '', $off['badge']);
                    $cleanName  = preg_replace('/[^a-z0-9]/i', '', $off['name']);
                ?>
                    <article class="card" style="display:grid; grid-template-columns: minmax(0, 1fr) auto; align-items:start; gap:1.5rem; padding:1.2rem 1.35rem; margin:0; opacity:<?= $off['active'] ? '1' : '0.78' ?>;">
                        <div>
                            <div style="display:flex; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:0.75rem;">
                                <span style="display:inline-flex; align-items:center; gap:0.35rem; padding:0.2rem 0.65rem; border-radius:999px; font-size:0.78rem; font-weight:700; background:<?= $statusBg ?>; color:<?= $statusColor ?>;">
                                    <span style="width:7px; height:7px; border-radius:50%; background:<?= $dotColor ?>;"></span>
                                    <?= $statusLabel ?>
                                </span>

                                <?php if ($off['badge'] !== '' && strcasecmp((string)$cleanBadge, (string)$cleanName) !== 0): ?>
                                    <span class="area-tag" style="font-size:0.76rem; margin:0;">
                                        <?= htmlspecialchars($off['badge'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                <?php endif; ?>

                                <code style="font-size:0.78rem; color:var(--text-muted); background:var(--bg-tint); padding:0.2rem 0.55rem; border-radius:6px;">
                                    ?offer=<?= htmlspecialchars($off['id'], ENT_QUOTES, 'UTF-8') ?>
                                </code>
                            </div>

                            <h3 style="font-size:1.1rem; margin:0 0 0.25rem 0;">
                                <?= htmlspecialchars($off['name'], ENT_QUOTES, 'UTF-8') ?>
                            </h3>
                            <p style="margin:0 0 0.3rem 0; font-size:0.94rem; color:var(--text-main);">
                                <?= htmlspecialchars($off['headline'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                            <?php if ($off['text'] !== ''): ?>
                                <p class="text-muted" style="margin:0; font-size:0.83rem;">
                                    <?= htmlspecialchars($off['text'], ENT_QUOTES, 'UTF-8') ?>
                                </p>
                            <?php endif; ?>
                        </div>

                        <div style="display:flex; flex-direction:column; align-items:flex-end; justify-content:flex-start; text-align:right; gap:0.55rem;">
                            <div style="display:flex; align-items:center; justify-content:flex-end; gap:0.45rem;">
                                <a href="index.php?tab=offers&amp;edit_offer=<?= urlencode($off['uid']) ?>#offerEditorCard"
                                    class="btn btn-sm btn-secondary"
                                    style="<?= $actionBtnStyle ?>">Edit</a>
                                <form method="post" style="margin:0; display:inline-flex;">
                                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                    <input type="hidden" name="tab" value="offers">
                                    <input type="hidden" name="action" value="toggle_offer">
                                    <input type="hidden" name="offer_uid" value="<?= htmlspecialchars($off['uid'], ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn btn-sm btn-secondary" style="<?= $actionBtnStyle ?>">
                                        <?= $off['active'] ? 'Pause' : 'Activate' ?>
                                    </button>
                                </form>
                                <form method="post" style="margin:0; display:inline-flex;"
                                    onsubmit="return confirm('Permanently delete offer &quot;<?= htmlspecialchars(addslashes($off['name']), ENT_QUOTES, 'UTF-8') ?>&quot;?');">
                                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                    <input type="hidden" name="tab" value="offers">
                                    <input type="hidden" name="action" value="delete_offer">
                                    <input type="hidden" name="offer_uid" value="<?= htmlspecialchars($off['uid'], ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn btn-sm btn-secondary" style="<?= $actionBtnStyle ?> color:#a63232;">Delete</button>
                                </form>
                            </div>

                            <div class="text-muted" style="font-size:0.82rem; white-space:nowrap;">
                                <strong>Active Window:</strong> <?= htmlspecialchars($startFmt, ENT_QUOTES, 'UTF-8') ?> &rarr; <?= htmlspecialchars($endFmt, ENT_QUOTES, 'UTF-8') ?>
                            </div>

                            <?php if (!empty($off['buttons'])): ?>
                                <div style="display:flex; flex-direction:column; align-items:flex-end; gap:0.35rem; margin-top:0.1rem;">
                                    <?php foreach ($off['buttons'] as $b): ?>
                                        <span style="background:var(--bg-tint); border:1px solid var(--border-subtle); border-radius:6px; padding:0.22rem 0.6rem; font-size:0.78rem; white-space:nowrap;">
                                            <?= htmlspecialchars((string)($b['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                            <strong style="color:var(--brand-sage-dark);">&middot; <?= htmlspecialchars(ucfirst((string)($b['instructor'] ?? 'all')), ENT_QUOTES, 'UTF-8') ?></strong>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php if ($editOffer !== null || $showNewOfferForm):
            $formOffer = $editOffer ?? [
                'uid'        => '',
                'id'         => '',
                'active'     => true,
                'startDate'  => date('Y-m-d'),
                'expiryDate' => '',
                'name'       => '',
                'badge'      => '',
                'offerPrice' => '',
                'original'   => '',
                'headline'   => '',
                'text'       => '',
                'moreText'   => '',
                'buttons'    => [
                    ['label' => 'Claim Offer', 'instructor' => 'all', 'style' => 'sage'],
                ],
                'rulesLabel' => 'Offer Terms & Rules',
                'rules'      => [],
            ];
            $formButtons = !empty($formOffer['buttons'])
                ? $formOffer['buttons']
                : [['label' => '', 'instructor' => 'all', 'style' => 'sage']];
        ?>
            <div class="card card-accent-top" id="offerEditorCard" style="border:2px solid var(--brand-sage);">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:1rem;">
                    <h3 style="margin:0;">
                        <?= $editOffer ? 'Editing Offer: ' . htmlspecialchars($formOffer['name'], ENT_QUOTES, 'UTF-8') : 'Create New Special Offer' ?>
                    </h3>
                    <a href="index.php?tab=offers" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                </div>

                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                    <input type="hidden" name="tab" value="offers">
                    <input type="hidden" name="action" value="save_offer">
                    <input type="hidden" name="orig_offer_uid" value="<?= htmlspecialchars($formOffer['uid'], ENT_QUOTES, 'UTF-8') ?>">

                    <div class="grid-3">
                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="offer_name">Offer Title / Name *</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Primary card title shown in admin and public offer cards.">?</span>
                            </div>
                            <input type="text" id="offer_name" name="offer_name" required
                                value="<?= htmlspecialchars($formOffer['name'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. 25 Year Anniversary Offer">
                        </div>

                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="offer_id">Unique URL &amp; Analytics Slug *</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Unique tracking key (?offer=slug). Locked on existing offers to protect live links and stats.php history.">?</span>
                            </div>
                            <input type="text" id="offer_id" name="offer_id" required
                                <?= $editOffer ? 'readonly style="background:#f3f4f6; cursor:not-allowed;"' : '' ?>
                                value="<?= htmlspecialchars($formOffer['id'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. spring-starter-pack">
                            <?php if ($editOffer): ?>
                                <small class="text-muted">Slug locked to preserve live links &amp; analytics.</small>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="offer_badge">Pill Badge Text</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Short highlight pill at top of card (e.g. £50 OFF).">?</span>
                            </div>
                            <input type="text" id="offer_badge" name="offer_badge"
                                value="<?= htmlspecialchars($formOffer['badge'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. £50 OFF">
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="offer_headline">Main Promo Headline *</label>
                            <input type="text" id="offer_headline" name="offer_headline" required
                                value="<?= htmlspecialchars($formOffer['headline'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. Purchase a 10 hour lesson block and get £50 off">
                        </div>
                        <div class="form-group">
                            <label for="offer_price">Offer Price / Saving Summary</label>
                            <input type="text" id="offer_price" name="offer_price"
                                value="<?= htmlspecialchars($formOffer['offerPrice'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. £50 off a 10-hour lesson block">
                        </div>
                    </div>

                    <div class="grid-3">
                        <div class="form-group">
                            <label for="offer_start_date">Start Date (YYYY-MM-DD)</label>
                            <input type="date" id="offer_start_date" name="offer_start_date"
                                value="<?= htmlspecialchars($formOffer['startDate'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group">
                            <label for="offer_expiry_date">Expiry Date (YYYY-MM-DD)</label>
                            <input type="date" id="offer_expiry_date" name="offer_expiry_date"
                                value="<?= htmlspecialchars($formOffer['expiryDate'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group">
                            <label style="display:flex; align-items:center; gap:0.5rem; margin-top:1.9rem; cursor:pointer;">
                                <input type="checkbox" name="offer_active" <?= !empty($formOffer['active']) ? 'checked' : '' ?>> Live on Site
                            </label>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="offer_text">Short Sub-copy / Validity Note</label>
                        <input type="text" id="offer_text" name="offer_text"
                            value="<?= htmlspecialchars($formOffer['text'], ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="e.g. Lessons must be used before 31st March 2027">
                    </div>

                    <div class="form-group">
                        <label for="offer_more_text">Expandable Details (<code>moreText</code>)</label>
                        <textarea id="offer_more_text" name="offer_more_text" rows="4"
                            placeholder="Detailed breakdown shown when the pupil expands the offer card..."><?= htmlspecialchars($formOffer['moreText'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div class="form-group">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.4rem;">
                            <label style="margin:0;">Claim CTA Buttons (routes to Contact Form with instructor &amp; offer pre-selected)</label>
                            <button type="button" class="btn btn-sm btn-secondary" id="addOfferBtnRow">+ Add Button</button>
                        </div>
                        <div id="offerButtonsContainer" style="display:flex; flex-direction:column; gap:0.5rem;">
                            <?php foreach ($formButtons as $btn): ?>
                                <div class="offer-btn-row" style="display:grid; grid-template-columns: 2fr 1.2fr 1fr auto; gap:0.5rem; align-items:center;">
                                    <input type="text" name="btn_label[]"
                                        value="<?= htmlspecialchars((string)($btn['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                        placeholder="Button text (e.g. Claim Offer (Automatic Lessons))">
                                    <select name="btn_instructor[]">
                                        <option value="all" <?= ($btn['instructor'] ?? '') === 'all' ? 'selected' : '' ?>>Any / First Available</option>
                                        <?php foreach ($instructorsList as $inst): ?>
                                            <option value="<?= htmlspecialchars($inst['id'], ENT_QUOTES, 'UTF-8') ?>"
                                                <?= ($btn['instructor'] ?? '') === $inst['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($inst['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($inst['id'], ENT_QUOTES, 'UTF-8') ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <select name="btn_style[]">
                                        <option value="sage" <?= ($btn['style'] ?? 'sage') === 'sage' ? 'selected' : '' ?>>Sage Button</option>
                                        <option value="primary" <?= ($btn['style'] ?? '') === 'primary' ? 'selected' : '' ?>>Primary CTA</option>
                                        <option value="secondary" <?= ($btn['style'] ?? '') === 'secondary' ? 'selected' : '' ?>>Secondary</option>
                                    </select>
                                    <button type="button" class="btn btn-sm btn-secondary js-remove-offer-btn" style="color:#a63232;" title="Remove button">&times;</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="offer_rules_label">Terms Accordion Label</label>
                            <input type="text" id="offer_rules_label" name="offer_rules_label"
                                value="<?= htmlspecialchars($formOffer['rulesLabel'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="offer_rules">Offer Terms &amp; Rules (one bullet per line)</label>
                        <textarea id="offer_rules" name="offer_rules" rows="4"><?= htmlspecialchars(implode("\n", $formOffer['rules']), ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                        <button type="submit" class="btn btn-primary btn-sm">Save &amp; Publish Offer</button>
                        <a href="index.php?tab=offers" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                    </div>
                </form>
            </div>

            <script>
                (function() {
                    const container = document.getElementById('offerButtonsContainer');
                    const addBtn = document.getElementById('addOfferBtnRow');
                    if (!container || !addBtn) return;

                    addBtn.addEventListener('click', function() {
                        const firstRow = container.querySelector('.offer-btn-row');
                        if (!firstRow) return;
                        const clone = firstRow.cloneNode(true);
                        clone.querySelector('input[name="btn_label[]"]').value = '';
                        container.appendChild(clone);
                        container.dispatchEvent(new Event('change', {
                            bubbles: true
                        }));
                    });

                    container.addEventListener('click', function(e) {
                        if (e.target.classList.contains('js-remove-offer-btn')) {
                            const rows = container.querySelectorAll('.offer-btn-row');
                            if (rows.length > 1) {
                                e.target.closest('.offer-btn-row').remove();
                            } else {
                                rows[0].querySelector('input[name="btn_label[]"]').value = '';
                            }
                            container.dispatchEvent(new Event('change', {
                                bubbles: true
                            }));
                        }
                    });
                })();
            </script>
        <?php endif; ?>
    </section>

<?php elseif ($activeTab === 'instructors'): ?>
    <?php $btnUniform = 'display:inline-flex; align-items:center; justify-content:center; height:32px; padding:0 0.85rem; line-height:1; box-sizing:border-box; margin:0;'; ?>
    <section class="admin-section">
        <div class="admin-section-head">
            <div>
                <span class="eyebrow">Central Instructor Registry</span>
                <h1>Instructors Directory (<?= count($instructorsList) ?>)</h1>
                <p class="text-muted">Operational routing &amp; contact details stored in <code>admin/data/instructors.json</code> and published atomically to <code>js/instructors.js</code>. Individual profile pages (e.g. <code>ian.html</code>, <code>martin.html</code>) remain hand-crafted.</p>
            </div>
        </div>

        <!-- 1. Compact Collapsible Add / Edit Instructor Drawer Card -->
        <div class="card card-accent-top" id="instructorFormCard" style="display:block; width:100%; box-sizing:border-box; margin-bottom:1.5rem; padding:1.1rem 1.35rem;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; width:100%;">
                <div>
                    <h3 id="instFormHeading" style="margin:0; font-size:1.05rem;">Add New Instructor (Joiner)</h3>
                    <p id="instFormSubtext" class="text-muted" style="margin:0.2rem 0 0 0; font-size:0.84rem;">
                        Expand to onboard a new instructor or click <strong>Edit</strong> on any profile below.
                    </p>
                </div>
                <div style="display:flex; gap:0.45rem; align-items:center; margin-left:auto;">
                    <button type="button"
                        class="btn btn-sm btn-primary"
                        id="toggleInstDrawerBtn"
                        aria-expanded="false"
                        aria-controls="instructorDrawerBody"
                        style="<?= $btnUniform ?>">
                        + Add New Instructor
                    </button>
                    <button type="button"
                        class="btn btn-sm btn-secondary"
                        id="cancelInstDrawerBtn"
                        style="<?= $btnUniform ?> display:none;">
                        Close
                    </button>
                </div>
            </div>

            <div id="instructorDrawerBody" style="display:none; width:100%; padding-top:1.15rem; margin-top:1rem; border-top:1px solid var(--border-subtle);">
                <form method="post" id="instructorForm" style="width:100%; max-width:none;">
                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                    <input type="hidden" name="tab" value="instructors">
                    <input type="hidden" name="action" value="save_instructor">
                    <input type="hidden" name="orig_instructor_id" id="orig_instructor_id" value="">

                    <div class="grid-3" style="width:100%;">
                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="inst_id">Unique Slug ID *</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Lowercase identifier used in URLs, offers, and contact routing (e.g. ian, martin, sarah). Locked when editing.">?</span>
                            </div>
                            <input type="text" id="inst_id" name="id" class="form-control" style="width:100%; box-sizing:border-box;" required placeholder="e.g. sarah">
                        </div>

                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="inst_name">Display Name *</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Name displayed on cards, dropdowns, and offer buttons (e.g. Ian Cross or Martin).">?</span>
                            </div>
                            <input type="text" id="inst_name" name="name" class="form-control" style="width:100%; box-sizing:border-box;" required placeholder="e.g. Sarah Jenkins">
                        </div>

                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="inst_phone">UK Mobile Number *</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="UK mobile number (e.g. 07450 461191). International WhatsApp digits (+44...) are derived automatically.">?</span>
                            </div>
                            <input type="text" id="inst_phone" name="phone" class="form-control" style="width:100%; box-sizing:border-box;" required placeholder="e.g. 07450 461191">
                        </div>
                    </div>

                    <div class="grid-3" style="width:100%;">
                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="inst_role">Tuition Role / Specialism *</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Shown under the instructor's name on cards and contact selectors.">?</span>
                            </div>
                            <input type="text" id="inst_role" name="role" class="form-control" style="width:100%; box-sizing:border-box;" required placeholder="e.g. Manual Tuition & ADI Training">
                        </div>

                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="inst_gearbox">Transmission / Gearbox *</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Choose or type the transmission category used for filtering.">?</span>
                            </div>
                            <input type="text" id="inst_gearbox" name="gearbox" class="form-control" style="width:100%; box-sizing:border-box;" list="gearboxPresets" required placeholder="e.g. Manual or Automatic (EV)">
                            <datalist id="gearboxPresets">
                                <option value="Manual">
                                <option value="Automatic (EV)">
                                <option value="Automatic">
                                <option value="Manual & Automatic">
                            </datalist>
                        </div>

                        <div class="form-group">
                            <label for="inst_car">Training Vehicle</label>
                            <input type="text" id="inst_car" name="car" class="form-control" style="width:100%; box-sizing:border-box;" placeholder="e.g. Renault Zoe (Celadon Blue)">
                        </div>
                    </div>

                    <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:1rem; width:100%; padding-top:0.65rem; margin-top:0.25rem; border-top:1px solid var(--border-subtle);">
                        <label style="display:inline-flex; align-items:center; gap:0.5rem; margin:0; cursor:pointer; font-weight:600;">
                            <input type="checkbox" id="inst_active" name="active" value="1" checked> Active on live website
                        </label>
                        <div style="display:flex; gap:0.5rem; flex-wrap:wrap; margin-left:auto;">
                            <button type="button" class="btn btn-sm btn-secondary" id="closeInstBottomBtn">Cancel</button>
                            <button type="submit" class="btn btn-primary btn-sm">Save &amp; Publish Instructor</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- 2. Current Instructors Roster -->
        <div style="display:flex; flex-direction:column; gap:1rem;">
            <?php if (empty($instructorsList)): ?>
                <div class="card text-muted">No instructors loaded from <code>admin/data/instructors.json</code> or <code>js/instructors.js</code>.</div>
            <?php else: ?>
                <?php foreach ($instructorsList as $inst):
                    $isActive = !empty($inst['active']);
                ?>
                    <article class="card" style="display:grid; grid-template-columns: minmax(0, 1fr) auto; align-items:center; gap:1.5rem; padding:1.15rem 1.35rem; margin:0; opacity:<?= $isActive ? '1' : '0.75' ?>;">
                        <div>
                            <div style="display:flex; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:0.55rem;">
                                <span style="display:inline-flex; align-items:center; gap:0.35rem; padding:0.2rem 0.65rem; border-radius:999px; font-size:0.78rem; font-weight:700; background:<?= $isActive ? '#ebf0ec' : '#f3f4f6' ?>; color:<?= $isActive ? '#2f5939' : '#4b5563' ?>;">
                                    <span style="width:7px; height:7px; border-radius:50%; background:<?= $isActive ? '#3f7a4d' : '#9ca3af' ?>;"></span>
                                    <?= $isActive ? 'Active' : 'Inactive (Leaver)' ?>
                                </span>

                                <?php if ($inst['gearbox'] !== ''): ?>
                                    <span class="area-tag" style="font-size:0.76rem; margin:0;">
                                        <?= htmlspecialchars($inst['gearbox'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                <?php endif; ?>

                                <code style="font-size:0.78rem; color:var(--text-muted); background:var(--bg-tint); padding:0.2rem 0.55rem; border-radius:6px;">
                                    id: <?= htmlspecialchars($inst['id'], ENT_QUOTES, 'UTF-8') ?>
                                </code>
                            </div>

                            <h3 style="font-size:1.1rem; margin:0 0 0.2rem 0;">
                                <?= htmlspecialchars($inst['name'], ENT_QUOTES, 'UTF-8') ?>
                            </h3>
                            <p style="margin:0; font-size:0.92rem; color:var(--brand-sage-dark); font-weight:600;">
                                <?= htmlspecialchars($inst['role'], ENT_QUOTES, 'UTF-8') ?>
                                <?php if ($inst['car'] !== ''): ?>
                                    <span class="text-muted" style="font-weight:400;"> &bull; <?= htmlspecialchars($inst['car'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </p>
                        </div>

                        <div style="display:flex; flex-direction:column; align-items:flex-end; text-align:right; gap:0.5rem;">
                            <div style="display:flex; align-items:center; justify-content:flex-end; gap:0.45rem;">
                                <button type="button"
                                    class="btn btn-sm btn-secondary js-edit-instructor"
                                    style="<?= $btnUniform ?>"
                                    data-instructor="<?= htmlspecialchars(json_encode($inst, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>">
                                    Edit
                                </button>
                                <form method="post" style="margin:0; display:inline-flex;">
                                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                    <input type="hidden" name="tab" value="instructors">
                                    <input type="hidden" name="action" value="toggle_instructor">
                                    <input type="hidden" name="instructor_id" value="<?= htmlspecialchars($inst['id'], ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn btn-sm btn-secondary" style="<?= $btnUniform ?>">
                                        <?= $isActive ? 'Mark Leaver' : 'Re-Activate' ?>
                                    </button>
                                </form>
                            </div>
                            <div class="text-muted" style="font-size:0.82rem; white-space:nowrap; display:inline-flex; align-items:center; gap:0.35rem;">
                                <strong>Tel:</strong> <?= htmlspecialchars($inst['phone'], ENT_QUOTES, 'UTF-8') ?>
                                &nbsp;&bull;&nbsp;
                                <span style="display:inline-flex; align-items:center; gap:0.25rem;" title="WhatsApp Number">
                                    <svg width="14" height="14" viewBox="0 0 32 32" fill="#25D366" aria-label="WhatsApp" role="img">
                                        <path d="M16.004 3.2c-7.06 0-12.8 5.74-12.8 12.8 0 2.256.59 4.458 1.71 6.398L3.1 29l6.78-1.778a12.74 12.74 0 0 0 6.124 1.56h.005c7.058 0 12.796-5.74 12.796-12.8 0-3.42-1.332-6.635-3.75-9.054A12.716 12.716 0 0 0 16.004 3.2zm0 23.416h-.004a10.6 10.6 0 0 1-5.404-1.48l-.388-.23-4.023 1.055 1.074-3.922-.252-.402a10.576 10.576 0 0 1-1.622-5.637c0-5.854 4.764-10.618 10.623-10.618 2.836 0 5.502 1.105 7.507 3.11a10.548 10.548 0 0 1 3.11 7.51c0 5.855-4.765 10.614-10.621 10.614zm5.826-7.953c-.32-.16-1.89-.933-2.182-1.04-.293-.106-.506-.16-.72.16-.213.32-.826 1.04-1.012 1.253-.186.213-.373.24-.693.08-.32-.16-1.35-.498-2.572-1.588-.95-.848-1.592-1.895-1.778-2.215-.187-.32-.02-.493.14-.652.144-.143.32-.373.48-.56.16-.186.213-.32.32-.533.106-.213.053-.4-.027-.56-.08-.16-.72-1.733-.986-2.373-.26-.623-.523-.539-.72-.549l-.613-.01c-.213 0-.56.08-.853.4-.293.32-1.12 1.093-1.12 2.666s1.146 3.093 1.306 3.306c.16.213 2.256 3.445 5.465 4.83.763.33 1.359.527 1.823.674.766.244 1.464.21 2.015.127.615-.092 1.89-.773 2.156-1.52.266-.746.266-1.386.186-1.52-.08-.133-.293-.213-.613-.373z" />
                                    </svg>
                                    <code>+<?= htmlspecialchars($inst['whatsapp'], ENT_QUOTES, 'UTF-8') ?></code>
                                </span>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <script>
        (function() {
            const card = document.getElementById('instructorFormCard');
            const drawer = document.getElementById('instructorDrawerBody');
            const form = document.getElementById('instructorForm');
            const heading = document.getElementById('instFormHeading');
            const subtext = document.getElementById('instFormSubtext');
            const openBtn = document.getElementById('toggleInstDrawerBtn');
            const cancelBtn = document.getElementById('cancelInstDrawerBtn');
            const bottomCancelBtn = document.getElementById('closeInstBottomBtn');
            const origInput = document.getElementById('orig_instructor_id');
            const idInput = document.getElementById('inst_id');

            function resetFieldsToNew() {
                form.reset();
                origInput.value = '';
                idInput.readOnly = false;
                idInput.style.background = '';
                idInput.style.cursor = '';
                heading.textContent = 'Add New Instructor (Joiner)';
                if (subtext) {
                    subtext.innerHTML = 'Expand to onboard a new instructor or click <strong>Edit</strong> on any profile below.';
                }
                if (window.PDSAdminDirty) window.PDSAdminDirty.resetSnapshots();
            }

            function openDrawer(isEditMode) {
                drawer.style.display = 'block';
                card.style.border = '2px solid var(--brand-sage)';
                openBtn.style.display = isEditMode ? 'inline-flex' : 'none';
                openBtn.textContent = '+ New Joiner Instead';
                openBtn.setAttribute('aria-expanded', 'true');
                cancelBtn.style.display = 'inline-flex';
                if (subtext) {
                    subtext.style.display = 'none';
                }
            }

            function closeDrawer() {
                if (window.PDSAdminDirty && window.PDSAdminDirty.hasUnsavedChanges()) {
                    if (!confirm('You have unsaved changes to this instructor. Close and discard changes?')) {
                        return;
                    }
                }
                resetFieldsToNew();
                drawer.style.display = 'none';
                card.style.border = '';
                openBtn.style.display = 'inline-flex';
                openBtn.textContent = '+ Add New Instructor';
                openBtn.setAttribute('aria-expanded', 'false');
                cancelBtn.style.display = 'none';
                if (subtext) {
                    subtext.style.display = 'block';
                }
            }

            function fillInstructorForm(inst) {
                if (window.PDSAdminDirty && window.PDSAdminDirty.hasUnsavedChanges()) {
                    if (!confirm('You have unsaved changes. Switch to editing ' + (inst.name || inst.id) + ' and discard changes?')) {
                        return;
                    }
                }
                origInput.value = inst.id || '';
                idInput.value = inst.id || '';
                idInput.readOnly = true;
                idInput.style.background = '#f3f4f6';
                idInput.style.cursor = 'not-allowed';

                document.getElementById('inst_name').value = inst.name || '';
                document.getElementById('inst_role').value = inst.role || '';
                document.getElementById('inst_gearbox').value = inst.gearbox || '';
                document.getElementById('inst_car').value = inst.car || '';
                document.getElementById('inst_phone').value = inst.phone || '';
                document.getElementById('inst_active').checked = Boolean(inst.active);

                heading.textContent = 'Editing Instructor: ' + (inst.name || inst.id);
                openDrawer(true);
                if (window.PDSAdminDirty) window.PDSAdminDirty.resetSnapshots();
                card.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }

            if (openBtn) {
                openBtn.addEventListener('click', function() {
                    if (window.PDSAdminDirty && window.PDSAdminDirty.hasUnsavedChanges()) {
                        if (!confirm('You have unsaved changes to this instructor. Switch to a blank form and discard changes?')) {
                            return;
                        }
                    }
                    resetFieldsToNew();
                    openDrawer(false);
                    idInput.focus();
                });
            }

            if (cancelBtn) cancelBtn.addEventListener('click', closeDrawer);
            if (bottomCancelBtn) bottomCancelBtn.addEventListener('click', closeDrawer);

            document.querySelectorAll('.js-edit-instructor').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const raw = btn.getAttribute('data-instructor');
                    if (raw) fillInstructorForm(JSON.parse(raw));
                });
            });
        })();
    </script>

<?php elseif ($activeTab === 'pricing'): ?>
    <?php
    $btnUniform = 'display:inline-flex; align-items:center; justify-content:center; height:32px; padding:0 0.85rem; line-height:1; box-sizing:border-box; margin:0;';
    $editService = null;
    if (isset($_GET['edit_service'])) {
        $targetSid = (string)$_GET['edit_service'];
        foreach ($siteConfig['services'] as $s) {
            if (($s['id'] ?? '') === $targetSid) {
                $editService = $s;
                break;
            }
        }
    }
    $showNewServiceForm = isset($_GET['new_service']);
    ?>
    <section class="admin-section">
        <div class="admin-section-head">
            <div>
                <span class="eyebrow">Services, Pricing &amp; Coverage</span>
                <h1>Services, Pricing &amp; Coverage Areas</h1>
                <p class="text-muted">Master configuration stored in <code>admin/data/services-config.json</code> and published atomically to <code>js/services-config.js</code> (powers <code>services.html</code>, <code>index.html</code>, and <code>contact-us.html</code>).</p>
            </div>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <?php if (!$showNewServiceForm && !$editService): ?>
                    <a href="index.php?tab=pricing&amp;new_service=1#serviceEditorCard" class="btn btn-sm btn-primary">+ Add Service</a>
                <?php endif; ?>
                <a href="../services.html" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-secondary">Preview Services Page &#8599;</a>
            </div>
        </div>

        <!-- PART 1 (TOP): DEFAULT HOURLY LESSON RATE & SERVICES PAGE DESCRIPTION -->
        <form method="post" class="card card-accent-top" id="rateIntroForm" style="margin-bottom:1.5rem;">
            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
            <input type="hidden" name="tab" value="pricing">
            <input type="hidden" name="action" value="save_rate_intro">

            <h2 style="margin-bottom:0.85rem;">1. Default Lesson Price &amp; Services Page Description</h2>

            <div class="grid-2" style="align-items:start;">
                <div class="form-group">
                    <div class="admin-label-row">
                        <label for="hourly_rate">Default Lesson Price (&pound; / hr) *</label>
                        <span class="admin-tip-badge" tabindex="0" data-tip="Used across the Manual vs. Electric Automatic helper banner on services.html and Terms of Business test-day car hire calculation (2x hourly rate).">?</span>
                    </div>
                    <input type="number" class="form-control" id="hourly_rate" name="hourly_rate" min="10" max="500" step="1"
                        value="<?= (int)$siteConfig['hourlyRate'] ?>" required>
                    <small class="text-muted" style="display:block; margin-top:0.35rem;">Updates the <code>£<?= (int)$siteConfig['hourlyRate'] ?>/hr</code> helper banner and 2&times; test-day hire figure automatically.</small>
                </div>

                <div class="form-group">
                    <div class="admin-label-row">
                        <label for="services_intro">Services Page Intro Description (<code>services.html</code>) *</label>
                        <span class="admin-tip-badge" tabindex="0" data-tip="Injected directly into the top hero banner beneath 'Our Driving Services' on services.html.">?</span>
                    </div>
                    <textarea class="form-control" id="services_intro" name="services_intro" rows="3" required
                        placeholder="From your very first lesson to mock tests, refresher coaching..."><?= htmlspecialchars((string)$siteConfig['servicesIntro'], ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
            </div>

            <div style="margin-top:0.5rem;">
                <button type="submit" class="btn btn-primary btn-sm">Publish Default Price &amp; Services Description</button>
            </div>
        </form>

        <!-- PART 2: DRIVING SERVICES & PRICING ROSTER -->
        <div class="card card-accent-top" style="margin-bottom:1.5rem;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:1rem;">
                <div>
                    <h2 style="margin:0;">2. Driving Services &amp; Pricing Cards (<?= count($siteConfig['services']) ?>)</h2>
                    <p class="text-muted" style="margin:0.2rem 0 0 0; font-size:0.88rem;">Configure individual service cards shown on <code>services.html</code>, pricing units (hourly vs. fixed), and pre-filled <code>contact-us.html</code> / WhatsApp CTAs.</p>
                </div>
                <?php if (!$showNewServiceForm && !$editService): ?>
                    <a href="index.php?tab=pricing&amp;new_service=1#serviceEditorCard" class="btn btn-sm btn-sage">+ Add Service</a>
                <?php endif; ?>
            </div>

            <div style="display:flex; flex-direction:column; gap:0.85rem;">
                <?php $totalServices = count($siteConfig['services']); ?>
                <?php foreach ($siteConfig['services'] as $idx => $srv):
                    $sid       = (string)($srv['id'] ?? '');
                    $isActive  = !empty($srv['active']);
                    $isHourly  = !empty($srv['perHour']);
                    $priceText = '&pound;' . htmlspecialchars((string)$srv['price'], ENT_QUOTES, 'UTF-8')
                        . ($isHourly ? ' / hr' : (!empty($srv['priceSuffix']) ? ' ' . htmlspecialchars((string)$srv['priceSuffix'], ENT_QUOTES, 'UTF-8') : ''));
                    $instLabel = 'Customer chooses';
                    if (!empty($srv['instructorId'])) {
                        foreach ($instructorsList as $inst) {
                            if ($inst['id'] === $srv['instructorId']) {
                                $instLabel = $inst['name'];
                                break;
                            }
                        }
                    }
                ?>
                    <article style="display:grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items:start; gap:1rem; padding:1rem 1.15rem; background:var(--bg-page); border:1px solid var(--border-subtle); border-radius:var(--radius-md); opacity:<?= $isActive ? '1' : '0.68' ?>;">
                        <div style="display:flex; flex-direction:column; gap:0.25rem; align-items:center;">
                            <strong style="font-size:0.82rem; color:var(--text-muted);">#<?= $idx + 1 ?></strong>
                            <?php if ($idx > 0): ?>
                                <form method="post" style="margin:0;">
                                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                    <input type="hidden" name="tab" value="pricing">
                                    <input type="hidden" name="action" value="move_service">
                                    <input type="hidden" name="service_id" value="<?= htmlspecialchars($sid, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="direction" value="up">
                                    <button type="submit" class="btn btn-sm btn-secondary" style="padding:0.15rem 0.45rem;" title="Move up">&uarr;</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($idx < $totalServices - 1): ?>
                                <form method="post" style="margin:0;">
                                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                    <input type="hidden" name="tab" value="pricing">
                                    <input type="hidden" name="action" value="move_service">
                                    <input type="hidden" name="service_id" value="<?= htmlspecialchars($sid, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="direction" value="down">
                                    <button type="submit" class="btn btn-sm btn-secondary" style="padding:0.15rem 0.45rem;" title="Move down">&darr;</button>
                                </form>
                            <?php endif; ?>
                        </div>

                        <div>
                            <div style="display:flex; align-items:center; flex-wrap:wrap; gap:0.45rem; margin-bottom:0.4rem;">
                                <?php if (!empty($srv['pill'])): ?>
                                    <span class="area-tag" style="font-size:0.75rem; margin:0;"><?= htmlspecialchars((string)$srv['pill'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                                <span style="font-size:0.8rem; font-weight:700; padding:0.18rem 0.6rem; border-radius:999px; background:#ebf0ec; color:#2f5939;">
                                    <?= $priceText ?>
                                </span>
                                <?php if (!$isActive): ?>
                                    <span style="font-size:0.75rem; font-weight:700; padding:0.18rem 0.55rem; border-radius:999px; background:#f3f4f6; color:#4b5563;">Hidden</span>
                                <?php endif; ?>
                                <code style="font-size:0.75rem; color:var(--text-muted);">id: <?= htmlspecialchars($sid, ENT_QUOTES, 'UTF-8') ?></code>
                            </div>

                            <h3 style="font-size:1.05rem; margin:0 0 0.25rem 0;"><?= htmlspecialchars((string)$srv['heading'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p class="text-muted" style="margin:0 0 0.45rem 0; font-size:0.86rem; line-height:1.45;">
                                <?= htmlspecialchars(pds_truncate_text((string)$srv['description'], 175), ENT_QUOTES, 'UTF-8') ?>
                            </p>
                            <div style="font-size:0.8rem; color:var(--brand-sage-dark);">
                                <strong>CTA:</strong> &ldquo;<?= htmlspecialchars((string)$srv['ctaText'], ENT_QUOTES, 'UTF-8') ?>&rdquo;
                                &nbsp;&bull;&nbsp;
                                <strong>Default Instructor:</strong> <?= htmlspecialchars($instLabel, ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </div>

                        <div style="display:flex; gap:0.4rem; flex-wrap:wrap;">
                            <a href="index.php?tab=pricing&amp;edit_service=<?= urlencode($sid) ?>#serviceEditorCard" class="btn btn-sm btn-secondary" style="<?= $btnUniform ?>">Edit</a>
                            <form method="post" style="margin:0;" onsubmit="return confirm('Delete service &quot;<?= htmlspecialchars(addslashes((string)$srv['heading']), ENT_QUOTES, 'UTF-8') ?>&quot;?');">
                                <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                <input type="hidden" name="tab" value="pricing">
                                <input type="hidden" name="action" value="delete_service">
                                <input type="hidden" name="service_id" value="<?= htmlspecialchars($sid, ENT_QUOTES, 'UTF-8') ?>">
                                <button type="submit" class="btn btn-sm btn-secondary" style="<?= $btnUniform ?> color:#a63232;">Delete</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Add / Edit Service Editor (Closes automatically upon publish via PRG redirect) -->
        <?php if ($editService !== null || $showNewServiceForm):
            $formSrv = $editService ?? [
                'id'           => '',
                'active'       => true,
                'pill'         => '',
                'heading'      => '',
                'description'  => '',
                'price'        => (int)$siteConfig['hourlyRate'],
                'perHour'      => true,
                'priceSuffix'  => '',
                'ctaText'      => 'Book Lessons →',
                'instructorId' => '',
                'whatsappText' => '',
            ];
        ?>
            <div class="card card-accent-top" id="serviceEditorCard" style="margin-bottom:1.5rem; border:2px solid var(--brand-sage);">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:1rem;">
                    <h3 style="margin:0;">
                        <?= $editService ? 'Editing Service: ' . htmlspecialchars((string)$formSrv['heading'], ENT_QUOTES, 'UTF-8') : 'Add New Service Offering' ?>
                    </h3>
                    <a href="index.php?tab=pricing" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                </div>

                <form method="post" id="serviceEditorForm">
                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                    <input type="hidden" name="tab" value="pricing">
                    <input type="hidden" name="action" value="save_service">
                    <input type="hidden" name="orig_service_id" value="<?= htmlspecialchars((string)($formSrv['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">

                    <div class="grid-3">
                        <div class="form-group">
                            <label for="srv_heading">Service Heading *</label>
                            <input type="text" id="srv_heading" name="srv_heading" class="form-control" required
                                value="<?= htmlspecialchars((string)$formSrv['heading'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. Pass Plus">
                        </div>

                        <div class="form-group">
                            <label for="srv_pill">Visual Pill / Eyebrow Text</label>
                            <input type="text" id="srv_pill" name="srv_pill" class="form-control"
                                value="<?= htmlspecialchars((string)$formSrv['pill'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. DVSA Registered Scheme">
                        </div>

                        <div class="form-group">
                            <label for="srv_id">Service Key / Anchor ID</label>
                            <input type="text" id="srv_id" name="srv_id" class="form-control"
                                <?= $editService ? 'readonly style="background:#f3f4f6; cursor:not-allowed;"' : '' ?>
                                value="<?= htmlspecialchars((string)$formSrv['id'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="Auto-generated if blank">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="srv_description">Service Description *</label>
                        <textarea id="srv_description" name="srv_description" class="form-control" rows="4" required
                            placeholder="Describe what is included in this service..."><?= htmlspecialchars((string)$formSrv['description'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div class="grid-3">
                        <div class="form-group">
                            <label for="srv_price">Price (&pound;) *</label>
                            <input type="number" id="srv_price" name="srv_price" class="form-control" min="0" step="0.5" required
                                value="<?= htmlspecialchars((string)$formSrv['price'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>

                        <div class="form-group">
                            <label style="display:flex; align-items:center; gap:0.5rem; margin-top:2rem; cursor:pointer;">
                                <input type="checkbox" id="srv_per_hour" name="srv_per_hour" value="1" <?= !empty($formSrv['perHour']) ? 'checked' : '' ?>>
                                Price is Per Hour (<code>/ hr</code>)
                            </label>
                        </div>

                        <div class="form-group" id="srvSuffixWrap" style="<?= !empty($formSrv['perHour']) ? 'opacity:0.45;' : '' ?>">
                            <label for="srv_price_suffix">Fixed Price Suffix (when not per-hour)</label>
                            <input type="text" id="srv_price_suffix" name="srv_price_suffix" class="form-control"
                                value="<?= htmlspecialchars((string)($formSrv['priceSuffix'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. full course">
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="srv_cta_text">Button CTA Text *</label>
                            <input type="text" id="srv_cta_text" name="srv_cta_text" class="form-control" required
                                value="<?= htmlspecialchars((string)$formSrv['ctaText'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. Book Manual Lessons →">
                        </div>

                        <div class="form-group">
                            <label for="srv_instructor_id">Pre-selected Contact Form Instructor</label>
                            <select id="srv_instructor_id" name="srv_instructor_id" class="form-control">
                                <option value="">Customer chooses on Contact Form</option>
                                <?php foreach ($instructorsList as $inst): ?>
                                    <option value="<?= htmlspecialchars($inst['id'], ENT_QUOTES, 'UTF-8') ?>"
                                        <?= ($formSrv['instructorId'] ?? '') === $inst['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($inst['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($inst['gearbox'], ENT_QUOTES, 'UTF-8') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="srv_whatsapp_text">Pre-filled WhatsApp / Enquiry Message</label>
                        <input type="text" id="srv_whatsapp_text" name="srv_whatsapp_text" class="form-control"
                            value="<?= htmlspecialchars((string)($formSrv['whatsappText'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="e.g. Hi Martin, I'd like to enquire about automatic driving lessons...">
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem;">
                        <label style="display:inline-flex; align-items:center; gap:0.5rem; margin:0; cursor:pointer; font-weight:600;">
                            <input type="checkbox" name="srv_active" value="1" <?= !empty($formSrv['active']) ? 'checked' : '' ?>> Visible on live Services page
                        </label>
                        <div style="display:flex; gap:0.5rem;">
                            <a href="index.php?tab=pricing" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                            <button type="submit" class="btn btn-primary btn-sm">Save &amp; Publish Service</button>
                        </div>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- PART 3 (BOTTOM): STAGED COVERAGE AREAS / POSTCODES -->
        <form method="post" class="card card-accent-top" id="coverageAreasForm">
            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
            <input type="hidden" name="tab" value="pricing">
            <input type="hidden" name="action" value="save_pricing_areas">
            <textarea name="coverage_areas" id="coverageAreasHidden" style="display:none;"><?= htmlspecialchars(implode("\n", $siteConfig['areas']), ENT_QUOTES, 'UTF-8') ?></textarea>
            <textarea name="saved_areas_pool" id="savedAreasPoolHidden" style="display:none;"><?= htmlspecialchars(implode("\n", $siteConfig['savedAreas']), ENT_QUOTES, 'UTF-8') ?></textarea>

            <h2 style="margin-bottom:0.35rem;">3. Coverage Areas &amp; Postcodes (<code>services.html</code> &amp; <code>contact-us.html</code>)</h2>
            <p class="text-muted" style="margin-bottom:1.1rem; font-size:0.9rem;">Click an area pill below to toggle it <strong>Active on Live Site</strong> or <strong>Saved / Staged</strong>, or add a new town/postcode. Removing an active area saves it in your library so you can re-enable it anytime.</p>

            <div class="grid-2" style="gap:1.25rem; align-items:start;">
                <!-- Active Live Areas -->
                <div style="background:var(--bg-page); border:1px solid var(--border-subtle); border-radius:var(--radius-md); padding:1rem;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.65rem;">
                        <strong style="color:var(--brand-sage-dark); font-size:0.95rem;">Active on Live Site (<span id="liveAreasCount"><?= count($siteConfig['areas']) ?></span>)</strong>
                        <span class="text-muted" style="font-size:0.78rem;">Click &times; to stage</span>
                    </div>
                    <div id="liveAreasChips" style="display:flex; flex-wrap:wrap; gap:0.45rem; min-height:38px;"></div>
                </div>

                <!-- Saved / Staged Areas Library -->
                <div style="background:var(--bg-page); border:1px solid var(--border-subtle); border-radius:var(--radius-md); padding:1rem;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.65rem;">
                        <strong style="color:var(--text-main); font-size:0.95rem;">Saved Area Library (<span id="stagedAreasCount">0</span> inactive)</strong>
                        <span class="text-muted" style="font-size:0.78rem;">Click + to activate</span>
                    </div>
                    <div id="stagedAreasChips" style="display:flex; flex-wrap:wrap; gap:0.45rem; min-height:38px;"></div>
                </div>
            </div>

            <!-- Add New Area / Postcode -->
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap; align-items:center; margin-top:1rem;">
                <input type="text" id="newAreaInput" class="form-control" style="max-width:300px;" placeholder="Add new area or postcode (e.g. EH45, Stow)...">
                <button type="button" id="addNewAreaBtn" class="btn btn-sm btn-secondary">+ Add &amp; Activate</button>
            </div>

            <div style="margin-top:1.25rem; padding-top:1rem; border-top:1px solid var(--border-subtle);">
                <button type="submit" class="btn btn-primary">Publish Coverage Areas to Live Site</button>
            </div>
        </form>
    </section>

    <script>
        (function() {
            const perHourChk = document.getElementById('srv_per_hour');
            const suffixWrap = document.getElementById('srvSuffixWrap');
            if (perHourChk && suffixWrap) {
                perHourChk.addEventListener('change', function() {
                    suffixWrap.style.opacity = perHourChk.checked ? '0.45' : '1';
                });
            }

            const liveHidden = document.getElementById('coverageAreasHidden');
            const poolHidden = document.getElementById('savedAreasPoolHidden');
            const liveBox = document.getElementById('liveAreasChips');
            const stagedBox = document.getElementById('stagedAreasChips');
            const liveCountEl = document.getElementById('liveAreasCount');
            const stagedCountEl = document.getElementById('stagedAreasCount');
            const newInput = document.getElementById('newAreaInput');
            const addBtn = document.getElementById('addNewAreaBtn');

            if (!liveHidden || !poolHidden || !liveBox || !stagedBox) return;

            let liveAreas = liveHidden.value.split(/\r?\n/).map(s => s.trim()).filter(Boolean);
            let poolAreas = poolHidden.value.split(/\r?\n/).map(s => s.trim()).filter(Boolean);

            function syncHiddenAndRender() {
                liveHidden.value = liveAreas.join('\n');
                poolHidden.value = poolAreas.join('\n');

                const liveKeys = new Set(liveAreas.map(a => a.toLowerCase()));
                const inactiveAreas = poolAreas.filter(a => !liveKeys.has(a.toLowerCase()));

                liveCountEl.textContent = String(liveAreas.length);
                stagedCountEl.textContent = String(inactiveAreas.length);

                liveBox.innerHTML = '';
                liveAreas.forEach(function(area, idx) {
                    const chip = document.createElement('span');
                    chip.style.cssText = 'display:inline-flex; align-items:center; gap:0.4rem; padding:0.3rem 0.65rem; border-radius:999px; font-size:0.84rem; font-weight:600; background:#ebf0ec; color:#2f5939; border:1px solid #c5d9c9;';
                    chip.innerHTML = `<span>${escapeHtml(area)}</span>`;

                    const rm = document.createElement('button');
                    rm.type = 'button';
                    rm.setAttribute('aria-label', 'Deactivate ' + area);
                    rm.title = 'Move to Saved Library (hide from live site)';
                    rm.textContent = '×';
                    rm.style.cssText = 'border:none; background:none; color:#2f5939; font-weight:800; font-size:1rem; line-height:1; cursor:pointer; padding:0 0.1rem;';
                    rm.addEventListener('click', function() {
                        if (liveAreas.length <= 1) {
                            alert('At least one active coverage area is required.');
                            return;
                        }
                        liveAreas.splice(idx, 1);
                        syncHiddenAndRender();
                        liveHidden.dispatchEvent(new Event('change', {
                            bubbles: true
                        }));
                    });
                    chip.appendChild(rm);
                    liveBox.appendChild(chip);
                });

                stagedBox.innerHTML = '';
                if (inactiveAreas.length === 0) {
                    const emptyNote = document.createElement('span');
                    emptyNote.className = 'text-muted';
                    emptyNote.style.fontSize = '0.84rem';
                    emptyNote.textContent = 'All saved areas are currently active on the live site.';
                    stagedBox.appendChild(emptyNote);
                } else {
                    inactiveAreas.forEach(function(area) {
                        const chip = document.createElement('span');
                        chip.style.cssText = 'display:inline-flex; align-items:center; gap:0.35rem; padding:0.3rem 0.65rem; border-radius:999px; font-size:0.84rem; font-weight:600; background:var(--bg-surface); color:var(--text-main); border:1px dashed var(--border-subtle);';

                        const addPillBtn = document.createElement('button');
                        addPillBtn.type = 'button';
                        addPillBtn.title = 'Activate ' + area + ' on live site';
                        addPillBtn.textContent = '+ ' + area;
                        addPillBtn.style.cssText = 'border:none; background:none; color:inherit; font:inherit; cursor:pointer; padding:0;';
                        addPillBtn.addEventListener('click', function() {
                            if (!liveAreas.some(a => a.toLowerCase() === area.toLowerCase())) {
                                liveAreas.push(area);
                                syncHiddenAndRender();
                                liveHidden.dispatchEvent(new Event('change', {
                                    bubbles: true
                                }));
                            }
                        });

                        const delPermBtn = document.createElement('button');
                        delPermBtn.type = 'button';
                        delPermBtn.title = 'Remove permanently from saved library';
                        delPermBtn.textContent = '×';
                        delPermBtn.style.cssText = 'border:none; background:none; color:#a63232; font-weight:700; font-size:0.95rem; line-height:1; cursor:pointer; padding:0 0 0 0.25rem;';
                        delPermBtn.addEventListener('click', function() {
                            poolAreas = poolAreas.filter(p => p.toLowerCase() !== area.toLowerCase());
                            syncHiddenAndRender();
                            poolHidden.dispatchEvent(new Event('change', {
                                bubbles: true
                            }));
                        });

                        chip.appendChild(addPillBtn);
                        chip.appendChild(delPermBtn);
                        stagedBox.appendChild(chip);
                    });
                }
            }

            function addNewAreaFromInput() {
                const raw = (newInput.value || '').trim().replace(/\s+/g, ' ');
                if (!raw) return;
                const key = raw.toLowerCase();
                if (!poolAreas.some(p => p.toLowerCase() === key)) {
                    poolAreas.push(raw);
                }
                if (!liveAreas.some(a => a.toLowerCase() === key)) {
                    liveAreas.push(raw);
                }
                newInput.value = '';
                syncHiddenAndRender();
                liveHidden.dispatchEvent(new Event('change', {
                    bubbles: true
                }));
            }

            function escapeHtml(str) {
                return str.replace(/[&<>"']/g, function(ch) {
                    return ({
                        '&': '&amp;',
                        '<': '&lt;',
                        '>': '&gt;',
                        '"': '&quot;',
                        "'": '&#39;'
                    })[ch];
                });
            }

            if (addBtn) addBtn.addEventListener('click', addNewAreaFromInput);
            if (newInput) {
                newInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        addNewAreaFromInput();
                    }
                });
            }

            syncHiddenAndRender();
        })();
    </script>
<?php endif; ?>

<?php
$unsavedGuardHtml = <<<'HTML'
<script>
(function () {
    const forms = Array.from(document.querySelectorAll('main.admin-main form')).filter(function (form) {
        const act = form.querySelector('input[name="action"]');
        if (!act) return false;
        const ignoredActions = ['admin_logout', 'toggle_tip', 'retire_tip', 'restore_tip', 'toggle_offer', 'delete_offer', 'toggle_instructor', 'move_review', 'delete_review', 'move_service', 'delete_service', 'theme_activate', 'theme_delete_custom'];
        return !ignoredActions.includes(act.value);
    });

    if (forms.length === 0) return;

    const snapshots = new Map();
    let isSubmitting = false;

    function serializeForm(form) {
        const fd = new FormData(form);
        const pairs = [];
        for (const [k, v] of fd.entries()) {
            if (k === 'csrf_token') continue;
            pairs.push(k + '=' + String(v));
        }
        return pairs.join('&');
    }

    function resetSnapshots() {
        forms.forEach(function (f) {
            snapshots.set(f, serializeForm(f));
        });
    }

    function hasUnsavedChanges() {
        if (isSubmitting) return false;
        for (const f of forms) {
            if (snapshots.get(f) !== serializeForm(f)) {
                return true;
            }
        }
        return false;
    }

    resetSnapshots();

    forms.forEach(function (f) {
        f.addEventListener('submit', function () {
            isSubmitting = true;
        });
    });

    window.addEventListener('beforeunload', function (e) {
        if (hasUnsavedChanges()) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    document.addEventListener('click', function (e) {
        const link = e.target.closest('a[href]');
        if (!link) return;
        if (link.target === '_blank' || link.getAttribute('href').startsWith('#')) return;
        if (!hasUnsavedChanges()) return;

        const ok = confirm('You have unsaved changes on this page. Leave without saving?');
        if (!ok) {
            e.preventDefault();
        } else {
            isSubmitting = true;
        }
    });

    window.PDSAdminDirty = {
        hasUnsavedChanges: hasUnsavedChanges,
        resetSnapshots: resetSnapshots
    };
})();
</script>
HTML;

pds_render_admin_footer($unsavedGuardHtml);
