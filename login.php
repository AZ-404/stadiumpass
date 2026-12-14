<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config/db.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . home_for_role($_SESSION['role']));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare('SELECT id, name, password_hash, role FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id']   = $user['id'];
        $_SESSION['name']      = $user['name'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['role']      = $user['role'];
        header('Location: ' . home_for_role($user['role']));
        exit;
    }
    $error = 'Invalid email or password.';
}

$page_title = 'Login';
require_once __DIR__ . '/includes/header.php';
?>

<div class="card" style="max-width: 440px; margin: 2.5rem auto;">
  <h2 class="page-title" style="font-size: 1.55rem; margin-bottom: 1.25rem;">Login to Stadium Pass</h2>
  <?php if ($error): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>
  
  <form method="post" action="login.php">
    <div class="form-group">
      <label for="email">Email</label>
      <input type="email" id="email" name="email" class="form-control" required autofocus>
    </div>
    <div class="form-group">
      <label for="password">Password</label>
      <input type="password" id="password" name="password" class="form-control" required>
    </div>
    <button type="submit" class="btn" style="width: 100%; margin-top: 0.5rem;">Login</button>
  </form>

  <!-- هنا مكان الكود بالظبط -->
  <div style="margin: 1.25rem 0; text-align: center; color: #94a3b8; font-size: 0.875rem;">
    OR
  </div>

  <!-- Google Sign In Button -->
  <a href="https://accounts.google.com/o/oauth2/v2/auth?client_id=11470106458-70arf70ctjej1l4p7pemskmim7f9ol4k.apps.googleusercontent.com&redirect_uri=http://localhost/stadiumpass/google-callback.php&response_type=code&scope=email%20profile" 
     style="display: flex; align-items: center; justify-content: center; gap: 10px; width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; background: #ffffff; color: #334155; font-weight: 600; text-decoration: none; box-sizing: border-box;">
    <img src="https://www.svgrepo.com/show/475656/google-color.svg" alt="Google" style="width: 18px; height: 18px;">
    Sign in with Google
  </a>

  <p style="margin-top: 1.25rem; text-align: center; color: var(--text-muted);">
    Don't have an account? <a href="register.php" style="color: var(--green); font-weight: 700;">Register here</a>
  </p>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>