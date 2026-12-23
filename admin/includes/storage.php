<?php
// ==========================================================================
// admin/includes/storage.php — Path Registry, Atomic I/O & Public Publishers
// ==========================================================================
// CONTENTS & SECTIONS:
//   1. Directory & Module File Constants (config / metrics / backups / public)
//   2. Atomic File, JSON & Timestamped Backup Helpers
//   3. Public Snapshot Publishers:
//      - pds_publish_public_votes()       -> /data/public-votes.json
//      - pds_publish_public_tips()        -> /data/public-tips.json
//      - pds_publish_public_offers()      -> /data/public-offers.json
//      - pds_publish_public_reviews()     -> /js/reviews.js
//      - pds_publish_public_instructors() -> /js/instructors.js
//      - pds_publish_public_site_config() -> /js/services-config.js
//   4. Modular Theme Engine (Presets, Custom Themes & themes-manifest.json)
//   5. Private RBAC User Registry & One-Time Password Reset Token Helpers
// ==========================================================================

declare(strict_types=1);

// --------------------------------------------------------------------------
// 1. Directory & Module File Constants
// --------------------------------------------------------------------------
if (!defined('PDS_ROOT_DIR'))         define('PDS_ROOT_DIR', realpath(__DIR__ . '/../../'));
if (!defined('PDS_ADMIN_DIR'))        define('PDS_ADMIN_DIR', PDS_ROOT_DIR . '/admin');
if (!defined('PDS_PRIVATE_DATA_DIR')) define('PDS_PRIVATE_DATA_DIR', PDS_ADMIN_DIR . '/data');
if (!defined('PDS_CONFIG_DATA_DIR'))  define('PDS_CONFIG_DATA_DIR', PDS_PRIVATE_DATA_DIR . '/config');
if (!defined('PDS_METRICS_DATA_DIR')) define('PDS_METRICS_DATA_DIR', PDS_PRIVATE_DATA_DIR . '/metrics');
if (!defined('PDS_BACKUPS_DATA_DIR')) define('PDS_BACKUPS_DATA_DIR', PDS_PRIVATE_DATA_DIR . '/backups');
if (!defined('PDS_PUBLIC_DATA_DIR'))  define('PDS_PUBLIC_DATA_DIR', PDS_ROOT_DIR . '/data');
if (!defined('PDS_API_DIR'))          define('PDS_API_DIR', PDS_ROOT_DIR . '/api');
if (!defined('PDS_CSS_DIR'))          define('PDS_CSS_DIR', PDS_ROOT_DIR . '/css');
if (!defined('PDS_JS_DIR'))           define('PDS_JS_DIR', PDS_ROOT_DIR . '/js');

// Theme Engine Directories & Files
if (!defined('PDS_THEME_PRESETS_DIR'))          define('PDS_THEME_PRESETS_DIR', PDS_CSS_DIR . '/themes/presets');
if (!defined('PDS_THEME_CUSTOM_DIR'))           define('PDS_THEME_CUSTOM_DIR', PDS_CSS_DIR . '/themes/custom');
if (!defined('PDS_PUBLIC_THEMES_MANIFEST'))     define('PDS_PUBLIC_THEMES_MANIFEST', PDS_PUBLIC_DATA_DIR . '/themes-manifest.json');
if (!defined('PDS_PRIVATE_CUSTOM_THEMES_FILE')) define('PDS_PRIVATE_CUSTOM_THEMES_FILE', PDS_CONFIG_DATA_DIR . '/custom-themes.json');

// Secret Config (protected in /api/)
if (!defined('PDS_CONFIG_FILE')) define('PDS_CONFIG_FILE', PDS_API_DIR . '/config.php');

// Module Config Files: <module>-config.json
if (!defined('PDS_PRIVATE_SITE_CONFIG_FILE')) define('PDS_PRIVATE_SITE_CONFIG_FILE', PDS_CONFIG_DATA_DIR . '/services-config.json');
if (!defined('PDS_PRIVATE_TIPS_FILE'))        define('PDS_PRIVATE_TIPS_FILE', PDS_CONFIG_DATA_DIR . '/tips-config.json');
if (!defined('PDS_PRIVATE_OFFERS_FILE'))      define('PDS_PRIVATE_OFFERS_FILE', PDS_CONFIG_DATA_DIR . '/offers-config.json');
if (!defined('PDS_PRIVATE_INSTRUCTORS_FILE')) define('PDS_PRIVATE_INSTRUCTORS_FILE', PDS_CONFIG_DATA_DIR . '/instructors-config.json');
if (!defined('PDS_PRIVATE_THEME_FILE'))       define('PDS_PRIVATE_THEME_FILE', PDS_CONFIG_DATA_DIR . '/theme-config.json');
if (!defined('PDS_PRIVATE_RBAC_USERS_FILE'))  define('PDS_PRIVATE_RBAC_USERS_FILE', PDS_CONFIG_DATA_DIR . '/rbac-users.json');
if (!defined('PDS_PRIVATE_RESET_TOKENS_FILE'))define('PDS_PRIVATE_RESET_TOKENS_FILE', PDS_CONFIG_DATA_DIR . '/password-reset-tokens.json');

// Module Metrics Files: <module>-metrics.json
if (!defined('PDS_PRIVATE_SITE_METRICS_FILE'))  define('PDS_PRIVATE_SITE_METRICS_FILE', PDS_METRICS_DATA_DIR . '/site-metrics.json');
if (!defined('PDS_PRIVATE_VOTES_FILE'))         define('PDS_PRIVATE_VOTES_FILE', PDS_METRICS_DATA_DIR . '/tips-metrics.json');
if (!defined('PDS_PRIVATE_OFFER_METRICS_FILE')) define('PDS_PRIVATE_OFFER_METRICS_FILE', PDS_METRICS_DATA_DIR . '/offers-metrics.json');
if (!defined('PDS_PRIVATE_REVIEWS_FILE'))       define('PDS_PRIVATE_REVIEWS_FILE', PDS_METRICS_DATA_DIR . '/reviews-metrics.json');

// Published Public Read-Only Artifacts
if (!defined('PDS_PUBLIC_OFFERS_FILE'))      define('PDS_PUBLIC_OFFERS_FILE', PDS_PUBLIC_DATA_DIR . '/public-offers.json');
if (!defined('PDS_PUBLIC_TIPS_FILE'))        define('PDS_PUBLIC_TIPS_FILE', PDS_PUBLIC_DATA_DIR . '/public-tips.json');
if (!defined('PDS_PUBLIC_VOTES_FILE'))       define('PDS_PUBLIC_VOTES_FILE', PDS_PUBLIC_DATA_DIR . '/public-votes.json');
if (!defined('PDS_PUBLIC_THEME_CSS_FILE'))   define('PDS_PUBLIC_THEME_CSS_FILE', PDS_CSS_DIR . '/theme-overrides.css');
if (!defined('PDS_PUBLIC_SITE_CONFIG_FILE')) define('PDS_PUBLIC_SITE_CONFIG_FILE', PDS_JS_DIR . '/services-config.js');
if (!defined('PDS_PUBLIC_INSTRUCTORS_FILE')) define('PDS_PUBLIC_INSTRUCTORS_FILE', PDS_JS_DIR . '/instructors.js');
if (!defined('PDS_PUBLIC_REVIEWS_JS_FILE'))  define('PDS_PUBLIC_REVIEWS_JS_FILE', PDS_JS_DIR . '/reviews.js');

// --------------------------------------------------------------------------
// 2. Atomic File, JSON & Timestamped Backup Helpers
// --------------------------------------------------------------------------
function pds_ensure_directories(): void
{
    foreach ([
        PDS_PRIVATE_DATA_DIR,
        PDS_CONFIG_DATA_DIR,
        PDS_METRICS_DATA_DIR,
        PDS_BACKUPS_DATA_DIR,
        PDS_PUBLIC_DATA_DIR,
        PDS_THEME_PRESETS_DIR,
        PDS_THEME_CUSTOM_DIR,
    ] as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
    }
}

/**
 * Snapshot a published file into admin/data/backups/<module>-config-backup-yyyy_dd_mm_hh-mm-ss.<ext>
 * and prune backups older than the most recent $keep copies per module.
 */
function pds_create_module_backup(string $module, string $sourceFile, int $keep = 15): void
{
    if (!is_file($sourceFile)) {
        return;
    }
    pds_ensure_directories();

    $ext        = pathinfo($sourceFile, PATHINFO_EXTENSION) ?: 'bak';
    $timestamp  = gmdate('Y_d_m_H-i-s');
    $backupPath = PDS_BACKUPS_DATA_DIR . "/{$module}-config-backup-{$timestamp}.{$ext}";
    @copy($sourceFile, $backupPath);

    $existing = glob(PDS_BACKUPS_DATA_DIR . "/{$module}-config-backup-*.{$ext}") ?: [];
    if (count($existing) > $keep) {
        usort($existing, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
        foreach (array_slice($existing, $keep) as $oldFile) {
            @unlink($oldFile);
        }
    }
}

function pds_write_text_atomic(string $filePath, string $content): bool
{
    pds_ensure_directories();
    $dir = dirname($filePath);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $tmpFile = $filePath . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if (@file_put_contents($tmpFile, $content, LOCK_EX) === false) {
        return false;
    }
    if (!@rename($tmpFile, $filePath)) {
        @unlink($tmpFile);
        return false;
    }
    return true;
}

function pds_write_json_atomic(string $filePath, mixed $data): bool
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }
    return pds_write_text_atomic($filePath, $json . "\n");
}

function pds_read_json(string $filePath, mixed $default = []): mixed
{
    if (!is_file($filePath)) {
        return $default;
    }
    $raw = @file_get_contents($filePath);
    if ($raw === false || trim($raw) === '') {
        return $default;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $default;
}

function pds_metrics_append(array $record): bool
{
    pds_ensure_directories();
    $file = PDS_PRIVATE_SITE_METRICS_FILE;
    $lockFile = $file . '.lock';

    $fp = @fopen($lockFile, 'c+');
    if ($fp === false) {
        return false;
    }

    if (!@flock($fp, LOCK_EX)) {
        @fclose($fp);
        return false;
    }

    try {
        $state = pds_read_json($file, [
            'schema_version' => 2,
            'updated_at'     => 0,
            'totals'         => ['events' => 0],
            'by_category'    => [],
            'by_event'       => [],
            'by_page'        => [],
            'by_dimension'   => [],
            'contacts'       => [
                'by_method'     => [],
                'by_instructor' => [],
                'matrix'        => [],
                'by_origin'     => [],
            ],
            'calendly'       => [
                'by_duration' => [],
            ],
            'recent_contexts'=> [],
        ]);

        if (!is_array($state)) {
            $state = [];
        }

        $category   = (string)($record['category'] ?? 'unknown');
        $event      = (string)($record['event'] ?? 'unknown');
        $page       = (string)($record['page'] ?? 'other');
        $instructor = (string)($record['instructor'] ?? 'unknown');
        $method     = isset($record['method']) && $record['method'] !== '' ? (string)$record['method'] : null;
        $dimension  = isset($record['dimension']) && $record['dimension'] !== '' ? (string)$record['dimension'] : null;
        $contextId  = isset($record['context_id']) && $record['context_id'] !== '' ? (string)$record['context_id'] : null;
        $meta       = is_array($record['meta'] ?? null) ? $record['meta'] : [];
        $ts         = (int)($record['ts'] ?? time());

        // Totals & flat breakdowns
        $state['schema_version'] = 2;
        $state['updated_at'] = $ts;
        $state['totals']['events'] = (int)($state['totals']['events'] ?? 0) + 1;

        $state['by_category'][$category] = (int)($state['by_category'][$category] ?? 0) + 1;
        $eventKey = $category . ':' . $event;
        $state['by_event'][$eventKey] = (int)($state['by_event'][$eventKey] ?? 0) + 1;
        $state['by_page'][$page] = (int)($state['by_page'][$page] ?? 0) + 1;

        if ($dimension !== null) {
            $dimKey = $category . ':' . $event . ':' . $dimension;
            $state['by_dimension'][$dimKey] = (int)($state['by_dimension'][$dimKey] ?? 0) + 1;
        }

        // Multi-contact granularity: method x instructor x origin_funnel
        if ($category === 'contact' && $method !== null) {
            $state['contacts']['by_method'][$method] = (int)($state['contacts']['by_method'][$method] ?? 0) + 1;
            $state['contacts']['by_instructor'][$instructor] = (int)($state['contacts']['by_instructor'][$instructor] ?? 0) + 1;

            $matrixKey = $method . ':' . $instructor . ':' . $event;
            $state['contacts']['matrix'][$matrixKey] = (int)($state['contacts']['matrix'][$matrixKey] ?? 0) + 1;

            $origin = (string)($meta['origin_funnel'] ?? 'direct');
            $originKey = $origin . '|' . $method . '|' . $instructor . '|' . $event;
            $state['contacts']['by_origin'][$originKey] = (int)($state['contacts']['by_origin'][$originKey] ?? 0) + 1;
        }

        // Calendly duration breakdown (invoked vs scheduled)
        if ($category === 'online_booking' && isset($meta['duration'])) {
            $durKey = (string)(int)$meta['duration'];
            if (!isset($state['calendly']['by_duration'][$durKey]) || !is_array($state['calendly']['by_duration'][$durKey])) {
                $state['calendly']['by_duration'][$durKey] = ['invoked' => 0, 'scheduled' => 0];
            }
            if ($event === 'calendly_invoked') {
                $state['calendly']['by_duration'][$durKey]['invoked']++;
            } elseif ($event === 'calendly_scheduled') {
                $state['calendly']['by_duration'][$durKey]['scheduled']++;
            }
        }

        // Bounded context trail (no PII, capped at 200 entries for multi-lead inspection)
        if ($contextId !== null) {
            $contexts = is_array($state['recent_contexts'] ?? null) ? $state['recent_contexts'] : [];
            $contexts[] = [
                'ts'         => $ts,
                'context_id' => $contextId,
                'category'   => $category,
                'event'      => $event,
                'instructor' => $instructor,
                'method'     => $method,
                'origin'     => $meta['origin_funnel'] ?? null,
                'card'       => $meta['origin_card'] ?? null,
            ];
            if (count($contexts) > 200) {
                $contexts = array_slice($contexts, -200);
            }
            $state['recent_contexts'] = $contexts;
        }

        return pds_write_json_atomic($file, $state);
    } finally {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
}

// --------------------------------------------------------------------------
// 3. Public Snapshot Publishers
// --------------------------------------------------------------------------
function pds_publish_public_votes(array $privateVotes): bool
{
    $sanitized = [];
    foreach ($privateVotes as $tipId => $counts) {
        if (!is_array($counts)) continue;
        $good = max(0, (int)($counts['good'] ?? 0));
        $bad  = max(0, (int)($counts['bad'] ?? 0));
        if ($good > 0 || $bad > 0) {
            $sanitized[(string)$tipId] = ['good' => $good, 'bad' => $bad];
        }
    }
    return pds_write_json_atomic(PDS_PUBLIC_VOTES_FILE, $sanitized);
}

function pds_publish_public_tips(array $privateTips): bool
{
    pds_create_module_backup('tips', PDS_PUBLIC_TIPS_FILE);

    $sanitized = [];
    foreach ($privateTips as $tipId => $tip) {
        if (!is_array($tip)) continue;
        if (($tip['active'] ?? true) === false || !empty($tip['retired'])) continue;

        $resolvedId = trim((string)($tip['id'] ?? (is_string($tipId) ? $tipId : '')));
        if ($resolvedId === '') continue;

        $entry = [
            'id'         => $resolvedId,
            'scope'      => (string)($tip['scope'] ?? 'page'),
            'target'     => (string)($tip['target'] ?? ''),
            'active'     => true,
            'title'      => (string)($tip['title'] ?? ''),
            'body'       => (string)($tip['body'] ?? ''),
            'ab_enabled' => !empty($tip['ab_enabled']),
            'title_b'    => (string)($tip['title_b'] ?? ''),
            'body_b'     => (string)($tip['body_b'] ?? ''),
        ];

        if (isset($tip['stage']) && is_numeric($tip['stage'])) {
            $entry['stage'] = (int)$tip['stage'];
        } elseif (preg_match('/^(\d+)\.(\d+)$/', $resolvedId, $m)) {
            $entry['stage'] = (int)$m[1];
            $entry['minor'] = (int)$m[2];
        }
        if (isset($tip['minor']) && is_numeric($tip['minor'])) {
            $entry['minor'] = (int)$tip['minor'];
        }

        $sanitized[] = $entry;
    }
    return pds_write_json_atomic(PDS_PUBLIC_TIPS_FILE, $sanitized);
}

function pds_publish_public_offers(array $privateOffers): bool
{
    pds_create_module_backup('offers', PDS_PUBLIC_OFFERS_FILE);

    $sanitized = [];
    foreach ($privateOffers as $offer) {
        if (!is_array($offer)) continue;
        if (($offer['active'] ?? true) === false) continue;
        $sanitized[] = [
            'id'         => (string)($offer['id'] ?? ''),
            'active'     => true,
            'startDate'  => (string)($offer['startDate'] ?? ''),
            'expiryDate' => (string)($offer['expiryDate'] ?? ''),
            'name'       => (string)($offer['name'] ?? ''),
            'offerPrice' => (string)($offer['offerPrice'] ?? ''),
            'badge'      => (string)($offer['badge'] ?? ''),
            'headline'   => (string)($offer['headline'] ?? ($offer['title'] ?? '')),
            'text'       => (string)($offer['text'] ?? ($offer['subtitle'] ?? '')),
            'moreText'   => (string)($offer['moreText'] ?? ($offer['description'] ?? '')),
            'buttons'    => is_array($offer['buttons'] ?? null) ? $offer['buttons'] : [],
            'rulesLabel' => (string)($offer['rulesLabel'] ?? 'Offer Terms & Rules'),
            'rules'      => is_array($offer['rules'] ?? null) ? $offer['rules'] : (is_array($offer['terms'] ?? null) ? $offer['terms'] : []),
        ];
    }
    return pds_write_json_atomic(PDS_PUBLIC_OFFERS_FILE, $sanitized);
}

function pds_publish_public_reviews(array $reviewsData): bool
{
    pds_ensure_directories();
    pds_create_module_backup('reviews', PDS_PUBLIC_REVIEWS_JS_FILE);

    $cleanItems = [];
    foreach (($reviewsData['items'] ?? []) as $item) {
        if (!is_array($item) || trim((string)($item['author'] ?? '')) === '') continue;
        $cleanItems[] = [
            'author'   => (string)$item['author'],
            'date'     => (string)($item['date'] ?? ''),
            'category' => (string)($item['category'] ?? 'Learner Review'),
            'stars'    => max(1, min(5, (int)($item['stars'] ?? 5))),
            'text'     => (string)$item['text'],
        ];
    }

    $override    = $reviewsData['reviewCountOverride'] ?? null;
    $overrideJs  = ($override === null || $override === '') ? 'null' : (string)max(0, (int)$override);
    $generatedAt = gmdate('Y-m-d H:i:s \U\T\C');

    $js = "// ==========================================================================\n"
        . "// js/reviews.js — Single Source of Truth for Reviews (index.html & reviews.html)\n"
        . "// Auto-published by Admin Portal ({$generatedAt})\n"
        . "// Master source: admin/data/config/reviews-config.json\n"
        . "// ==========================================================================\n\n"
        . "window.PDS_REVIEWS = {\n"
        . "  active: " . (!empty($reviewsData['active']) ? 'true' : 'false') . ",\n"
        . "  rating: " . json_encode((string)($reviewsData['rating'] ?? '5.0'), JSON_UNESCAPED_UNICODE) . ",\n"
        . "  stars: " . max(1, min(5, (int)($reviewsData['stars'] ?? 5))) . ",\n"
        . "  reviewCountOverride: {$overrideJs},\n"
        . "  perPage: " . max(1, (int)($reviewsData['perPage'] ?? 6)) . ",\n"
        . "  googleProfileUrl: " . json_encode((string)($reviewsData['googleProfileUrl'] ?? 'https://www.google.com/search?q=Peebles+Driving+School'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ",\n"
        . "  reviewsPageUrl: " . json_encode((string)($reviewsData['reviewsPageUrl'] ?? 'reviews.html'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ",\n\n"
        . "  items: " . json_encode($cleanItems, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ",\n\n"
        . "  get totalCount() {\n"
        . "    return this.reviewCountOverride !== null ? this.reviewCountOverride : this.items.length;\n"
        . "  },\n"
        . "  renderStars(count) {\n"
        . "    const n = Math.max(0, Math.min(5, Math.round(Number(count) || 0)));\n"
        . "    return '★'.repeat(n) + '☆'.repeat(5 - n);\n"
        . "  }\n"
        . "};\n";

    return pds_write_text_atomic(PDS_PUBLIC_REVIEWS_JS_FILE, $js);
}

/**
 * Strip sensitive RBAC fields (password hashes, permissions, reset metadata)
 * before publishing public instructor metadata to /js/instructors.js.
 */
function pds_publish_public_instructors(array $cleanInstructors): bool
{
    pds_ensure_directories();
    pds_create_module_backup('instructors', PDS_PUBLIC_INSTRUCTORS_FILE);

    $okPrivate = pds_write_json_atomic(PDS_PRIVATE_INSTRUCTORS_FILE, $cleanInstructors);

    $publicRoster = array_map(static function (array $inst): array {
        return [
            'id'       => (string)($inst['id'] ?? ''),
            'name'     => (string)($inst['name'] ?? ''),
            'role'     => (string)($inst['role'] ?? ''),
            'gearbox'  => (string)($inst['gearbox'] ?? ''),
            'car'      => (string)($inst['car'] ?? ''),
            'phone'    => (string)($inst['phone'] ?? ''),
            'whatsapp' => (string)($inst['whatsapp'] ?? ''),
            'active'   => !empty($inst['active']),
        ];
    }, $cleanInstructors);

    $jsonPretty = json_encode($publicRoster, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($jsonPretty === false) {
        return false;
    }

    $jsContent = "// Auto-generated by Peebles Driving School Admin Portal\n"
        . "// Master source: admin/data/config/instructors-config.json (RBAC fields stripped)\n"
        . "window.PDS_INSTRUCTORS = " . $jsonPretty . ";\n";

    return $okPrivate && pds_write_text_atomic(PDS_PUBLIC_INSTRUCTORS_FILE, $jsContent);
}

function pds_publish_public_site_config(array $cfg): bool
{
    pds_ensure_directories();
    pds_create_module_backup('services', PDS_PUBLIC_SITE_CONFIG_FILE);

    $okPrivate      = pds_write_json_atomic(PDS_PRIVATE_SITE_CONFIG_FILE, $cfg);
    $hourly         = max(10, (int)($cfg['hourlyRate'] ?? 45));
    $servicesIntro  = (string)($cfg['servicesIntro'] ?? '');
    $activeServices = array_values(array_filter($cfg['services'] ?? [], static fn($s) => !empty($s['active'])));
    $areas          = array_values($cfg['areas'] ?? []);

    $pricesMap = ['hourly' => $hourly];
    foreach ($activeServices as $srv) {
        $sid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($srv['id'] ?? ''));
        if ($sid !== '') {
            $pricesMap[$sid] = (float)($srv['price'] ?? $hourly);
        }
    }

    $pricesBody = [];
    foreach ($pricesMap as $k => $v) {
        $pricesBody[] = "  " . json_encode((string)$k) . ": " . json_encode($v);
    }
    $pricesBody[] = "  get testHire() { return this.hourly * 2; }";

    $jsOut = "// ==========================================================================\n"
        . "// js/services-config.js — Auto-generated by admin/index.php?tab=pricing\n"
        . "// Master data: admin/data/config/services-config.json\n"
        . "// ==========================================================================\n\n"
        . "window.PDS_PRICES = {\n" . implode(",\n", $pricesBody) . "\n};\n\n"
        . "window.PDS_SERVICES = " . json_encode($activeServices, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";\n\n"
        . "window.PDS_AREAS = " . json_encode($areas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";\n\n"
        . "window.PDS_SITE_CONFIG = {\n"
        . "  hourlyRate: " . $hourly . ",\n"
        . "  servicesIntro: " . json_encode($servicesIntro, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ",\n"
        . "  services: window.PDS_SERVICES,\n"
        . "  coverageAreas: window.PDS_AREAS,\n"
        . "  updatedAt: " . json_encode(gmdate('c')) . "\n"
        . "};\n";

    return $okPrivate && pds_write_text_atomic(PDS_PUBLIC_SITE_CONFIG_FILE, $jsOut);
}

// --------------------------------------------------------------------------
// 4. Modular Theme Engine (Presets, Custom Themes & themes-manifest.json)
// --------------------------------------------------------------------------
function pds_get_theme_presets(): array
{
    return [
        'base' => [
            'id'     => 'base',
            'label'  => 'Scottish Borders (Base)',
            'type'   => 'preset',
            'href'   => 'css/themes/presets/base.css',
            'tokens' => [
                'bg_page'              => '#F9F8F3',
                'bg_surface'           => '#FFFFFF',
                'bg_tint'              => '#F1EFE6',
                'card_bg_start'        => '#FFFFFF',
                'card_bg_end'          => '#FAF7F2',
                'card_gradient_angle'  => '165deg',
                'brand_primary'        => '#4A3728',
                'brand_primary_dark'   => '#33251B',
                'brand_secondary'      => '#6B8453',
                'brand_secondary_dark' => '#4E663B',
                'brand_secondary_tint' => '#EBF0E6',
                'brand_accent'         => '#C84B27',
                'brand_accent_dark'    => '#A63B1C',
                'text_main'            => '#2E261F',
                'text_muted'           => '#5C534B',
                'border_subtle'        => '#E2DDD0',
                'radius_sm'            => '8px',
                'radius_md'            => '12px',
                'radius_lg'            => '18px',
                'radius_style'         => 'classic',
                'accent_border_width'  => '4px',
            ],
        ],
        'vibrant' => [
            'id'     => 'vibrant',
            'label'  => 'Vibrant',
            'type'   => 'preset',
            'href'   => 'css/themes/presets/vibrant.css',
            'tokens' => [
                'bg_page'              => '#F7F9FC',
                'bg_surface'           => '#FFFFFF',
                'bg_tint'              => '#ECF2FA',
                'card_bg_start'        => '#FFFFFF',
                'card_bg_end'          => '#F3F7FD',
                'card_gradient_angle'  => '165deg',
                'brand_primary'        => '#172B4D',
                'brand_primary_dark'   => '#0D1B33',
                'brand_secondary'      => '#0E7C7B',
                'brand_secondary_dark' => '#095C5B',
                'brand_secondary_tint' => '#E2F4F3',
                'brand_accent'         => '#E04F26',
                'brand_accent_dark'    => '#B83A17',
                'text_main'            => '#172B4D',
                'text_muted'           => '#4A5A75',
                'border_subtle'        => '#D5DFEC',
                'radius_sm'            => '10px',
                'radius_md'            => '14px',
                'radius_lg'            => '20px',
                'radius_style'         => 'rounded',
                'accent_border_width'  => '4px',
            ],
        ],
        'city' => [
            'id'     => 'city',
            'label'  => 'City',
            'type'   => 'preset',
            'href'   => 'css/themes/presets/city.css',
            'tokens' => [
                'bg_page'              => '#F5F6F8',
                'bg_surface'           => '#FFFFFF',
                'bg_tint'              => '#EBEEF2',
                'card_bg_start'        => '#FFFFFF',
                'card_bg_end'          => '#F8F9FA',
                'card_gradient_angle'  => '180deg',
                'brand_primary'        => '#1F2933',
                'brand_primary_dark'   => '#111820',
                'brand_secondary'      => '#3E5C76',
                'brand_secondary_dark' => '#2B4257',
                'brand_secondary_tint' => '#E6EDF3',
                'brand_accent'         => '#D95D1E',
                'brand_accent_dark'    => '#B04610',
                'text_main'            => '#1F2933',
                'text_muted'           => '#52606D',
                'border_subtle'        => '#D9E0E7',
                'radius_sm'            => '6px',
                'radius_md'            => '10px',
                'radius_lg'            => '14px',
                'radius_style'         => 'sharp',
                'accent_border_width'  => '4px',
            ],
        ],
        'youth' => [
            'id'     => 'youth',
            'label'  => 'Youth',
            'type'   => 'preset',
            'href'   => 'css/themes/presets/youth.css',
            'tokens' => [
                'bg_page'              => '#F6FAF7',
                'bg_surface'           => '#FFFFFF',
                'bg_tint'              => '#EAF3EC',
                'card_bg_start'        => '#FFFFFF',
                'card_bg_end'          => '#F2F9F4',
                'card_gradient_angle'  => '160deg',
                'brand_primary'        => '#1B3B2B',
                'brand_primary_dark'   => '#10261B',
                'brand_secondary'      => '#2D8A68',
                'brand_secondary_dark' => '#1F694E',
                'brand_secondary_tint' => '#E0F4EC',
                'brand_accent'         => '#E35A2B',
                'brand_accent_dark'    => '#BA4219',
                'text_main'            => '#183024',
                'text_muted'           => '#496657',
                'border_subtle'        => '#CFE3D6',
                'radius_sm'            => '12px',
                'radius_md'            => '16px',
                'radius_lg'            => '24px',
                'radius_style'         => 'rounded',
                'accent_border_width'  => '5px',
            ],
        ],
        'rural' => [
            'id'     => 'rural',
            'label'  => 'Rural',
            'type'   => 'preset',
            'href'   => 'css/themes/presets/rural.css',
            'tokens' => [
                'bg_page'              => '#F6F5F0',
                'bg_surface'           => '#FCFBF8',
                'bg_tint'              => '#ECE9DF',
                'card_bg_start'        => '#FCFBF8',
                'card_bg_end'          => '#F4F1E8',
                'card_gradient_angle'  => '165deg',
                'brand_primary'        => '#2F3E2E',
                'brand_primary_dark'   => '#1E291D',
                'brand_secondary'      => '#5B7553',
                'brand_secondary_dark' => '#41573B',
                'brand_secondary_tint' => '#E5ECE2',
                'brand_accent'         => '#9E4760',
                'brand_accent_dark'    => '#7D3449',
                'text_main'            => '#252E24',
                'text_muted'           => '#545E52',
                'border_subtle'        => '#DCD7C8',
                'radius_sm'            => '8px',
                'radius_md'            => '12px',
                'radius_lg'            => '18px',
                'radius_style'         => 'classic',
                'accent_border_width'  => '4px',
            ],
        ],
    ];
}

function pds_sanitize_theme_slug(string $raw): string
{
    $slug = strtolower(trim($raw));
    $slug = preg_replace('/[^a-z0-9-]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    if ($slug === '' || strlen($slug) > 48) {
        $slug = 'custom-' . gmdate('Ymd-His');
    }
    $presets = pds_get_theme_presets();
    if (isset($presets[$slug])) {
        $slug .= '-custom';
    }
    return $slug;
}

function pds_sanitize_hex_color(string $value, string $fallback): string
{
    $v = strtoupper(trim($value));
    if (preg_match('/^#([0-9A-F]{3}|[0-9A-F]{6})$/', $v)) {
        if (strlen($v) === 4) {
            return '#' . $v[1] . $v[1] . $v[2] . $v[2] . $v[3] . $v[3];
        }
        return $v;
    }
    return $fallback;
}

function pds_adjust_hex_brightness(string $hex, int $percent): string
{
    $hex = ltrim(pds_sanitize_hex_color($hex, '#4A3728'), '#');
    $r   = hexdec(substr($hex, 0, 2));
    $g   = hexdec(substr($hex, 2, 2));
    $b   = hexdec(substr($hex, 4, 2));

    if ($percent >= 0) {
        $r = (int)round($r + (255 - $r) * ($percent / 100));
        $g = (int)round($g + (255 - $g) * ($percent / 100));
        $b = (int)round($b + (255 - $b) * ($percent / 100));
    } else {
        $factor = 1 + ($percent / 100);
        $r      = (int)round($r * $factor);
        $g      = (int)round($g * $factor);
        $b      = (int)round($b * $factor);
    }

    return sprintf('#%02X%02X%02X', max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
}

function pds_hex_to_rgb_triplet(string $hex): string
{
    $hex = ltrim(pds_sanitize_hex_color($hex, '#33251B'), '#');
    return sprintf('%d, %d, %d', hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
}

function pds_get_custom_themes(): array
{
    $decoded = pds_read_json(PDS_PRIVATE_CUSTOM_THEMES_FILE, []);
    if (!is_array($decoded)) {
        return [];
    }

    $valid = [];
    foreach ($decoded as $slug => $entry) {
        if (!is_array($entry) || empty($entry['href'])) {
            continue;
        }
        $diskPath = PDS_ROOT_DIR . '/' . ltrim((string)$entry['href'], '/');
        if (is_file($diskPath)) {
            $valid[$slug] = $entry;
        }
    }
    return $valid;
}

function pds_get_themes_manifest(): array
{
    $presets = pds_get_theme_presets();
    $customs = pds_get_custom_themes();

    $allThemes = [];
    foreach ($presets as $id => $p) {
        $allThemes[$id] = [
            'label' => $p['label'],
            'type'  => 'preset',
            'href'  => $p['href'],
        ];
    }
    foreach ($customs as $id => $c) {
        $allThemes[$id] = [
            'label' => $c['label'] ?? ucfirst((string)$id),
            'type'  => 'custom',
            'href'  => $c['href'],
        ];
    }

    $activeTheme = 'base';
    $version     = (string)time();
    $decoded     = pds_read_json(PDS_PUBLIC_THEMES_MANIFEST, []);

    if (is_array($decoded)) {
        if (!empty($decoded['activeTheme']) && isset($allThemes[$decoded['activeTheme']])) {
            $activeTheme = (string)$decoded['activeTheme'];
        }
        if (!empty($decoded['version'])) {
            $version = (string)$decoded['version'];
        }
    }

    return [
        'activeTheme' => $activeTheme,
        'activeHref'  => $allThemes[$activeTheme]['href'],
        'version'     => $version,
        'themes'      => $allThemes,
    ];
}

function pds_publish_themes_manifest(string $activeThemeId): array
{
    pds_ensure_directories();
    pds_create_module_backup('theme', PDS_PUBLIC_THEMES_MANIFEST);

    $presets = pds_get_theme_presets();
    $customs = pds_get_custom_themes();

    $allThemes = [];
    foreach ($presets as $id => $p) {
        $allThemes[$id] = [
            'label' => $p['label'],
            'type'  => 'preset',
            'href'  => $p['href'],
        ];
    }
    foreach ($customs as $id => $c) {
        $allThemes[$id] = [
            'label' => $c['label'] ?? ucfirst((string)$id),
            'type'  => 'custom',
            'href'  => $c['href'],
        ];
    }

    if (!isset($allThemes[$activeThemeId])) {
        $activeThemeId = 'base';
    }

    $manifest = [
        'activeTheme' => $activeThemeId,
        'activeHref'  => $allThemes[$activeThemeId]['href'],
        'version'     => gmdate('YmdHis'),
        'themes'      => $allThemes,
    ];

    pds_write_json_atomic(PDS_PUBLIC_THEMES_MANIFEST, $manifest);
    return $manifest;
}

function pds_activate_theme(string $themeId): array
{
    $presets = pds_get_theme_presets();
    $customs = pds_get_custom_themes();

    if (!isset($presets[$themeId]) && !isset($customs[$themeId])) {
        return ['ok' => false, 'error' => 'Selected theme does not exist.'];
    }

    $manifest = pds_publish_themes_manifest($themeId);
    return ['ok' => true, 'manifest' => $manifest];
}

function pds_save_custom_theme(string $label, string $slugInput, array $inputTokens, bool $activateNow = true): array
{
    pds_ensure_directories();
    $defaults = pds_get_theme_presets()['base']['tokens'];

    $cleanLabel = trim(strip_tags($label));
    if ($cleanLabel === '') {
        $cleanLabel = 'Custom Theme ' . gmdate('d M Y');
    }
    $cleanLabel = function_exists('mb_substr') ? mb_substr($cleanLabel, 0, 60, 'UTF-8') : substr($cleanLabel, 0, 60);

    $slug = pds_sanitize_theme_slug($slugInput !== '' ? $slugInput : $cleanLabel);

    $primary       = pds_sanitize_hex_color((string)($inputTokens['brand_primary'] ?? ''), $defaults['brand_primary']);
    $primaryDark   = pds_adjust_hex_brightness($primary, -28);
    $secondary     = pds_sanitize_hex_color((string)($inputTokens['brand_secondary'] ?? ''), $defaults['brand_secondary']);
    $secondaryDark = pds_adjust_hex_brightness($secondary, -25);
    $secondaryTint = pds_adjust_hex_brightness($secondary, 84);
    $accent        = pds_sanitize_hex_color((string)($inputTokens['brand_accent'] ?? ''), $defaults['brand_accent']);
    $accentDark    = pds_adjust_hex_brightness($accent, -20);

    $bgPage        = pds_sanitize_hex_color((string)($inputTokens['bg_page'] ?? ''), $defaults['bg_page']);
    $bgSurface     = pds_sanitize_hex_color((string)($inputTokens['bg_surface'] ?? ''), $defaults['bg_surface']);
    $bgTint        = pds_sanitize_hex_color((string)($inputTokens['bg_tint'] ?? ''), $defaults['bg_tint']);
    $cardStart     = pds_sanitize_hex_color((string)($inputTokens['card_bg_start'] ?? ''), $bgSurface);
    $cardEnd       = pds_sanitize_hex_color((string)($inputTokens['card_bg_end'] ?? ''), $bgTint);

    $angleNum  = max(0, min(360, (int)preg_replace('/[^0-9]/', '', (string)($inputTokens['card_gradient_angle'] ?? '165'))));
    $cardAngle = $angleNum . 'deg';

    $textMain     = pds_sanitize_hex_color((string)($inputTokens['text_main'] ?? ''), $defaults['text_main']);
    $textMuted    = pds_sanitize_hex_color((string)($inputTokens['text_muted'] ?? ''), $defaults['text_muted']);
    $borderSubtle = pds_sanitize_hex_color((string)($inputTokens['border_subtle'] ?? ''), $defaults['border_subtle']);

    $radiusMap = [
        'sharp'   => ['sm' => '4px',  'md' => '6px',  'lg' => '10px'],
        'classic' => ['sm' => '8px',  'md' => '12px', 'lg' => '18px'],
        'rounded' => ['sm' => '12px', 'md' => '16px', 'lg' => '24px'],
    ];
    $radiusStyle = (string)($inputTokens['radius_style'] ?? 'classic');
    $radii       = $radiusMap[$radiusStyle] ?? $radiusMap['classic'];

    $borderWidthNum    = max(0, min(8, (int)preg_replace('/[^0-9]/', '', (string)($inputTokens['accent_border_width'] ?? '4'))));
    $accentBorderWidth = $borderWidthNum . 'px';

    $darkRgb = pds_hex_to_rgb_triplet($primaryDark);

    $tokens = [
        'bg_page'              => $bgPage,
        'bg_surface'           => $bgSurface,
        'bg_tint'              => $bgTint,
        'card_bg_start'        => $cardStart,
        'card_bg_end'          => $cardEnd,
        'card_gradient_angle'  => $cardAngle,
        'brand_primary'        => $primary,
        'brand_primary_dark'   => $primaryDark,
        'brand_secondary'      => $secondary,
        'brand_secondary_dark' => $secondaryDark,
        'brand_secondary_tint' => $secondaryTint,
        'brand_accent'         => $accent,
        'brand_accent_dark'    => $accentDark,
        'text_main'            => $textMain,
        'text_muted'           => $textMuted,
        'border_subtle'        => $borderSubtle,
        'radius_sm'            => $radii['sm'],
        'radius_md'            => $radii['md'],
        'radius_lg'            => $radii['lg'],
        'radius_style'         => $radiusStyle,
        'accent_border_width'  => $accentBorderWidth,
    ];

    $cssContent = <<<CSS
/* ==========================================================================
   css/themes/custom/{$slug}.css — {$cleanLabel} (Custom Theme)
   Generated by Peebles Driving School Theme Studio
   ========================================================================== */
:root {
  --bg-page: {$bgPage};
  --bg-surface: {$bgSurface};
  --bg-tint: {$bgTint};
  --card-bg-start: {$cardStart};
  --card-bg-end: {$cardEnd};
  --card-gradient-angle: {$cardAngle};
  --card-bg: linear-gradient(var(--card-gradient-angle), var(--card-bg-start) 0%, var(--card-bg-end) 100%);

  --brand-primary: {$primary};
  --brand-primary-dark: {$primaryDark};
  --brand-secondary: {$secondary};
  --brand-secondary-dark: {$secondaryDark};
  --brand-secondary-tint: {$secondaryTint};
  --brand-accent: {$accent};
  --brand-accent-dark: {$accentDark};

  --hero-overlay: linear-gradient(90deg, rgba({$darkRgb}, 0.88) 0%, rgba({$darkRgb}, 0.68) 55%, rgba({$darkRgb}, 0.38) 100%);
  --surface-glass: rgba({$darkRgb}, 0.74);
  --surface-glass-hover: rgba({$darkRgb}, 0.90);
  --star-color: #FBBF24;

  --text-main: {$textMain};
  --text-muted: {$textMuted};
  --text-inverse: #FFFFFF;
  --border-subtle: {$borderSubtle};
  --font-size-base: 1.05rem;

  --radius-sm: {$radii['sm']};
  --radius-md: {$radii['md']};
  --radius-lg: {$radii['lg']};
  --accent-border-width: {$accentBorderWidth};
  --shadow-sm: 0 2px 8px rgba({$darkRgb}, 0.06);
  --shadow-md: 0 8px 24px rgba({$darkRgb}, 0.10);
}

CSS;

    $relHref  = 'css/themes/custom/' . $slug . '.css';
    $diskFile = PDS_THEME_CUSTOM_DIR . '/' . $slug . '.css';

    if (is_file($diskFile)) {
        pds_create_module_backup('theme-' . $slug, $diskFile);
    }

    if (!pds_write_text_atomic($diskFile, $cssContent)) {
        return ['ok' => false, 'error' => 'Unable to write custom theme stylesheet to css/themes/custom/.'];
    }

    $customs        = pds_get_custom_themes();
    $customs[$slug] = [
        'id'        => $slug,
        'label'     => $cleanLabel,
        'type'      => 'custom',
        'href'      => $relHref,
        'updatedAt' => gmdate('c'),
        'tokens'    => $tokens,
    ];

    if (!pds_write_json_atomic(PDS_PRIVATE_CUSTOM_THEMES_FILE, $customs)) {
        return ['ok' => false, 'error' => 'Unable to save custom theme metadata to admin/data/config/.'];
    }

    $currentManifest = pds_get_themes_manifest();
    $nextActive      = $activateNow ? $slug : $currentManifest['activeTheme'];
    $manifest        = pds_publish_themes_manifest($nextActive);

    return [
        'ok'       => true,
        'slug'     => $slug,
        'label'    => $cleanLabel,
        'manifest' => $manifest,
    ];
}

function pds_delete_custom_theme(string $slug): array
{
    $presets = pds_get_theme_presets();
    if (isset($presets[$slug])) {
        return ['ok' => false, 'error' => 'Built-in preset themes are immutable and cannot be deleted.'];
    }

    $customs = pds_get_custom_themes();
    if (!isset($customs[$slug])) {
        return ['ok' => false, 'error' => 'Custom theme not found.'];
    }

    $currentManifest = pds_get_themes_manifest();
    $wasActive       = ($currentManifest['activeTheme'] === $slug);
    $nextActive      = $wasActive ? 'base' : $currentManifest['activeTheme'];

    $diskFile = PDS_THEME_CUSTOM_DIR . '/' . basename($slug) . '.css';
    if (is_file($diskFile)) {
        pds_create_module_backup('theme-' . basename($slug), $diskFile);
    }

    unset($customs[$slug]);
    pds_write_json_atomic(PDS_PRIVATE_CUSTOM_THEMES_FILE, $customs);
    $manifest = pds_publish_themes_manifest($nextActive);

    if (is_file($diskFile)) {
        @unlink($diskFile);
    }

    return [
        'ok'           => true,
        'fellBackBase' => $wasActive,
        'manifest'     => $manifest,
    ];
}

// --------------------------------------------------------------------------
// 5. Private RBAC User Registry & One-Time Password Reset Token Helpers
// --------------------------------------------------------------------------
function pds_all_rbac_permissions(): array
{
    return [
        'hub'          => 'Command Centre Overview',
        'stats'        => 'Conversion & Funnel Stats',
        'reviews'      => 'Pupil Reviews',
        'tips'         => 'Instructor Tips',
        'offers'       => 'Special Offers',
        'pricing'      => 'Pricing & Coverage Areas',
        'instructors'  => 'Instructors & RBAC Access',
        'theme'        => 'Brand & Theme Swatch',
        'reset_metrics'=> 'Reset Analytics Counters',
    ];
}

function pds_default_instructor_permissions(): array
{
    // Instructors default to limited permissions (stats & reviews)
    return ['stats', 'reviews'];
}

function pds_admin_permissions(): array
{
    return array_keys(pds_all_rbac_permissions());
}

function pds_normalise_permissions(mixed $perms, string $role): array
{
    if ($role === 'admin') {
        return pds_admin_permissions();
    }
    $validKeys = array_keys(pds_all_rbac_permissions());
    if (!is_array($perms)) {
        return pds_default_instructor_permissions();
    }
    $clean = [];
    foreach ($perms as $p) {
        $key = trim((string)$p);
        if (in_array($key, $validKeys, true) && !in_array($key, $clean, true)) {
            $clean[] = $key;
        }
    }
    return $clean;
}

function pds_load_rbac_users(array $instructorsList = []): array
{
    pds_ensure_directories();
    $raw = pds_read_json(PDS_PRIVATE_RBAC_USERS_FILE, null);
    $users = is_array($raw) ? $raw : [];

    // Ensure primary 'admin' account entry exists in private registry
    if (!isset($users['admin']) || !is_array($users['admin'])) {
        $users['admin'] = [
            'id'            => 'admin',
            'name'          => 'Site Administrator',
            'role'          => 'admin',
            'permissions'   => pds_admin_permissions(),
            'password_hash' => '',
            'active'        => true,
            'updated_at'    => gmdate('c'),
        ];
    } else {
        $users['admin']['id']          = 'admin';
        $users['admin']['role']        = 'admin';
        $users['admin']['permissions'] = pds_admin_permissions();
        $users['admin']['active']      = true;
    }

    // Ensure every known instructor has an RBAC record with default limited permissions
    foreach ($instructorsList as $inst) {
        $iid = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($inst['id'] ?? '')));
        if ($iid === '' || $iid === 'admin') {
            continue;
        }
        $instActive = array_key_exists('active', $inst) ? (bool)$inst['active'] : true;
        if (!isset($users[$iid]) || !is_array($users[$iid])) {
            $users[$iid] = [
                'id'            => $iid,
                'name'          => (string)($inst['name'] ?? ucfirst($iid)),
                'role'          => 'instructor',
                'permissions'   => pds_default_instructor_permissions(),
                'password_hash' => '',
                'active'        => $instActive,
                'updated_at'    => gmdate('c'),
            ];
        } else {
            $users[$iid]['id'] = $iid;
            if (!empty($inst['name'])) {
                $users[$iid]['name'] = (string)$inst['name'];
            }
            $role = (($users[$iid]['role'] ?? 'instructor') === 'admin') ? 'admin' : 'instructor';
            $users[$iid]['role'] = $role;
            $users[$iid]['permissions'] = pds_normalise_permissions($users[$iid]['permissions'] ?? null, $role);
            $users[$iid]['active'] = $instActive && (!array_key_exists('active', $users[$iid]) || !empty($users[$iid]['active']));
        }
    }

    if (!is_array($raw)) {
        pds_write_json_atomic(PDS_PRIVATE_RBAC_USERS_FILE, $users);
    }

    return $users;
}

function pds_save_rbac_users(array $users): bool
{
    pds_ensure_directories();
    return pds_write_json_atomic(PDS_PRIVATE_RBAC_USERS_FILE, $users);
}

function pds_set_user_password(string $userId, string $plainPassword): bool
{
    $uid = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($userId)));
    if ($uid === '' || strlen($plainPassword) < 8) {
        return false;
    }
    $users = pds_load_rbac_users();
    if (!isset($users[$uid]) || !is_array($users[$uid])) {
        return false;
    }
    $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
    if (!is_string($hash) || $hash === '') {
        return false;
    }
    $users[$uid]['password_hash'] = $hash;
    $users[$uid]['updated_at']    = gmdate('c');
    return pds_save_rbac_users($users);
}

function pds_generate_password_reset_token(string $userId, int $ttlSeconds = 86400): array
{
    pds_ensure_directories();
    $uid = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($userId)));
    $users = pds_load_rbac_users();
    if ($uid === '' || !isset($users[$uid])) {
        return ['ok' => false, 'error' => 'Selected account does not exist in RBAC registry.'];
    }

    $plainToken = bin2hex(random_bytes(24));
    $tokenHash  = hash('sha256', $plainToken);
    $now        = time();
    $expiresAt  = $now + max(300, $ttlSeconds);

    $tokens = pds_read_json(PDS_PRIVATE_RESET_TOKENS_FILE, []);
    if (!is_array($tokens)) {
        $tokens = [];
    }

    // Prune expired or already-used tokens older than 7 days
    $tokens = array_values(array_filter($tokens, static function ($entry) use ($now): bool {
        if (!is_array($entry)) return false;
        $exp = (int)($entry['expires_at'] ?? 0);
        return ($exp + (7 * 86400)) > $now;
    }));

    $tokens[] = [
        'token_hash' => $tokenHash,
        'user_id'    => $uid,
        'created_at' => $now,
        'expires_at' => $expiresAt,
        'used_at'    => null,
    ];

    if (!pds_write_json_atomic(PDS_PRIVATE_RESET_TOKENS_FILE, $tokens)) {
        return ['ok' => false, 'error' => 'Failed to persist one-time reset token.'];
    }

    return [
        'ok'         => true,
        'user_id'    => $uid,
        'token'      => $plainToken,
        'expires_at' => $expiresAt,
        'expires_iso'=> gmdate('Y-m-d H:i \U\T\C', $expiresAt),
    ];
}

function pds_validate_password_reset_token(string $plainToken): ?array
{
    $clean = preg_replace('/[^a-f0-9]/', '', strtolower(trim($plainToken)));
    if ($clean === '' || strlen($clean) < 16) {
        return null;
    }
    $hash = hash('sha256', $clean);
    $now  = time();

    $tokens = pds_read_json(PDS_PRIVATE_RESET_TOKENS_FILE, []);
    if (!is_array($tokens)) {
        return null;
    }

    foreach ($tokens as $entry) {
        if (!is_array($entry)) continue;
        if (!empty($entry['used_at'])) continue;
        if ((int)($entry['expires_at'] ?? 0) <= $now) continue;
        if (hash_equals((string)($entry['token_hash'] ?? ''), $hash)) {
            $uid = (string)($entry['user_id'] ?? '');
            $users = pds_load_rbac_users();
            if ($uid !== '' && isset($users[$uid]) && !empty($users[$uid]['active'])) {
                return [
                    'user_id'    => $uid,
                    'user'       => $users[$uid],
                    'expires_at' => (int)$entry['expires_at'],
                ];
            }
        }
    }
    return null;
}

function pds_consume_password_reset_token(string $plainToken, string $newPassword): array
{
    if (strlen($newPassword) < 8) {
        return ['ok' => false, 'error' => 'New password must be at least 8 characters long.'];
    }

    $clean = preg_replace('/[^a-f0-9]/', '', strtolower(trim($plainToken)));
    if ($clean === '') {
        return ['ok' => false, 'error' => 'Invalid one-time reset token.'];
    }
    $hash = hash('sha256', $clean);
    $now  = time();

    $tokens = pds_read_json(PDS_PRIVATE_RESET_TOKENS_FILE, []);
    if (!is_array($tokens)) {
        return ['ok' => false, 'error' => 'Reset token not found.'];
    }

    $matchedIdx = null;
    $targetUid  = '';
    foreach ($tokens as $idx => $entry) {
        if (!is_array($entry)) continue;
        if (!empty($entry['used_at'])) continue;
        if ((int)($entry['expires_at'] ?? 0) <= $now) continue;
        if (hash_equals((string)($entry['token_hash'] ?? ''), $hash)) {
            $matchedIdx = $idx;
            $targetUid  = (string)($entry['user_id'] ?? '');
            break;
        }
    }

    if ($matchedIdx === null || $targetUid === '') {
        return ['ok' => false, 'error' => 'This one-time reset link is invalid, expired, or has already been used.'];
    }

    if (!pds_set_user_password($targetUid, $newPassword)) {
        return ['ok' => false, 'error' => 'Could not update password for the target account.'];
    }

    // Mark token consumed (one-time use)
    $tokens[$matchedIdx]['used_at'] = $now;
    pds_write_json_atomic(PDS_PRIVATE_RESET_TOKENS_FILE, $tokens);

    $users = pds_load_rbac_users();
    return [
        'ok'      => true,
        'user_id' => $targetUid,
        'user'    => $users[$targetUid] ?? null,
    ];
}