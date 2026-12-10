<?php
// ==========================================================================
// admin/stats.php — Conversion & Funnel Analytics Dashboard
// ==========================================================================

require_once __DIR__ . '/includes/_admin-layout.php';
pds_ensure_directories();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_metrics') {
    if (pds_verify_csrf($_POST['csrf_token'] ?? '')) {
        pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, []);
        pds_write_json_atomic(PDS_PRIVATE_OFFER_METRICS_FILE, []);
        header('Location: stats.php?reset=1');
        exit;
    }
}

$siteMetrics  = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
$offerMetrics = pds_read_json(PDS_PRIVATE_OFFER_METRICS_FILE, []);
$votes        = pds_read_json(PDS_PRIVATE_VOTES_FILE, []);

$leadsByChannel = $siteMetrics['leads']['by_channel'] ?? [];
$leadsByInst    = $siteMetrics['leads']['by_instructor'] ?? [];
$leadsByPage    = $siteMetrics['leads']['by_page'] ?? [];
$tipEvents      = $siteMetrics['instructor_tip'] ?? [];

pds_render_admin_header('Conversion & Funnel Stats', 'stats');
?>

<section class="admin-section">
  <div class="admin-section-head">
    <div>
      <span class="eyebrow">Private Analytics Ledger</span>
      <h1>Conversion &amp; Funnel Analytics</h1>
      <p class="text-muted">Reads exclusively from locked <code>admin/data/site-metrics.json</code>, <code>offer-metrics.json</code>, and <code>votes.json</code>.</p>
    </div>
    <form method="post" onsubmit="return confirm('Reset all recorded site & offer conversion counters?');">
      <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
      <input type="hidden" name="action" value="reset_metrics">
      <button type="submit" class="btn btn-sm btn-secondary">Reset Counters</button>
    </form>
  </div>

  <?php if (isset($_GET['reset'])): ?>
    <div class="admin-alert admin-alert-success">Metrics counters cleared.</div>
  <?php endif; ?>

  <div class="grid-3" style="margin-bottom:1.5rem;">
    <div class="card card-accent-top">
      <span class="eyebrow">Form Submissions</span>
      <h2><?= (int)($leadsByChannel['form_submit'] ?? 0) ?></h2>
      <p class="text-muted">Completed contact enquiries</p>
    </div>
    <div class="card card-accent-top">
      <span class="eyebrow">WhatsApp Taps</span>
      <h2><?= (int)($leadsByChannel['whatsapp'] ?? 0) ?></h2>
      <p class="text-muted">Unique session WhatsApp clicks</p>
    </div>
    <div class="card card-accent-top">
      <span class="eyebrow">Phone Call Taps</span>
      <h2><?= (int)($leadsByChannel['phone'] ?? 0) ?></h2>
      <p class="text-muted">Unique session tel: clicks</p>
    </div>
  </div>

  <div class="grid-2">
    <div class="card">
      <h3>Leads by Instructor / Funnel</h3>
      <table class="admin-table">
        <thead><tr><th>Target</th><th>Total Interactions</th></tr></thead>
        <tbody>
          <?php if (empty($leadsByInst)): ?>
            <tr><td colspan="2" class="text-muted">No lead events recorded yet.</td></tr>
          <?php else: foreach ($leadsByInst as $k => $v): ?>
            <tr><td><code><?= htmlspecialchars((string)$k) ?></code></td><td><?= (int)$v ?></td></tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <div class="card">
      <h3>Instructor Tip Helpfulness Votes</h3>
      <table class="admin-table">
        <thead><tr><th>Tip ID</th><th>Opens</th><th>Helpful</th><th>Not Helpful</th></tr></thead>
        <tbody>
          <?php
          $allTipKeys = array_unique(array_merge(array_keys($votes), array_keys($tipEvents['opens'] ?? [])));
          if (empty($allTipKeys)): ?>
            <tr><td colspan="4" class="text-muted">No tip interactions recorded yet.</td></tr>
          <?php else: foreach ($allTipKeys as $tid):
            $opens = (int)($tipEvents['opens'][$tid] ?? 0);
            $good  = (int)($votes[$tid]['good'] ?? 0);
            $bad   = (int)($votes[$tid]['bad'] ?? 0);
          ?>
            <tr>
              <td><code><?= htmlspecialchars((string)$tid) ?></code></td>
              <td><?= $opens ?></td>
              <td><?= $good ?></td>
              <td><?= $bad ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<?php pds_render_admin_footer(); ?>