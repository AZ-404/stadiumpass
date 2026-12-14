<?php
/* Fan: my bookings + cancellation - Malak
 * A booking can be cancelled only if:
 *   - it belongs to the logged-in user,
 *   - it is still "confirmed",
 *   - the match is upcoming and has not started yet,
 *   - no ticket of it has been used at the gate.
 * Cancelling sets the booking and all its tickets to "cancelled".
 * Editing a booking = cancel it and book again.
 */
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$user_id = (int)$_SESSION['user_id'];

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    $booking_id = (int)($_POST['booking_id'] ?? 0);

    try {
        $pdo->beginTransaction();

        // Lock the booking row; the user_id check stops people cancelling others' bookings
        $stmt = $pdo->prepare(
            "SELECT b.id, b.status, m.match_date, m.match_time, m.status AS match_status
             FROM bookings b
             JOIN matches m ON m.id = b.match_id
             WHERE b.id = :id AND b.user_id = :u
             FOR UPDATE"
        );
        $stmt->execute([':id' => $booking_id, ':u' => $user_id]);
        $b = $stmt->fetch();

        if (!$b) {
            $error = 'Booking not found.';
        } elseif ($b['status'] !== 'confirmed') {
            $error = 'This booking is already cancelled.';
        } elseif ($b['match_status'] !== 'upcoming'
                  || strtotime($b['match_date'] . ' ' . $b['match_time']) <= time()) {
            $error = 'You cannot cancel a booking for a match that has already started or finished.';
        } else {
            $used = $pdo->prepare(
                "SELECT COUNT(*) FROM tickets WHERE booking_id = :id AND status = 'used'"
            );
            $used->execute([':id' => $booking_id]);

            if ((int)$used->fetchColumn() > 0) {
                $error = 'A ticket from this booking has already been used.';
            } else {
                $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = :id")
                    ->execute([':id' => $booking_id]);
                $pdo->prepare("UPDATE tickets SET status = 'cancelled' WHERE booking_id = :id")
                    ->execute([':id' => $booking_id]);
                $success = 'Booking #' . $booking_id . ' was cancelled. Your seats are available again.';
            }
        }

        if ($error !== '') { $pdo->rollBack(); } else { $pdo->commit(); }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = 'Could not cancel the booking. Please try again.';
    }
}

// The user's bookings (newest first)
$stmt = $pdo->prepare(
    "SELECT b.id, b.total, b.status, b.created_at,
            m.match_date, m.match_time, m.status AS match_status, m.stadium,
            th.name AS home_team, th.logo AS home_logo,
            ta.name AS away_team, ta.logo AS away_logo
     FROM bookings b
     JOIN matches m ON m.id = b.match_id
     JOIN teams th  ON th.id = m.home_team_id
     JOIN teams ta  ON ta.id = m.away_team_id
     WHERE b.user_id = :u
     ORDER BY b.created_at DESC, b.id DESC"
);
$stmt->execute([':u' => $user_id]);
$bookings = $stmt->fetchAll();

// Tickets of those bookings, grouped by booking id
$tickets = [];
$my_seat_ids = [];
if ($bookings) {
    $ids = array_column($bookings, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT t.id, t.booking_id, t.seat_id, t.status, se.row_label, se.seat_number, sec.name AS section_name
         FROM tickets t
         JOIN seats se     ON se.id  = t.seat_id
         JOIN sections sec ON sec.id = se.section_id
         WHERE t.booking_id IN ($in)
         ORDER BY sec.id, se.row_label, se.seat_number"
    );
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $t) {
        $tickets[$t['booking_id']][] = $t;
        if ($t['status'] !== 'cancelled') {
            $my_seat_ids[(int)$t['seat_id']] = true;
        }
    }
}

// Load stadium sections & seats for the 3D stadium viewer
$all_sec_rows = $pdo->query(
    "SELECT sec.id AS section_id, sec.name AS section_name, se.id AS seat_id, se.row_label, se.seat_number
     FROM sections sec
     JOIN seats se ON se.section_id = sec.id
     ORDER BY sec.id, se.row_label, se.seat_number"
)->fetchAll();
$sections_map = [];
foreach ($all_sec_rows as $r) {
    $sn = $r['section_name'];
    if (!isset($sections_map[$sn])) {
        $sections_map[$sn] = ['name' => $sn, 'price' => 0, 'seats' => []];
    }
    $sid = (int)$r['seat_id'];
    $sections_map[$sn]['seats'][] = [
        'seat_id'     => $sid,
        'row_label'   => $r['row_label'],
        'seat_number' => (int)$r['seat_number'],
        'is_booked'   => false,
        'is_selected' => isset($my_seat_ids[$sid]),
    ];
}
$sections_json = array_values($sections_map);

$page_title = 'My Bookings';
require_once __DIR__ . '/includes/header.php';
?>

    <h1 class="page-title">My Bookings</h1>

    <!-- Interactive 3D stadium preview -->
    <div class="stadium3d-shell">
      <div class="stadium3d-topbar">
        <div class="stadium3d-status">
          <span id="stadium3d-title">Your place in the stadium</span>
          <small id="stadium3d-subtitle">Click any ticket row below to fly to your seat or preview the view from it.</small>
        </div>
        <div class="stadium3d-presets" role="group" aria-label="3D Stadium Camera Presets">
          <button type="button" class="stadium3d-pill active" data-s3d-preset="aerial">Aerial Park</button>
          <button type="button" class="stadium3d-pill" data-s3d-preset="inside">3D Inside</button>
          <button type="button" class="stadium3d-pill" data-s3d-preset="vip">VIP Box</button>
          <button type="button" class="stadium3d-pill" data-s3d-preset="pov" id="btnMySeatPov">View From My Seat</button>
        </div>
      </div>
      <div id="stadium3d" class="stadium3d-viewport" role="img" aria-label="Interactive 3D stadium showing your booked seats">
        <div style="padding:2rem;text-align:center;color:#94a3b8;">Loading 3D stadium&hellip;</div>
      </div>
      <div class="stadium3d-hint">Orange seats = your booked seats &middot; Drag to orbit &middot; Scroll to zoom &middot; Click any ticket row to fly to that seat</div>
    </div>
    <div class="stadium3d-tooltip" id="stadium3dTooltip"></div>

    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
    <?php if ($error):   ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <?php if (count($bookings) === 0): ?>
      <div class="card">
        <p>You have no bookings yet. <a href="booking.php?action=matches">Browse matches</a> to book your first seat.</p>
      </div>
    <?php endif; ?>

    <?php foreach ($bookings as $b):
        $starts_at  = strtotime($b['match_date'] . ' ' . $b['match_time']);
        $can_cancel = $b['status'] === 'confirmed'
                   && $b['match_status'] === 'upcoming'
                   && $starts_at > time();
    ?>
      <div class="card booking-card" data-booking-id="<?= (int)$b['id'] ?>" data-booking-status="<?= htmlspecialchars($b['status'], ENT_QUOTES) ?>">
        <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:.5rem; margin-bottom:.75rem;">
          <div>
            <h2 style="margin-bottom:.35rem;">
              <img src="<?= htmlspecialchars(team_logo_path($b['home_logo'])) ?>" alt="" width="26" height="26" class="club-logo-sm">
              <?= htmlspecialchars($b['home_team']) ?> <span style="color:var(--text-muted);font-size:.9rem;">vs</span>
              <img src="<?= htmlspecialchars(team_logo_path($b['away_logo'])) ?>" alt="" width="26" height="26" class="club-logo-sm">
              <?= htmlspecialchars($b['away_team']) ?>
            </h2>
            <span style="color:var(--text-muted);font-size:.9rem;">
              <?= htmlspecialchars($b['match_date']) ?> at <?= htmlspecialchars(substr($b['match_time'], 0, 5)) ?>
              &middot; <?= htmlspecialchars($b['stadium'] ?? 'Cairo International Stadium') ?>
              &middot; Booking #<?= (int)$b['id'] ?>
              &middot; Total <strong style="color:var(--green);"><?= format_egp((float)$b['total']) ?></strong>
            </span>
          </div>
          <div><span class="badge badge-<?= htmlspecialchars($b['status']) ?>"><?= htmlspecialchars($b['status']) ?></span></div>
        </div>

        <div class="table-wrap">
          <table class="data">
            <tr><th>Ticket</th><th>Section</th><th>Row</th><th>Seat</th><th>Status</th><th></th></tr>
            <?php foreach ($tickets[$b['id']] ?? [] as $t): ?>
              <tr class="booking-seat-row" tabindex="0"
                  data-seat-id="<?= (int)$t['seat_id'] ?>"
                  data-section="<?= htmlspecialchars($t['section_name'], ENT_QUOTES) ?>"
                  data-row="<?= htmlspecialchars($t['row_label'], ENT_QUOTES) ?>"
                  data-seat="<?= (int)$t['seat_number'] ?>"
                  data-ticket-status="<?= htmlspecialchars($t['status'], ENT_QUOTES) ?>"
                  style="cursor:pointer;">
                <td>#<?= (int)$t['id'] ?></td>
                <td><?= htmlspecialchars($t['section_name']) ?></td>
                <td><?= htmlspecialchars($t['row_label']) ?></td>
                <td><?= (int)$t['seat_number'] ?></td>
                <td><span class="badge badge-<?= htmlspecialchars($t['status']) ?>"><?= htmlspecialchars($t['status']) ?></span></td>
                <td>
                  <?php if ($t['status'] !== 'cancelled'): ?>
                    <button type="button" class="btn btn-small btn-secondary btn-seat-pov" data-seat-id="<?= (int)$t['seat_id'] ?>" style="margin-right:.35rem;">3D View</button>
                    <a href="ticket.php?id=<?= (int)$t['id'] ?>" class="btn btn-small">View ticket</a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </table>
        </div>

        <?php if ($can_cancel): ?>
          <form method="post" action="my_bookings.php" style="margin-top:1rem;"
                onsubmit="return confirm('Cancel this whole booking? This cannot be undone.');">
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
            <button type="submit" class="btn btn-danger">Cancel booking</button>
            <span style="color:var(--text-muted); margin-left:.5rem;">To change seats, cancel and book again.</span>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>

<script src="assets/vendor/three.min.js"></script>
<script src="assets/stadium3d.js?v=<?= @filemtime(__DIR__ . '/assets/stadium3d.js') ?: '1' ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const title = document.getElementById('stadium3d-title');
  const subtitle = document.getElementById('stadium3d-subtitle');
  const tooltip = document.getElementById('stadium3dTooltip');
  const sectionsPayload = <?= json_encode($sections_json, JSON_UNESCAPED_UNICODE) ?>;
  if (!window.Stadium3D) return;

  const firstRow = document.querySelector('.booking-seat-row');
  const ctrl = window.Stadium3D.create({
    container: 'stadium3d',
    mode: 'viewer',
    sections: sectionsPayload,
    initialPreset: firstRow ? 'inside' : 'aerial',
    onCameraChange: function (lbl) {
      if (title && lbl) title.textContent = lbl;
    },
    onStandHover: function (info) {
      if (!tooltip) return;
      if (!info) { tooltip.style.display = 'none'; return; }
      if (info.type === 'seat') {
        const s = info.seat;
        tooltip.innerHTML =
          '<div class="stadium3d-tooltip-row">' +
            '<div><small>' + s.sectionName + '</small><strong>Row ' + s.rowLabel + ' &middot; Seat ' + s.seatNumber + '</strong>' +
            '<div class="tt-avail" style="color:' + (s.isSelected ? '#ea580c' : '#64748b') + '">' +
            (s.isSelected ? 'Your Booked Seat (click for POV)' : 'Stadium Seat') + '</div></div>' +
          '</div>';
      } else {
        tooltip.innerHTML =
          '<div class="stadium3d-tooltip-row">' +
            '<div><small>STAND</small><strong>' + info.sectionName + '</strong></div>' +
          '</div>';
      }
      tooltip.style.display = 'block';
      tooltip.style.left = Math.min(window.innerWidth - 230, info.clientX + 16) + 'px';
      tooltip.style.top = Math.max(12, info.clientY - 64) + 'px';
    }
  });

  function flyToRow(r, povMode) {
    if (!ctrl || !r) return;
    const seatId = r.dataset.seatId;
    if (povMode) {
      ctrl.setPreset('pov', {
        seatId: seatId,
        sectionName: r.dataset.section,
        rowLabel: r.dataset.row,
        seatNumber: r.dataset.seat,
        pos: null
      });
    }
    ctrl.focusSeat(seatId);
    if (title) title.textContent = 'Your Seat · ' + r.dataset.section;
    if (subtitle) subtitle.textContent = 'Row ' + r.dataset.row + ' · Seat ' + r.dataset.seat + ' — highlighted in orange. Click "View From My Seat" for pitch-level POV.';
  }

  document.querySelectorAll('.booking-seat-row').forEach(function (r) {
    r.addEventListener('click', function (e) {
      if (e.target.closest('a, button')) return;
      flyToRow(r, false);
    });
    r.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); flyToRow(r, false); }
    });
  });

  document.querySelectorAll('.btn-seat-pov').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const r = btn.closest('.booking-seat-row');
      if (ctrl && r) {
        ctrl.focusSeatPov(r.dataset.seatId);
        if (title) title.textContent = 'View From ' + r.dataset.section + ' · Row ' + r.dataset.row + ' Seat ' + r.dataset.seat;
        if (subtitle) subtitle.textContent = '1st-person pitch view from your seat. Drag to look around the stadium!';
        document.querySelectorAll('[data-s3d-preset]').forEach(p => p.classList.remove('active'));
        const povPill = document.getElementById('btnMySeatPov');
        if (povPill) povPill.classList.add('active');
        document.getElementById('stadium3d')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
  });

  document.querySelectorAll('[data-s3d-preset]').forEach(function (pill) {
    pill.addEventListener('click', function () {
      document.querySelectorAll('[data-s3d-preset]').forEach(p => p.classList.remove('active'));
      pill.classList.add('active');
      if (ctrl) ctrl.setPreset(pill.dataset.s3dPreset);
    });
  });

  if (firstRow && ctrl) {
    setTimeout(function () { flyToRow(firstRow, false); }, 500);
  }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>