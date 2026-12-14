<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';

$page_title = 'Statistical Analysis & Insights';
include __DIR__ . '/includes/header.php';

// Core KPI metrics
$total_bookings  = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status='confirmed'")->fetchColumn();
$total_revenue   = (float)$pdo->query("SELECT COALESCE(SUM(total), 0) FROM bookings WHERE status='confirmed'")->fetchColumn();
$total_tickets   = (int)$pdo->query("SELECT COUNT(*) FROM tickets WHERE status IN ('valid','used')")->fetchColumn();
$used_tickets    = (int)$pdo->query("SELECT COUNT(*) FROM tickets WHERE status='used'")->fetchColumn();
$cancelled_tix   = (int)$pdo->query("SELECT COUNT(*) FROM tickets WHERE status='cancelled'")->fetchColumn();
$verified_entries= (int)$pdo->query("SELECT COUNT(*) FROM entries")->fetchColumn();
$total_capacity  = (int)$pdo->query("SELECT COALESCE(SUM(capacity), 0) FROM sections")->fetchColumn();
$avg_ticket      = $total_tickets > 0 ? ($total_revenue / $total_tickets) : 0;
$attendance_rate = $total_tickets > 0 ? round(($used_tickets / $total_tickets) * 100, 1) : 0;

// Section occupancy across active tickets
$sections_stats = $pdo->query("
    SELECT s.id, s.name, s.capacity,
           COUNT(CASE WHEN t.status IN ('valid','used') THEN 1 END) AS booked_count,
           COUNT(CASE WHEN t.status = 'used' THEN 1 END) AS used_count
    FROM sections s
    LEFT JOIN seats st ON st.section_id = s.id
    LEFT JOIN tickets t ON t.seat_id = st.id
    GROUP BY s.id, s.name, s.capacity
    ORDER BY s.id
")->fetchAll();

// Top matches by tickets sold and revenue
$match_stats = $pdo->query("
    SELECT m.id, m.match_date, m.status, m.stadium,
           th.name AS home_name, th.short_name AS home_short, th.logo AS home_logo,
           ta.name AS away_name, ta.short_name AS away_short, ta.logo AS away_logo,
           COUNT(CASE WHEN t.status <> 'cancelled' THEN 1 END) AS tickets_sold,
           COALESCE(SUM(CASE WHEN t.status <> 'cancelled' THEN p.price ELSE 0 END), 0) AS revenue
    FROM matches m
    JOIN teams th ON th.id = m.home_team_id
    JOIN teams ta ON ta.id = m.away_team_id
    LEFT JOIN tickets t ON t.match_id = m.id
    LEFT JOIN seats se ON se.id = t.seat_id
    LEFT JOIN prices p ON p.match_id = m.id AND p.section_id = se.section_id
    GROUP BY m.id
    HAVING tickets_sold > 0 OR m.status = 'upcoming'
    ORDER BY revenue DESC, m.match_date ASC
    LIMIT 7
")->fetchAll();

// Club fan demand & goals scored
$teams_stats = $pdo->query("
    SELECT t.id, t.name, t.short_name, t.logo, t.primary_color,
           COUNT(DISTINCT CASE WHEN b.status = 'confirmed' THEN b.id END) AS booking_count,
           COALESCE(SUM(CASE WHEN b.status = 'confirmed' THEN b.total ELSE 0 END), 0) AS club_revenue
    FROM teams t
    LEFT JOIN matches m ON m.home_team_id = t.id OR m.away_team_id = t.id
    LEFT JOIN bookings b ON b.match_id = m.id
    GROUP BY t.id
    ORDER BY booking_count DESC, club_revenue DESC, t.name ASC
")->fetchAll();

$max_club_bookings = max(1, (int)max(array_column($teams_stats, 'booking_count') ?: [1]));
$max_match_rev = max(1, (float)max(array_column($match_stats, 'revenue') ?: [1]));

$valid_tickets = max(0, $total_tickets - $used_tickets);
$ticket_total_all = max(1, $valid_tickets + $used_tickets + $cancelled_tix);
$pct_used = round(($used_tickets / $ticket_total_all) * 100, 1);
$pct_valid = round(($valid_tickets / $ticket_total_all) * 100, 1);
$pct_cancel = round(100 - $pct_used - $pct_valid, 1);
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Statistical Analysis &amp; Stadium Insights</h1>
    <p class="page-sub">Real-time ticketing revenue, section utilization, gate scan conversion, and Egyptian Premier League club demand.</p>
  </div>
  <a href="results.php" class="btn btn-secondary">View Match Results &rarr;</a>
</div>

<!-- Executive KPI Cards -->
<div class="kpi-grid">
  <div class="kpi-card" style="--kpi-color: var(--green);">
    <div class="kpi-label">Total Revenue</div>
    <div class="kpi-value"><?= format_egp($total_revenue) ?></div>
    <div class="kpi-sub">Confirmed bookings &middot; Avg <?= format_egp($avg_ticket) ?>/seat</div>
  </div>
  <div class="kpi-card" style="--kpi-color: #38BDF8;">
    <div class="kpi-label">Confirmed Bookings</div>
    <div class="kpi-value"><?= number_format($total_bookings) ?></div>
    <div class="kpi-sub"><?= number_format($total_tickets) ?> active tickets issued</div>
  </div>
  <div class="kpi-card" style="--kpi-color: #FBBF24;">
    <div class="kpi-label">Gate Attendance Rate</div>
    <div class="kpi-value"><?= $attendance_rate ?>%</div>
    <div class="kpi-sub"><?= number_format($verified_entries) ?> verified gate scans</div>
  </div>
  <div class="kpi-card" style="--kpi-color: #A855F7;">
    <div class="kpi-label">Stadium Capacity / Match</div>
    <div class="kpi-value"><?= number_format($total_capacity) ?></div>
    <div class="kpi-sub"><?= count($sections_stats) ?> configured stands</div>
  </div>
</div>

<!-- Row 1: Revenue by Match Chart + Ticket Lifecycle Donut -->
<div class="grid-2">
  <div class="card">
    <h2>
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2.2"><path d="M3 3v18h18"/><rect x="7" y="10" width="3" height="8" rx="1"/><rect x="12" y="6" width="3" height="12" rx="1"/><rect x="17" y="13" width="3" height="5" rx="1"/></svg>
      Match Revenue &amp; Ticket Sales Breakdown
    </h2>
    <p class="card-muted" style="margin-bottom:1.2rem;">Comparison of ticket revenue (EGP) and seats booked across top fixtures.</p>

    <div style="display:flex;flex-direction:column;gap:1rem;">
      <?php foreach ($match_stats as $ms):
        $wPct = $max_match_rev > 0 ? round(((float)$ms['revenue'] / $max_match_rev) * 100) : 0;
      ?>
        <div style="background:rgba(7,13,25,.65);border:1px solid var(--border);border-radius:12px;padding:.85rem 1rem;">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap;margin-bottom:.5rem;">
            <div style="display:flex;align-items:center;gap:.5rem;font-weight:700;font-size:.92rem;">
              <img src="<?= htmlspecialchars(team_logo_path($ms['home_logo'])) ?>" alt="" width="26" height="26" class="club-logo-sm">
              <span><?= htmlspecialchars($ms['home_short'] ?: $ms['home_name']) ?></span>
              <span style="color:var(--text-muted);font-size:.78rem;">vs</span>
              <img src="<?= htmlspecialchars(team_logo_path($ms['away_logo'])) ?>" alt="" width="26" height="26" class="club-logo-sm">
              <span><?= htmlspecialchars($ms['away_short'] ?: $ms['away_name']) ?></span>
              <span class="badge badge-<?= htmlspecialchars($ms['status']) ?>" style="margin-left:.3rem;"><?= htmlspecialchars($ms['status']) ?></span>
            </div>
            <div style="font-weight:800;color:var(--green);font-size:.9rem;">
              <?= format_egp((float)$ms['revenue']) ?>
              <span style="color:var(--text-muted);font-weight:600;font-size:.78rem;">(<?= (int)$ms['tickets_sold'] ?> seats)</span>
            </div>
          </div>
          <div style="height:10px;background:rgba(255,255,255,0.06);border-radius:999px;overflow:hidden;">
            <div style="height:100%;width:<?= max(4, $wPct) ?>%;background:linear-gradient(90deg, var(--green), #38BDF8);border-radius:999px;transition:width .5s ease;"></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Ticket Status & Gate Verification Distribution -->
  <div class="card">
    <h2>
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#38BDF8" stroke-width="2.2"><circle cx="12" cy="12" r="9"/><path d="M12 3v9l6 3"/></svg>
      Ticket Lifecycle &amp; Gate Conversion
    </h2>

    <?php
      $c1 = $pct_used;
      $c2 = $pct_used + $pct_valid;
    ?>
    <div style="display:flex;align-items:center;justify-content:center;gap:2rem;flex-wrap:wrap;margin:1.5rem 0;">
      <div style="width:170px;height:170px;border-radius:50%;background:conic-gradient(#00F5D4 0% <?= $c1 ?>%, #38BDF8 <?= $c1 ?>% <?= $c2 ?>%, #EF4444 <?= $c2 ?>% 100%);display:grid;place-items:center;box-shadow:0 0 35px -10px rgba(0,245,212,.4);">
        <div style="width:112px;height:112px;border-radius:50%;background:#0F172A;display:flex;flex-direction:column;align-items:center;justify-content:center;">
          <strong style="font-family:var(--display);font-size:1.7rem;color:#fff;line-height:1;"><?= $total_tickets ?></strong>
          <small style="color:var(--text-muted);font-size:.7rem;text-transform:uppercase;letter-spacing:.1em;">Active Tickets</small>
        </div>
      </div>

      <div style="display:flex;flex-direction:column;gap:.85rem;min-width:170px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;">
          <span style="display:inline-flex;align-items:center;gap:.45rem;font-weight:600;"><i style="width:12px;height:12px;border-radius:3px;background:#00F5D4;display:inline-block;"></i>Used at Gate</span>
          <strong><?= $used_tickets ?> (<?= $pct_used ?>%)</strong>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;">
          <span style="display:inline-flex;align-items:center;gap:.45rem;font-weight:600;"><i style="width:12px;height:12px;border-radius:3px;background:#38BDF8;display:inline-block;"></i>Valid / Upcoming</span>
          <strong><?= $valid_tickets ?> (<?= $pct_valid ?>%)</strong>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;">
          <span style="display:inline-flex;align-items:center;gap:.45rem;font-weight:600;"><i style="width:12px;height:12px;border-radius:3px;background:#EF4444;display:inline-block;"></i>Cancelled</span>
          <strong><?= $cancelled_tix ?> (<?= $pct_cancel ?>%)</strong>
        </div>
      </div>
    </div>

    <div style="border-top:1px solid var(--border);padding-top:1rem;margin-top:.5rem;">
      <h3 style="font-size:.95rem;color:var(--white);margin-bottom:.85rem;">Section Utilization (Cumulative Tickets)</h3>
      <div style="display:flex;flex-direction:column;gap:.9rem;">
        <?php foreach ($sections_stats as $sec):
          $cap = max(1, (int)$sec['capacity']);
          $booked = (int)$sec['booked_count'];
          $pct = min(100, round(($booked / $cap) * 100));
        ?>
          <div>
            <div style="display:flex;justify-content:space-between;font-size:.86rem;font-weight:700;margin-bottom:.3rem;">
              <span><?= htmlspecialchars($sec['name']) ?></span>
              <span style="color:var(--text-muted);"><?= $booked ?> booked &middot; <?= (int)$sec['used_count'] ?> scanned (<?= $pct ?>%)</span>
            </div>
            <div style="height:10px;background:rgba(255,255,255,.07);border-radius:999px;overflow:hidden;">
              <div style="height:100%;width:<?= $pct ?>%;background:linear-gradient(90deg,#10B981,var(--green));border-radius:999px;"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<!-- Row 2: Egyptian Premier League Club Fan Demand -->
<div class="card">
  <h2>
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#FBBF24" stroke-width="2.2"><path d="M12 2l3 6 6.5.9-4.7 4.6 1.1 6.5L12 17l-5.9 3 1.1-6.5L2.5 8.9 9 8z"/></svg>
    Egyptian Premier League Club Demand &amp; Revenue Share
  </h2>
  <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(290px, 1fr));gap:1rem;">
    <?php foreach ($teams_stats as $team):
      $sharePct = $max_club_bookings > 0 ? round(((int)$team['booking_count'] / $max_club_bookings) * 100) : 0;
    ?>
      <div style="background:rgba(7,13,25,.72);border:1px solid var(--border);border-radius:14px;padding:1rem 1.15rem;">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:.65rem;">
          <div class="club-inline">
            <img src="<?= htmlspecialchars(team_logo_path($team['logo'])) ?>" alt="<?= htmlspecialchars($team['name']) ?>" width="42" height="42" class="club-logo-md">
            <div>
              <div style="font-weight:800;font-size:.98rem;"><?= htmlspecialchars($team['name']) ?></div>
              <div style="font-size:.76rem;color:var(--text-muted);"><?= format_egp((float)$team['club_revenue']) ?></div>
            </div>
          </div>
          <span class="badge badge-confirmed"><?= (int)$team['booking_count'] ?> Bookings</span>
        </div>
        <div style="height:7px;background:rgba(255,255,255,.06);border-radius:999px;overflow:hidden;">
          <div style="height:100%;width:<?= max(4, $sharePct) ?>%;background:<?= htmlspecialchars($team['primary_color'] ?: 'var(--green)') ?>;border-radius:999px;"></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
