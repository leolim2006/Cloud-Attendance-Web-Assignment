<?php
// Enhancement 1 (student): list my absence requests, with search + status filter.
require 'config.php';
require 'auth.php';
require 'helpers.php';
require_login();
if (current_user_is_lecturer()) {
    header('Location: absence_review.php');
    exit;
}

$uid = current_user_id();
$status = $_GET['status'] ?? '';
if (!in_array($status, absence_statuses(), true)) {
    $status = '';
}
$q = trim($_GET['q'] ?? '');

$flashError = $_SESSION['flash_error'] ?? null;
$flashSuccess = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_error'], $_SESSION['flash_success']);

$like = '%' . $q . '%';
$stmt = $conn->prepare("
    SELECT r.id, r.session_id, r.user_id, r.reason_type, r.details, r.status, r.lecturer_note, r.reviewed_by, r.reviewed_at, r.created_at, r.updated_at, r.mc_filename, r.mc_size, s.session_date, s.start_time, s.end_time, s.class_type, c.code, c.name AS course_name,
           rv.name AS reviewer_name
    FROM absence_requests r
    JOIN class_sessions s ON s.id = r.session_id
    JOIN courses c ON c.id = s.course_id
    LEFT JOIN users rv ON rv.id = r.reviewed_by
    WHERE r.user_id = ?
      AND (? = '' OR r.status = ?)
      AND (? = '' OR c.code LIKE ? OR c.name LIKE ? OR r.details LIKE ?)
    ORDER BY r.created_at DESC
");
$stmt->bind_param('issssss', $uid, $status, $status, $q, $like, $like, $like);
$stmt->execute();
$requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$canRequest = count(absence_eligible_sessions($conn, $uid)) > 0;

$pageTitle = 'My Absence Requests';
require 'partials/header.php';
?>
<div class="page-header">
<div class="page-header-top">
<div>
<h1>My Absence Requests</h1>
<p>Missed a class for a valid reason (e.g. MC)? Submit a request within <?= ABSENCE_REQUEST_DAYS ?> days.
Once your lecturer approves it, the class shows as <strong>Excused</strong> and no longer counts against your attendance.</p>
</div>
<?php if ($canRequest): ?>
<a class="btn" href="absence_request_form.php">+ New Request</a>
<?php endif; ?>
</div>
</div>
<?php if ($flashError): ?><p class="alert alert-error"><?= htmlspecialchars($flashError) ?></p><?php endif; ?>
<?php if ($flashSuccess): ?><p class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></p><?php endif; ?>

<form method="get" class="filter-bar">
<label>Search
<input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Course code, name or details">
</label>
<label>Status
<select name="status" onchange="this.form.submit()">
<option value="">All statuses</option>
<?php foreach (absence_statuses() as $st): ?>
<option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= $st ?></option>
<?php endforeach; ?>
</select>
</label>
<button type="submit">Search</button>
</form>

<?php if (empty($requests)): ?>
<div class="empty-state">
<div class="empty-state-icon">&#128221;</div>
<p><?= ($q !== '' || $status !== '') ? 'No requests match your search.' : 'You have not submitted any absence requests.' ?></p>
</div>
<?php else: ?>
<table>
<tr><th>Class</th><th>Reason</th><th>Details</th><th>MC</th><th>Submitted</th><th>Status</th><th>Lecturer's Note</th><th>Actions</th></tr>
<?php foreach ($requests as $r): ?>
<tr>
<td><strong><?= htmlspecialchars($r['code']) ?></strong> <?= htmlspecialchars($r['class_type']) ?><br>
<span class="form-hint"><?= htmlspecialchars(date('D, d M Y', strtotime($r['session_date']))) ?>, <?= htmlspecialchars(format_time_range($r['start_time'], $r['end_time'])) ?></span></td>
<td><?= htmlspecialchars($r['reason_type']) ?></td>
<td><?= nl2br(htmlspecialchars($r['details'])) ?></td>
<td><?php if (!empty($r['mc_size'])): ?><a class="btn btn-secondary btn-small" href="absence_file.php?id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener">View PDF</a><?php else: ?><span class="form-hint">None</span><?php endif; ?></td>
<td><?= htmlspecialchars(date('d M Y, g:i a', strtotime($r['created_at']))) ?></td>
<td><span class="badge <?= absence_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span></td>
<td><?= $r['lecturer_note'] !== null ? htmlspecialchars($r['lecturer_note']) . '<br><span class="form-hint">' . htmlspecialchars($r['reviewer_name'] ?? '') . '</span>' : '&mdash;' ?></td>
<td>
<?php if ($r['status'] === 'Pending'): ?>
<a class="btn btn-secondary btn-small" href="absence_request_form.php?id=<?= (int)$r['id'] ?>">Edit</a>
<form action="absence_request_delete.php" method="post" style="display:inline" onsubmit="return confirm('Withdraw this absence request for ' + <?= js_attr($r['code']) ?> + '? This cannot be undone.');">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<button type="submit" class="btn-small btn-danger">Withdraw</button>
</form>
<?php else: ?>
<span class="form-hint">Locked after review</span>
<?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php require 'partials/footer.php'; ?>
