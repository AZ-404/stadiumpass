<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';

$page_title = 'Match Results & League Table';
include __DIR__ . '/includes/header.php';

$all_matches = $pdo->query("
    SELECT m.*,
           h.name AS home_name, h.logo AS home_logo, h.short_name AS home_short,
           a.name AS away_name, a.logo AS away_logo, a.short_name AS away_short
    FROM matches m
    JOIN teams h ON m.home_team_id = h.id
    JOIN teams a ON m.away_team_id = a.id
    ORDER BY m.match_date DESC, m.match_time DESC
")->fetchAll();

$teams = $pdo->query("SELECT * FROM teams ORDER BY id")->fetchAll();
$standings = compute_league_standings($teams, $all_matches);

$finished_matches = array_values(array_filter($all_matches, fn($m) => $m['status'] === 'finished'));
$upcoming_matches = array_values(array_filter($all_matches, fn($m) => $m['status'] === 'upcoming'));
usort($upcoming_matches, fn($a, $b) => strcmp($a['match_date'] . $a['match_time'], $b['match_date'] . $b['match_time']));

$total_goals = 0;
foreach ($finished_matches as $fm) {
    $total_goals += (int)($fm['home_score'] ?? 0) + (int)($fm['away_score'] ?? 0);
}
$avg_goals = count($finished_matches) > 0 ? round($total_goals / count($finished_matches), 2) : 0;
$leader = $standings[0] ?? null;
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Egyptian Premier League &middot; Results</h1>
    <p class="page-sub">Final full-time scores, stadium venues, upcoming fixtures, and live league standings.</p>
  </div>
  <div class="tab-pills" role="tablist" aria-label="Filter matches">
    <button type="button" class="tab-pill active" data-filter-tab="finished">Finished (<?= count($finished_matches) ?>)</button>
    <button type="button" class="tab-pill" data-filter-tab="upcoming">Upcoming (<?= count($upcoming_matches) ?>)</button>
    <button type="button" class="tab-pill" data-filter-tab="all">All Matches (<?= count($all_matches) ?>)</button>
  </div>
</div>

<!-- League Summary Strip -->
<div class="kpi-grid">
  <div class="kpi-card" style="--kpi-color: var(--green);">
    <div class="kpi-label">Matches Completed</div>
    <div class="kpi-value"><?= count($finished_matches) ?></div>
    <div class="kpi-sub">Season 2026 / 2027</div>
  </div>
  <div class="kpi-card" style="--kpi-color: #38BDF8;">
    <div class="kpi-label">Total Goals Scored</div>
    <div class="kpi-value"><?= $total_goals ?></div>
    <div class="kpi-sub"><?= $avg_goals ?> goals per match</div>
  </div>
  <div class="kpi-card" style="--kpi-color: #FBBF24;">
    <div class="kpi-label">League Leader</div>
    <div class="kpi-value" style="font-size:1.45rem;display:flex;align-items:center;gap:.55rem;">
      <?php if ($leader): ?>
        <img src="<?= htmlspecialchars(team_logo_path($leader['logo'])) ?>" alt="" width="26" height="26" class="club-logo-sm">
        <?= htmlspecialchars($leader['name']) ?>
      <?php else: ?>
        &mdash;
      <?php endif; ?>
    </div>
    <div class="kpi-sub"><?= $leader ? $leader['pts'] . ' pts &middot; GD ' . ($leader['gd'] >= 0 ? '+' . $leader['gd'] : $leader['gd']) : 'No data' ?></div>
  </div>
  <div class="kpi-card" style="--kpi-color: #A855F7;">
    <div class="kpi-label">Upcoming Fixtures</div>
    <div class="kpi-value"><?= count($upcoming_matches) ?></div>
    <div class="kpi-sub"><a href="booking.php?action=matches" style="color:#C084FC;">Book tickets now &rarr;</a></div>
  </div>
</div>

<div class="grid-2">
  <!-- Match Results & Fixtures -->
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;margin-bottom:1.25rem;">
      <h2 style="margin-bottom:0;">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2.2"><circle cx="12" cy="12" r="9"/><path d="M12 8l3 2.2-1.1 3.6H10.1L9 10.2z"/></svg>
        Match Center
      </h2>
      <input type="search" id="resultSearch" class="form-control" style="max-width:250px;padding:.5rem .85rem;font-size:.86rem;" placeholder="Search club or stadium...">
    </div>

    <div id="matchesList" style="display:flex;flex-direction:column;gap:.9rem;">
      <?php foreach ($all_matches as $m):
        $isFin = $m['status'] === 'finished';
        $isUp  = $m['status'] === 'upcoming';
        $hs = (int)($m['home_score'] ?? 0);
        $as = (int)($m['away_score'] ?? 0);
        $homeWin = $isFin && $hs > $as;
        $awayWin = $isFin && $as > $hs;
      ?>
        <div class="result-row"
             data-status="<?= htmlspecialchars($m['status']) ?>"
             data-search="<?= htmlspecialchars(strtolower($m['home_name'] . ' ' . $m['away_name'] . ' ' . ($m['stadium'] ?? '') . ' ' . ($m['round_name'] ?? ''))) ?>">
          <div class="result-meta">
            <span>
              <strong style="color:var(--green);"><?= htmlspecialchars($m['round_name'] ?? 'EPL') ?></strong>
              &middot; <?= htmlspecialchars($m['stadium'] ?? 'Cairo International Stadium') ?>
            </span>
            <span><?= date('D, d M Y', strtotime($m['match_date'])) ?> &middot; <?= substr($m['match_time'], 0, 5) ?></span>
          </div>

          <div class="result-matchup">
            <div class="result-team home <?= $homeWin ? 'winner' : '' ?>">
              <span><?= htmlspecialchars($m['home_name']) ?></span>
              <img src="<?= htmlspecialchars(team_logo_path($m['home_logo'])) ?>" alt="<?= htmlspecialchars($m['home_name']) ?>" width="42" height="42" class="club-logo-md">
            </div>

            <div style="text-align:center;">
              <?php if ($isFin): ?>
                <div class="score-pill"><?= $hs ?> - <?= $as ?></div>
                <div style="font-size:.7rem;font-weight:800;color:var(--green);letter-spacing:.1em;text-transform:uppercase;margin-top:.3rem;">Full Time</div>
              <?php elseif ($isUp): ?>
                <div class="time-pill"><?= substr($m['match_time'], 0, 5) ?></div>
                <div style="margin-top:.35rem;">
                  <a href="booking.php?action=seats&match_id=<?= (int)$m['id'] ?>" class="btn btn-small">Book</a>
                </div>
              <?php else: ?>
                <span class="badge badge-cancelled">Cancelled</span>
              <?php endif; ?>
            </div>

            <div class="result-team <?= $awayWin ? 'winner' : '' ?>">
              <img src="<?= htmlspecialchars(team_logo_path($m['away_logo'])) ?>" alt="<?= htmlspecialchars($m['away_name']) ?>" width="42" height="42" class="club-logo-md">
              <span><?= htmlspecialchars($m['away_name']) ?></span>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      <p id="noResultMatches" style="display:none;color:var(--text-muted);text-align:center;padding:1.5rem 0;">No matches found for this filter.</p>
    </div>
  </div>

  <!-- League Standings Table -->
  <div class="card">
    <h2>
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#FBBF24" stroke-width="2.2"><path d="M6 9H4a2 2 0 0 1-2-2V5h4M18 9h2a2 2 0 0 0 2-2V5h-4M6 4h12v6a6 6 0 0 1-12 0V4zM12 16v4M8 20h8"/></svg>
      EPL Standings
    </h2>
    <div class="table-wrap">
      <table class="data" style="font-size:.86rem;">
        <thead>
          <tr>
            <th>#</th>
            <th>Club</th>
            <th>P</th>
            <th>W</th>
            <th>D</th>
            <th>L</th>
            <th>GD</th>
            <th>Pts</th>
            <th>Form</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($standings as $idx => $s): ?>
            <tr>
              <td>
                <strong style="color:<?= $idx === 0 ? '#FBBF24' : ($idx < 3 ? 'var(--green)' : 'var(--text-muted)') ?>;">
                  <?= $idx + 1 ?>
                </strong>
              </td>
              <td>
                <span class="club-inline">
                  <img src="<?= htmlspecialchars(team_logo_path($s['logo'])) ?>" alt="" width="26" height="26" class="club-logo-sm">
                  <span><?= htmlspecialchars($s['name']) ?></span>
                </span>
              </td>
              <td><?= $s['p'] ?></td>
              <td><?= $s['w'] ?></td>
              <td><?= $s['d'] ?></td>
              <td><?= $s['l'] ?></td>
              <td style="color:<?= $s['gd'] > 0 ? '#34D399' : ($s['gd'] < 0 ? '#F87171' : 'var(--text-muted)') ?>;">
                <?= $s['gd'] > 0 ? '+' . $s['gd'] : $s['gd'] ?>
              </td>
              <td><strong style="color:var(--green);font-size:.95rem;"><?= $s['pts'] ?></strong></td>
              <td>
                <span class="form-dots">
                  <?php foreach ($s['form'] as $f): ?>
                    <span class="form-dot <?= $f ?>"><?= $f ?></span>
                  <?php endforeach; ?>
                  <?php if (empty($s['form'])): ?><span style="color:var(--text-muted);">&mdash;</span><?php endif; ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const pills = document.querySelectorAll('[data-filter-tab]');
  const rows = document.querySelectorAll('#matchesList .result-row');
  const search = document.getElementById('resultSearch');
  const emptyMsg = document.getElementById('noResultMatches');
  let activeStatus = 'finished';

  function applyFilter() {
    const q = (search.value || '').trim().toLowerCase();
    let visible = 0;
    rows.forEach(r => {
      const okStatus = activeStatus === 'all' || r.dataset.status === activeStatus;
      const okQuery = !q || r.dataset.search.includes(q);
      const show = okStatus && okQuery;
      r.style.display = show ? '' : 'none';
      if (show) visible++;
    });
    emptyMsg.style.display = visible === 0 ? '' : 'none';
  }

  pills.forEach(p => {
    p.addEventListener('click', () => {
      pills.forEach(x => x.classList.remove('active'));
      p.classList.add('active');
      activeStatus = p.dataset.filterTab;
      applyFilter();
    });
  });
  search.addEventListener('input', applyFilter);
  applyFilter();
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
