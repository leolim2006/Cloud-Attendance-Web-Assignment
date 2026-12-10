<?php
require 'config.php';
require 'auth.php';
require 'helpers.php';
if (current_user_id()) {
    header('Location: ' . (current_user_is_admin() ? 'admin/sessions.php' : 'index.php'));
    exit;
}
$error = '';
$typedId = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $typedId = trim($_POST['login_id'] ?? '');
    $password = $_POST['password'] ?? '';
    $loginId = normalise_login_input($typedId);

    $user = null;
    if ($loginId !== null) {
        $stmt = $conn->prepare('SELECT id, name, password_hash, is_admin, role FROM users WHERE login_id = ?');
        $stmt->bind_param('s', $loginId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    if ($user && password_verify($password, $user['password_hash'])) {
        // New session ID on login, so a session ID planted before login
        // (session fixation) is useless afterwards.
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['is_admin'] = (bool)$user['is_admin'];
        $_SESSION['role'] = $user['role'];
        $next = $_SESSION['after_login'] ?? '';
        unset($_SESSION['after_login']);
        // Only follow a same-site path to a check-in link, never an outside URL.
        // (?!/) rejects "//host/..." - a protocol-relative URL to another site.
        $safeNext = preg_match('#^/(?!/)[A-Za-z0-9_./-]*checkin\.php\?code=[0-9]{6}$#', $next) ? $next : '';
        header('Location: ' . ($user['is_admin'] ? 'admin/sessions.php' : ($safeNext ?: 'index.php')));
        exit;
    } else {
        $error = 'Invalid ID or password.';
    }
}

$pageTitle = 'Login';
require 'partials/header.php';
?>
<div class="auth-card">
<h1>Login</h1>
<?php if ($error): ?><p class="alert alert-error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<form method="post" data-no-ajax>
<label>Student / Staff ID <span class="required-mark">*</span>
<input type="text" name="login_id" value="<?= htmlspecialchars(preg_replace('/\D/', '', $typedId)) ?>" inputmode="numeric" maxlength="7" minlength="7" pattern="[0-9]{7}" title="7 digits, e.g. 1234567" autocomplete="username" placeholder="e.g. 1234567" required autofocus
 oninput="this.value = this.value.replace(/\D/g, '').slice(0, 7)">
<span class="form-hint">Example: 1234567</span>
</label>
<label>Password <span class="required-mark">*</span>
<div class="password-field">
<input type="password" name="password" required>
<button type="button" class="password-toggle" tabindex="-1" aria-label="Show password"></button>
</div>
</label>
<button type="submit">Login</button>
</form>
<p>Don't have an account? Accounts are created by the Academic Administration Office.</p>
</div>
<?php require 'partials/footer.php'; ?>
