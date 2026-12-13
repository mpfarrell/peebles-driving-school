<?php
// ==========================================================================
// admin/includes/paths.php — Centralised Private vs. Public Path Registry
// ==========================================================================

if (!defined('PDS_ROOT_DIR')) define('PDS_ROOT_DIR', realpath(__DIR__ . '/../../'));
if (!defined('PDS_ADMIN_DIR')) define('PDS_ADMIN_DIR', PDS_ROOT_DIR . '/admin');
if (!defined('PDS_PRIVATE_DATA_DIR')) define('PDS_PRIVATE_DATA_DIR', PDS_ADMIN_DIR . '/data');
if (!defined('PDS_PUBLIC_DATA_DIR')) define('PDS_PUBLIC_DATA_DIR', PDS_ROOT_DIR . '/data');
if (!defined('PDS_API_DIR')) define('PDS_API_DIR', PDS_ROOT_DIR . '/api');
if (!defined('PDS_CSS_DIR')) define('PDS_CSS_DIR', PDS_ROOT_DIR . '/css');
if (!defined('PDS_JS_DIR')) define('PDS_JS_DIR', PDS_ROOT_DIR . '/js');

// Shared Credentials / Config (stays protected in /api/)
if (!defined('PDS_CONFIG_FILE')) define('PDS_CONFIG_FILE', PDS_API_DIR . '/config.php');

// Private Admin State & Backups (100% blocked via admin/data/.htaccess)
if (!defined('PDS_PRIVATE_THEME_FILE')) define('PDS_PRIVATE_THEME_FILE', PDS_PRIVATE_DATA_DIR . '/theme.json');
if (!defined('PDS_PRIVATE_OFFERS_FILE')) define('PDS_PRIVATE_OFFERS_FILE', PDS_PRIVATE_DATA_DIR . '/offers.json');
if (!defined('PDS_PRIVATE_TIPS_FILE')) define('PDS_PRIVATE_TIPS_FILE', PDS_PRIVATE_DATA_DIR . '/managed-tips.json');
if (!defined('PDS_PRIVATE_REVIEWS_FILE')) define('PDS_PRIVATE_REVIEWS_FILE', PDS_PRIVATE_DATA_DIR . '/reviews.json');
if (!defined('PDS_PRIVATE_INSTRUCTORS_FILE')) define('PDS_PRIVATE_INSTRUCTORS_FILE', PDS_PRIVATE_DATA_DIR . '/instructors.json');
if (!defined('PDS_PRIVATE_VOTES_FILE')) define('PDS_PRIVATE_VOTES_FILE', PDS_PRIVATE_DATA_DIR . '/votes.json');
if (!defined('PDS_PRIVATE_SITE_METRICS_FILE')) define('PDS_PRIVATE_SITE_METRICS_FILE', PDS_PRIVATE_DATA_DIR . '/site-metrics.json');
if (!defined('PDS_PRIVATE_OFFER_METRICS_FILE')) define('PDS_PRIVATE_OFFER_METRICS_FILE', PDS_PRIVATE_DATA_DIR . '/offer-metrics.json');
if (!defined('PDS_BACKUP_SITE_CONFIG_FILE')) define('PDS_BACKUP_SITE_CONFIG_FILE', PDS_PRIVATE_DATA_DIR . '/site-config.backup.js');
if (!defined('PDS_BACKUP_THEME_CSS_FILE')) define('PDS_BACKUP_THEME_CSS_FILE', PDS_PRIVATE_DATA_DIR . '/theme-overrides.backup.css');
if (!defined('PDS_BACKUP_INSTRUCTORS_FILE')) define('PDS_BACKUP_INSTRUCTORS_FILE', PDS_PRIVATE_DATA_DIR . '/instructors.backup.js');
if (!defined('PDS_BACKUP_REVIEWS_JS_FILE')) define('PDS_BACKUP_REVIEWS_JS_FILE', PDS_PRIVATE_DATA_DIR . '/reviews.backup.js');

// Compatibility aliases for earlier admin scripts
if (!defined('PDS_SITE_METRICS_FILE')) define('PDS_SITE_METRICS_FILE', PDS_PRIVATE_SITE_METRICS_FILE);
if (!defined('PDS_OFFER_METRICS_FILE')) define('PDS_OFFER_METRICS_FILE', PDS_PRIVATE_OFFER_METRICS_FILE);

// Published Public Read-Only Artifacts (safe for browser fetch/link)
if (!defined('PDS_PUBLIC_OFFERS_FILE')) define('PDS_PUBLIC_OFFERS_FILE', PDS_PUBLIC_DATA_DIR . '/public-offers.json');
if (!defined('PDS_PUBLIC_TIPS_FILE')) define('PDS_PUBLIC_TIPS_FILE', PDS_PUBLIC_DATA_DIR . '/public-tips.json');
if (!defined('PDS_PUBLIC_VOTES_FILE')) define('PDS_PUBLIC_VOTES_FILE', PDS_PUBLIC_DATA_DIR . '/public-votes.json');
if (!defined('PDS_PUBLIC_THEME_CSS_FILE')) define('PDS_PUBLIC_THEME_CSS_FILE', PDS_CSS_DIR . '/theme-overrides.css');
if (!defined('PDS_PUBLIC_SITE_CONFIG_FILE')) define('PDS_PUBLIC_SITE_CONFIG_FILE', PDS_JS_DIR . '/site-config.js');
if (!defined('PDS_PUBLIC_INSTRUCTORS_FILE')) define('PDS_PUBLIC_INSTRUCTORS_FILE', PDS_JS_DIR . '/instructors.js');
if (!defined('PDS_PUBLIC_REVIEWS_JS_FILE')) define('PDS_PUBLIC_REVIEWS_JS_FILE', PDS_JS_DIR . '/reviews.js');

/**
 * Ensure private and public data directories exist before reading/writing.
 */
if (!function_exists('pds_ensure_directories')) {
    function pds_ensure_directories(): void {
        foreach ([PDS_PRIVATE_DATA_DIR, PDS_PUBLIC_DATA_DIR] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
        }
    }
}

if (!function_exists('pds_ensure_data_dir')) {
    function pds_ensure_data_dir(): void {
        pds_ensure_directories();
    }
}

/**
 * Atomic JSON write using temp file + rename to prevent partial reads.
 */
if (!function_exists('pds_write_json_atomic')) {
    function pds_write_json_atomic(string $filePath, mixed $data): bool {
        pds_ensure_directories();
        $dir = dirname($filePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return false;
        }
        $tmpFile = $filePath . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
        if (@file_put_contents($tmpFile, $json . "\n", LOCK_EX) === false) {
            return false;
        }
        if (!@rename($tmpFile, $filePath)) {
            @unlink($tmpFile);
            return false;
        }
        return true;
    }
}

if (!function_exists('pds_write_json')) {
    function pds_write_json(string $filePath, mixed $data): bool {
        return pds_write_json_atomic($filePath, $data);
    }
}

/**
 * Read JSON safely with fallback default.
 */
if (!function_exists('pds_read_json')) {
    function pds_read_json(string $filePath, mixed $default = []) {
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
}

/**
 * Publish sanitized read-only vote counts to data/public-votes.json.
 */
if (!function_exists('pds_publish_public_votes')) {
    function pds_publish_public_votes(array $privateVotes): bool {
        $sanitized = [];
        foreach ($privateVotes as $tipId => $counts) {
            if (!is_array($counts)) continue;
            $good = max(0, (int)($counts['good'] ?? 0));
            $bad = max(0, (int)($counts['bad'] ?? 0));
            if ($good > 0 || $bad > 0) {
                $sanitized[(string)$tipId] = ['good' => $good, 'bad' => $bad];
            }
        }
        return pds_write_json_atomic(PDS_PUBLIC_VOTES_FILE, $sanitized);
    }
}

/**
 * Publish active, non-sensitive tips to data/public-tips.json as a flat array.
 */
if (!function_exists('pds_publish_public_tips')) {
    function pds_publish_public_tips(array $privateTips): bool {
        $sanitized = [];
        foreach ($privateTips as $tipId => $tip) {
            if (!is_array($tip)) continue;
            if (($tip['active'] ?? true) === false) continue;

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

            // Optional numeric stage/minor metadata for test-day tips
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
}

/**
 * Publish active, non-sensitive offers to data/public-offers.json.
 */
if (!function_exists('pds_publish_public_offers')) {
    function pds_publish_public_offers(array $privateOffers): bool {
        $sanitized = [];
        foreach ($privateOffers as $offer) {
            if (!is_array($offer)) continue;
            if (($offer['active'] ?? true) === false) continue;
            $sanitized[] = [
                'id' => (string)($offer['id'] ?? ''),
                'active' => true,
                'startDate' => (string)($offer['startDate'] ?? ''),
                'expiryDate' => (string)($offer['expiryDate'] ?? ''),
                'name' => (string)($offer['name'] ?? ''),
                'offerPrice' => (string)($offer['offerPrice'] ?? ''),
                'badge' => (string)($offer['badge'] ?? ''),
                'headline' => (string)($offer['headline'] ?? ($offer['title'] ?? '')),
                'text' => (string)($offer['text'] ?? ($offer['subtitle'] ?? '')),
                'moreText' => (string)($offer['moreText'] ?? ($offer['description'] ?? '')),
                'buttons' => is_array($offer['buttons'] ?? null) ? $offer['buttons'] : [],
                'rulesLabel' => (string)($offer['rulesLabel'] ?? 'Offer Terms & Rules'),
                'rules' => is_array($offer['rules'] ?? null) ? $offer['rules'] : (is_array($offer['terms'] ?? null) ? $offer['terms'] : []),
            ];
        }
        return pds_write_json_atomic(PDS_PUBLIC_OFFERS_FILE, $sanitized);
    }
}

/**
 * Publish Pupil Reviews config and items atomically to js/reviews.js.
 * Preserves window.PDS_REVIEWS schema and helper methods for index.html and reviews.html.
 */
if (!function_exists('pds_publish_public_reviews')) {
    function pds_publish_public_reviews(array $reviewsData): bool {
        pds_ensure_directories();
        if (is_file(PDS_PUBLIC_REVIEWS_JS_FILE) && defined('PDS_BACKUP_REVIEWS_JS_FILE')) {
            @copy(PDS_PUBLIC_REVIEWS_JS_FILE, PDS_BACKUP_REVIEWS_JS_FILE);
        }

        $cleanItems = [];
        foreach (($reviewsData['items'] ?? []) as $item) {
            if (!is_array($item) || trim((string)($item['author'] ?? '')) === '') {
                continue;
            }
            $cleanItems[] = [
                'author'   => (string)$item['author'],
                'date'     => (string)($item['date'] ?? ''),
                'category' => (string)($item['category'] ?? 'Learner Review'),
                'stars'    => max(1, min(5, (int)($item['stars'] ?? 5))),
                'text'     => (string)$item['text'],
            ];
        }

        $override = $reviewsData['reviewCountOverride'] ?? null;
        $overrideJs = ($override === null || $override === '') ? 'null' : (string)max(0, (int)$override);
        $generatedAt = gmdate('Y-m-d H:i:s \U\T\C');

        $js = "// ==========================================================================\n"
            . "// js/reviews.js — Single Source of Truth for Reviews (index.html & reviews.html)\n"
            . "// Auto-published by Admin Portal ({$generatedAt})\n"
            . "// Master source: admin/data/reviews.json\n"
            . "// ==========================================================================\n\n"
            . "window.PDS_REVIEWS = {\n"
            . "  active: " . (!empty($reviewsData['active']) ? 'true' : 'false') . ", // true = show floating hero badge on index.html; false = hide it\n"
            . "  rating: " . json_encode((string)($reviewsData['rating'] ?? '5.0'), JSON_UNESCAPED_UNICODE) . ", // Overall score shown on hero badge & reviews.html banner\n"
            . "  stars: " . max(1, min(5, (int)($reviewsData['stars'] ?? 5))) . ", // Number of filled stars (1–5) shown on hero badge & reviews.html banner\n"
            . "  reviewCountOverride: {$overrideJs}, // Leave null to count 'items' automatically, or set a number (e.g. 11)\n"
            . "  perPage: " . max(1, (int)($reviewsData['perPage'] ?? 6)) . ", // Reviews shown per page on reviews.html\n"
            . "  googleProfileUrl: " . json_encode((string)($reviewsData['googleProfileUrl'] ?? 'https://www.google.com/search?q=Peebles+Driving+School'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ",\n"
            . "  reviewsPageUrl: " . json_encode((string)($reviewsData['reviewsPageUrl'] ?? 'reviews.html'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ",\n\n"
            . "  items: " . json_encode($cleanItems, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ",\n\n"
            . "  // Automatic helpers (Do not edit below this line)\n"
            . "  get totalCount() {\n"
            . "    return this.reviewCountOverride !== null ? this.reviewCountOverride : this.items.length;\n"
            . "  },\n"
            . "  renderStars(count) {\n"
            . "    const n = Math.max(0, Math.min(5, Math.round(Number(count) || 0)));\n"
            . "    return '★'.repeat(n) + '☆'.repeat(5 - n);\n"
            . "  }\n"
            . "};\n";

        $tmpFile = PDS_PUBLIC_REVIEWS_JS_FILE . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
        if (@file_put_contents($tmpFile, $js, LOCK_EX) === false) {
            return false;
        }
        if (!@rename($tmpFile, PDS_PUBLIC_REVIEWS_JS_FILE)) {
            @unlink($tmpFile);
            return false;
        }
        return true;
    }
}