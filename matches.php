<?php
/* Admin: manage matches (add / edit / record scores / delete) */
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_role('admin');

$error   = '';
$success = '';

$teams = $pdo->query("SELECT id, name, logo FROM teams ORDER BY name")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'update') {
        $home       = (int)($_POST['home_team_id'] ?? 0);
        $away       = (int)($_POST['away_team_id'] ?? 0);
        $date       = $_POST['match_date'] ?? '';
        $time       = $_POST['match_time'] ?? '';
        $stadium    = trim($_POST['stadium'] ?? 'Cairo International Stadium');
        $round_name = trim($_POST['round_name'] ?? 'Egyptian Premier League');
        $status     = $_POST['status'] ?? 'upcoming';
        $home_score = ($_POST['home_score'] ?? '') !== '' ? (int)$_POST['home_score'] : null;
        $away_score = ($_POST['away_score'] ?? '') !== '' ? (int)$_POST['away_score'] : null;
        $id         = (int)($_POST['id'] ?? 0);

        if ($home === 0 || $away === 0 || $date === '' || $time === '') {
            $error = 'Please fill in all required match fields.';
        } elseif ($home === $away) {
            $error = 'The two teams must be different.';
        } elseif (!in_array($status, ['upcoming', 'finished', 'cancelled'], true)) {
            $error = 'Invalid status.';
        } else {
            if ($status === 'finished') {
                $home_score = $home_score ?? 0;
                $away_score = $away_score ?? 0;
            }
            if ($action === 'add') {
                $stmt = $pdo->prepare(
                    "INSERT INTO matches (home_team_id, away_team_id, match_date, match_time, stadium, round_name, home_score, away_score, status)
                     VALUES (:h, :a, :d, :t, :st, :rn, :hs, :as, :s)"
                );
                $stmt->execute([
                    ':h' => $home, ':a' => $away, ':d' => $date, ':t' => $time,
                    ':st' => $stadium ?: 'Cairo International Stadium',
                    ':rn' => $round_name ?: 'Egyptian Premier League',
                    ':hs' => $home_score, ':as' => $away_score, ':s' => $status,
                ]);
                header('Location: matches.php?msg=added');
            } else {
                $stmt = $pdo->prepare(
                    "UPDATE matches SET home_team_id = :h, away_team_id = :a,
                            match_date = :d, match_time = :t, stadium = :st, round_name = :rn,
                            home_score = :hs, away_score = :as, status = :s
                     WHERE id = :id"
                );
                $stmt->execute([
                    ':h' => $home, ':a' => $away, ':d' => $date, ':t' => $time,
                    ':st' => $stadium ?: 'Cairo International Stadium',
                    ':rn' => $round_name ?: 'Egyptian Premier League',
                    ':hs' => $home_score, ':as' => $away_score, ':s' => $status, ':id' => $id,
                ]);
                header('Location: matches.php?msg=updated');
            }
            exit;
        }

    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        try {
            $stmt = $pdo->prepare("DELETE FROM matches WHERE id = :id");
            $stmt->execute([':id' => $id]);
            header('Location: matches.php?msg=deleted');
            exit;
        } catch (PDOException $e) {
            $error = 'This match already has bookings, so it cannot be deleted. Edit it and set the status to "cancelled" instead.';
        }
    }
}

$messages = [
    'added'   => 'Match added.',
    'updated' => 'Match updated.',
    'deleted' => 'Match deleted.',
];
if (isset($_GET['msg'], $messages[$_GET['msg']])) {
    $success = $messages[$_GET['msg']];
}

$edit = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM matches WHERE id = :id");
    $stmt->execute([':id' => (int)$_GET['edit']]);
    $edit = $stmt->fetch() ?: null;
}

$matches = $pdo->query(
    "SELECT m.*,
            th.name AS home_team, th.logo AS home_logo,
            ta.name AS away_team, ta.logo AS away_logo
     FROM matches m
     JOIN teams th ON th.id = m.home_team_id
     JOIN teams ta ON ta.id = m.away_team_id
     ORDER BY m.match_date DESC, m.match_time DESC"
)->fetchAll();

$page_title = 'Manage Matches';
require_once __DIR__ . '/includes/header.php';
?>

<h1 class="page-title">Manage Matches &amp; Results</h1>

<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
<?php if ($error):   ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card">
  <h2><?= $edit ? 'Edit match #' . (int)$edit['id'] : 'Schedule a new match' ?></h2>
  <form method="post" action="matches.php">
    <input type="hidden" name="action" value="<?= $edit ? 'update' : 'add' ?>">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>

    <div class="form-row">
      <div class="form-group">
        <label for="home_team_id">Home team</label>
        <select id="home_team_id" name="home_team_id" class="form-control" required>
          <option value="">Choose...</option>
          <?php foreach ($teams as $t): ?>
            <option value="<?= (int)$t['id'] ?>" <?= ($edit && $edit['home_team_id'] == $t['id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($t['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="away_team_id">Away team</label>
        <select id="away_team_id" name="away_team_id" class="form-control" required>
          <option value="">Choose...</option>
          <?php foreach ($teams as $t): ?>
            <option value="<?= (int)$t['id'] ?>" <?= ($edit && $edit['away_team_id'] == $t['id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($t['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="match_date">Date</label>
        <input type="date" id="match_date" name="match_date" class="form-control" required
               value="<?= $edit ? htmlspecialchars($edit['match_date']) : '' ?>">
      </div>
      <div class="form-group">
        <label for="match_time">Time</label>
        <input type="time" id="match_time" name="match_time" class="form-control" required
               value="<?= $edit ? htmlspecialchars(substr($edit['match_time'], 0, 5)) : '' ?>">
      </div>
      <div class="form-group">
        <label for="stadium">Stadium</label>
        <input type="text" id="stadium" name="stadium" class="form-control"
               value="<?= $edit ? htmlspecialchars($edit['stadium'] ?? 'Cairo International Stadium') : 'Cairo International Stadium' ?>">
      </div>
      <div class="form-group">
        <label for="round_name">Round</label>
        <input type="text" id="round_name" name="round_name" class="form-control"
               value="<?= $edit ? htmlspecialchars($edit['round_name'] ?? 'Egyptian Premier League') : 'Round 6' ?>">
      </div>
      <div class="form-group">
        <label for="status">Status</label>
        <select id="status" name="status" class="form-control">
          <?php foreach (['upcoming', 'finished', 'cancelled'] as $s): ?>
            <option value="<?= $s ?>" <?= ($edit && $edit['status'] === $s) ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="home_score">Home Score (if finished)</label>
        <input type="number" min="0" id="home_score" name="home_score" class="form-control"
               value="<?= ($edit && $edit['home_score'] !== null) ? (int)$edit['home_score'] : '' ?>" placeholder="e.g. 2">
      </div>
      <div class="form-group">
        <label for="away_score">Away Score (if finished)</label>
        <input type="number" min="0" id="away_score" name="away_score" class="form-control"
               value="<?= ($edit && $edit['away_score'] !== null) ? (int)$edit['away_score'] : '' ?>" placeholder="e.g. 1">
      </div>
    </div>

    <button type="submit" class="btn"><?= $edit ? 'Save changes' : 'Add match' ?></button>
    <?php if ($edit): ?><a href="matches.php" class="btn btn-secondary">Cancel</a><?php endif; ?>
  </form>
</div>

<div class="card">
  <h2>All matches</h2>
  <?php if (count($matches) === 0): ?>
    <p>No matches yet.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="data">
      <tr><th>#</th><th>Match</th><th>Round / Stadium</th><th>Date &amp; Time</th><th>Score</th><th>Status</th><th>Actions</th></tr>
      <?php foreach ($matches as $m): ?>
        <tr>
          <td><?= (int)$m['id'] ?></td>
          <td>
            <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap;">
              <img src="<?= htmlspecialchars(team_logo_path($m['home_logo'])) ?>" alt="" width="26" height="26" class="club-logo-sm">
              <strong><?= htmlspecialchars($m['home_team']) ?></strong>
              <span style="color:var(--text-muted);">vs</span>
              <img src="<?= htmlspecialchars(team_logo_path($m['away_logo'])) ?>" alt="" width="26" height="26" class="club-logo-sm">
              <strong><?= htmlspecialchars($m['away_team']) ?></strong>
            </div>
          </td>
          <td style="font-size:.86rem;color:var(--text-muted);">
            <strong style="color:var(--text-main);"><?= htmlspecialchars($m['round_name'] ?? 'EPL') ?></strong><br>
            <?= htmlspecialchars($m['stadium'] ?? '') ?>
          </td>
          <td><?= htmlspecialchars($m['match_date']) ?> &middot; <?= htmlspecialchars(substr($m['match_time'], 0, 5)) ?></td>
          <td>
            <?php if ($m['status'] === 'finished'): ?>
              <strong style="color:var(--green);"><?= (int)$m['home_score'] ?> - <?= (int)$m['away_score'] ?></strong>
            <?php else: ?>
              <span style="color:var(--text-muted);">&mdash;</span>
            <?php endif; ?>
          </td>
          <td><span class="badge badge-<?= htmlspecialchars($m['status']) ?>"><?= htmlspecialchars($m['status']) ?></span></td>
          <td>
            <a href="matches.php?edit=<?= (int)$m['id'] ?>" class="btn btn-small btn-secondary">Edit</a>
            <form method="post" action="matches.php" class="inline-form"
                  onsubmit="return confirm('Delete this match?');">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <button type="submit" class="btn btn-small btn-danger">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
