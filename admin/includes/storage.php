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

// Secret Config (protected in /api/)
if (!defined('PDS_CONFIG_FILE')) define('PDS_CONFIG_FILE', PDS_API_DIR . '/config.php');

// Module Config Files: <module>-config.json
if (!defined('PDS_PRIVATE_SITE_CONFIG_FILE')) define('PDS_PRIVATE_SITE_CONFIG_FILE', PDS_CONFIG_DATA_DIR . '/services-config.json');
if (!defined('PDS_PRIVATE_TIPS_FILE'))        define('PDS_PRIVATE_TIPS_FILE', PDS_CONFIG_DATA_DIR . '/tips-config.json');
if (!defined('PDS_PRIVATE_OFFERS_FILE'))      define('PDS_PRIVATE_OFFERS_FILE', PDS_CONFIG_DATA_DIR . '/offers-config.json');
if (!defined('PDS_PRIVATE_INSTRUCTORS_FILE')) define('PDS_PRIVATE_INSTRUCTORS_FILE', PDS_CONFIG_DATA_DIR . '/instructors-config.json');
if (!defined('PDS_PRIVATE_THEME_FILE'))       define('PDS_PRIVATE_THEME_FILE', PDS_CONFIG_DATA_DIR . '/theme-config.json');

// Module Metrics Files: <module>-metrics.json
if (!defined('PDS_PRIVATE_SITE_METRICS_FILE'))   define('PDS_PRIVATE_SITE_METRICS_FILE', PDS_METRICS_DATA_DIR . '/site-metrics.json');
if (!defined('PDS_PRIVATE_VOTES_FILE'))          define('PDS_PRIVATE_VOTES_FILE', PDS_METRICS_DATA_DIR . '/tips-metrics.json');
if (!defined('PDS_PRIVATE_OFFER_METRICS_FILE'))  define('PDS_PRIVATE_OFFER_METRICS_FILE', PDS_METRICS_DATA_DIR . '/offers-metrics.json');
if (!defined('PDS_PRIVATE_REVIEWS_FILE'))        define('PDS_PRIVATE_REVIEWS_FILE', PDS_METRICS_DATA_DIR . '/reviews-metrics.json');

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
            'id'     => $resolvedId,
            'scope'  => (string)($tip['scope'] ?? 'page'),
            'target' => (string)($tip['target'] ?? ''),
            'active' => true,
            'title'  => (string)($tip['title'] ?? ''),
            'body'   => (string)($tip['body'] ?? ''),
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

function pds_publish_public_instructors(array $cleanInstructors): bool
{
    pds_ensure_directories();
    pds_create_module_backup('instructors', PDS_PUBLIC_INSTRUCTORS_FILE);

    $okPrivate  = pds_write_json_atomic(PDS_PRIVATE_INSTRUCTORS_FILE, $cleanInstructors);
    $jsonPretty = json_encode($cleanInstructors, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($jsonPretty === false) {
        return false;
    }

    $jsContent = "// Auto-generated by Peebles Driving School Admin Portal\n"
        . "// Master source: admin/data/config/instructors-config.json\n"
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