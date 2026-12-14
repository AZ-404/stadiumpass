<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$is_staff_dir = (basename(dirname($_SERVER['SCRIPT_NAME'])) === 'staff');
$root_path = $is_staff_dir ? '../' : '';
$current_page = basename($_SERVER['PHP_SELF']);

$role = $_SESSION['role'] ?? 'guest';
$user_display_name = $_SESSION['user_name'] ?? $_SESSION['name'] ?? '';
$title = $page_title ?? 'Stadium Pass';
$asset_ver = function (string $rel): string {
    $p = dirname(__DIR__) . '/' . ltrim($rel, '/');
    return is_file($p) ? (string)filemtime($p) : '2';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($title) ?> - Stadium Pass</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cairo:wght@500;700;800&family=Inter:wght@400;500;600;700&family=Oswald:wght@500;600;700&display=swap">
  <link rel="stylesheet" href="<?= $root_path ?>style.css?v=<?= $asset_ver('style.css') ?>">
<?php if (!empty($body_class)): ?>
  <link rel="stylesheet" href="<?= $root_path ?>assets/home.css?v=<?= $asset_ver('assets/home.css') ?>">
<?php if (!empty($show_intro)): ?>
  <link rel="stylesheet" href="<?= $root_path ?>assets/intro.css?v=<?= $asset_ver('assets/intro.css') ?>">
<?php endif; ?>
<?php if (!empty($show_video)): ?>
  <link rel="stylesheet" href="<?= $root_path ?>assets/scrollvideo.css?v=<?= $asset_ver('assets/scrollvideo.css') ?>">
<?php endif; ?>
<?php endif; ?>
</head>
<body<?= !empty($body_class) ? ' class="' . htmlspecialchars($body_class) . '"' : '' ?>>
  <header class="site-header">
    <div class="nav-container">
      <a href="<?= $root_path ?>index.php" class="brand-logo">
        STADIUM<span>PASS</span>
        <span class="brand-badge">EPL</span>
      </a>

      <button type="button" class="nav-toggle" aria-label="Toggle navigation" onclick="document.getElementById('mainNav').classList.toggle('is-open')">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
      </button>

      <ul class="nav-links" id="mainNav">
        <?php if ($role === 'admin'): ?>
          <li><a href="<?= $root_path ?>matches.php" class="<?= $current_page === 'matches.php' ? 'active' : '' ?>">Matches</a></li>
          <li><a href="<?= $root_path ?>sections.php" class="<?= $current_page === 'sections.php' ? 'active' : '' ?>">Sections</a></li>
          <li><a href="<?= $root_path ?>prices.php" class="<?= $current_page === 'prices.php' ? 'active' : '' ?>">Prices</a></li>
          <li><a href="<?= $root_path ?>reports.php" class="<?= $current_page === 'reports.php' ? 'active' : '' ?>">Reports</a></li>
          <li><a href="<?= $root_path ?>results.php" class="<?= $current_page === 'results.php' ? 'active' : '' ?>">Results</a></li>
          <li><a href="<?= $root_path ?>statistics.php" class="<?= $current_page === 'statistics.php' ? 'active' : '' ?>">Analytics</a></li>
          <li><a href="<?= $root_path ?>booking.php?action=matches">Fan View</a></li>
          <li><a href="<?= $root_path ?>staff/verify.php">Staff Gate</a></li>
        <?php elseif ($role === 'staff'): ?>
          <li><a href="<?= $root_path ?>staff/verify.php" class="<?= $current_page === 'verify.php' ? 'active' : '' ?>">Verify Ticket</a></li>
          <li><a href="<?= $root_path ?>staff/entries.php" class="<?= $current_page === 'entries.php' ? 'active' : '' ?>">Section Entries</a></li>
          <li><a href="<?= $root_path ?>staff/complaints.php" class="<?= $current_page === 'complaints.php' ? 'active' : '' ?>">Complaints</a></li>
          <li><a href="<?= $root_path ?>results.php" class="<?= $current_page === 'results.php' ? 'active' : '' ?>">Match Results</a></li>
        <?php else: ?>
          <li><a href="<?= $root_path ?>booking.php?action=matches" class="<?= ($current_page === 'booking.php' && ($_GET['action'] ?? '') !== 'my_bookings') ? 'active' : '' ?>">Matches</a></li>
          <li><a href="<?= $root_path ?>results.php" class="<?= $current_page === 'results.php' ? 'active' : '' ?>">Match Results</a></li>
          <li><a href="<?= $root_path ?>statistics.php" class="<?= $current_page === 'statistics.php' ? 'active' : '' ?>">Statistical Analysis</a></li>
          <li><a href="<?= $root_path ?>my_bookings.php" class="<?= $current_page === 'my_bookings.php' ? 'active' : '' ?>">My Bookings</a></li>
        <?php endif; ?>

        <?php if (!empty($_SESSION['user_id'])): ?>
          <li><span class="nav-user"><?= htmlspecialchars($user_display_name ?: ucfirst($role)) ?> &middot; <?= ucfirst($role) ?></span></li>
          <li><a href="<?= $root_path ?>logout.php" class="btn-nav-outline">Logout</a></li>
        <?php else: ?>
          <li><a href="<?= $root_path ?>login.php" class="btn-nav-outline">Login</a></li>
          <li><a href="<?= $root_path ?>register.php" class="btn btn-small">Sign Up</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </header>
  <main class="main-content">
