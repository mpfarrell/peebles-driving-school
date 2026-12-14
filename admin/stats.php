<?php
// ==========================================================================
// admin/stats.php — Conversion & Funnel Analytics Dashboard
// ==========================================================================
// CONTENTS & SECTIONS:
//   1. Auth Gate, Directory Bootstrap & Counter Reset Handler
//   2. Private Ledger Aggregation (site-metrics.json, offer-metrics.json, votes.json, managed-tips.json)
//   3. KPI Summary Cards (Form Submissions, WhatsApp Taps, Phone Call Taps)
//   4. Breakdown Tables (Leads by Instructor/Funnel & Sortable Tip Helpfulness Votes)
//   5. Client-Side Table Column Sorting Script
// ==========================================================================

require_once __DIR__ . '/includes/auth-layout.php';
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
$managedTips  = pds_read_json(PDS_PRIVATE_TIPS_FILE, []);

// Index managed tips by ID so retired & paused tips resolve their title and status
$tipsById = [];
if (is_array($managedTips)) {
  foreach ($managedTips as $k => $t) {
    if (!is_array($t)) continue;
    $tid = trim((string)($t['id'] ?? (is_string($k) ? $k : '')));
    if ($tid !== '') {
      $tipsById[$tid] = $t;
    }
  }
}

$leadsByChannel = $siteMetrics['leads']['by_channel'] ?? [];
$leadsByInst    = $siteMetrics['leads']['by_instructor'] ?? [];
$leadsByPage    = $siteMetrics['leads']['by_page'] ?? [];
$tipEvents      = $siteMetrics['instructor_tip'] ?? [];
$onlineBookings = $siteMetrics['online_booking'] ?? [];

pds_render_admin_header('Conversion & Funnel Stats', 'stats');
?>

<style>
  .stats-sort-btn {
    appearance: none;
    background: none;
    border: 0;
    padding: 0;
    margin: 0;
    font: inherit;
    font-weight: 700;
    color: inherit;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    white-space: nowrap;
  }

  .stats-sort-btn:hover {
    color: var(--brand-sage-dark, #2f5939);
  }

  .stats-sort-arrow {
    font-size: 0.72rem;
    opacity: 0.45;
  }

  .stats-sort-btn.is-sorted .stats-sort-arrow {
    opacity: 1;
    color: var(--brand-sage-dark, #2f5939);
  }
</style>

<section class="admin-section">
  <div class="admin-section-head">
    <div>
      <span class="eyebrow">Private Analytics Ledger</span>
      <h1>Conversion &amp; Funnel Analytics</h1>
      <p class="text-muted">Reads exclusively from locked <code>admin/data/site-metrics.json</code>, <code>offer-metrics.json</code>, <code>votes.json</code>, and <code>managed-tips.json</code>.</p>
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

  <div class="grid-2" style="align-items:start;">
    <div class="card">
      <h3>Leads by Instructor / Funnel</h3>
      <table class="admin-table">
        <thead>
          <tr>
            <th>Target</th>
            <th>Total Interactions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($leadsByInst)): ?>
            <tr>
              <td colspan="2" class="text-muted">No lead events recorded yet.</td>
            </tr>
            <?php else: foreach ($leadsByInst as $k => $v): ?>
              <tr>
                <td><code><?= htmlspecialchars((string)$k, ENT_QUOTES, 'UTF-8') ?></code></td>
                <td><?= (int)$v ?></td>
              </tr>
          <?php endforeach;
          endif; ?>
          <?php if (!empty($onlineBookings['total'])): ?>
            <tr>
              <td><code>online_booking</code> <span class="text-muted">(total diary clicks)</span></td>
              <td><strong><?= (int)$onlineBookings['total'] ?></strong></td>
            </tr>
            <?php foreach (($onlineBookings['by_duration'] ?? []) as $mins => $cnt): ?>
              <tr>
                <td style="padding-left:1.5rem;" class="text-muted">&hookrightarrow; <?= (int)$mins ?> mins</td>
                <td><?= (int)$cnt ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="card">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:0.75rem;">
        <h3 style="margin:0;">Instructor Tip Helpfulness Votes</h3>
        <a href="index.php?tab=tips" class="btn btn-sm btn-secondary">Manage Tips &rarr;</a>
      </div>
      <table class="admin-table" id="tipVotesTable">
        <thead>
          <tr>
            <th>
              <button type="button" class="stats-sort-btn" data-sort-key="id" data-sort-type="text" data-default-dir="asc">
                Tip <span class="stats-sort-arrow" aria-hidden="true">&#8693;</span>
              </button>
            </th>
            <th>
              <button type="button" class="stats-sort-btn is-sorted" data-sort-key="opens" data-sort-type="num" data-default-dir="desc">
                Opens <span class="stats-sort-arrow" aria-hidden="true">&#9660;</span>
              </button>
            </th>
            <th>
              <button type="button" class="stats-sort-btn" data-sort-key="good" data-sort-type="num" data-default-dir="desc">
                Helpful <span class="stats-sort-arrow" aria-hidden="true">&#8693;</span>
              </button>
            </th>
            <th>
              <button type="button" class="stats-sort-btn" data-sort-key="bad" data-sort-type="num" data-default-dir="desc">
                Not Helpful <span class="stats-sort-arrow" aria-hidden="true">&#8693;</span>
              </button>
            </th>
          </tr>
        </thead>
        <tbody id="tipVotesTbody">
          <?php
          $allTipKeys = array_unique(array_merge(
            array_keys(is_array($votes) ? $votes : []),
            array_keys(is_array($tipEvents['opens'] ?? null) ? $tipEvents['opens'] : [])
          ));

          $tipRows = [];
          foreach ($allTipKeys as $tid) {
            $tidStr   = (string)$tid;
            $meta     = $tipsById[$tidStr] ?? null;
            $opens    = max((int)($tipEvents['opens'][$tidStr] ?? 0), (int)($votes[$tidStr]['opens'] ?? 0));
            $good     = (int)($votes[$tidStr]['good'] ?? 0);
            $bad      = (int)($votes[$tidStr]['bad'] ?? 0);
            $denom    = $opens > 0 ? $opens : ($good + $bad);
            $goodPct  = $denom > 0 ? round(($good / $denom) * 100, 1) : 0;
            $badPct   = $denom > 0 ? round(($bad / $denom) * 100, 1) : 0;

            $isRetired = $meta !== null && !empty($meta['retired']);
            $isActive  = $meta !== null && !$isRetired && !empty($meta['active']);

            $tipRows[] = [
              'id'        => $tidStr,
              'title'     => $meta !== null ? trim((string)($meta['title'] ?? '')) : '',
              'exists'    => $meta !== null,
              'retired'   => $isRetired,
              'active'    => $isActive,
              'opens'     => $opens,
              'good'      => $good,
              'bad'       => $bad,
              'goodPct'   => $goodPct,
              'badPct'    => $badPct,
              'hasDenom'  => $denom > 0,
            ];
          }

          usort($tipRows, static function (array $a, array $b): int {
            return ($b['opens'] <=> $a['opens'])
              ?: ($b['good'] <=> $a['good'])
              ?: strcmp($a['id'], $b['id']);
          });

          if (empty($tipRows)): ?>
            <tr>
              <td colspan="4" class="text-muted">No tip interactions recorded yet.</td>
            </tr>
            <?php else: foreach ($tipRows as $row): ?>
              <tr
                data-id="<?= htmlspecialchars(strtolower($row['id']), ENT_QUOTES, 'UTF-8') ?>"
                data-opens="<?= $row['opens'] ?>"
                data-good="<?= $row['good'] ?>"
                data-bad="<?= $row['bad'] ?>"
                style="<?= $row['retired'] ? 'opacity:0.75;' : '' ?>">
                <td>
                  <div style="display:flex; align-items:center; flex-wrap:wrap; gap:0.35rem; margin-bottom:0.2rem;">
                    <code><?= htmlspecialchars($row['id'], ENT_QUOTES, 'UTF-8') ?></code>
                    <?php if (!$row['exists']): ?>
                      <span style="padding:0.12rem 0.5rem; border-radius:999px; font-size:0.72rem; font-weight:700; background:#f3f4f6; color:#4b5563;">Legacy ID</span>
                    <?php elseif ($row['retired']): ?>
                      <span style="padding:0.12rem 0.5rem; border-radius:999px; font-size:0.72rem; font-weight:700; background:#fee2e2; color:#991b1b;">Retired</span>
                    <?php elseif ($row['active']): ?>
                      <span style="padding:0.12rem 0.5rem; border-radius:999px; font-size:0.72rem; font-weight:700; background:#ebf0ec; color:#2f5939;">Live</span>
                    <?php else: ?>
                      <span style="padding:0.12rem 0.5rem; border-radius:999px; font-size:0.72rem; font-weight:700; background:#f3f4f6; color:#4b5563;">Paused</span>
                    <?php endif; ?>
                  </div>
                  <?php if ($row['title'] !== ''): ?>
                    <div style="font-size:0.86rem; font-weight:600; color:var(--text-main); line-height:1.35;">
                      <?= htmlspecialchars($row['title'], ENT_QUOTES, 'UTF-8') ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td style="white-space:nowrap; font-weight:600;"><?= $row['opens'] ?></td>
                <td style="white-space:nowrap; color:#2f5939; font-weight:700;">
                  <?= $row['good'] ?><?= $row['hasDenom'] ? ' <span style="font-weight:400; opacity:0.8;">(' . $row['goodPct'] . '%)</span>' : '' ?>
                </td>
                <td style="white-space:nowrap; color:#991b1b; font-weight:700;">
                  <?= $row['bad'] ?><?= $row['hasDenom'] ? ' <span style="font-weight:400; opacity:0.8;">(' . $row['badPct'] . '%)</span>' : '' ?>
                </td>
              </tr>
          <?php endforeach;
          endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<script>
  (function() {
    const tbody = document.getElementById('tipVotesTbody');
    const sortBtns = Array.from(document.querySelectorAll('#tipVotesTable .stats-sort-btn'));
    if (!tbody || !sortBtns.length) return;

    let currentKey = 'opens';
    let currentDir = 'desc';

    function sortRows(key, type, dir) {
      const rows = Array.from(tbody.querySelectorAll('tr[data-id]'));
      if (!rows.length) return;

      rows.sort(function(a, b) {
        let cmp = 0;
        if (type === 'num') {
          cmp = Number(a.dataset[key] || 0) - Number(b.dataset[key] || 0);
        } else {
          cmp = (a.dataset[key] || '').localeCompare(b.dataset[key] || '', undefined, {
            numeric: true
          });
        }
        if (cmp === 0) {
          cmp = (a.dataset.id || '').localeCompare(b.dataset.id || '', undefined, {
            numeric: true
          });
        }
        return dir === 'asc' ? cmp : -cmp;
      });

      rows.forEach(function(r) {
        tbody.appendChild(r);
      });
    }

    sortBtns.forEach(function(btn) {
      btn.addEventListener('click', function() {
        const key = btn.dataset.sortKey;
        const type = btn.dataset.sortType || 'num';
        const defaultDir = btn.dataset.defaultDir || 'desc';

        if (currentKey === key) {
          currentDir = currentDir === 'desc' ? 'asc' : 'desc';
        } else {
          currentKey = key;
          currentDir = defaultDir;
        }

        sortBtns.forEach(function(b) {
          const isCurrent = b === btn;
          b.classList.toggle('is-sorted', isCurrent);
          const arrow = b.querySelector('.stats-sort-arrow');
          if (arrow) {
            arrow.innerHTML = isCurrent ? (currentDir === 'asc' ? '&#9650;' : '&#9660;') : '&#8693;';
          }
        });

        sortRows(currentKey, type, currentDir);
      });
    });
  })();
</script>

<?php pds_render_admin_footer(); ?>