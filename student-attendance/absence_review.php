<?php
// Enhancement 1 (lecturer): review absence requests for the courses you teach.
require 'config.php';
require 'auth.php';
require 'helpers.php';
require_lecturer();

$uid = current_user_id();
$status = $_GET['status'] ?? 'Pending';
if ($status !== '' && !in_array($status, absence_statuses(), true)) {
    $status = 'Pending';
}
$courseId = (int)($_GET['course_id'] ?? 0);
$flashError = $_SESSION['flash_error'] ?? null;
$flashSuccess = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_error'], $_SESSION['flash_success']);

$stmt = $conn->prepare("
    SELECT r.id, r.session_id, r.user_id, r.reason_type, r.details, r.status, r.lecturer_note, r.reviewed_by, r.reviewed_at, r.created_at, r.updated_at, r.mc_filename, r.mc_size, s.session_date, s.start_time, s.end_time, s.class_type, c.code, c.name AS course_name,
           u.name AS student_name, u.id_number, u.id AS student_id, u.avatar_version
    FROM absence_requests r
    JOIN class_sessions s ON s.id = r.session_id
    JOIN courses c ON c.id = s.course_id
    JOIN users u ON u.id = r.user_id
    WHERE c.lecturer_id = ?
      AND (? = '' OR r.status = ?)
      AND (? = 0 OR c.id = ?)
    ORDER BY (r.status = 'Pending') DESC, r.created_at DESC
");
$stmt->bind_param('issii', $uid, $status, $status, $courseId, $courseId);
$stmt->execute();
$requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare('SELECT id, code, name FROM courses WHERE lecturer_id = ? ORDER BY code');
$stmt->bind_param('i', $uid);
$stmt->execute();
$myCourses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Absence Requests';
require 'partials/header.php';
?>
<div class="page-header">
<h1>Absence Requests</h1>
<p>Approve a valid reason to mark the class as <strong>Excused</strong>. A note is required when rejecting, so the student knows why.</p>
</div>
<?php if ($flashError): ?><p class="alert alert-error"><?= htmlspecialchars($flashError) ?></p><?php endif; ?>
<?php if ($flashSuccess): ?><p class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></p><?php endif; ?>

<form method="get" class="filter-bar">
<label>Status
<select name="status" onchange="this.form.submit()">
<option value="" <?= $status === '' ? 'selected' : '' ?>>All statuses</option>
<?php foreach (absence_statuses() as $st): ?>
<option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= $st ?></option>
<?php endforeach; ?>
</select>
</label>
<label>Course
<select name="course_id" onchange="this.form.submit()">
<option value="0">All my courses</option>
<?php foreach ($myCourses as $c): ?>
<option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $courseId ? 'selected' : '' ?>><?= htmlspecialchars($c['code']) ?> <?= htmlspecialchars($c['name']) ?></option>
<?php endforeach; ?>
</select>
</label>
<noscript><button type="submit">Filter</button></noscript>
</form>

<?php if (empty($requests)): ?>
<div class="empty-state">
<div class="empty-state-icon">&#9989;</div>
<p>No <?= $status !== '' ? strtolower($status) . ' ' : '' ?>absence requests.</p>
</div>
<?php else: ?>
<table>
<tr><th>Student</th><th>Class</th><th>Reason</th><th>Details</th><th>MC</th><th>Status</th><th>Decision</th></tr>
<?php foreach ($requests as $r): ?>
<tr>
<td><div class="name-cell"><?= avatar_html(['id' => $r['student_id'], 'name' => $r['student_name'], 'avatar_version' => $r['avatar_version']], 32) ?> <span><strong><?= htmlspecialchars($r['student_name']) ?></strong><br><span class="form-hint"><?= htmlspecialchars($r['id_number'] ?? '-') ?></span></span></div></td>
<td><strong><?= htmlspecialchars($r['code']) ?></strong> <?= htmlspecialchars($r['class_type']) ?><br>
<span class="form-hint"><?= htmlspecialchars(date('D, d M Y', strtotime($r['session_date']))) ?></span></td>
<td><?= htmlspecialchars($r['reason_type']) ?></td>
<td><?= nl2br(htmlspecialchars($r['details'])) ?></td>
<td><?php if (!empty($r['mc_size'])): ?><a class="btn btn-secondary btn-small" href="absence_file.php?id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener">View PDF</a><?php else: ?><span class="form-hint">None</span><?php endif; ?></td>
<td><span class="badge <?= absence_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span></td>
<td>
<?php if ($r['status'] === 'Pending'): ?>
<form action="absence_review_action.php" method="post" class="inline-review">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<input type="text" name="note" maxlength="255" placeholder="Note (required to reject)">
<button type="submit" name="decision" value="Approved" class="btn-small">Approve</button>
<button type="submit" name="decision" value="Rejected" class="btn-small btn-danger" onclick="return confirm('Reject this request? The class will stay Absent.');">Reject</button>
</form>
<?php else: ?>
<?= htmlspecialchars($r['lecturer_note'] ?? '') ?><br>
<span class="form-hint"><?= $r['reviewed_at'] ? htmlspecialchars(date('d M Y, g:i a', strtotime($r['reviewed_at']))) : '' ?></span>
<?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php require 'partials/footer.php'; ?>
