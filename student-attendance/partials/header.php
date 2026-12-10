<?php
require_once __DIR__ . '/../helpers.php';
$loggedIn = current_user_id() !== null;
$currentPage = basename($_SERVER['PHP_SELF']);
function nav_active($page, $current) {
    return $page === $current ? ' active' : '';
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<script>
(function () {
    var saved = localStorage.getItem('theme');
    if (saved === 'dark' || saved === 'light') {
        document.documentElement.setAttribute('data-theme', saved);
    }
})();
</script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="<?= htmlspecialchars($pageDescription ?? 'Check in to your classes with a check-in code and track your attendance.') ?>">
<title><?= htmlspecialchars($pageTitle ?? 'Student Attendance System') ?></title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>
<body>
<nav class="navbar">
<a class="brand" href="<?= ($loggedIn && (function_exists('current_user_is_admin') && current_user_is_admin())) ? 'admin/sessions.php' : 'index.php' ?>"><img src="assets/tarumt-logo.png" alt="TAR UMT" class="brand-logo"><?= ($loggedIn && (function_exists('current_user_is_admin') && current_user_is_admin())) ? 'Admin &middot; ' : '' ?>Student Attendance System</a>
<button type="button" class="nav-toggle" id="nav-toggle" aria-label="Open menu" aria-expanded="false"><span></span><span></span><span></span></button>
<div class="nav-links" id="nav-links">
<?php if ($loggedIn && (function_exists('current_user_is_admin') && current_user_is_admin())): ?>
<a href="admin/sessions.php">Classes</a>
<a href="admin/semesters.php">Semesters</a>
<a href="admin/courses.php">Courses</a>
<a href="admin/enrolments.php">Enrolments</a>
<a href="admin/feedback.php">Feedback</a>
<a href="admin/messages.php">Messages</a>
<a href="admin/users.php">Users</a>
<?php elseif ($loggedIn): ?>
<a href="index.php" class="<?= trim(nav_active('index.php', $currentPage)) ?>">Home</a>
<a href="courses.php" class="<?= trim(nav_active('courses.php', $currentPage)) ?>">Courses</a>
<a href="schedule.php" class="<?= trim(nav_active('schedule.php', $currentPage)) ?>">Schedule</a>
<?php if (!current_user_is_lecturer()): ?>
<a href="checkin.php" class="<?= trim(nav_active('checkin.php', $currentPage)) ?>">Check In</a>
<?php endif; ?>
<?php if (current_user_is_lecturer()): ?>
<a href="attendance_report.php" class="<?= trim(nav_active('attendance_report.php', $currentPage)) ?>">Report</a>
<a href="absence_review.php" class="<?= trim(nav_active('absence_review.php', $currentPage)) ?>">Absences</a>
<?php else: ?>
<a href="absence_requests.php" class="<?= trim(nav_active('absence_requests.php', $currentPage)) ?>">Absences</a>
<?php endif; ?>
<a href="feedback.php" class="<?= trim(nav_active('feedback.php', $currentPage)) ?>">Feedback</a>
<a href="about.php" class="<?= trim(nav_active('about.php', $currentPage)) ?>">About</a>
<a href="contact.php" class="<?= trim(nav_active('contact.php', $currentPage)) ?>">Contact</a>
<?php endif; ?>
<?php if ($loggedIn): ?>
<div class="user-menu">
<button type="button" class="nav-user user-menu-trigger" aria-haspopup="true" aria-expanded="false">
<?= avatar_html(current_user_avatar_info(), 28) ?> Hi, <?= htmlspecialchars(current_user_name()) ?>
</button>
<div class="user-menu-dropdown">
<?php if ((function_exists('current_user_is_admin') && current_user_is_admin())): ?>
<?php elseif (current_user_is_lecturer()): ?>
<a href="sessions.php">My Classes</a>
<a href="attendance_report.php">Attendance Report</a>
<a href="absence_review.php">Absence Requests</a>
<?php else: ?>
<a href="my_attendance.php">My Attendance</a>
<a href="absence_requests.php">My Absence Requests</a>
<?php endif; ?>
<a href="account.php">My Account</a>
<a href="logout.php">Logout</a>
</div>
</div>
<?php else: ?>
<a href="login.php">Login</a>
<?php endif; ?>
<button id="theme-toggle" class="theme-toggle" type="button" aria-label="Toggle dark mode">&#9728;</button>
</div>
</nav>
<main class="container">
