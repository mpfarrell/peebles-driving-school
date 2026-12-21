<?php

declare(strict_types=1);

// Create a unique isolated temp root for this test run before storage.php loads
$testRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pds-metrics-test-' . uniqid('', true);

define('PDS_ROOT_DIR', $testRoot);
define('PDS_ADMIN_DIR', $testRoot . '/admin');
define('PDS_PRIVATE_DATA_DIR', PDS_ADMIN_DIR . '/data');
define('PDS_CONFIG_DATA_DIR', PDS_PRIVATE_DATA_DIR . '/config');
define('PDS_METRICS_DATA_DIR', PDS_PRIVATE_DATA_DIR . '/metrics');
define('PDS_BACKUPS_DATA_DIR', PDS_PRIVATE_DATA_DIR . '/backups');
define('PDS_PUBLIC_DATA_DIR', $testRoot . '/data');
define('PDS_API_DIR', $testRoot . '/api');
define('PDS_CSS_DIR', $testRoot . '/css');
define('PDS_JS_DIR', $testRoot . '/js');

require_once __DIR__ . '/../admin/includes/storage.php';
pds_ensure_directories();

register_shutdown_function(static function () use ($testRoot): void {
    if (!is_dir($testRoot)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($testRoot, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($testRoot);
});