<?php
// ==========================================================================
// admin/stats.php — Conversion & Funnel Analytics Dashboard (RBAC-Protected)
// ==========================================================================
// CONTENTS & SECTIONS:
//   1. Auth Gate, RBAC Permission Check & Counter Reset Handler
//   2. Private Ledger Aggregation (site-metrics.json, offers-metrics.json, tips-metrics.json, tips-config.json)
//   3. KPI Summary Cards (Form Submissions, WhatsApp Taps, Phone Call Taps)
//   4. Breakdown Tables (Leads by Instructor/Funnel & Sortable Tip Helpfulness + A/B Split Votes)
//   5. Client-Side Table Column Sorting Script
// ==========================================================================

require_once __DIR__ . '/includes/auth-layout.php';
pds_ensure_directories();

$statsPermissionError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_metrics') {
  if (pds_verify_csrf($_POST['csrf_token'] ?? '')) {
    if (!pds_can('reset_metrics')) {
      $statsPermissionError = pds_permission_warning_html('reset_metrics', 'reset conversion counters');
    } else {
      pds_write_json_atomic(PDS_PRIVATE_SITE_METRICS_FILE, []);
      pds_write_json_atomic(PDS_PRIVATE_OFFER_METRICS_FILE, []);
      header('Location: stats.php?reset=1');
      exit;
    }
  }
}

$siteMetrics  = pds_read_json(PDS_PRIVATE_SITE_METRICS_FILE, []);
$offerMetrics = pds_read_json(PDS_PRIVATE_OFFER_METRICS_FILE, []);
$votes        = pds_read_json(PDS_PRIVATE_VOTES_FILE, []);
$managedTips  = pds_read_json(PDS_PRIVATE_TIPS_FILE, []);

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
$adiCoaching    = $siteMetrics['adi_coaching'] ?? [];
$adiFunnel      = $adiCoaching['funnel'] ?? [];
$adiToggles     = $adiCoaching['toggles'] ?? [];

pds_render_admin_header('Conversion & Funnel Stats', 'stats');
?>

<?php if (!pds_can('stats')): ?>
  <section class="admin-section">
    <div class="card card-accent-top" style="border-top-color:#a63232;">
      <span class="eyebrow">Role-Based Access Control</span>
      <h2>Permission Required</h2>
      <p><?= pds_permission_warning_html('stats', 'view Conversion & Funnel Analytics') ?></p>
    </div>
  </section>
  <?php pds_render_admin_footer(); exit; ?>
<?php endif; ?>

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

  .stats-ab-breakdown {
    margin-top: 0.45rem;
    padding: 0.45rem 0.6rem;
    border-radius: 8px;
    background: #faf8ff;
    border: 1px solid #e9d5ff;
    font-size: 0.78rem;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
  }

  .stats-ab-line {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    flex-wrap: wrap;
  }
</style>

<section class="admin-section">
  <div class="admin-section-head">
    <div>
      <span class="eyebrow">Private Analytics Ledger</span>
      <h1>Conversion &amp; Funnel Analytics</h1>
      <p class="text-muted">Reads exclusively from locked <code>admin/data/metrics/</code> and <code>admin/data/config/tips-config.json</code>.</p>
    </div>
    <?php if (pds_can('reset_metrics')): ?>
      <form method="post" onsubmit="return confirm('Reset all recorded site & offer conversion counters?');">
        <input type="hidden" name="csrf_token" value="<?= pds_csrf_token() ?>">
        <input type="hidden" name="action" value="reset_metrics">
        <button type="submit" class="btn btn-sm btn-secondary">Reset Counters</button>
      </form>
    <?php endif; ?>
  </div>

  <?php if ($statsPermissionError !== ''): ?>
    <div class="admin-alert admin-alert-error"><?= $statsPermissionError ?></div>
  <?php endif; ?>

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
        <?php if (pds_can('tips')): ?>
          <a href="index.php?tab=tips" class="btn btn-sm btn-secondary">Manage Tips &rarr;</a>
        <?php endif; ?>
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

            $hasVariantData = isset($votes[$tidStr]['variants']['B']) && (
              (int)($votes[$tidStr]['variants']['B']['opens'] ?? 0) > 0 ||
              (int)($votes[$tidStr]['variants']['B']['good'] ?? 0) > 0 ||
              (int)($votes[$tidStr]['variants']['B']['bad'] ?? 0) > 0
            );
            $isAb = ($meta !== null && !empty($meta['ab_enabled'])) || $hasVariantData;

            $varA = $votes[$tidStr]['variants']['A'] ?? ['opens' => $opens, 'good' => $good, 'bad' => $bad];
            $varB = $votes[$tidStr]['variants']['B'] ?? ['opens' => 0, 'good' => 0, 'bad' => 0];

            $aOpens   = (int)($varA['opens'] ?? 0);
            $aGood    = (int)($varA['good'] ?? 0);
            $aBad     = (int)($varA['bad'] ?? 0);
            $aDenom   = $aOpens > 0 ? $aOpens : ($aGood + $aBad);
            $aGoodPct = $aDenom > 0 ? round(($aGood / $aDenom) * 100, 1) : 0;

            $bOpens   = (int)($varB['opens'] ?? 0);
            $bGood    = (int)($varB['good'] ?? 0);
            $bBad     = (int)($varB['bad'] ?? 0);
            $bDenom   = $bOpens > 0 ? $bOpens : ($bGood + $bBad);
            $bGoodPct = $bDenom > 0 ? round(($bGood / $bDenom) * 100, 1) : 0;

            $leader = null;
            if ($isAb && $aDenom >= 5 && $bDenom >= 5 && abs($aGoodPct - $bGoodPct) >= 5.0) {
              $leader = ($bGoodPct > $aGoodPct) ? 'B' : 'A';
            }

            $isRetired = $meta !== null && !empty($meta['retired']);
            $isActive  = $meta !== null && !$isRetired && !empty($meta['active']);

            $tipRows[] = [
              'id'        => $tidStr,
              'title'     => $meta !== null ? trim((string)($meta['title'] ?? '')) : '',
              'titleB'    => $meta !== null ? trim((string)($meta['title_b'] ?? '')) : '',
              'exists'    => $meta !== null,
              'retired'   => $isRetired,
              'active'    => $isActive,
              'isAb'      => $isAb,
              'leader'    => $leader,
              'opens'     => $opens,
              'good'      => $good,
              'bad'       => $bad,
              'goodPct'   => $goodPct,
              'badPct'    => $badPct,
              'hasDenom'  => $denom > 0,
              'aOpens'    => $aOpens,
              'aGood'     => $aGood,
              'aBad'      => $aBad,
              'aGoodPct'  => $aGoodPct,
              'bOpens'    => $bOpens,
              'bGood'     => $bGood,
              'bBad'      => $bBad,
              'bGoodPct'  => $bGoodPct,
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

                    <?php if ($row['isAb']): ?>
                      <span style="padding:0.12rem 0.5rem; border-radius:999px; font-size:0.71rem; font-weight:800; background:#ede9fe; color:#5b21b6;">A/B</span>
                    <?php endif; ?>
                  </div>

                  <?php if ($row['title'] !== ''): ?>
                    <div style="font-size:0.86rem; font-weight:600; color:var(--text-main); line-height:1.35;">
                      <?= htmlspecialchars($row['title'], ENT_QUOTES, 'UTF-8') ?>
                    </div>
                  <?php endif; ?>

                  <?php if ($row['isAb']): ?>
                    <div class="stats-ab-breakdown">
                      <div class="stats-ab-line">
                        <span>
                          <strong style="color:#2f5939;">Variant A:</strong>
                          <?= $row['aOpens'] ?> opens &bull; <?= $row['aGood'] ?> &#128077; (<?= $row['aGoodPct'] ?>%) &bull; <?= $row['aBad'] ?> &#128078;
                        </span>
                        <?php if ($row['leader'] === 'A'): ?>
                          <span style="padding:0.08rem 0.45rem; border-radius:999px; font-size:0.69rem; font-weight:800; background:#dcfce7; color:#166534;">Leading</span>
                        <?php endif; ?>
                      </div>
                      <div class="stats-ab-line">
                        <span>
                          <strong style="color:#5b21b6;">Variant B:</strong>
                          <?= $row['bOpens'] ?> opens &bull; <?= $row['bGood'] ?> &#128077; (<?= $row['bGoodPct'] ?>%) &bull; <?= $row['bBad'] ?> &#128078;
                        </span>
                        <?php if ($row['leader'] === 'B'): ?>
                          <span style="padding:0.08rem 0.45rem; border-radius:999px; font-size:0.69rem; font-weight:800; background:#ede9fe; color:#5b21b6;">Leading</span>
                        <?php endif; ?>
                      </div>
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
  <div class="card" style="margin-top:1.5rem;">
    <span class="eyebrow">ADI Coaching Funnel</span>
    <h3>Part 3 &amp; Standards Check Coaching Metrics</h3>
    <div class="grid-2" style="margin-top:0.75rem; margin-bottom:1rem;">
      <div>
        <div class="text-muted" style="font-size:0.85rem;">Enquiry Form CTA Clicks</div>
        <strong style="font-size:1.35rem; color:var(--text-main);"><?= (int)($adiFunnel['cta_enquiry'] ?? 0) ?></strong>
      </div>
      <div>
        <div class="text-muted" style="font-size:0.85rem;">WhatsApp CTA Clicks</div>
        <strong style="font-size:1.35rem; color:var(--text-main);"><?= (int)($adiFunnel['cta_whatsapp'] ?? 0) ?></strong>
      </div>
      <div>
        <div class="text-muted" style="font-size:0.85rem;">Messages Sent</div>
        <strong style="font-size:1.35rem; color:var(--text-main);"><?= (int)($adiFunnel['send_message'] ?? 0) ?></strong>
      </div>
      <div>
        <div class="text-muted" style="font-size:0.85rem;">Competency Toggles</div>
        <strong style="font-size:1.35rem; color:var(--text-main);"><?= (int)($adiToggles['total'] ?? 0) ?></strong>
      </div>
    </div>

    <?php if (!empty($adiToggles['by_competency'])): ?>
      <table class="admin-table">
        <thead>
          <tr>
            <th>Competency</th>
            <th>Toggles</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($adiToggles['by_competency'] as $compKey => $compCnt): ?>
            <tr>
              <td><code><?= htmlspecialchars((string)$compKey, ENT_QUOTES, 'UTF-8') ?></code></td>
              <td><?= (int)$compCnt ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <p class="text-muted" style="margin-bottom:0;">No ADI coaching toggle or funnel events recorded yet.</p>
    <?php endif; ?>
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