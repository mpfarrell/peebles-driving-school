<?php
// ==========================================================================
// admin/index.php — Site Management Command Centre, RBAC & Content Editors
// ==========================================================================
// CONTENTS & SECTIONS:
//   1. Bootstrap, Defaults & Domain Normalisers (Offers, Tips, Reviews, Instructors, Pricing)
//   2. POST Action Handlers (RBAC Enforcement, PRG Redirects & Public Publishers)
//      - theme_activate / theme_save_custom / theme_delete_custom
//      - save_tips / toggle_tip / retire_tip / restore_tip
//      - save_offer / toggle_offer / delete_offer
//      - save_instructor / toggle_instructor / save_rbac_access / issue_reset_token
//      - save_reviews_settings / save_review / move_review / delete_review
//      - save_rate_intro / save_pricing_areas / save_service / move_service / delete_service
//   3. View Templates by Active Tab (All Sections Guarded by RBAC)
//   4. Global Unsaved-Changes Guard Script
// ==========================================================================

require_once __DIR__ . '/includes/auth-layout.php';
pds_ensure_directories();

$validTabs = ['hub', 'offers', 'reviews', 'instructors', 'pricing', 'tips', 'theme'];
$rawInitialTab = $_GET['tab'] ?? 'hub';
$activeTab = in_array($rawInitialTab, $validTabs, true) ? (string)$rawInitialTab : 'hub';

$tabPermissionMap = [
    'hub'         => 'hub',
    'offers'      => 'offers',
    'reviews'     => 'reviews',
    'instructors' => 'instructors',
    'pricing'     => 'pricing',
    'tips'        => 'tips',
    'theme'       => 'theme',
];

$actionPermissionMap = [
    'theme_activate'       => 'theme',
    'theme_save_custom'    => 'theme',
    'theme_delete_custom'  => 'theme',
    'save_tips'            => 'tips',
    'toggle_tip'           => 'tips',
    'retire_tip'           => 'tips',
    'restore_tip'          => 'tips',
    'save_offer'           => 'offers',
    'toggle_offer'         => 'offers',
    'delete_offer'         => 'offers',
    'save_instructor'      => 'instructors',
    'toggle_instructor'    => 'instructors',
    'save_rbac_access'     => 'instructors',
    'issue_reset_token'    => 'instructors',
    'save_reviews_settings'=> 'reviews',
    'save_review'          => 'reviews',
    'move_review'          => 'reviews',
    'delete_review'        => 'reviews',
    'save_rate_intro'      => 'pricing',
    'save_pricing_areas'   => 'pricing',
    'save_service'         => 'pricing',
    'move_service'         => 'pricing',
    'delete_service'       => 'pricing',
];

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

$flashSuccess    = (string)($_SESSION['pds_flash_success'] ?? '');
$flashError      = (string)($_SESSION['pds_flash_error'] ?? '');
$issuedResetLink = (string)($_SESSION['pds_issued_reset_link'] ?? '');
$issuedResetUser = (string)($_SESSION['pds_issued_reset_user'] ?? '');
$issuedResetExp  = (string)($_SESSION['pds_issued_reset_exp'] ?? '');
unset($_SESSION['pds_flash_success'], $_SESSION['pds_flash_error'], $_SESSION['pds_issued_reset_link'], $_SESSION['pds_issued_reset_user'], $_SESSION['pds_issued_reset_exp']);

$bauChecklist = [];
$privateInstructorsFile = defined('PDS_PRIVATE_INSTRUCTORS_FILE')
    ? PDS_PRIVATE_INSTRUCTORS_FILE
    : (__DIR__ . '/data/instructors.json');
$privateSiteConfigFile = defined('PDS_PRIVATE_SITE_CONFIG_FILE')
    ? PDS_PRIVATE_SITE_CONFIG_FILE
    : (__DIR__ . '/data/services-config.json');

$instructorsList = pds_load_instructors($privateInstructorsFile, PDS_PUBLIC_INSTRUCTORS_FILE);
$rbacUsers       = pds_load_rbac_users($instructorsList);
$reviewsData     = pds_load_or_seed_reviews();
$siteConfig      = pds_load_site_config($privateSiteConfigFile, PDS_PUBLIC_SITE_CONFIG_FILE);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'admin_login' && ($_POST['action'] ?? '') !== 'redeem_reset_token') {
    $rawPostedTab = $_POST['tab'] ?? $_GET['tab'] ?? 'hub';
    if (in_array($rawPostedTab, $validTabs, true)) {
        $activeTab = (string)$rawPostedTab;
    }

    if (!pds_verify_csrf($_POST['csrf_token'] ?? '')) {
        $flashError = 'Invalid security token. Please refresh and try again.';
    } else {
        $postAction   = (string)($_POST['action'] ?? '');
        $requiredPerm = $actionPermissionMap[$postAction] ?? null;

        if ($requiredPerm !== null && !pds_can($requiredPerm)) {
            $flashError = pds_permission_warning_html($requiredPerm, "action '{$postAction}'");
        } else {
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

            // 1c. Delete Custom Theme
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
                $activeTab = 'tips';
                $tipsList  = pds_load_managed_tips(PDS_PRIVATE_TIPS_FILE, PDS_PUBLIC_TIPS_FILE);
                $origTipId = trim((string)($_POST['orig_tip_id'] ?? ''));
                $scope     = trim((string)($_POST['tip_scope'] ?? 'page'));
                $smtmKind  = trim((string)($_POST['tip_smtm_kind'] ?? 'tm'));
                $title     = trim((string)($_POST['tip_title'] ?? ''));
                $body      = str_replace("\r\n", "\n", trim((string)($_POST['tip_body'] ?? '')));
                $abEnabled = isset($_POST['tip_ab_enabled']);
                $titleB    = trim((string)($_POST['tip_title_b'] ?? ''));
                $bodyB     = str_replace("\r\n", "\n", trim((string)($_POST['tip_body_b'] ?? '')));
                $active    = isset($_POST['tip_active']);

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

            // 3c. Retire Tip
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
                    pds_redirect_with_flash('index.php?tab=tips', 'Tip retired (removed from live site, retained in <code>tips-config.json</code> for stats).');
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
                        $tip['active']     = false;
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
                $activeTab = 'offers';
                $rawOffers = pds_read_json(PDS_PRIVATE_OFFERS_FILE, []);
                $offers    = array_map('pds_normalise_offer', is_array($rawOffers) ? $rawOffers : []);

                $origUid  = trim((string)($_POST['orig_offer_uid'] ?? ''));
                $name     = trim((string)($_POST['offer_name'] ?? ''));
                $headline = trim((string)($_POST['offer_headline'] ?? ''));
                $rawSlug  = trim((string)($_POST['offer_id'] ?? ''));
                $slug     = pds_slugify_offer_id($rawSlug !== '' ? $rawSlug : $name);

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
                            $flashError = 'Failed to write <code>admin/data/config/offers-config.json</code>. Check file permissions.';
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
                        if (isset($rbacUsers[$targetId])) {
                            $rbacUsers[$targetId]['active']     = $inst['active'];
                            $rbacUsers[$targetId]['updated_at'] = gmdate('c');
                        }
                        $safeName = htmlspecialchars($inst['name'], ENT_QUOTES, 'UTF-8');
                        $safeId   = htmlspecialchars($inst['id'], ENT_QUOTES, 'UTF-8');
                        if (!$inst['active']) {
                            $bauChecklist = [
                                "Instructor <strong>{$safeName}</strong> marked <strong>Inactive</strong> (historical stats preserved; RBAC login suspended).",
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

                pds_save_rbac_users($rbacUsers);
                if (pds_publish_public_instructors($instructorsList)) {
                    $msg = 'Updated instructor status and published public roster to <code>js/instructors.js</code>.';
                    if (!empty($bauChecklist)) {
                        $msg .= '<ul style="margin:0.5rem 0 0 1.2rem; padding:0;"><li>' . implode('</li><li>', $bauChecklist) . '</li></ul>';
                    }
                    pds_redirect_with_flash('index.php?tab=instructors', $msg);
                } else {
                    $flashError = 'Could not write instructor files — check permissions on <code>admin/data/</code> and <code>js/</code>.';
                }
            }

            // 6. Add or Edit Instructor (Seeds RBAC account with limited default permissions for new instructors)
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
                        if (!isset($rbacUsers[$id])) {
                            $rbacUsers[$id] = [
                                'id'            => $id,
                                'name'          => $name,
                                'role'          => 'instructor',
                                'permissions'   => pds_default_instructor_permissions(),
                                'password_hash' => '',
                                'active'        => $active,
                                'updated_at'    => gmdate('c'),
                            ];
                        }
                        $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
                        $safeId   = htmlspecialchars($id, ENT_QUOTES, 'UTF-8');
                        $bauChecklist = [
                            "<strong>Joiner Checklist for {$safeName}:</strong>",
                            "RBAC account created with limited default permissions (<code>stats</code>, <code>reviews</code>); generate a one-time password reset link below so <strong>{$safeName}</strong> can set their password.",
                            "Duplicate <code>martin.html</code> &rarr; <code>{$safeId}.html</code> and update bio, vehicle, canonical URL, and meta tags.",
                            "Save a <code>4:5</code> portrait headshot (<code>800 &times; 1000 px</code>, &lt;150 KB) as <code>images/{$safeId}.webp</code>.",
                            "Add <code>'{$safeId}'</code> and email routing to <code>\$INSTRUCTOR_ROUTES</code> in <code>send-message.php</code>.",
                            "Add <code>https://www.peeblesdrivingschool.com/{$safeId}.html</code> to <code>sitemap.xml</code>.",
                        ];
                    } else {
                        if (isset($rbacUsers[$id])) {
                            $rbacUsers[$id]['name']       = $name;
                            $rbacUsers[$id]['active']     = $active;
                            $rbacUsers[$id]['updated_at'] = gmdate('c');
                        }
                    }

                    pds_save_rbac_users($rbacUsers);
                    if (pds_publish_public_instructors($instructorsList)) {
                        $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
                        $msg = $isNew
                            ? "Added new instructor <strong>{$safeName}</strong> and published public roster to <code>js/instructors.js</code>."
                            : "Updated instructor <strong>{$safeName}</strong> and published public roster to <code>js/instructors.js</code>.";
                        if (!empty($bauChecklist)) {
                            $msg .= '<ul style="margin:0.5rem 0 0 1.2rem; padding:0;"><li>' . implode('</li><li>', $bauChecklist) . '</li></ul>';
                        }
                        pds_redirect_with_flash('index.php?tab=instructors', $msg);
                    } else {
                        $flashError = 'Could not write instructor files — check permissions on <code>admin/data/</code> and <code>js/</code>.';
                    }
                }
            }

            // 6b. Update RBAC Role, Permissions & Optional Direct Password
            if ($postAction === 'save_rbac_access') {
                $activeTab = 'instructors';
                $targetUid = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)($_POST['rbac_user_id'] ?? ''))));
                $rawRole   = (string)($_POST['rbac_role'] ?? 'instructor');
                $role      = ($rawRole === 'admin') ? 'admin' : 'instructor';
                $perms     = pds_normalise_permissions($_POST['rbac_permissions'] ?? [], $role);
                $newPass   = (string)($_POST['rbac_new_password'] ?? '');

                if ($targetUid === '' || !isset($rbacUsers[$targetUid])) {
                    $flashError = 'Unknown RBAC account selected.';
                } elseif ($newPass !== '' && strlen($newPass) < 8) {
                    $flashError = 'New password must be at least 8 characters long.';
                } else {
                    $rbacUsers[$targetUid]['role']        = $role;
                    $rbacUsers[$targetUid]['permissions'] = $perms;
                    $rbacUsers[$targetUid]['updated_at']  = gmdate('c');
                    if ($newPass !== '') {
                        $hash = password_hash($newPass, PASSWORD_DEFAULT);
                        if (is_string($hash) && $hash !== '') {
                            $rbacUsers[$targetUid]['password_hash'] = $hash;
                        }
                    }

                    if (pds_save_rbac_users($rbacUsers)) {
                        if (($currentUser['id'] ?? '') === $targetUid) {
                            $_SESSION['pds_user_role']        = $role;
                            $_SESSION['pds_user_permissions'] = $perms;
                        }
                        $safeUid = htmlspecialchars($targetUid, ENT_QUOTES, 'UTF-8');
                        $pwNote  = $newPass !== '' ? ' and updated their password hash' : '';
                        pds_redirect_with_flash('index.php?tab=instructors', "Updated RBAC permissions for <code>{$safeUid}</code> (<strong>{$role}</strong>){$pwNote}.");
                    } else {
                        $flashError = 'Failed to save RBAC permissions to <code>admin/data/config/rbac-users.json</code>.';
                    }
                }
            }

            // 6c. Issue One-Time Password Reset Link
            if ($postAction === 'issue_reset_token') {
                $activeTab = 'instructors';
                $targetUid = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)($_POST['reset_user_id'] ?? ''))));
                $ttlHours  = max(1, min(168, (int)($_POST['reset_ttl_hours'] ?? 24)));
                $res       = pds_generate_password_reset_token($targetUid, $ttlHours * 3600);

                if (!empty($res['ok'])) {
                    $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $host     = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
                    $dir      = rtrim(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php')), '/\\');
                    $resetUrl = "{$scheme}://{$host}{$dir}/index.php?reset_token=" . urlencode((string)$res['token']);

                    $_SESSION['pds_issued_reset_link'] = $resetUrl;
                    $_SESSION['pds_issued_reset_user'] = (string)$res['user_id'];
                    $_SESSION['pds_issued_reset_exp']  = (string)$res['expires_iso'];
                    pds_redirect_with_flash('index.php?tab=instructors', 'Generated a single-use password reset link for <code>' . htmlspecialchars((string)$res['user_id'], ENT_QUOTES, 'UTF-8') . '</code>.');
                } else {
                    $flashError = htmlspecialchars((string)($res['error'] ?? 'Could not generate reset token.'), ENT_QUOTES, 'UTF-8');
                }
            }

            // 7. Save Global Pupil Reviews Settings
            if ($postAction === 'save_reviews_settings') {
                $activeTab   = 'reviews';
                $ratingRaw   = trim((string)($_POST['rating'] ?? '5.0'));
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
                    $flashError = 'Failed to write reviews data or <code>js/reviews.js</code>. Check file permissions.';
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
                $stars       = max(1, min(5, (int)($_POST['stars'] ?? 5)));
                $text        = str_replace("\r\n", "\n", trim((string)($_POST['text'] ?? '')));
                $validMonths = [
                    'January', 'February', 'March', 'April', 'May', 'June',
                    'July', 'August', 'September', 'October', 'November', 'December'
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
                        $flashError = 'Could not write <code>admin/data/config/services-config.json</code> or <code>js/services-config.js</code>.';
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
                        $flashError = 'Could not write <code>admin/data/config/services-config.json</code> or <code>js/services-config.js</code>.';
                    }
                }
            }

            // 12. Add or Edit Service Offering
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
}

$themesManifest  = pds_get_themes_manifest();
$activeThemeMeta = $themesManifest['themes'][$themesManifest['activeTheme']] ?? ['label' => 'Scottish Borders (Base)', 'type' => 'preset'];
$offersList      = pds_read_json(PDS_PRIVATE_OFFERS_FILE, []);
$tipsList        = pds_load_managed_tips(PDS_PRIVATE_TIPS_FILE, PDS_PUBLIC_TIPS_FILE);
$votesMap        = pds_read_json(PDS_PRIVATE_VOTES_FILE, []);
$displayRevTotal = ($reviewsData['reviewCountOverride'] !== null)
    ? (int)$reviewsData['reviewCountOverride']
    : count($reviewsData['items']);

$neededTabPerm = $tabPermissionMap[$activeTab] ?? 'hub';
$hasTabAccess  = pds_can($neededTabPerm);

pds_render_admin_header('Admin Hub', $activeTab === 'hub' ? 'hub' : '', $activeTab);
?>

<?php if ($flashSuccess !== ''): ?>
    <div class="admin-alert admin-alert-success">
        <?= $flashSuccess ?>
        <?php if ($issuedResetLink !== ''): ?>
            <div style="margin-top:0.65rem; padding:0.75rem; background:var(--bg-surface); border:1px solid var(--border-subtle); border-radius:var(--radius-sm);">
                <div style="font-size:0.84rem; margin-bottom:0.35rem;">
                    <strong>One-Time Reset Link for <code><?= htmlspecialchars($issuedResetUser, ENT_QUOTES, 'UTF-8') ?></code></strong> (expires <?= htmlspecialchars($issuedResetExp, ENT_QUOTES, 'UTF-8') ?>):
                </div>
                <input type="text" readonly class="form-control" value="<?= htmlspecialchars($issuedResetLink, ENT_QUOTES, 'UTF-8') ?>" onclick="this.select();" style="font-family:monospace; font-size:0.82rem;">
            </div>
        <?php endif; ?>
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

<?php if (!$hasTabAccess): ?>
    <section class="admin-section">
        <div class="card card-accent-top" style="border-top-color:#a63232;">
            <span class="eyebrow">Role-Based Access Control</span>
            <h2>Permission Required</h2>
            <p><?= pds_permission_warning_html($neededTabPerm, "view the '{$activeTab}' section") ?></p>
            <?php if (pds_can('stats')): ?>
                <a href="stats.php" class="btn btn-sm btn-primary">Go to Stats &rarr;</a>
            <?php elseif (pds_can('reviews')): ?>
                <a href="index.php?tab=reviews" class="btn btn-sm btn-primary">Go to Reviews &rarr;</a>
            <?php endif; ?>
        </div>
    </section>

<?php elseif ($activeTab === 'hub'): ?>
    <section class="admin-section">
        <div class="admin-section-head">
            <div>
                <span class="eyebrow">Write-Private / Publish-Public Architecture</span>
                <h1>Site Management Command Centre</h1>
                <p class="text-muted">Private state stays locked in <code>admin/data/</code>; public pages load static snapshots from <code>data/</code>, <code>js/</code>, and <code>css/themes/</code>.</p>
            </div>
        </div>

        <div class="grid-3" style="align-items:stretch;">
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
                    <?php if (pds_can('theme')): ?>
                        <a href="index.php?tab=theme" class="btn btn-sm btn-primary" style="flex:1 1 auto; text-align:center;">Open Theme Studio &rarr;</a>
                    <?php else: ?>
                        <span class="text-muted" style="font-size:0.82rem;">Theme Studio restricted</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card card-accent-top" style="display:flex; flex-direction:column; justify-content:space-between; margin:0;">
                <div>
                    <span class="eyebrow">Content &amp; Social Proof</span>
                    <h3 style="margin-bottom:0.45rem;">Reviews, Offers &amp; Tips</h3>
                    <p class="text-muted" style="margin:0;">
                        <strong style="color:var(--text-main);"><?= htmlspecialchars((string)$reviewsData['rating'], ENT_QUOTES, 'UTF-8') ?><span class="pds-star-glyph">&#9733;</span></strong> (<?= $displayRevTotal ?> reviews) &bull;
                        <strong style="color:var(--text-main);"><?= count($offersList) ?></strong> offers &bull;
                        <strong style="color:var(--text-main);"><?= count($tipsList) ?></strong> tips
                    </p>
                </div>
                <div style="display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:0.45rem; margin-top:1.35rem; padding-top:0.9rem; border-top:1px solid var(--border-subtle);">
                    <?php if (pds_can('reviews')): ?><a href="index.php?tab=reviews" class="btn btn-sm btn-secondary" style="text-align:center; padding-left:0.5rem; padding-right:0.5rem;">Reviews</a><?php endif; ?>
                    <?php if (pds_can('offers')): ?><a href="index.php?tab=offers" class="btn btn-sm btn-secondary" style="text-align:center; padding-left:0.5rem; padding-right:0.5rem;">Offers</a><?php endif; ?>
                    <?php if (pds_can('tips')): ?><a href="index.php?tab=tips" class="btn btn-sm btn-secondary" style="text-align:center; padding-left:0.5rem; padding-right:0.5rem;">Tips</a><?php endif; ?>
                </div>
            </div>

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
                    <?php if (pds_can('instructors')): ?><a href="index.php?tab=instructors" class="btn btn-sm btn-secondary" style="text-align:center; padding-left:0.5rem; padding-right:0.5rem;">Instructors</a><?php endif; ?>
                    <?php if (pds_can('pricing')): ?><a href="index.php?tab=pricing" class="btn btn-sm btn-secondary" style="text-align:center; padding-left:0.5rem; padding-right:0.5rem;">Pricing</a><?php endif; ?>
                    <?php if (pds_can('stats')): ?><a href="stats.php" class="btn btn-sm btn-secondary" style="text-align:center; padding-left:0.5rem; padding-right:0.5rem;">Stats</a><?php endif; ?>
                </div>
            </div>
        </div>
    </section>

<?php elseif ($activeTab === 'instructors'): ?>
    <?php
    $btnUniform = 'display:inline-flex; align-items:center; justify-content:center; height:32px; padding:0 0.85rem; line-height:1; box-sizing:border-box; margin:0;';
    $allPerms   = pds_all_rbac_permissions();
    $editRbacId = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)($_GET['edit_rbac'] ?? ''))));
    if ($editRbacId === '' || !isset($rbacUsers[$editRbacId])) {
        $editRbacId = !empty($instructorsList) ? (string)$instructorsList[0]['id'] : 'admin';
    }
    $targetRbacUser  = $rbacUsers[$editRbacId] ?? [
        'id'            => $editRbacId,
        'name'          => ucfirst($editRbacId),
        'role'          => 'instructor',
        'permissions'   => pds_default_instructor_permissions(),
        'password_hash' => '',
    ];
    $targetRbacRole  = (($targetRbacUser['role'] ?? 'instructor') === 'admin') ? 'admin' : 'instructor';
    $targetRbacPerms = pds_normalise_permissions($targetRbacUser['permissions'] ?? null, $targetRbacRole);
    ?>
    <section class="admin-section">
        <div class="admin-section-head">
            <div>
                <span class="eyebrow">Central Instructor Registry &amp; RBAC</span>
                <h1>Instructors &amp; Access Control (<?= count($instructorsList) ?>)</h1>
                <p class="text-muted">Public instructor profiles publish to <code>js/instructors.js</code>; private RBAC roles, password hashes, and one-time reset tokens stay locked in <code>admin/data/config/</code>.</p>
            </div>
        </div>

        <div class="card card-accent-top" id="instructorFormCard" style="display:block; width:100%; box-sizing:border-box; margin-bottom:1.5rem; padding:1.1rem 1.35rem;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; width:100%;">
                <div>
                    <h3 id="instFormHeading" style="margin:0; font-size:1.05rem;">Add New Instructor (Joiner)</h3>
                    <p id="instFormSubtext" class="text-muted" style="margin:0.2rem 0 0 0; font-size:0.84rem;">
                        New instructors default to the <strong>instructor</strong> role with limited permissions (<code>stats</code> &amp; <code>reviews</code>).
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
                                <span class="admin-tip-badge" tabindex="0" data-tip="Lowercase identifier used for RBAC sign-in and routing (e.g. ian, martin). Locked when editing.">?</span>
                            </div>
                            <input type="text" id="inst_id" name="id" class="form-control" style="width:100%; box-sizing:border-box;" required placeholder="e.g. sarah">
                        </div>

                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="inst_name">Display Name *</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="Name displayed on cards, dropdowns, and offer buttons.">?</span>
                            </div>
                            <input type="text" id="inst_name" name="name" class="form-control" style="width:100%; box-sizing:border-box;" required placeholder="e.g. Sarah Jenkins">
                        </div>

                        <div class="form-group">
                            <div class="admin-label-row">
                                <label for="inst_phone">UK Mobile Number *</label>
                                <span class="admin-tip-badge" tabindex="0" data-tip="UK mobile number (e.g. 07450 461191). International WhatsApp digits are derived automatically.">?</span>
                            </div>
                            <input type="text" id="inst_phone" name="phone" class="form-control" style="width:100%; box-sizing:border-box;" required placeholder="e.g. 07450 461191">
                        </div>
                    </div>

                    <div class="grid-3" style="width:100%;">
                        <div class="form-group">
                            <label for="inst_role">Tuition Role / Specialism *</label>
                            <input type="text" id="inst_role" name="role" class="form-control" style="width:100%; box-sizing:border-box;" required placeholder="e.g. Manual Tuition & ADI Training">
                        </div>

                        <div class="form-group">
                            <label for="inst_gearbox">Transmission / Gearbox *</label>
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

        <div style="display:flex; flex-direction:column; gap:1rem; margin-bottom:1.5rem;">
            <?php if (empty($instructorsList)): ?>
                <div class="card text-muted">No instructors loaded from <code>admin/data/config/instructors-config.json</code> or <code>js/instructors.js</code>.</div>
            <?php else: ?>
                <?php foreach ($instructorsList as $inst):
                    $isActive = !empty($inst['active']);
                    $uRec     = $rbacUsers[$inst['id']] ?? [];
                    $uRole    = (($uRec['role'] ?? 'instructor') === 'admin') ? 'admin' : 'instructor';
                    $uPerms   = pds_normalise_permissions($uRec['permissions'] ?? null, $uRole);
                    $hasPw    = !empty($uRec['password_hash']);
                ?>
                    <article class="card" style="display:grid; grid-template-columns: minmax(0, 1fr) auto; align-items:center; gap:1.5rem; padding:1.15rem 1.35rem; margin:0; opacity:<?= $isActive ? '1' : '0.75' ?>;">
                        <div>
                            <div style="display:flex; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:0.55rem;">
                                <span style="display:inline-flex; align-items:center; gap:0.35rem; padding:0.2rem 0.65rem; border-radius:999px; font-size:0.78rem; font-weight:700; background:<?= $isActive ? '#ebf0ec' : '#f3f4f6' ?>; color:<?= $isActive ? '#2f5939' : '#4b5563' ?>;">
                                    <span style="width:7px; height:7px; border-radius:50%; background:<?= $isActive ? '#3f7a4d' : '#9ca3af' ?>;"></span>
                                    <?= $isActive ? 'Active' : 'Inactive (Leaver)' ?>
                                </span>

                                <span class="area-tag" style="font-size:0.75rem; margin:0;">
                                    Role: <?= htmlspecialchars(ucfirst($uRole), ENT_QUOTES, 'UTF-8') ?>
                                </span>

                                <span style="font-size:0.75rem; color:var(--text-muted);">
                                    <?= $hasPw ? 'Password set' : 'No password set yet' ?> &bull; Perms: <code><?= htmlspecialchars(implode(', ', $uPerms) ?: 'none', ENT_QUOTES, 'UTF-8') ?></code>
                                </span>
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
                            <div style="display:flex; align-items:center; justify-content:flex-end; gap:0.45rem; flex-wrap:wrap;">
                                <a href="index.php?tab=instructors&amp;edit_rbac=<?= urlencode($inst['id']) ?>#rbacAccessCard"
                                    class="btn btn-sm btn-secondary"
                                    style="<?= $btnUniform ?>">Access &amp; Reset</a>
                                <button type="button"
                                    class="btn btn-sm btn-secondary js-edit-instructor"
                                    style="<?= $btnUniform ?>"
                                    data-instructor="<?= htmlspecialchars(json_encode($inst, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>">
                                    Edit Profile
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
                            <div class="text-muted" style="font-size:0.82rem; white-space:nowrap;">
                                <strong>Tel:</strong> <?= htmlspecialchars($inst['phone'], ENT_QUOTES, 'UTF-8') ?> &bull; <code>+<?= htmlspecialchars($inst['whatsapp'], ENT_QUOTES, 'UTF-8') ?></code>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="grid-2" id="rbacAccessCard" style="align-items:start;">
            <form method="post" class="card card-accent-top" id="rbacPermissionsForm">
                <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                <input type="hidden" name="tab" value="instructors">
                <input type="hidden" name="action" value="save_rbac_access">

                <h3 style="margin-top:0;">RBAC Role &amp; Section Permissions</h3>
                <p class="text-muted" style="font-size:0.86rem; margin-bottom:1rem;">
                    Instructors default to <code>stats</code> and <code>reviews</code>. Restricted tabs and actions are blocked with a clear warning.
                </p>

                <div class="grid-2">
                    <div class="form-group">
                        <label for="rbac_user_id">Account</label>
                        <select id="rbac_user_id" name="rbac_user_id" class="form-control" onchange="window.location='index.php?tab=instructors&edit_rbac='+encodeURIComponent(this.value)+'#rbacAccessCard'">
                            <?php foreach ($rbacUsers as $uid => $uRec): ?>
                                <option value="<?= htmlspecialchars((string)$uid, ENT_QUOTES, 'UTF-8') ?>" <?= (string)$uid === $editRbacId ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string)($uRec['name'] ?? ucfirst((string)$uid)), ENT_QUOTES, 'UTF-8') ?> (<code><?= htmlspecialchars((string)$uid, ENT_QUOTES, 'UTF-8') ?></code>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="rbac_role">Role</label>
                        <select id="rbac_role" name="rbac_role" class="form-control">
                            <option value="instructor" <?= $targetRbacRole === 'instructor' ? 'selected' : '' ?>>Instructor (Limited Default)</option>
                            <option value="admin" <?= $targetRbacRole === 'admin' ? 'selected' : '' ?>>Administrator (Full Access)</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>Allowed Permissions (for Instructor Role)</label>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:0.45rem; padding:0.75rem; background:var(--bg-page); border:1px solid var(--border-subtle); border-radius:var(--radius-md);">
                        <?php foreach ($allPerms as $permKey => $permLabel):
                            $checked = ($targetRbacRole === 'admin') || in_array($permKey, $targetRbacPerms, true);
                        ?>
                            <label style="display:inline-flex; align-items:center; gap:0.45rem; margin:0; cursor:pointer; font-size:0.86rem;">
                                <input type="checkbox" name="rbac_permissions[]" value="<?= htmlspecialchars($permKey, ENT_QUOTES, 'UTF-8') ?>" <?= $checked ? 'checked' : '' ?>>
                                <span><?= htmlspecialchars($permLabel, ENT_QUOTES, 'UTF-8') ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="rbac_new_password">Set / Override Password (optional, min 8 chars)</label>
                    <input type="password" id="rbac_new_password" name="rbac_new_password" class="form-control" minlength="8" autocomplete="new-password" placeholder="Leave blank to keep current password hash">
                </div>

                <button type="submit" class="btn btn-primary btn-sm">Save RBAC Permissions</button>
            </form>

            <form method="post" class="card card-accent-top" id="issueResetTokenForm">
                <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                <input type="hidden" name="tab" value="instructors">
                <input type="hidden" name="action" value="issue_reset_token">

                <h3 style="margin-top:0;">One-Time Password Reset Link</h3>
                <p class="text-muted" style="font-size:0.86rem; margin-bottom:1rem;">
                    Generate a single-use reset link so an instructor can set or reset their own password. Tokens are hashed at rest and invalidated immediately after use.
                </p>

                <div class="grid-2">
                    <div class="form-group">
                        <label for="reset_user_id">Target Account</label>
                        <select id="reset_user_id" name="reset_user_id" class="form-control">
                            <?php foreach ($rbacUsers as $uid => $uRec): ?>
                                <option value="<?= htmlspecialchars((string)$uid, ENT_QUOTES, 'UTF-8') ?>" <?= (string)$uid === $editRbacId ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string)($uRec['name'] ?? ucfirst((string)$uid)), ENT_QUOTES, 'UTF-8') ?> (<code><?= htmlspecialchars((string)$uid, ENT_QUOTES, 'UTF-8') ?></code>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="reset_ttl_hours">Link Validity (Hours)</label>
                        <input type="number" id="reset_ttl_hours" name="reset_ttl_hours" class="form-control" min="1" max="168" value="24" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-sage btn-sm">Generate One-Time Reset Link</button>
            </form>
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
                    subtext.innerHTML = 'New instructors default to the <strong>instructor</strong> role with limited permissions (<code>stats</code> &amp; <code>reviews</code>).';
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
                if (subtext) subtext.style.display = 'none';
            }

            function closeDrawer() {
                if (window.PDSAdminDirty && window.PDSAdminDirty.hasUnsavedChanges()) {
                    if (!confirm('You have unsaved changes to this instructor. Close and discard changes?')) return;
                }
                resetFieldsToNew();
                drawer.style.display = 'none';
                card.style.border = '';
                openBtn.style.display = 'inline-flex';
                openBtn.textContent = '+ Add New Instructor';
                openBtn.setAttribute('aria-expanded', 'false');
                cancelBtn.style.display = 'none';
                if (subtext) subtext.style.display = 'block';
            }

            function fillInstructorForm(inst) {
                if (window.PDSAdminDirty && window.PDSAdminDirty.hasUnsavedChanges()) {
                    if (!confirm('You have unsaved changes. Switch to editing ' + (inst.name || inst.id) + ' and discard changes?')) return;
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
                card.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

            if (openBtn) {
                openBtn.addEventListener('click', function() {
                    if (window.PDSAdminDirty && window.PDSAdminDirty.hasUnsavedChanges()) {
                        if (!confirm('You have unsaved changes to this instructor. Switch to a blank form and discard changes?')) return;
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
                <h1>Pupil Reviews (<?= $displayRevTotal ?> Total &bull; <?= htmlspecialchars((string)$reviewsData['rating'], ENT_QUOTES, 'UTF-8') ?><span class="pds-star-glyph">&#9733;</span>)</h1>
                <p class="text-muted">Master data stored in <code>admin/data/metrics/reviews-metrics.json</code> and published safely to <code>js/reviews.js</code>.</p>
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
            <div style="display:flex; flex-wrap:wrap; gap:1rem; align-items:flex-start;">
                <div class="form-group" style="flex:0 0 135px; min-width:125px; margin-bottom:0.75rem;">
                    <label for="rev_rating">Google Score</label>
                    <input type="number" id="rev_rating" name="rating" class="form-control" step="0.1" min="1.0" max="5.0" required
                        value="<?= htmlspecialchars((string)$reviewsData['rating'], ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="form-group" style="flex:0 0 160px; min-width:140px; margin-bottom:0.75rem;">
                    <label for="rev_stars">Google Star Rating *</label>
                    <select id="rev_stars" name="stars" class="form-control">
                        <?php for ($s = 5; $s >= 1; $s--): ?>
                            <option value="<?= $s ?>" <?= (int)$reviewsData['stars'] === $s ? 'selected' : '' ?>>
                                <?= $s ?> <?= $s === 1 ? 'Star' : 'Stars' ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="form-group" style="flex:0 0 175px; min-width:160px; margin-bottom:0.75rem;">
                    <label for="rev_count_override">Count Override</label>
                    <input type="number" id="rev_count_override" name="reviewCountOverride" class="form-control" min="0"
                        value="<?= $reviewsData['reviewCountOverride'] !== null ? (int)$reviewsData['reviewCountOverride'] : '' ?>"
                        placeholder="Auto (<?= count($reviewsData['items']) ?>)">
                </div>

                <div class="form-group" style="flex:0 0 185px; min-width:185px; margin-bottom:0.75rem;">
                    <label for="rev_per_page">Reviews Per Page</label>
                    <input type="number" id="rev_per_page" name="perPage" class="form-control" min="1" max="50" required
                        value="<?= (int)$reviewsData['perPage'] ?>">
                </div>
            </div>

            <div style="display:flex; flex-wrap:wrap; gap:1.25rem; align-items:flex-end; margin-top:0.35rem; width:100%;">
                <div class="form-group" style="flex:0 1 420px; min-width:240px; max-width:420px; margin-bottom:0;">
                    <label for="rev_google_url">&ldquo;Leave a Review on Google&rdquo; URL</label>
                    <input type="url" id="rev_google_url" name="googleProfileUrl" class="form-control" required
                        value="<?= htmlspecialchars((string)$reviewsData['googleProfileUrl'], ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div style="flex:0 0 auto; width:auto; height:40px; display:inline-flex; align-items:center; gap:0.45rem;">
                    <label for="rev_display_badge" style="display:inline-flex; align-items:center; gap:0.5rem; margin:0; cursor:pointer; font-weight:600;">
                        <input type="checkbox" id="rev_display_badge" name="active" value="1" <?= !empty($reviewsData['active']) ? 'checked' : '' ?>>
                        <span>Display Rating Badge</span>
                    </label>
                </div>
            </div>

            <div style="margin-top:1.15rem;">
                <button type="submit" class="btn btn-primary btn-sm">Save &amp; Publish Rating Settings</button>
            </div>
        </form>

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
                            <label for="rev_author">Pupil / Reviewer Name *</label>
                            <input type="text" id="rev_author" name="author" class="form-control" required
                                value="<?= htmlspecialchars((string)($formRev['author'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group">
                            <label for="rev_date">Month &amp; Year *</label>
                            <input type="text" id="rev_date" name="date" class="form-control" required
                                value="<?= htmlspecialchars((string)($formRev['date'] ?? date('F Y')), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="rev_category">Course / Category Tag</label>
                            <input type="text" id="rev_category" name="category" class="form-control"
                                value="<?= htmlspecialchars((string)($formRev['category'] ?? 'Automatic'), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group">
                            <label for="rev_item_stars">Individual Star Rating *</label>
                            <select id="rev_item_stars" name="stars" class="form-control">
                                <?php for ($s = 5; $s >= 1; $s--): ?>
                                    <option value="<?= $s ?>" <?= (int)($formRev['stars'] ?? 5) === $s ? 'selected' : '' ?>><?= $s ?> Stars</option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="rev_text">Review Text *</label>
                        <textarea id="rev_text" name="text" class="form-control" rows="5" required><?= htmlspecialchars((string)($formRev['text'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div style="display:flex; gap:0.5rem;">
                        <button type="submit" class="btn btn-primary btn-sm">Save &amp; Publish Review</button>
                        <a href="index.php?tab=reviews" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="card">
            <h3 style="margin-top:0;">Published Pupil Reviews (<?= count($reviewsData['items']) ?>)</h3>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Reviewer</th>
                        <th>Excerpt</th>
                        <th>Order</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $revTotalCount = count($reviewsData['items']); ?>
                    <?php foreach ($reviewsData['items'] as $idx => $rev):
                        $rid = (string)($rev['id'] ?? ('rev-' . $idx));
                    ?>
                        <tr>
                            <td>#<?= $idx + 1 ?></td>
                            <td>
                                <strong><?= htmlspecialchars((string)$rev['author'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                <span class="text-muted" style="font-size:0.8rem;"><?= htmlspecialchars((string)$rev['date'], ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td style="max-width:420px; font-size:0.9rem;"><?= nl2br(htmlspecialchars(pds_truncate_text((string)$rev['text'], 180), ENT_QUOTES, 'UTF-8')) ?></td>
                            <td style="white-space:nowrap;">
                                <div style="display:flex; gap:0.25rem;">
                                    <?php if ($idx > 0): ?>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                            <input type="hidden" name="tab" value="reviews">
                                            <input type="hidden" name="action" value="move_review">
                                            <input type="hidden" name="review_id" value="<?= htmlspecialchars($rid, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="direction" value="up">
                                            <button type="submit" class="btn btn-sm btn-secondary" title="Move Up">&uarr;</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($idx < $revTotalCount - 1): ?>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                            <input type="hidden" name="tab" value="reviews">
                                            <input type="hidden" name="action" value="move_review">
                                            <input type="hidden" name="review_id" value="<?= htmlspecialchars($rid, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="direction" value="down">
                                            <button type="submit" class="btn btn-sm btn-secondary" title="Move Down">&darr;</button>
                                        </form>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                            <input type="hidden" name="tab" value="reviews">
                                            <input type="hidden" name="action" value="move_review">
                                            <input type="hidden" name="review_id" value="<?= htmlspecialchars($rid, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="direction" value="bottom">
                                            <button type="submit" class="btn btn-sm btn-secondary" title="Move to Bottom">&darr;&#824;</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="white-space:nowrap;">
                                <div style="display:flex; gap:0.4rem;">
                                    <a href="index.php?tab=reviews&amp;edit_review=<?= urlencode($rid) ?>#reviewEditorCard" class="btn btn-sm btn-secondary">Edit</a>
                                    <form method="post" style="margin:0;" onsubmit="return confirm('Delete this review?');">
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
                </tbody>
            </table>
        </div>
    </section>

<?php elseif ($activeTab === 'offers'): ?>
    <?php
    $rawOffersList = pds_read_json(PDS_PRIVATE_OFFERS_FILE, []);
    $normalisedOffers = array_map('pds_normalise_offer', is_array($rawOffersList) ? $rawOffersList : []);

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
    $activeInstructors = array_values(array_filter($instructorsList, static fn($i) => !empty($i['active'])));
    ?>
    <section class="admin-section">
        <div class="admin-section-head">
            <div>
                <span class="eyebrow">Promotional Banners &amp; Landing Cards</span>
                <h1>Special Offers (<?= count($normalisedOffers) ?> Configured)</h1>
                <p class="text-muted">Private state in <code>admin/data/config/offers-config.json</code>; active offers publish to <code>data/public-offers.json</code>.</p>
            </div>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <?php if (!$showNewOfferForm && !$editOffer): ?>
                    <a href="index.php?tab=offers&amp;new_offer=1#offerEditorCard" class="btn btn-sm btn-primary">+ Create New Offer</a>
                <?php endif; ?>
                <a href="../index.html#offers" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-secondary">Preview Live Offers &#8599;</a>
            </div>
        </div>

        <?php if ($editOffer !== null || $showNewOfferForm):
            $fo = $editOffer ?? [
                'uid'        => '',
                'id'         => '',
                'active'     => true,
                'startDate'  => date('Y-m-d'),
                'expiryDate' => '',
                'name'       => '',
                'offerPrice' => '',
                'original'   => '',
                'badge'      => 'Limited Time',
                'headline'   => '',
                'text'       => '',
                'moreText'   => '',
                'buttons'    => [
                    ['label' => 'Enquire Now', 'instructor' => 'all', 'style' => 'sage'],
                ],
                'rulesLabel' => 'Offer Terms & Rules',
                'rules'      => [],
            ];
            $formButtons = !empty($fo['buttons']) ? $fo['buttons'] : [['label' => '', 'instructor' => 'all', 'style' => 'sage']];
        ?>
            <div class="card card-accent-top" id="offerEditorCard" style="margin-bottom:1.5rem; border:2px solid var(--brand-sage);">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:1rem;">
                    <h3 style="margin:0;">
                        <?= $editOffer ? 'Editing Offer: ' . htmlspecialchars((string)$fo['name'], ENT_QUOTES, 'UTF-8') : 'Create New Special Offer' ?>
                    </h3>
                    <a href="index.php?tab=offers" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                </div>

                <form method="post" id="offerEditorForm">
                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                    <input type="hidden" name="tab" value="offers">
                    <input type="hidden" name="action" value="save_offer">
                    <input type="hidden" name="orig_offer_uid" value="<?= htmlspecialchars((string)$fo['uid'], ENT_QUOTES, 'UTF-8') ?>">

                    <div class="grid-3">
                        <div class="form-group">
                            <label for="offer_name">Offer Internal Name *</label>
                            <input type="text" id="offer_name" name="offer_name" class="form-control" required
                                value="<?= htmlspecialchars((string)$fo['name'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. Winter Block of 6">
                        </div>
                        <div class="form-group">
                            <label for="offer_id">Offer URL Slug / ID</label>
                            <input type="text" id="offer_id" name="offer_id" class="form-control"
                                value="<?= htmlspecialchars((string)$fo['id'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="auto-generated if left blank">
                        </div>
                        <div class="form-group">
                            <label for="offer_badge">Badge Label</label>
                            <input type="text" id="offer_badge" name="offer_badge" class="form-control"
                                value="<?= htmlspecialchars((string)$fo['badge'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. Save £18">
                        </div>
                    </div>

                    <div class="grid-3">
                        <div class="form-group">
                            <label for="offer_price">Offer Price Display</label>
                            <input type="text" id="offer_price" name="offer_price" class="form-control"
                                value="<?= htmlspecialchars((string)$fo['offerPrice'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. £252 for 6 hrs">
                        </div>
                        <div class="form-group">
                            <label for="offer_start_date">Start Date</label>
                            <input type="date" id="offer_start_date" name="offer_start_date" class="form-control"
                                value="<?= htmlspecialchars((string)$fo['startDate'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group">
                            <label for="offer_expiry_date">Expiry Date</label>
                            <input type="date" id="offer_expiry_date" name="offer_expiry_date" class="form-control"
                                value="<?= htmlspecialchars((string)$fo['expiryDate'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="offer_headline">Main Headline *</label>
                        <input type="text" id="offer_headline" name="offer_headline" class="form-control" required
                            value="<?= htmlspecialchars((string)$fo['headline'], ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="e.g. 6-Hour Starter Block with Manual or Automatic Tuition">
                    </div>

                    <div class="form-group">
                        <label for="offer_text">Summary Copy</label>
                        <textarea id="offer_text" name="offer_text" class="form-control" rows="2"><?= htmlspecialchars((string)$fo['text'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="offer_more_text">Expanded Details ("Read more")</label>
                        <textarea id="offer_more_text" name="offer_more_text" class="form-control" rows="3"><?= htmlspecialchars((string)$fo['moreText'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label>CTA Buttons</label>
                        <div id="offerButtonsList" style="display:flex; flex-direction:column; gap:0.5rem;">
                            <?php foreach ($formButtons as $btnRow): ?>
                                <div style="display:grid; grid-template-columns: 2fr 1.4fr 1fr auto; gap:0.5rem; align-items:center;" class="js-offer-btn-row">
                                    <input type="text" name="btn_label[]" class="form-control" placeholder="Button label (e.g. Book with Martin)"
                                        value="<?= htmlspecialchars((string)($btnRow['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <select name="btn_instructor[]" class="form-control">
                                        <option value="all" <?= (($btnRow['instructor'] ?? 'all') === 'all') ? 'selected' : '' ?>>All / General Enquiry</option>
                                        <?php foreach ($activeInstructors as $ai): ?>
                                            <option value="<?= htmlspecialchars($ai['id'], ENT_QUOTES, 'UTF-8') ?>" <?= (($btnRow['instructor'] ?? '') === $ai['id']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($ai['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($ai['id'], ENT_QUOTES, 'UTF-8') ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <select name="btn_style[]" class="form-control">
                                        <?php foreach (['sage' => 'Sage', 'primary' => 'Primary', 'secondary' => 'Secondary'] as $stVal => $stLbl): ?>
                                            <option value="<?= $stVal ?>" <?= (($btnRow['style'] ?? 'sage') === $stVal) ? 'selected' : '' ?>><?= $stLbl ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" class="btn btn-sm btn-secondary js-remove-offer-btn">&times;</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="btn btn-sm btn-secondary" id="addOfferBtnRow" style="margin-top:0.5rem;">+ Add CTA Button</button>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label for="offer_rules_label">Terms Accordion Heading</label>
                            <input type="text" id="offer_rules_label" name="offer_rules_label" class="form-control"
                                value="<?= htmlspecialchars((string)$fo['rulesLabel'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group" style="display:flex; align-items:flex-end; padding-bottom:0.35rem;">
                            <label style="display:inline-flex; align-items:center; gap:0.5rem; margin:0; cursor:pointer; font-weight:600;">
                                <input type="checkbox" name="offer_active" value="1" <?= !empty($fo['active']) ? 'checked' : '' ?>>
                                <span>Publish Live on Website</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="offer_rules">Offer Terms &amp; Rules (one rule per line)</label>
                        <textarea id="offer_rules" name="offer_rules" class="form-control" rows="3"><?= htmlspecialchars(implode("\n", $fo['rules']), ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div style="display:flex; gap:0.5rem;">
                        <button type="submit" class="btn btn-primary btn-sm">Save &amp; Publish Offer</button>
                        <a href="index.php?tab=offers" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                    </div>
                </form>
            </div>

            <script>
                (function() {
                    const list = document.getElementById('offerButtonsList');
                    const addBtn = document.getElementById('addOfferBtnRow');
                    if (!list || !addBtn) return;

                    addBtn.addEventListener('click', function() {
                        const firstRow = list.querySelector('.js-offer-btn-row');
                        if (!firstRow) return;
                        const clone = firstRow.cloneNode(true);
                        clone.querySelectorAll('input').forEach(function(inp) { inp.value = ''; });
                        list.appendChild(clone);
                        if (window.PDSAdminDirty) window.PDSAdminDirty.resetSnapshots();
                    });

                    list.addEventListener('click', function(e) {
                        const rem = e.target.closest('.js-remove-offer-btn');
                        if (!rem) return;
                        const rows = list.querySelectorAll('.js-offer-btn-row');
                        if (rows.length > 1) {
                            rem.closest('.js-offer-btn-row').remove();
                        } else {
                            rows[0].querySelectorAll('input').forEach(function(inp) { inp.value = ''; });
                        }
                    });
                })();
            </script>
        <?php endif; ?>

        <div class="card">
            <h3 style="margin-top:0;">Configured Special Offers</h3>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Offer</th>
                        <th>Headline &amp; Price</th>
                        <th>Window</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($normalisedOffers)): ?>
                        <tr>
                            <td colspan="5" class="text-muted">No special offers configured yet.</td>
                        </tr>
                    <?php else: foreach ($normalisedOffers as $off):
                        $isLive = !empty($off['active']);
                    ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($off['name'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                <code><?= htmlspecialchars($off['id'], ENT_QUOTES, 'UTF-8') ?></code>
                            </td>
                            <td>
                                <div><?= htmlspecialchars($off['headline'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php if ($off['offerPrice'] !== ''): ?>
                                    <span class="area-tag" style="margin-top:0.25rem;"><?= htmlspecialchars($off['offerPrice'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:0.84rem; white-space:nowrap;">
                                <?= htmlspecialchars($off['startDate'] ?: 'Immediate', ENT_QUOTES, 'UTF-8') ?>
                                &rarr;
                                <?= htmlspecialchars($off['expiryDate'] ?: 'Open', ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td style="white-space:nowrap;">
                                <span style="padding:0.18rem 0.6rem; border-radius:999px; font-size:0.78rem; font-weight:700; background:<?= $isLive ? '#ebf0ec' : '#f3f4f6' ?>; color:<?= $isLive ? '#2f5939' : '#4b5563' ?>;">
                                    <?= $isLive ? 'Live' : 'Paused' ?>
                                </span>
                            </td>
                            <td style="white-space:nowrap;">
                                <div style="display:flex; gap:0.35rem;">
                                    <a href="index.php?tab=offers&amp;edit_offer=<?= urlencode($off['uid']) ?>#offerEditorCard" class="btn btn-sm btn-secondary">Edit</a>
                                    <form method="post" style="margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                        <input type="hidden" name="tab" value="offers">
                                        <input type="hidden" name="action" value="toggle_offer">
                                        <input type="hidden" name="offer_uid" value="<?= htmlspecialchars($off['uid'], ENT_QUOTES, 'UTF-8') ?>">
                                        <button type="submit" class="btn btn-sm btn-secondary"><?= $isLive ? 'Pause' : 'Go Live' ?></button>
                                    </form>
                                    <form method="post" style="margin:0;" onsubmit="return confirm('Delete this special offer?');">
                                        <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                        <input type="hidden" name="tab" value="offers">
                                        <input type="hidden" name="action" value="delete_offer">
                                        <input type="hidden" name="offer_uid" value="<?= htmlspecialchars($off['uid'], ENT_QUOTES, 'UTF-8') ?>">
                                        <button type="submit" class="btn btn-sm btn-secondary" style="color:#a63232;">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

<?php elseif ($activeTab === 'tips'): ?>
    <?php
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
    $ft = $editTip ?? [
        'id'         => '',
        'scope'      => 'page',
        'target'     => 'index.html',
        'title'      => '',
        'body'       => '',
        'ab_enabled' => false,
        'title_b'    => '',
        'body_b'     => '',
        'active'     => true,
        'retired'    => false,
    ];
    $smtmKindDefault = str_starts_with(strtolower((string)($ft['id'] ?? '')), 'sm-') ? 'sm' : 'tm';
    ?>
    <section class="admin-section">
        <div class="admin-section-head">
            <div>
                <span class="eyebrow">Contextual Guidance &amp; Split Tests</span>
                <h1>Instructor Tips (<?= count($tipsList) ?> Configured)</h1>
                <p class="text-muted">Private state in <code>admin/data/config/tips-config.json</code>; live tips publish to <code>data/public-tips.json</code>.</p>
            </div>
            <?php if (!$showNewTipForm && !$editTip): ?>
                <a href="index.php?tab=tips&amp;new_tip=1#tipEditorCard" class="btn btn-sm btn-primary">+ Add New Tip</a>
            <?php endif; ?>
        </div>

        <?php if ($editTip !== null || $showNewTipForm): ?>
            <div class="card card-accent-top" id="tipEditorCard" style="margin-bottom:1.5rem; border:2px solid var(--brand-sage);">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:1rem;">
                    <h3 style="margin:0;">
                        <?= $editTip ? 'Editing Tip: <code>' . htmlspecialchars((string)$ft['id'], ENT_QUOTES, 'UTF-8') . '</code>' : 'Create New Instructor Tip' ?>
                    </h3>
                    <a href="index.php?tab=tips" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                </div>

                <form method="post" id="tipEditorForm">
                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                    <input type="hidden" name="tab" value="tips">
                    <input type="hidden" name="action" value="save_tips">
                    <input type="hidden" name="orig_tip_id" value="<?= htmlspecialchars((string)$ft['id'], ENT_QUOTES, 'UTF-8') ?>">

                    <div class="grid-3">
                        <div class="form-group">
                            <label for="tip_scope">Scope *</label>
                            <select id="tip_scope" name="tip_scope" class="form-control">
                                <option value="page" <?= ($ft['scope'] ?? 'page') === 'page' ? 'selected' : '' ?>>Page Context</option>
                                <option value="test-day" <?= ($ft['scope'] ?? '') === 'test-day' ? 'selected' : '' ?>>Test Day Stage</option>
                                <option value="show-me-tell-me" <?= ($ft['scope'] ?? '') === 'show-me-tell-me' ? 'selected' : '' ?>>Show Me / Tell Me</option>
                            </select>
                        </div>

                        <div class="form-group" id="tipTargetPageGroup">
                            <label for="tip_target_page">Target Page</label>
                            <input type="text" id="tip_target_page" name="tip_target_page" class="form-control"
                                value="<?= htmlspecialchars(($ft['scope'] ?? 'page') === 'page' ? (string)$ft['target'] : 'index.html', ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. index.html or services.html">
                        </div>

                        <div class="form-group" id="tipTargetStageGroup" style="display:none;">
                            <label for="tip_target_stage">Test Day Stage / Target</label>
                            <input type="text" id="tip_target_stage" name="tip_target_stage" class="form-control"
                                value="<?= htmlspecialchars(($ft['scope'] ?? '') === 'test-day' ? (string)$ft['target'] : '', ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. 1 or independent-driving">
                        </div>

                        <div class="form-group" id="tipTargetSmtmGroup" style="display:none;">
                            <label for="tip_target_smtm">Question Kind &amp; Target</label>
                            <div style="display:flex; gap:0.4rem;">
                                <select name="tip_smtm_kind" class="form-control" style="max-width:120px;">
                                    <option value="tm" <?= $smtmKindDefault === 'tm' ? 'selected' : '' ?>>Tell Me</option>
                                    <option value="sm" <?= $smtmKindDefault === 'sm' ? 'selected' : '' ?>>Show Me</option>
                                </select>
                                <input type="text" id="tip_target_smtm" name="tip_target_smtm" class="form-control"
                                    value="<?= htmlspecialchars(($ft['scope'] ?? '') === 'show-me-tell-me' ? (string)$ft['target'] : '', ENT_QUOTES, 'UTF-8') ?>"
                                    placeholder="e.g. washer-fluid">
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="tip_title">Variant A Tip Title *</label>
                        <input type="text" id="tip_title" name="tip_title" class="form-control" required
                            value="<?= htmlspecialchars((string)$ft['title'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <div class="form-group">
                        <label for="tip_body">Variant A Tip Copy *</label>
                        <textarea id="tip_body" name="tip_body" class="form-control" rows="3" required><?= htmlspecialchars((string)$ft['body'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label style="display:inline-flex; align-items:center; gap:0.5rem; margin:0; cursor:pointer; font-weight:600;">
                            <input type="checkbox" id="tip_ab_enabled" name="tip_ab_enabled" value="1" <?= !empty($ft['ab_enabled']) ? 'checked' : '' ?>>
                            <span>Enable A/B Split Testing (Variant B)</span>
                        </label>
                    </div>

                    <div id="tipVariantBBox" style="display:<?= !empty($ft['ab_enabled']) ? 'block' : 'none' ?>; padding:0.9rem; margin-bottom:1rem; background:var(--bg-page); border:1px solid var(--border-subtle); border-radius:var(--radius-md);">
                        <div class="form-group">
                            <label for="tip_title_b">Variant B Heading</label>
                            <input type="text" id="tip_title_b" name="tip_title_b" class="form-control"
                                value="<?= htmlspecialchars((string)$ft['title_b'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="tip_body_b">Variant B Copy</label>
                            <textarea id="tip_body_b" name="tip_body_b" class="form-control" rows="3"><?= htmlspecialchars((string)$ft['body_b'], ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>
                    </div>

                    <div class="form-group">
                        <label style="display:inline-flex; align-items:center; gap:0.5rem; margin:0; cursor:pointer; font-weight:600;">
                            <input type="checkbox" name="tip_active" value="1" <?= !empty($ft['active']) ? 'checked' : '' ?>>
                            <span>Active (Published to public-tips.json)</span>
                        </label>
                    </div>

                    <div style="display:flex; gap:0.5rem;">
                        <button type="submit" class="btn btn-primary btn-sm">Save &amp; Publish Tip</button>
                        <a href="index.php?tab=tips" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                    </div>
                </form>
            </div>

            <script>
                (function() {
                    const scopeSel = document.getElementById('tip_scope');
                    const pageGrp = document.getElementById('tipTargetPageGroup');
                    const stageGrp = document.getElementById('tipTargetStageGroup');
                    const smtmGrp = document.getElementById('tipTargetSmtmGroup');
                    const abChk = document.getElementById('tip_ab_enabled');
                    const abBox = document.getElementById('tipVariantBBox');

                    function syncScope() {
                        const v = scopeSel ? scopeSel.value : 'page';
                        if (pageGrp) pageGrp.style.display = v === 'page' ? '' : 'none';
                        if (stageGrp) stageGrp.style.display = v === 'test-day' ? '' : 'none';
                        if (smtmGrp) smtmGrp.style.display = v === 'show-me-tell-me' ? '' : 'none';
                    }

                    if (scopeSel) {
                        syncScope();
                        scopeSel.addEventListener('change', syncScope);
                    }
                    if (abChk && abBox) {
                        abChk.addEventListener('change', function() {
                            abBox.style.display = abChk.checked ? 'block' : 'none';
                        });
                    }
                })();
            </script>
        <?php endif; ?>

        <div class="card">
            <h3 style="margin-top:0;">Managed Instructor Tips</h3>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID &amp; Scope</th>
                        <th>Title &amp; Preview</th>
                        <th>Votes</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($tipsList)): ?>
                        <tr>
                            <td colspan="5" class="text-muted">No tips configured yet.</td>
                        </tr>
                    <?php else: foreach ($tipsList as $tip):
                        $tid = (string)$tip['id'];
                        $isRetired = !empty($tip['retired']);
                        $isLive = !$isRetired && !empty($tip['active']);
                        $vGood = (int)($votesMap[$tid]['good'] ?? 0);
                        $vBad  = (int)($votesMap[$tid]['bad'] ?? 0);
                    ?>
                        <tr style="<?= $isRetired ? 'opacity:0.75;' : '' ?>">
                            <td style="white-space:nowrap;">
                                <code><?= htmlspecialchars($tid, ENT_QUOTES, 'UTF-8') ?></code><br>
                                <span class="text-muted" style="font-size:0.78rem;"><?= htmlspecialchars((string)$tip['scope'], ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td style="max-width:380px;">
                                <strong><?= htmlspecialchars((string)$tip['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                                <?php if (!empty($tip['ab_enabled'])): ?>
                                    <span class="area-tag" style="margin-left:0.25rem;">A/B</span>
                                <?php endif; ?>
                                <div class="text-muted" style="font-size:0.84rem;"><?= htmlspecialchars(pds_truncate_text((string)$tip['body'], 130), ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td style="white-space:nowrap; font-size:0.85rem;">
                                &#128077; <?= $vGood ?> &bull; &#128078; <?= $vBad ?>
                            </td>
                            <td style="white-space:nowrap;">
                                <?php if ($isRetired): ?>
                                    <span style="padding:0.16rem 0.55rem; border-radius:999px; font-size:0.76rem; font-weight:700; background:#fee2e2; color:#991b1b;">Retired</span>
                                <?php elseif ($isLive): ?>
                                    <span style="padding:0.16rem 0.55rem; border-radius:999px; font-size:0.76rem; font-weight:700; background:#ebf0ec; color:#2f5939;">Live</span>
                                <?php else: ?>
                                    <span style="padding:0.16rem 0.55rem; border-radius:999px; font-size:0.76rem; font-weight:700; background:#f3f4f6; color:#4b5563;">Paused</span>
                                <?php endif; ?>
                            </td>
                            <td style="white-space:nowrap;">
                                <div style="display:flex; gap:0.35rem;">
                                    <a href="index.php?tab=tips&amp;edit_tip=<?= urlencode($tid) ?>#tipEditorCard" class="btn btn-sm btn-secondary">Edit</a>
                                    <?php if (!$isRetired): ?>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                            <input type="hidden" name="tab" value="tips">
                                            <input type="hidden" name="action" value="toggle_tip">
                                            <input type="hidden" name="tip_id" value="<?= htmlspecialchars($tid, ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="btn btn-sm btn-secondary"><?= $isLive ? 'Pause' : 'Reactivate' ?></button>
                                        </form>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                            <input type="hidden" name="tab" value="tips">
                                            <input type="hidden" name="action" value="retire_tip">
                                            <input type="hidden" name="tip_id" value="<?= htmlspecialchars($tid, ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="btn btn-sm btn-secondary">Retire</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                            <input type="hidden" name="tab" value="tips">
                                            <input type="hidden" name="action" value="restore_tip">
                                            <input type="hidden" name="tip_id" value="<?= htmlspecialchars($tid, ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="btn btn-sm btn-secondary">Restore</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

<?php elseif ($activeTab === 'pricing'): ?>
    <?php
    $editService = null;
    if (isset($_GET['edit_service'])) {
        $targetSrvId = (string)$_GET['edit_service'];
        foreach ($siteConfig['services'] as $s) {
            if (($s['id'] ?? '') === $targetSrvId) {
                $editService = $s;
                break;
            }
        }
    }
    $showNewServiceForm = isset($_GET['new_service']);
    $fs = $editService ?? [
        'id'           => '',
        'active'       => true,
        'pill'         => '',
        'heading'      => '',
        'description'  => '',
        'price'        => (int)$siteConfig['hourlyRate'],
        'perHour'      => true,
        'priceSuffix'  => '',
        'ctaText'      => 'Enquire Now →',
        'instructorId' => '',
        'whatsappText' => '',
    ];
    ?>
    <section class="admin-section">
        <div class="admin-section-head">
            <div>
                <span class="eyebrow">Lesson Rates, Services &amp; Coverage</span>
                <h1>Pricing &amp; Coverage Areas (£<?= (int)$siteConfig['hourlyRate'] ?>/hr Default)</h1>
                <p class="text-muted">Private state in <code>admin/data/config/services-config.json</code>; published to <code>js/services-config.js</code>.</p>
            </div>
        </div>

        <form method="post" class="card card-accent-top" style="margin-bottom:1.5rem;">
            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
            <input type="hidden" name="tab" value="pricing">
            <input type="hidden" name="action" value="save_rate_intro">

            <h3 style="margin-top:0;">Standard Hourly Rate &amp; Services Intro</h3>
            <div class="grid-2">
                <div class="form-group">
                    <label for="hourly_rate">Standard Hourly Rate (£ GBP) *</label>
                    <input type="number" id="hourly_rate" name="hourly_rate" class="form-control" min="10" max="500" required
                        value="<?= (int)$siteConfig['hourlyRate'] ?>">
                </div>
                <div class="form-group">
                    <label for="services_intro">Services Page Intro *</label>
                    <textarea id="services_intro" name="services_intro" class="form-control" rows="2" required><?= htmlspecialchars((string)$siteConfig['servicesIntro'], ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Save Rate &amp; Intro</button>
        </form>

        <form method="post" class="card card-accent-top" style="margin-bottom:1.5rem;">
            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
            <input type="hidden" name="tab" value="pricing">
            <input type="hidden" name="action" value="save_pricing_areas">

            <h3 style="margin-top:0;">Coverage Areas &amp; Postcodes</h3>
            <div class="grid-2">
                <div class="form-group">
                    <label for="coverage_areas">Active Live Coverage Areas (comma or newline separated)</label>
                    <textarea id="coverage_areas" name="coverage_areas" class="form-control" rows="4" required><?= htmlspecialchars(implode("\n", $siteConfig['areas']), ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
                <div class="form-group">
                    <label for="saved_areas_pool">Saved Areas Pool (retained for quick reuse)</label>
                    <textarea id="saved_areas_pool" name="saved_areas_pool" class="form-control" rows="4"><?= htmlspecialchars(implode("\n", $siteConfig['savedAreas']), ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Save &amp; Publish Areas</button>
        </form>

        <?php if ($editService !== null || $showNewServiceForm): ?>
            <div class="card card-accent-top" id="serviceEditorCard" style="margin-bottom:1.5rem; border:2px solid var(--brand-sage);">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:1rem;">
                    <h3 style="margin:0;">
                        <?= $editService ? 'Editing Service: ' . htmlspecialchars((string)$fs['heading'], ENT_QUOTES, 'UTF-8') : 'Add New Service Offering' ?>
                    </h3>
                    <a href="index.php?tab=pricing" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                </div>

                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                    <input type="hidden" name="tab" value="pricing">
                    <input type="hidden" name="action" value="save_service">
                    <input type="hidden" name="orig_service_id" value="<?= htmlspecialchars((string)$fs['id'], ENT_QUOTES, 'UTF-8') ?>">

                    <div class="grid-3">
                        <div class="form-group">
                            <label for="srv_heading">Service Heading *</label>
                            <input type="text" id="srv_heading" name="srv_heading" class="form-control" required
                                value="<?= htmlspecialchars((string)$fs['heading'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group">
                            <label for="srv_pill">Pill / Tag Label</label>
                            <input type="text" id="srv_pill" name="srv_pill" class="form-control"
                                value="<?= htmlspecialchars((string)$fs['pill'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group">
                            <label for="srv_id">Service Key / ID</label>
                            <input type="text" id="srv_id" name="srv_id" class="form-control" <?= $editService ? 'readonly' : '' ?>
                                value="<?= htmlspecialchars((string)$fs['id'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>

                    <div class="grid-3">
                        <div class="form-group">
                            <label for="srv_price">Price (£)</label>
                            <input type="number" id="srv_price" name="srv_price" class="form-control" step="0.01" min="0"
                                value="<?= htmlspecialchars((string)$fs['price'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group">
                            <label for="srv_price_suffix">Price Suffix (when not per hour)</label>
                            <input type="text" id="srv_price_suffix" name="srv_price_suffix" class="form-control"
                                value="<?= htmlspecialchars((string)$fs['priceSuffix'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. full course">
                        </div>
                        <div class="form-group" style="display:flex; flex-direction:column; justify-content:center; gap:0.45rem;">
                            <label style="display:inline-flex; align-items:center; gap:0.5rem; margin:0; cursor:pointer;">
                                <input type="checkbox" name="srv_per_hour" value="1" <?= !empty($fs['perHour']) ? 'checked' : '' ?>>
                                <span>Charge Per Hour (/hr)</span>
                            </label>
                            <label style="display:inline-flex; align-items:center; gap:0.5rem; margin:0; cursor:pointer;">
                                <input type="checkbox" name="srv_active" value="1" <?= !empty($fs['active']) ? 'checked' : '' ?>>
                                <span>Active on Services Page</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="srv_description">Description *</label>
                        <textarea id="srv_description" name="srv_description" class="form-control" rows="3" required><?= htmlspecialchars((string)$fs['description'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <div class="grid-3">
                        <div class="form-group">
                            <label for="srv_cta_text">CTA Button Label</label>
                            <input type="text" id="srv_cta_text" name="srv_cta_text" class="form-control"
                                value="<?= htmlspecialchars((string)$fs['ctaText'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="form-group">
                            <label for="srv_instructor_id">Assigned Instructor ID</label>
                            <input type="text" id="srv_instructor_id" name="srv_instructor_id" class="form-control"
                                value="<?= htmlspecialchars((string)$fs['instructorId'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="e.g. martin, ian, or blank">
                        </div>
                        <div class="form-group">
                            <label for="srv_whatsapp_text">WhatsApp Pre-fill Message</label>
                            <input type="text" id="srv_whatsapp_text" name="srv_whatsapp_text" class="form-control"
                                value="<?= htmlspecialchars((string)$fs['whatsappText'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>

                    <div style="display:flex; gap:0.5rem;">
                        <button type="submit" class="btn btn-primary btn-sm">Save &amp; Publish Service</button>
                        <a href="index.php?tab=pricing" class="btn btn-sm btn-secondary" data-unsaved-cancel="1">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:0.85rem;">
                <h3 style="margin:0;">Service Offerings (<?= count($siteConfig['services']) ?>)</h3>
                <?php if (!$showNewServiceForm && !$editService): ?>
                    <a href="index.php?tab=pricing&amp;new_service=1#serviceEditorCard" class="btn btn-sm btn-primary">+ Add Service</a>
                <?php endif; ?>
            </div>

            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Service</th>
                        <th>Rate</th>
                        <th>Status</th>
                        <th>Order</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $srvTotal = count($siteConfig['services']); ?>
                    <?php foreach ($siteConfig['services'] as $sIdx => $srv):
                        $sid = (string)($srv['id'] ?? ('srv-' . $sIdx));
                        $sActive = !empty($srv['active']);
                    ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars((string)$srv['heading'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                <span class="text-muted" style="font-size:0.82rem;"><?= htmlspecialchars(pds_truncate_text((string)$srv['description'], 110), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td style="white-space:nowrap;">
                                <strong>&pound;<?= htmlspecialchars((string)($srv['price'] ?? $siteConfig['hourlyRate']), ENT_QUOTES, 'UTF-8') ?></strong>
                                <?= !empty($srv['perHour']) ? '/hr' : htmlspecialchars((string)($srv['priceSuffix'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td style="white-space:nowrap;">
                                <span style="padding:0.16rem 0.55rem; border-radius:999px; font-size:0.76rem; font-weight:700; background:<?= $sActive ? '#ebf0ec' : '#f3f4f6' ?>; color:<?= $sActive ? '#2f5939' : '#4b5563' ?>;">
                                    <?= $sActive ? 'Active' : 'Hidden' ?>
                                </span>
                            </td>
                            <td style="white-space:nowrap;">
                                <div style="display:flex; gap:0.25rem;">
                                    <?php if ($sIdx > 0): ?>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                            <input type="hidden" name="tab" value="pricing">
                                            <input type="hidden" name="action" value="move_service">
                                            <input type="hidden" name="service_id" value="<?= htmlspecialchars($sid, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="direction" value="up">
                                            <button type="submit" class="btn btn-sm btn-secondary">&uarr;</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($sIdx < $srvTotal - 1): ?>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                            <input type="hidden" name="tab" value="pricing">
                                            <input type="hidden" name="action" value="move_service">
                                            <input type="hidden" name="service_id" value="<?= htmlspecialchars($sid, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="direction" value="down">
                                            <button type="submit" class="btn btn-sm btn-secondary">&darr;</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="white-space:nowrap;">
                                <div style="display:flex; gap:0.35rem;">
                                    <a href="index.php?tab=pricing&amp;edit_service=<?= urlencode($sid) ?>#serviceEditorCard" class="btn btn-sm btn-secondary">Edit</a>
                                    <form method="post" style="margin:0;" onsubmit="return confirm('Delete this service offering?');">
                                        <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                        <input type="hidden" name="tab" value="pricing">
                                        <input type="hidden" name="action" value="delete_service">
                                        <input type="hidden" name="service_id" value="<?= htmlspecialchars($sid, ENT_QUOTES, 'UTF-8') ?>">
                                        <button type="submit" class="btn btn-sm btn-secondary" style="color:#a63232;">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

<?php elseif ($activeTab === 'theme'): ?>
    <?php
    $presets        = pds_get_theme_presets();
    $customs        = pds_get_custom_themes();
    $defaultTokens  = $presets['base']['tokens'];
    $currentActive  = (string)($themesManifest['activeTheme'] ?? 'base');
    ?>
    <section class="admin-section">
        <div class="admin-section-head">
            <div>
                <span class="eyebrow">Appearance &amp; Visual Tokens</span>
                <h1>Brand &amp; Theme Swatch</h1>
                <p class="text-muted">Active theme publishes to <code>data/themes-manifest.json</code>; custom stylesheets write to <code>css/themes/custom/</code>.</p>
            </div>
        </div>

        <div class="card card-accent-top" style="margin-bottom:1.5rem;">
            <h3 style="margin-top:0;">Theme Library</h3>
            <div class="grid-3">
                <?php foreach (array_merge($presets, $customs) as $tid => $tMeta):
                    $isCurrent = ($tid === $currentActive);
                    $toks = $tMeta['tokens'] ?? $defaultTokens;
                ?>
                    <div class="card" style="margin:0; border:<?= $isCurrent ? '2px solid var(--brand-sage)' : '1px solid var(--border-subtle)' ?>;">
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem; margin-bottom:0.5rem;">
                            <strong><?= htmlspecialchars((string)($tMeta['label'] ?? $tid), ENT_QUOTES, 'UTF-8') ?></strong>
                            <span class="area-tag" style="margin:0;"><?= $isCurrent ? 'Active' : ucfirst((string)($tMeta['type'] ?? 'preset')) ?></span>
                        </div>

                        <div style="display:flex; gap:0.35rem; margin-bottom:0.85rem;">
                            <span style="width:22px; height:22px; border-radius:4px; border:1px solid rgba(0,0,0,0.12); background:<?= htmlspecialchars((string)($toks['brand_primary'] ?? '#4A3728'), ENT_QUOTES, 'UTF-8') ?>;"></span>
                            <span style="width:22px; height:22px; border-radius:4px; border:1px solid rgba(0,0,0,0.12); background:<?= htmlspecialchars((string)($toks['brand_secondary'] ?? '#6B8453'), ENT_QUOTES, 'UTF-8') ?>;"></span>
                            <span style="width:22px; height:22px; border-radius:4px; border:1px solid rgba(0,0,0,0.12); background:<?= htmlspecialchars((string)($toks['brand_accent'] ?? '#C84B27'), ENT_QUOTES, 'UTF-8') ?>;"></span>
                            <span style="width:22px; height:22px; border-radius:4px; border:1px solid rgba(0,0,0,0.12); background:<?= htmlspecialchars((string)($toks['bg_page'] ?? '#F9F8F3'), ENT_QUOTES, 'UTF-8') ?>;"></span>
                        </div>

                        <div style="display:flex; gap:0.4rem; flex-wrap:wrap;">
                            <?php if (!$isCurrent): ?>
                                <form method="post" style="margin:0;">
                                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                    <input type="hidden" name="tab" value="theme">
                                    <input type="hidden" name="action" value="theme_activate">
                                    <input type="hidden" name="theme_id" value="<?= htmlspecialchars((string)$tid, ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn btn-sm btn-primary">Activate</button>
                                </form>
                            <?php endif; ?>
                            <?php if (($tMeta['type'] ?? 'preset') === 'custom'): ?>
                                <form method="post" style="margin:0;" onsubmit="return confirm('Delete this custom theme?');">
                                    <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
                                    <input type="hidden" name="tab" value="theme">
                                    <input type="hidden" name="action" value="theme_delete_custom">
                                    <input type="hidden" name="theme_id" value="<?= htmlspecialchars((string)$tid, ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn btn-sm btn-secondary" style="color:#a63232;">Delete</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <form method="post" class="card card-accent-top">
            <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
            <input type="hidden" name="tab" value="theme">
            <input type="hidden" name="action" value="theme_save_custom">

            <h3 style="margin-top:0;">Create / Update Custom Theme</h3>
            <div class="grid-3">
                <div class="form-group">
                    <label for="theme_label">Theme Name *</label>
                    <input type="text" id="theme_label" name="theme_label" class="form-control" required placeholder="e.g. Autumn Borders">
                </div>
                <div class="form-group">
                    <label for="theme_slug">Slug (optional)</label>
                    <input type="text" id="theme_slug" name="theme_slug" class="form-control" placeholder="e.g. autumn-borders">
                </div>
                <div class="form-group">
                    <label for="activate_now">Publish Behaviour</label>
                    <select id="activate_now" name="activate_now" class="form-control">
                        <option value="1">Save &amp; Activate Immediately</option>
                        <option value="0">Save to Library Only</option>
                    </select>
                </div>
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label for="tok_primary">Primary Brand Colour</label>
                    <input type="color" id="tok_primary" name="tokens[brand_primary]" class="form-control" style="height:40px; padding:0.2rem;" value="<?= htmlspecialchars($defaultTokens['brand_primary'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="form-group">
                    <label for="tok_secondary">Secondary Colour</label>
                    <input type="color" id="tok_secondary" name="tokens[brand_secondary]" class="form-control" style="height:40px; padding:0.2rem;" value="<?= htmlspecialchars($defaultTokens['brand_secondary'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="form-group">
                    <label for="tok_accent">Accent Colour</label>
                    <input type="color" id="tok_accent" name="tokens[brand_accent]" class="form-control" style="height:40px; padding:0.2rem;" value="<?= htmlspecialchars($defaultTokens['brand_accent'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label for="tok_bg_page">Page Background</label>
                    <input type="color" id="tok_bg_page" name="tokens[bg_page]" class="form-control" style="height:40px; padding:0.2rem;" value="<?= htmlspecialchars($defaultTokens['bg_page'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="form-group">
                    <label for="tok_radius">Corner Style</label>
                    <select id="tok_radius" name="tokens[radius_style]" class="form-control">
                        <option value="sharp">Sharp</option>
                        <option value="classic" selected>Classic</option>
                        <option value="rounded">Rounded</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="tok_angle">Card Gradient Angle</label>
                    <input type="text" id="tok_angle" name="tokens[card_gradient_angle]" class="form-control" value="165deg">
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-sm">Save Custom Theme</button>
        </form>
    </section>
<?php endif; ?>

<?php
$unsavedGuardHtml = <<<'HTML'
<script>
(function () {
    const forms = Array.from(document.querySelectorAll('main.admin-main form')).filter(function (form) {
        const act = form.querySelector('input[name="action"]');
        if (!act) return false;
        const ignoredActions = ['admin_logout', 'toggle_tip', 'retire_tip', 'restore_tip', 'toggle_offer', 'delete_offer', 'toggle_instructor', 'move_review', 'delete_review', 'move_service', 'delete_service', 'theme_activate', 'theme_delete_custom', 'issue_reset_token'];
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
        forms.forEach(function (f) { snapshots.set(f, serializeForm(f)); });
    }
    function hasUnsavedChanges() {
        if (isSubmitting) return false;
        for (const f of forms) {
            if (snapshots.get(f) !== serializeForm(f)) return true;
        }
        return false;
    }
    resetSnapshots();
    forms.forEach(function (f) { f.addEventListener('submit', function () { isSubmitting = true; }); });
    window.addEventListener('beforeunload', function (e) {
        if (hasUnsavedChanges()) { e.preventDefault(); e.returnValue = ''; }
    });
    document.addEventListener('click', function (e) {
        const link = e.target.closest('a[href]');
        if (!link) return;
        if (link.target === '_blank' || link.getAttribute('href').startsWith('#')) return;
        if (!hasUnsavedChanges()) return;
        if (!confirm('You have unsaved changes on this page. Leave without saving?')) {
            e.preventDefault();
        } else {
            isSubmitting = true;
        }
    });
    window.PDSAdminDirty = { hasUnsavedChanges: hasUnsavedChanges, resetSnapshots: resetSnapshots };
})();
</script>
HTML;

pds_render_admin_footer($unsavedGuardHtml);