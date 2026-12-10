<?php
// ==========================================================================
// admin/includes/paths.php — Centralised Private vs. Public Path Registry
// ==========================================================================

define('PDS_ROOT_DIR', realpath(__DIR__ . '/../../'));
define('PDS_ADMIN_DIR', PDS_ROOT_DIR . '/admin');
define('PDS_PRIVATE_DATA_DIR', PDS_ADMIN_DIR . '/data');
define('PDS_PUBLIC_DATA_DIR', PDS_ROOT_DIR . '/data');
define('PDS_API_DIR', PDS_ROOT_DIR . '/api');
define('PDS_CSS_DIR', PDS_ROOT_DIR . '/css');
define('PDS_JS_DIR', PDS_ROOT_DIR . '/js');

// Shared Credentials / Config (stays protected in /api/)
define('PDS_CONFIG_FILE', PDS_API_DIR . '/config.php');

// Private Admin State & Backups (100% blocked via admin/data/.htaccess)
define('PDS_PRIVATE_THEME_FILE', PDS_PRIVATE_DATA_DIR . '/theme.json');
define('PDS_PRIVATE_OFFERS_FILE', PDS_PRIVATE_DATA_DIR . '/offers.json');
define('PDS_PRIVATE_TIPS_FILE', PDS_PRIVATE_DATA_DIR . '/managed-tips.json');
define('PDS_PRIVATE_VOTES_FILE', PDS_PRIVATE_DATA_DIR . '/votes.json');
define('PDS_PRIVATE_SITE_METRICS_FILE', PDS_PRIVATE_DATA_DIR . '/site-metrics.json');
define('PDS_PRIVATE_OFFER_METRICS_FILE', PDS_PRIVATE_DATA_DIR . '/offer-metrics.json');
define('PDS_BACKUP_SITE_CONFIG_FILE', PDS_PRIVATE_DATA_DIR . '/site-config.backup.js');
define('PDS_BACKUP_THEME_CSS_FILE', PDS_PRIVATE_DATA_DIR . '/theme-overrides.backup.css');


// Published Public Read-Only Artifacts (safe for browser fetch/link)
define('PDS_PUBLIC_OFFERS_FILE', PDS_PUBLIC_DATA_DIR . '/public-offers.json');
define('PDS_PUBLIC_TIPS_FILE', PDS_PUBLIC_DATA_DIR . '/public-tips.json');
define('PDS_PUBLIC_VOTES_FILE', PDS_PUBLIC_DATA_DIR . '/public-votes.json');
define('PDS_PUBLIC_THEME_CSS_FILE', PDS_CSS_DIR . '/theme-overrides.css');
define('PDS_PUBLIC_SITE_CONFIG_FILE', PDS_JS_DIR . '/site-config.js');
define('PDS_PUBLIC_INSTRUCTORS_FILE', PDS_JS_DIR . '/instructors.js');

/**
 * Ensure private and public data directories exist before reading/writing.
 */
function pds_ensure_directories(): void {
    foreach ([PDS_PRIVATE_DATA_DIR, PDS_PUBLIC_DATA_DIR] as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
    }
}

/**
 * Atomic JSON write using temp file + rename to prevent partial reads.
 */
function pds_write_json_atomic(string $filePath, $data): bool {
    pds_ensure_directories();
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }
    $tmpFile = $filePath . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if (@file_put_contents($tmpFile, $json . "\n", LOCK_EX) === false) {
        return false;
    }
    return @rename($tmpFile, $filePath);
}

/**
 * Read JSON safely with fallback default.
 */
function pds_read_json(string $filePath, $default = []) {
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

/**
 * Publish sanitized read-only vote counts to data/public-votes.json.
 */
function pds_publish_public_votes(array $privateVotes): bool {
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

/**
 * Publish active, non-sensitive tips to data/public-tips.json.
 */
function pds_publish_public_tips(array $privateTips): bool {
    $sanitized = [];
    foreach ($privateTips as $tipId => $tip) {
        if (!is_array($tip)) continue;
        $sanitized[(string)$tipId] = [
            'id'     => (string)($tip['id'] ?? $tipId),
            'active' => ($tip['active'] ?? true) !== false,
            'title'  => (string)($tip['title'] ?? ''),
            'body'   => (string)($tip['body'] ?? ''),
            'stage'  => isset($tip['stage']) ? (int)$tip['stage'] : null,
            'minor'  => isset($tip['minor']) ? (int)$tip['minor'] : null,
        ];
    }
    return pds_write_json_atomic(PDS_PUBLIC_TIPS_FILE, $sanitized);
}

/**
 * Publish active, non-sensitive offers to data/public-offers.json.
 */
function pds_publish_public_offers(array $privateOffers): bool {
    $sanitized = [];
    foreach ($privateOffers as $offer) {
        if (!is_array($offer)) continue;
        if (($offer['active'] ?? true) === false) continue;
        $sanitized[] = [
            'id'          => (string)($offer['id'] ?? ''),
            'active'      => true,
            'badge'       => (string)($offer['badge'] ?? ''),
            'title'       => (string)($offer['title'] ?? ''),
            'subtitle'    => (string)($offer['subtitle'] ?? ''),
            'price'       => (string)($offer['price'] ?? ''),
            'original'    => (string)($offer['original'] ?? ''),
            'description' => (string)($offer['description'] ?? ''),
            'terms'       => $offer['terms'] ?? [],
            'expires'     => (string)($offer['expires'] ?? ''),
            'instructor'  => (string)($offer['instructor'] ?? 'all'),
            'ctaLabel'    => (string)($offer['ctaLabel'] ?? 'Claim Offer'),
        ];
    }
    return pds_write_json_atomic(PDS_PUBLIC_OFFERS_FILE, $sanitized);
}