<?php
require 'config.php';
require 'auth.php';
require 'helpers.php';
require_login();

$uid = current_user_id();
$profileError = '';
$profileSuccess = '';
$passwordError = '';
$passwordSuccess = '';
$photoError = '';
$photoSuccess = '';

$stmt = $conn->prepare('SELECT id, name, email, id_number, login_id, faculty, date_of_birth, avatar_version FROM users WHERE id = ?');
$stmt->bind_param('i', $uid);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'profile') {
    $name          = trim($_POST['name'] ?? '');
    $faculty       = trim($_POST['faculty'] ?? '');
    $date_of_birth = trim($_POST['date_of_birth'] ?? '');

    $dob = DateTime::createFromFormat('!Y-m-d', $date_of_birth);
    if ($name === '' || $date_of_birth === '' || $faculty === '') {
        $profileError = 'All fields are required.';
    } elseif (mb_strlen($name) > 100) {
        $profileError = 'Name must be 100 characters or fewer.';
    } elseif (!in_array($faculty, tarumt_faculties(), true)) {
        $profileError = 'Please choose a faculty from the list.';
    } elseif (!$dob || $dob->format('Y-m-d') !== $date_of_birth || $date_of_birth >= date('Y-m-d') || $date_of_birth < '1900-01-01') {
        $profileError = 'Please enter a valid date of birth.';
    } else {
        $stmt = $conn->prepare('UPDATE users SET name = ?, faculty = ?, date_of_birth = ? WHERE id = ?');
        $stmt->bind_param('sssi', $name, $faculty, $date_of_birth, $uid);
        if (!$stmt->execute()) {
            $profileError = 'Could not save your profile. Please try again.';
        }
        $stmt->close();
    }
    if ($profileError === '') {
        $_SESSION['user_name'] = $name;
        $user['name'] = $name;
        $user['faculty'] = $faculty;
        $user['date_of_birth'] = $date_of_birth;
        $profileSuccess = 'Profile updated.';
    }
}

// Profile picture: upload a new one, or remove it. Stored in the database so
// every server behind the load balancer can show it.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'photo') {
    if (($_POST['action'] ?? '') === 'remove') {
        $stmt = $conn->prepare('UPDATE users SET avatar = NULL, avatar_type = NULL, avatar_version = 0 WHERE id = ?');
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $stmt->close();
        $user['avatar_version'] = 0;
        $photoSuccess = 'Profile picture removed.';
    } else {
        [$photoError, $mime, $bytes] = read_avatar_upload($_FILES['avatar'] ?? []);
        if ($photoError === '') {
            $null = null;
            $stmt = $conn->prepare('UPDATE users SET avatar = ?, avatar_type = ?, avatar_version = avatar_version + 1 WHERE id = ?');
            $stmt->bind_param('bsi', $null, $mime, $uid);
            $stmt->send_long_data(0, $bytes);
            $ok = $stmt->execute();
            $stmt->close();
            if ($ok) {
                $user['avatar_version'] = (int)$conn->query('SELECT avatar_version FROM users WHERE id = ' . (int)$uid)->fetch_row()[0];
                $photoSuccess = 'Profile picture updated.';
            } else {
                $photoError = 'Could not save the picture. Please try again.';
            }
        }
    }
    $_SESSION['avatar_version'] = (int)$user['avatar_version'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'password') {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    $stmt = $conn->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!password_verify($current, $row['password_hash'])) {
        $passwordError = 'Current password is incorrect.';
    } elseif (strlen($new) < 6) {
        $passwordError = 'New password must be at least 6 characters.';
    } elseif ($new !== $confirm) {
        $passwordError = 'New passwords do not match.';
    } else {
        $newHash = password_hash($new, PASSWORD_DEFAULT);
        $stmt = $conn->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $stmt->bind_param('si', $newHash, $uid);
        $stmt->execute();
        $stmt->close();
        $passwordSuccess = 'Password changed.';
    }
}

$pageTitle = 'My Account';
require 'partials/header.php';
?>
<div class="page-header">
<h1>My Account</h1>
<p>Manage your profile and password.</p>
</div>

<div class="form-card" style="margin-bottom:24px;">
<h2>Profile Picture</h2>
<?php if ($photoError): ?><p class="alert alert-error"><?= htmlspecialchars($photoError) ?></p><?php endif; ?>
<?php if ($photoSuccess): ?><p class="alert alert-success"><?= htmlspecialchars($photoSuccess) ?></p><?php endif; ?>
<div class="avatar-edit">
<?= avatar_html($user, 96) ?>
<div>
<form method="post" enctype="multipart/form-data" data-no-ajax>
<input type="hidden" name="form" value="photo">
<input type="hidden" name="MAX_FILE_SIZE" value="<?= AVATAR_MAX_BYTES ?>">
<input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required>
<span class="form-hint">JPG, PNG or WebP, up to 1 MB.</span>
<button type="submit" class="btn-small">Upload Picture</button>
</form>
<?php if (!empty($user['avatar_version'])): ?>
<form method="post" data-no-ajax onsubmit="return confirm('Remove your profile picture?');">
<input type="hidden" name="form" value="photo">
<input type="hidden" name="action" value="remove">
<button type="submit" class="btn-small btn-secondary">Remove Picture</button>
</form>
<?php endif; ?>
</div>
</div>
</div>

<div class="form-card" style="margin-bottom:24px;">
<h2>Profile</h2>
<?php if ($profileError): ?><p class="alert alert-error"><?= htmlspecialchars($profileError) ?></p><?php endif; ?>
<?php if ($profileSuccess): ?><p class="alert alert-success"><?= htmlspecialchars($profileSuccess) ?></p><?php endif; ?>
<form method="post" data-no-ajax>
<input type="hidden" name="form" value="profile">
<label>Full Name <span class="required-mark">*</span> <input type="text" name="name" value="<?= htmlspecialchars($user['name']) ?>" required></label>
<label>Email <input type="email" value="<?= htmlspecialchars($user['email']) ?>" disabled></label>
<label>Student ID / Staff ID <input type="text" value="<?= htmlspecialchars($user['id_number']) ?>" disabled></label>
<label>Login ID <input type="text" value="<?= htmlspecialchars($user['login_id']) ?>" disabled>
<span class="form-hint">Use these digits to log in.</span></label>
<label>Faculty <span class="required-mark">*</span>
<select name="faculty" required>
<option value="">-- Select Faculty / Centre --</option>
<?php foreach (tarumt_faculties() as $f): ?>
<option value="<?= htmlspecialchars($f) ?>" <?= ($user['faculty'] ?? '') === $f ? 'selected' : '' ?>><?= htmlspecialchars($f) ?></option>
<?php endforeach; ?>
</select>
</label>
<label>Date of Birth <span class="required-mark">*</span> <input type="date" name="date_of_birth" value="<?= htmlspecialchars($user['date_of_birth'] ?? '') ?>" required></label>
<button type="submit">Save Changes</button>
</form>
</div>

<div class="form-card">
<h2>Change Password</h2>
<?php if ($passwordError): ?><p class="alert alert-error"><?= htmlspecialchars($passwordError) ?></p><?php endif; ?>
<?php if ($passwordSuccess): ?><p class="alert alert-success"><?= htmlspecialchars($passwordSuccess) ?></p><?php endif; ?>
<form method="post" data-no-ajax>
<input type="hidden" name="form" value="password">
<label>Current Password <span class="required-mark">*</span>
<div class="password-field">
<input type="password" name="current_password" required>
<button type="button" class="password-toggle" tabindex="-1" aria-label="Show password"></button>
</div>
</label>
<label>New Password <span class="required-mark">*</span>
<div class="password-field">
<input type="password" name="new_password" required>
<button type="button" class="password-toggle" tabindex="-1" aria-label="Show password"></button>
</div>
</label>
<label>Confirm New Password <span class="required-mark">*</span>
<div class="password-field">
<input type="password" name="confirm_password" required>
<button type="button" class="password-toggle" tabindex="-1" aria-label="Show password"></button>
</div>
</label>
<button type="submit">Change Password</button>
</form>
</div>
<?php require 'partials/footer.php'; ?>
