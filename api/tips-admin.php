<?php
// ============================================================================
// api/tips-admin.php — Legacy Entry Point Redirecting to Unified BAU Admin Hub
// ============================================================================
if (isset($_GET['logout'])) {
    header('Location: admin.php?logout=1', true, 302);
    exit;
}

header('Location: admin.php?tab=tips', true, 302);
exit;