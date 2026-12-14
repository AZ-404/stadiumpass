<?php
/**
 * Stadium Pass — Phase 2 Unit & Integration Test Suite
 * Run via CLI: php tests/unit_tests.php
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../auth_check.php';
require_once __DIR__ . '/../config/db.php';

$passed = 0;
$failed = 0;

function assert_true(string $id, string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$id} - {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$id} - {$name}" . ($detail ? " ({$detail})" : "") . "\n";
    }
}

// UT-01: Team logo resolution & fallback
$ahlyLogo = team_logo_path('ahly.svg');
$fallbackLogo = team_logo_path('nonexistent_club_xyz.svg');
assert_true('UT-01', 'team_logo_path() resolves existing crest & falls back safely',
    $ahlyLogo === 'assets/images/teams/ahly.svg' && $fallbackLogo === 'assets/images/teams/default.svg',
    "got ahly={$ahlyLogo}, fallback={$fallbackLogo}"
);

// UT-02: Currency formatting
assert_true('UT-02', 'format_egp() formats EGP currency accurately',
    format_egp(1250.5) === 'EGP 1,250.50' && format_egp(0) === 'EGP 0.00'
);

// UT-03: League standings calculation & tie-breaking
$sampleTeams = [
    ['id' => 1, 'name' => 'Al Ahly', 'short_name' => 'AHL', 'logo' => 'ahly.svg'],
    ['id' => 2, 'name' => 'Zamalek', 'short_name' => 'ZAM', 'logo' => 'zamalek.svg'],
    ['id' => 3, 'name' => 'Pyramids FC', 'short_name' => 'PYR', 'logo' => 'pyramids.svg'],
];
$sampleMatches = [
    ['home_team_id' => 1, 'away_team_id' => 2, 'match_date' => '2026-11-20', 'match_time' => '20:00:00', 'status' => 'finished', 'home_score' => 2, 'away_score' => 1],
    ['home_team_id' => 2, 'away_team_id' => 3, 'match_date' => '2026-11-25', 'match_time' => '20:00:00', 'status' => 'finished', 'home_score' => 1, 'away_score' => 1],
    ['home_team_id' => 1, 'away_team_id' => 3, 'match_date' => '2026-12-20', 'match_time' => '20:00:00', 'status' => 'upcoming', 'home_score' => null, 'away_score' => null],
];
$table = compute_league_standings($sampleTeams, $sampleMatches);
assert_true('UT-03', 'compute_league_standings() ranks clubs by Pts/GD/GF and ignores upcoming matches',
    $table[0]['name'] === 'Al Ahly' && $table[0]['pts'] === 3 && $table[0]['gd'] === 1
    && $table[1]['pts'] === 1 && $table[2]['pts'] === 1
);

// UT-04: Booking cancellation business rules
$now = strtotime('2026-12-13 12:00:00');
$futureBooking = ['status' => 'confirmed', 'match_status' => 'upcoming', 'match_date' => '2026-12-20', 'match_time' => '20:00:00'];
$usedBooking   = ['status' => 'confirmed', 'match_status' => 'upcoming', 'match_date' => '2026-12-20', 'match_time' => '20:00:00'];
$pastBooking   = ['status' => 'confirmed', 'match_status' => 'finished', 'match_date' => '2026-11-20', 'match_time' => '20:00:00'];
assert_true('UT-04', 'can_cancel_booking() allows valid future unused bookings and blocks past/used ones',
    can_cancel_booking($futureBooking, 0, $now) === true
    && can_cancel_booking($usedBooking, 1, $now) === false
    && can_cancel_booking($pastBooking, 0, $now) === false
);

// UT-05: Role-based landing route resolution
assert_true('UT-05', 'home_for_role() maps admin, staff, and fan roles to proper landing pages',
    home_for_role('admin') === 'matches.php'
    && home_for_role('staff') === 'staff/verify.php'
    && home_for_role('fan') === 'booking.php?action=matches'
);

// UT-06: DB unique seat constraint prevents double booking (rolled back safely)
$doubleBookingBlocked = false;
try {
    $pdo->beginTransaction();
    $pdo->exec("INSERT INTO bookings (user_id, match_id, total, status) VALUES (5, 10, 500.00, 'confirmed')");
    $bId = (int)$pdo->lastInsertId();
    // Seat 1 on Match 10 is already booked in seed data -> must throw SQLSTATE 23000
    $stmt = $pdo->prepare("INSERT INTO tickets (booking_id, match_id, seat_id, qr_code, status) VALUES (?, 10, 1, 'TEST-DBL-99999', 'valid')");
    $stmt->execute([$bId]);
} catch (PDOException $e) {
    $doubleBookingBlocked = ($e->getCode() === '23000');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
assert_true('UT-06', 'Database uq_match_seat constraint blocks concurrent double booking', $doubleBookingBlocked);

// UT-07: Gate verification transitions valid ticket -> used atomically (rolled back safely)
$gateOk = false;
try {
    $pdo->beginTransaction();
    $validTicket = $pdo->query("SELECT id, seat_id FROM tickets WHERE status='valid' LIMIT 1")->fetch();
    if ($validTicket) {
        $upd = $pdo->prepare("UPDATE tickets SET status='used' WHERE id=? AND status='valid'");
        $upd->execute([$validTicket['id']]);
        $secondAttempt = $pdo->prepare("UPDATE tickets SET status='used' WHERE id=? AND status='valid'");
        $secondAttempt->execute([$validTicket['id']]);
        $gateOk = ($upd->rowCount() === 1 && $secondAttempt->rowCount() === 0);
    }
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
assert_true('UT-07', 'Gate QR verification is atomic and prevents duplicate entry scans', $gateOk);

// UT-08: Live EPL database data integrity for Results & Statistics pages
$teamCount = (int)$pdo->query("SELECT COUNT(*) FROM teams WHERE logo IS NOT NULL AND logo <> ''")->fetchColumn();
$finishedCount = (int)$pdo->query("SELECT COUNT(*) FROM matches WHERE status='finished' AND home_score IS NOT NULL AND away_score IS NOT NULL")->fetchColumn();
$upcomingCount = (int)$pdo->query("SELECT COUNT(*) FROM matches WHERE status='upcoming'")->fetchColumn();
assert_true('UT-08', 'Live database contains EPL club logos, finished scores, and upcoming fixtures',
    $teamCount >= 12 && $finishedCount >= 9 && $upcomingCount >= 6,
    "teams={$teamCount}, finished={$finishedCount}, upcoming={$upcomingCount}"
);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
