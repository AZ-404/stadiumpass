<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';

$action = $_GET['action'] ?? 'matches';
$error = null;

// Handle Checkout / Payment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay_now'])) {
    if (empty($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }

    $match_id = (int)($_POST['match_id'] ?? 0);
    $seat_ids = !empty($_POST['seat_ids']) ? array_values(array_unique(array_filter(array_map('intval', explode(',', $_POST['seat_ids']))))) : [];
    $user_id = (int)$_SESSION['user_id'];

    if ($pdo && $match_id > 0 && !empty($seat_ids)) {
        try {
            $pdo->beginTransaction();

            // Recompute authoritative total on the server from DB prices
            $placeholders = implode(',', array_fill(0, count($seat_ids), '?'));
            $priceStmt = $pdo->prepare(
                "SELECT COALESCE(SUM(p.price), 0) AS total
                 FROM seats s
                 JOIN prices p ON s.section_id = p.section_id
                 WHERE s.id IN ($placeholders) AND p.match_id = ?"
            );
            $priceStmt->execute(array_merge($seat_ids, [$match_id]));
            $total_price = (float)($priceStmt->fetch()['total'] ?? 0);

            $stmt = $pdo->prepare("INSERT INTO bookings (user_id, match_id, total, status, created_at) VALUES (?, ?, ?, 'confirmed', NOW())");
            $stmt->execute([$user_id, $match_id, $total_price]);
            $booking_id = (int)$pdo->lastInsertId();

            $stmtTicket = $pdo->prepare("INSERT INTO tickets (booking_id, match_id, seat_id, qr_code, status) VALUES (?, ?, ?, ?, 'valid')");

            foreach ($seat_ids as $seat_id) {
                $qr_code = "TICK-" . $match_id . "-" . $seat_id . "-" . random_int(10000, 99999);
                $stmtTicket->execute([$booking_id, $match_id, $seat_id, $qr_code]);
            }

            $pdo->commit();
            header("Location: booking.php?action=success&booking_id=" . $booking_id);
            exit();

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() == '23000') {
                $error = "This seat has just been booked by another user. Please choose another seat.";
            } else {
                $error = "Booking failed: " . $e->getMessage();
            }
            $action = 'checkout';
            $_POST['selected_seats'] = implode(',', $seat_ids);
        }
    }
}

$page_title = match($action) {
    'seats' => 'Select Seats',
    'checkout' => 'Checkout',
    'success' => 'Booking Confirmed',
    default => 'Upcoming Fixtures',
};

if ($action === 'matches') {
    $body_class = 'home';
    $intro_video  = 'assets/videos/football-intro.mp4';
    $intro_poster = 'assets/videos/football-intro-poster.jpg';
    $show_video   = is_file(__DIR__ . '/' . $intro_video);
    $intro_overlay = false;
    $show_intro   = $show_video && $intro_overlay;
    $has_poster   = is_file(__DIR__ . '/' . $intro_poster);
}

require_once __DIR__ . '/includes/header.php';
?>

<?php
// BROWSE MATCHES
if ($action === 'matches'):
    $matches = [];
    if ($pdo) {
        $query = "
          SELECT m.id AS match_id, m.match_date, m.match_time, m.stadium, m.round_name,
                 t1.name AS home_team, t1.logo AS home_logo,
                 t2.name AS away_team, t2.logo AS away_logo
          FROM matches m
          JOIN teams t1 ON m.home_team_id = t1.id
          JOIN teams t2 ON m.away_team_id = t2.id
          WHERE m.status = 'upcoming'
          ORDER BY m.match_date ASC, m.match_time ASC
        ";
        $stmt = $pdo->prepare($query);
        $stmt->execute();
        $matches = $stmt->fetchAll();
    }
?>

<?php if (!empty($show_intro)): ?>
  <script>(function(){var r=document.documentElement;try{if(!matchMedia('(prefers-reduced-motion: reduce)').matches&&!sessionStorage.getItem('sp_intro_seen'))r.classList.add('has-intro');}catch(e){r.classList.add('has-intro');}})();</script>
  <div class="intro" id="intro" role="dialog" aria-modal="true" aria-label="Stadium Pass intro" data-src="<?= htmlspecialchars($intro_video); ?>">
    <div class="intro__bg"<?= $has_poster ? ' style="background-image:url(\'' . htmlspecialchars($intro_poster) . '\')"' : ''; ?>></div>
    <video class="intro__video" muted playsinline preload="none" aria-hidden="true" tabindex="-1"<?= $has_poster ? ' poster="' . htmlspecialchars($intro_poster) . '"' : ''; ?>></video>
    <div class="intro__shade"></div>
    <div class="intro__loader" role="status">Loading<i></i></div>
    <button type="button" class="intro__btn intro__skip" data-intro-skip>Skip intro</button>
    <button type="button" class="intro__btn intro__sound" data-intro-sound aria-pressed="false" hidden><span>Sound off</span></button>
    <button type="button" class="intro__btn intro__play" data-intro-play hidden>Play intro</button>
    <button type="button" class="intro__btn intro__enter" data-intro-enter>Enter stadium</button>
  </div>
<?php endif; ?>

  <!-- HERO: scroll-controlled kick-off scene -->
  <section class="hero" data-hero aria-label="Stadium Pass introduction">
    <div class="hero-stage">
      <canvas id="stage" aria-hidden="true"></canvas>
<?php if (!empty($show_video)): ?>
      <script>document.documentElement.classList.add('video-hero');</script>
      <video class="hero-video" muted playsinline preload="metadata" aria-hidden="true" tabindex="-1" data-src="<?= htmlspecialchars($intro_video); ?>"<?= $has_poster ? ' poster="' . htmlspecialchars($intro_poster) . '"' : ''; ?>></video>
<?php endif; ?>
      <div class="hero-art" aria-hidden="true"></div>
      <div class="hero-vignette" aria-hidden="true"></div>
      <div class="hero-speed" aria-hidden="true"></div>
      <div class="hero-flash" aria-hidden="true"></div>
      <div class="hero-fade" aria-hidden="true"></div>

      <div class="hero-copy" data-hero-copy>
        <p class="eyebrow"><span></span>Egyptian Premier League &middot; Official 3D Ticketing</p>
        <h1 class="hero-title">Your game.<br><em>Your moment.</em></h1>
        <p class="hero-sub">Experience Egypt's premier stadium arena in real-time 3D. Reserve exact seats, track live EPL standings, and unlock instant QR passes.</p>
        <div class="hero-actions">
          <a href="#fixtures" class="hero-cta" data-scroll-to="#fixtures">
            Explore matches
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
          </a>
          <a href="results.php" class="hero-cta-ghost">Match Results</a>
          <a href="statistics.php" class="hero-cta-ghost">Analytics</a>
        </div>

        <?php if (!empty($matches)): $nextMatch = $matches[0]; ?>
          <a href="booking.php?action=seats&match_id=<?= (int)$nextMatch['match_id']; ?>" class="hero-spotlight">
            <span class="hero-spotlight__dot"></span>
            <span class="hero-spotlight__tag">Next Kickoff</span>
            <span class="hero-spotlight__teams">
              <img src="<?= htmlspecialchars(team_logo_path($nextMatch['home_logo'] ?? 'default.svg')); ?>" alt="" width="24" height="24">
              <strong><?= htmlspecialchars($nextMatch['home_team']); ?></strong>
              <em>vs</em>
              <img src="<?= htmlspecialchars(team_logo_path($nextMatch['away_logo'] ?? 'default.svg')); ?>" alt="" width="24" height="24">
              <strong><?= htmlspecialchars($nextMatch['away_team']); ?></strong>
            </span>
            <span class="hero-spotlight__meta"><?= htmlspecialchars($nextMatch['match_date']); ?> &middot; Book &rarr;</span>
          </a>
        <?php endif; ?>
      </div>

      <div class="scroll-cue" data-scroll-cue aria-hidden="true"><i></i>Scroll to kick off</div>
    </div>
  </section>

  <!-- FIXTURES -->
  <section class="fixtures" id="fixtures">
    <div class="fx-wrap">
      <header class="fx-head" data-reveal>
        <p class="eyebrow"><span></span>Upcoming fixtures<span></span></p>
        <h2>The next big moment</h2>
        <p>Select your stand and lock in your QR stadium pass in seconds.</p>
      </header>

      <?php if (count($matches) > 0): ?>
        <div class="fx-filters" data-filters hidden>
          <label>Team
            <select data-filter="team"><option value="">All teams</option></select>
          </label>
          <label>Date
            <select data-filter="date"><option value="">All dates</option></select>
          </label>
          <button type="button" data-filter-reset>Reset</button>
          <span class="fx-count" data-count></span>
        </div>

        <div class="fx-grid">
          <?php foreach ($matches as $match):
            $home = (string)$match['home_team'];
            $away = (string)$match['away_team'];
            $kick_ts = strtotime($match['match_date'] . ' ' . $match['match_time']);
          ?>
            <article class="fx-card"
                     data-home="<?= htmlspecialchars($home); ?>"
                     data-away="<?= htmlspecialchars($away); ?>"
                     data-date="<?= htmlspecialchars($match['match_date']); ?>"
                     data-kickoff="<?= $kick_ts ? date('Y-m-d\TH:i:s', $kick_ts) : ''; ?>">
              <span class="fx-glow" aria-hidden="true"></span>
              <div class="fx-top">
                <span class="fx-badge" data-badge>Upcoming</span>
                <span class="fx-feat"><?= htmlspecialchars($match['round_name'] ?? 'Featured fixture'); ?></span>
              </div>

              <div class="fx-teams">
                <div class="fx-team">
                  <span class="fx-crest">
                    <img src="<?= htmlspecialchars(team_logo_path($match['home_logo'] ?? 'default.svg')); ?>" alt="<?= htmlspecialchars($home); ?>" width="60" height="60">
                  </span>
                  <strong><?= htmlspecialchars($home); ?></strong>
                </div>
                <div class="fx-vs"><span>VS</span></div>
                <div class="fx-team">
                  <span class="fx-crest">
                    <img src="<?= htmlspecialchars(team_logo_path($match['away_logo'] ?? 'default.svg')); ?>" alt="<?= htmlspecialchars($away); ?>" width="60" height="60">
                  </span>
                  <strong><?= htmlspecialchars($away); ?></strong>
                </div>
              </div>

              <div class="fx-meta">
                <span>
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
                  <?= htmlspecialchars($match['match_date']); ?>
                </span>
                <span>
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                  <?= htmlspecialchars(substr($match['match_time'], 0, 5)); ?>
                </span>
                <span>
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-4.5-7-11a7 7 0 1 1 14 0c0 6.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                  <?= htmlspecialchars($match['stadium'] ?? 'Cairo International Stadium'); ?>
                </span>
              </div>

              <div class="fx-count-down" data-countdown aria-hidden="true"></div>

              <a href="booking.php?action=seats&match_id=<?= (int)$match['match_id']; ?>" class="fx-cta">
                Select seats
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
              </a>
            </article>
          <?php endforeach; ?>
        </div>
        <p class="fx-none" data-none hidden>No fixtures match those filters.</p>
      <?php else: ?>
        <div class="fx-empty" data-reveal>
          <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8l3.5 2.5-1.3 4h-4.4l-1.3-4zM12 3v5M20.5 9.5l-5-1M17.5 19l-3.3-4.5M6.5 19l3.3-4.5M3.5 9.5l5-1"/></svg>
          <h3>No upcoming matches</h3>
          <p>No upcoming matches scheduled right now. Check back soon, the next kick-off will land here.</p>
        </div>
      <?php endif; ?>
    </div>
  </section>

<?php
// SEAT SELECTION
elseif ($action === 'seats'):
    $match_id = (int)($_GET['match_id'] ?? 0);
    if (!$match_id) { header("Location: booking.php?action=matches"); exit(); }

    $mStmt = $pdo->prepare("
        SELECT m.*, th.name AS home_team, th.logo AS home_logo, ta.name AS away_team, ta.logo AS away_logo
        FROM matches m
        JOIN teams th ON th.id = m.home_team_id
        JOIN teams ta ON ta.id = m.away_team_id
        WHERE m.id = ?
    ");
    $mStmt->execute([$match_id]);
    $matchInfo = $mStmt->fetch();

    $seat_rows = [];
    if ($pdo) {
        $query = "
          SELECT s.id AS seat_id, s.row_label, s.seat_number, sec.id AS section_id, sec.name AS section_name, p.price,
                 IF(t.id IS NOT NULL AND t.status != 'cancelled', 1, 0) AS is_booked
          FROM seats s
          JOIN sections sec ON s.section_id = sec.id
          JOIN prices p ON p.section_id = sec.id AND p.match_id = :match_id
          LEFT JOIN tickets t ON t.seat_id = s.id AND t.match_id = :match_id AND t.status != 'cancelled'
          ORDER BY sec.id, s.row_label ASC, s.seat_number ASC
        ";
        $stmt = $pdo->prepare($query);
        $stmt->execute(['match_id' => $match_id]);
        $seat_rows = $stmt->fetchAll();
    }

    $sections = [];
    foreach ($seat_rows as $row) {
        $sections[$row['section_name']]['price'] = $row['price'];
        $sections[$row['section_name']]['seats'][] = $row;
    }
?>

  <div class="page-header">
    <div>
      <h1 class="page-title">Select Your Stadium Seats</h1>
      <p class="page-sub">Choose available seats across VIP, North, and South stands.</p>
    </div>
    <a href="booking.php?action=matches" class="btn btn-secondary">&larr; All Matches</a>
  </div>

  <?php if ($matchInfo): ?>
    <div class="match-hero-strip">
      <div class="match-hero-teams">
        <div class="club-inline">
          <img src="<?= htmlspecialchars(team_logo_path($matchInfo['home_logo'])) ?>" alt="" width="42" height="42" class="club-logo-md">
          <span style="font-size:1.2rem;"><?= htmlspecialchars($matchInfo['home_team']) ?></span>
        </div>
        <span class="match-hero-vs">VS</span>
        <div class="club-inline">
          <img src="<?= htmlspecialchars(team_logo_path($matchInfo['away_logo'])) ?>" alt="" width="42" height="42" class="club-logo-md">
          <span style="font-size:1.2rem;"><?= htmlspecialchars($matchInfo['away_team']) ?></span>
        </div>
      </div>
      <div style="color:var(--text-muted);font-size:.9rem;font-weight:600;">
        <?= htmlspecialchars($matchInfo['stadium'] ?? 'Cairo International Stadium') ?> &middot;
        <?= htmlspecialchars($matchInfo['match_date']) ?> at <?= htmlspecialchars(substr($matchInfo['match_time'], 0, 5)) ?>
      </div>
    </div>
  <?php endif; ?>

  <div class="pitch-banner">Interactive 3D Stadium &amp; Seat Map &middot; Click any stand or 3D seat to select</div>

  <?php
    $sections_json = [];
    foreach ($sections as $sec_name => $sec_data) {
        $seats_payload = [];
        foreach ($sec_data['seats'] as $s) {
            $seats_payload[] = [
                'seat_id' => (int)$s['seat_id'],
                'row_label' => $s['row_label'],
                'seat_number' => (int)$s['seat_number'],
                'is_booked' => (bool)$s['is_booked'],
            ];
        }
        $sections_json[] = [
            'name' => $sec_name,
            'price' => (float)$sec_data['price'],
            'seats' => $seats_payload,
        ];
    }
  ?>

  <?php if (!empty($sections)): ?>
    <div class="stadium3d-shell" id="stadium3dShell">
      <div class="stadium3d-topbar">
        <div class="stadium3d-status">
          <span id="s3dCamLabel">Aerial Park View</span>
          <small id="s3dSubLabel">Hover stands to inspect availability &middot; Click a stand or seat</small>
        </div>
        <div class="stadium3d-presets" role="group" aria-label="3D Stadium Camera Presets">
          <button type="button" class="stadium3d-pill active" data-s3d-preset="aerial">Aerial Park</button>
          <button type="button" class="stadium3d-pill" data-s3d-preset="inside">3D Inside</button>
          <button type="button" class="stadium3d-pill" data-s3d-preset="vip">VIP Box</button>
          <button type="button" class="stadium3d-pill" data-s3d-preset="south">South Stand</button>
          <button type="button" class="stadium3d-pill" data-s3d-preset="north">North Stand</button>
          <button type="button" class="stadium3d-pill" data-s3d-preset="pov" id="btnSeatPov">View From Selected Seat</button>
        </div>
      </div>
      <div id="stadium3dBooking" class="stadium3d-viewport" role="img" aria-label="Interactive 3D stadium seat selector">
        <div style="padding:2rem;text-align:center;color:#94a3b8;">Loading 3D Stadium Arena&hellip;</div>
      </div>
      <div class="stadium3d-hint">Drag to orbit &middot; Scroll to zoom &middot; Click any 3D seat to reserve or orange-highlighted stand to fly down</div>
    </div>
    <div class="stadium3d-tooltip" id="stadium3dTooltip"></div>
  <?php endif; ?>

  <div class="seat-legend">
    <span><i class="legend-dot avail"></i> Available</span>
    <span><i class="legend-dot sel"></i> Selected</span>
    <span><i class="legend-dot book"></i> Booked (Grey)</span>
  </div>

  <form action="booking.php?action=checkout" method="POST" id="seatForm">
    <input type="hidden" name="match_id" value="<?= (int)$match_id; ?>">
    <input type="hidden" name="selected_seats" id="selectedSeatsInput">

    <div class="stadium-container">
      <?php if (empty($sections)): ?>
        <div class="card">
          <p>No pricing or seats have been configured for this match yet. Please check back later.</p>
          <a href="booking.php?action=matches" class="btn" style="margin-top:1rem;">Back to matches</a>
        </div>
      <?php else: ?>
        <?php foreach ($sections as $sec_name => $sec_data): ?>
          <div class="section-block">
            <div class="section-header">
              <span><?= htmlspecialchars($sec_name); ?></span>
              <span><?= format_egp((float)$sec_data['price']); ?> / seat</span>
            </div>
            <div class="seats-grid">
              <?php foreach ($sec_data['seats'] as $seat): ?>
                <?php $seat_label = htmlspecialchars($seat['row_label'] . $seat['seat_number']); ?>
                <?php if ($seat['is_booked']): ?>
                  <button type="button" class="seat-btn booked" disabled title="Already booked"><?= $seat_label; ?></button>
                <?php else: ?>
                  <button type="button" class="seat-btn available" data-id="<?= (int)$seat['seat_id']; ?>" data-price="<?= (float)$seat['price']; ?>" onclick="toggleSeat(this)">
                    <?= $seat_label; ?>
                  </button>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <?php if (!empty($sections)): ?>
      <div class="booking-bar">
        <div>Selected Seats: <strong id="selectedCount">0</strong> &nbsp;|&nbsp; Total: <strong id="totalPrice">EGP 0.00</strong></div>
        <button type="submit" class="btn-primary" id="proceedBtn" disabled style="opacity:.5;cursor:not-allowed;">Proceed to Checkout &rarr;</button>
      </div>
    <?php endif; ?>
  </form>

  <script src="assets/vendor/three.min.js"></script>
  <script src="assets/stadium3d.js?v=<?= @filemtime(__DIR__ . '/assets/stadium3d.js') ?: '1' ?>"></script>
  <script>
    let selectedSeats = [];
    let totalPrice = 0;
    let stadium3dCtrl = null;

    function syncBookingBar() {
      document.getElementById('selectedCount').innerText = selectedSeats.length;
      document.getElementById('totalPrice').innerText = 'EGP ' + Math.max(0, totalPrice).toFixed(2);
      document.getElementById('selectedSeatsInput').value = selectedSeats.join(',');

      const proceedBtn = document.getElementById('proceedBtn');
      if (proceedBtn) {
        proceedBtn.disabled = selectedSeats.length === 0;
        proceedBtn.style.opacity = selectedSeats.length === 0 ? '.5' : '1';
        proceedBtn.style.cursor = selectedSeats.length === 0 ? 'not-allowed' : 'pointer';
      }
    }

    function toggleSeat(btn, from3D) {
      const seatId = String(btn.getAttribute('data-id'));
      const price = parseFloat(btn.getAttribute('data-price'));

      if (btn.classList.contains('selected')) {
        btn.classList.remove('selected');
        selectedSeats = selectedSeats.filter(id => id !== seatId);
        totalPrice -= price;
        if (!from3D && stadium3dCtrl) stadium3dCtrl.setSeatSelected(seatId, false);
      } else {
        btn.classList.add('selected');
        selectedSeats.push(seatId);
        totalPrice += price;
        if (!from3D && stadium3dCtrl) {
          stadium3dCtrl.setSeatSelected(seatId, true);
          stadium3dCtrl.focusSeat(seatId);
        }
      }
      syncBookingBar();
    }

    document.addEventListener('DOMContentLoaded', function () {
      const sectionsPayload = <?= json_encode($sections_json, JSON_UNESCAPED_UNICODE) ?>;
      const tooltip = document.getElementById('stadium3dTooltip');
      const camLabel = document.getElementById('s3dCamLabel');
      const subLabel = document.getElementById('s3dSubLabel');
      if (!window.Stadium3D || !sectionsPayload.length) return;

      stadium3dCtrl = window.Stadium3D.create({
        container: 'stadium3dBooking',
        mode: 'booking',
        sections: sectionsPayload,
        initialPreset: 'aerial',
        onCameraChange: function (lbl) {
          if (camLabel && lbl) camLabel.textContent = lbl;
        },
        onSeatToggle: function (rec) {
          const btn = document.querySelector('.seat-btn[data-id="' + rec.seatId + '"]');
          if (btn && !btn.disabled) {
            toggleSeat(btn, true);
            if (subLabel) {
              subLabel.textContent = (rec.isSelected ? 'Selected: ' : 'Removed: ') + rec.sectionName + ' · Row ' + rec.rowLabel + ' Seat ' + rec.seatNumber;
            }
          }
        },
        onStandHover: function (info) {
          if (!tooltip) return;
          if (!info) { tooltip.style.display = 'none'; return; }
          if (info.type === 'stand') {
            tooltip.innerHTML =
              '<div class="stadium3d-tooltip-row">' +
                '<div><small>FROM</small><strong>' + info.sectionName + '</strong><div class="tt-avail">&bull; ' + info.available + ' left</div></div>' +
                '<div class="tt-price">EGP ' + info.price.toFixed(0) + '</div>' +
              '</div>';
          } else if (info.type === 'seat') {
            const s = info.seat;
            tooltip.innerHTML =
              '<div class="stadium3d-tooltip-row">' +
                '<div><small>' + s.sectionName + '</small><strong>Row ' + s.rowLabel + ' &middot; Seat ' + s.seatNumber + '</strong>' +
                '<div class="tt-avail" style="color:' + (s.isBooked ? '#ef4444' : (s.isSelected ? '#ea580c' : '#16a34a')) + '">' +
                (s.isBooked ? 'Booked' : (s.isSelected ? 'Selected (click to remove)' : 'Available (click to pick)')) + '</div></div>' +
                '<div class="tt-price">EGP ' + s.price.toFixed(0) + '</div>' +
              '</div>';
          }
          tooltip.style.display = 'block';
          tooltip.style.left = Math.min(window.innerWidth - 230, info.clientX + 16) + 'px';
          tooltip.style.top = Math.max(12, info.clientY - 68) + 'px';
        }
      });

      document.querySelectorAll('[data-s3d-preset]').forEach(function (pill) {
        pill.addEventListener('click', function () {
          document.querySelectorAll('[data-s3d-preset]').forEach(p => p.classList.remove('active'));
          pill.classList.add('active');
          if (stadium3dCtrl) stadium3dCtrl.setPreset(pill.dataset.s3dPreset);
        });
      });
    });
  </script>

<?php
// BOOKING CHECKOUT
elseif ($action === 'checkout'):
    $match_id = (int)($_POST['match_id'] ?? 0);
    $selected_seats = $_POST['selected_seats'] ?? '';

    if (!$selected_seats) {
        echo "<div class='checkout-card'><p>No seats selected. <a href='booking.php?action=matches'>Return to matches</a></p></div>";
    } else {
        $seat_array = array_values(array_filter(array_map('intval', explode(',', $selected_seats))));
        $placeholders = implode(',', array_fill(0, count($seat_array), '?'));

        $total = 0;
        $matchInfo = null;
        if ($pdo && $seat_array) {
            $stmt = $pdo->prepare("SELECT SUM(p.price) as total FROM seats s JOIN prices p ON s.section_id = p.section_id WHERE s.id IN ($placeholders) AND p.match_id = ?");
            $stmt->execute(array_merge($seat_array, [$match_id]));
            $total = (float)($stmt->fetch()['total'] ?? 0);

            $mStmt = $pdo->prepare("
                SELECT m.*, th.name AS home_team, th.logo AS home_logo, ta.name AS away_team, ta.logo AS away_logo
                FROM matches m
                JOIN teams th ON th.id = m.home_team_id
                JOIN teams ta ON ta.id = m.away_team_id
                WHERE m.id = ?
            ");
            $mStmt->execute([$match_id]);
            $matchInfo = $mStmt->fetch();
        }
?>

    <div class="checkout-card">
      <h2 class="page-title" style="font-size:1.6rem;margin-bottom:1.25rem;">Payment Checkout</h2>

      <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error); ?></div>
      <?php endif; ?>

      <?php if ($matchInfo): ?>
        <div style="display:flex;align-items:center;justify-content:center;gap:.75rem;margin-bottom:1.25rem;padding:.85rem;background:rgba(7,13,25,.65);border-radius:12px;border:1px solid var(--border);">
          <img src="<?= htmlspecialchars(team_logo_path($matchInfo['home_logo'])) ?>" alt="" width="26" height="26" class="club-logo-sm">
          <strong><?= htmlspecialchars($matchInfo['home_team']) ?></strong>
          <span style="color:var(--green);font-weight:800;">VS</span>
          <img src="<?= htmlspecialchars(team_logo_path($matchInfo['away_logo'])) ?>" alt="" width="26" height="26" class="club-logo-sm">
          <strong><?= htmlspecialchars($matchInfo['away_team']) ?></strong>
        </div>
      <?php endif; ?>

      <?php if (empty($_SESSION['user_id'])): ?>
        <div class="alert alert-info">
          You must be logged in to confirm your booking. <a href="login.php" style="color: var(--green); font-weight: 700;">Login here</a> or <a href="register.php" style="color: var(--green); font-weight: 700;">Sign Up</a>.
        </div>
      <?php endif; ?>

      <div style="margin-bottom: 1.5rem; border-bottom: 1px solid var(--border); padding-bottom: 1rem;">
        <p><strong>Seats Count:</strong> <?= count($seat_array); ?></p>
        <p style="font-size: 1.35rem; font-weight: 800; color: var(--green); margin-top: 0.45rem;">
          Total Amount: <?= format_egp($total); ?>
        </p>
      </div>

      <form action="booking.php?action=checkout" method="POST">
        <input type="hidden" name="match_id" value="<?= (int)$match_id; ?>">
        <input type="hidden" name="seat_ids" value="<?= htmlspecialchars(implode(',', $seat_array)); ?>">

        <div class="form-group">
          <label>Name on Card</label>
          <input type="text" class="form-control" placeholder="Cardholder Name" required>
        </div>

        <div class="form-group">
          <label>Card Number (Simulated)</label>
          <input type="text" class="form-control" placeholder="4532 •••• •••• 8899" required>
        </div>

        <div style="display: flex; gap: 1rem;">
          <div class="form-group" style="flex: 1;">
            <label>Expiry Date</label>
            <input type="text" class="form-control" placeholder="MM/YY" required>
          </div>
          <div class="form-group" style="flex: 1;">
            <label>CVV</label>
            <input type="text" class="form-control" placeholder="123" required>
          </div>
        </div>

        <?php if (empty($_SESSION['user_id'])): ?>
          <a href="login.php" class="btn-primary" style="width:100%;">Login to Pay</a>
        <?php else: ?>
          <button type="submit" name="pay_now" class="btn-primary" style="width:100%;">Confirm &amp; Pay <?= format_egp($total); ?></button>
        <?php endif; ?>
      </form>
    </div>

<?php
    }
elseif ($action === 'success'):
?>
  <div class="checkout-card" style="text-align: center;">
    <div style="width:64px;height:64px;margin:0 auto 1rem;border-radius:50%;background:rgba(0,245,212,.14);border:2px solid var(--green);display:grid;place-items:center;color:var(--green);">
      <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
    </div>
    <h2 class="page-title" style="border:0;padding:0;color:var(--green);margin-bottom:.75rem;">Booking Confirmed!</h2>
    <p style="margin-bottom: 1.5rem; color: var(--text-muted);">Your stadium seats have been reserved successfully<?php if (!empty($_GET['booking_id'])): ?> (Booking #<?= (int)$_GET['booking_id'] ?>)<?php endif; ?>.</p>
    <div style="display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap;">
      <a href="my_bookings.php" class="btn">View My Bookings &amp; QR Tickets</a>
      <a href="booking.php?action=matches" class="btn btn-secondary">Book More Matches</a>
    </div>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
