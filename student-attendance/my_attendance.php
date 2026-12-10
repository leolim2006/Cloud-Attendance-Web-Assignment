<?php
require 'config.php';
require 'auth.php';
require 'helpers.php';
require_login();
// Lecturers have no attendance of their own: their view is the report.
if (current_user_is_lecturer()) {
    header('Location: attendance_report.php');
    exit;
}

$uid = current_user_id();
$semesters = semester_options($conn);
$semester = selected_semester($conn, $semesters);
$semesterId = (int)($semester['id'] ?? 0);
$semesterStart = $semester['start_date'] ?? '1970-01-01';
$semesterEnd = $semester ? semester_end_date($semester) : '1970-01-01';

// Every session so far (today included) in the chosen semester for the
// courses this student is enrolled in that semester, with their check-in if
// any. A past session with no check-in
// counts as Absent; today's session that hasn't ended (or is still open for
// check-in) is "Pending".
$stmt = $conn->prepare('
    SELECT s.session_date, s.start_time, s.end_time, s.class_type, s.venue, s.open_until,
           s.id AS session_id, c.code, c.name AS course_name, a.status, a.checked_in_at, a.marked_by, r.id AS request_id, r.status AS request_status
    FROM class_sessions s
    JOIN courses c ON c.id = s.course_id
    JOIN enrolments e ON e.course_id = s.course_id AND e.user_id = ? AND e.semester_id = ?
    LEFT JOIN attendance a ON a.session_id = s.id AND a.user_id = ?
    LEFT JOIN absence_requests r ON r.session_id = s.id AND r.user_id = ?
    WHERE s.session_date <= CURDATE() AND s.session_date BETWEEN ? AND ?
    ORDER BY s.session_date DESC, s.start_time DESC
');
$stmt->bind_param('iiiiss', $uid, $semesterId, $uid, $uid, $semesterStart, $semesterEnd);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

foreach ($rows as &$row) {
    if ($row['status'] === null) {
        $isToday = $row['session_date'] === date('Y-m-d');
        $row['status'] = $isToday && (session_is_open($row) || $row['end_time'] > date('H:i:s')) ? 'Pending' : 'Absent';
        if ($row['status'] === 'Absent' && $row['request_status'] === 'Approved') {
            $row['status'] = 'Excused';
        }
    }
}
unset($row);

// Enhancement 2: attendance % per course for this semester.
$summary = $semesterId ? attendance_summary($conn, $semesterId, 'course', $uid) : [];
$eligibleIds = array_map(fn($s) => (int)$s['id'], absence_eligible_sessions($conn, $uid));

// CSV download of the student's own record for the chosen semester.
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="my_attendance_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Start', 'End', 'Course Code', 'Course', 'Type', 'Venue', 'Checked In At', 'Status'], ",", "\"", "");
    foreach ($rows as $r) {
        fputcsv($out, [$r['session_date'], substr($r['start_time'], 0, 5), substr($r['end_time'], 0, 5), $r['code'], $r['course_name'], $r['class_type'], $r['venue'], $r['checked_in_at'] ? date('H:i', strtotime($r['checked_in_at'])) : '', $r['status']], ",", "\"", "");
    }
    fclose($out);
    exit;
}
$risks = attendance_risks($summary);

$pageTitle = 'My Attendance';
require 'partials/header.php';
?>
<div class="page-header">
<div class="page-header-top">
<div>
<h1>My Attendance</h1>
<p>Every class so far for the courses you are enrolled in, by semester. You need at least <?= ATTENDANCE_MIN_RATE ?>% in each course.</p>
</div>
<?php if (!empty($rows)): ?>
<a class="btn btn-secondary" href="my_attendance.php?<?= htmlspecialchars(http_build_query(['semester_id' => $semesterId, 'export' => 'csv'])) ?>">&#11015; Download CSV</a>
<?php endif; ?>
</div>
</div>
<?php foreach ($risks['below'] as $c): ?>
<p class="alert alert-error">&#9888; <strong><?= htmlspecialchars($c['code']) ?></strong> is at <?= $c['rate'] ?>%, below the <?= ATTENDANCE_MIN_RATE ?>% rule. You may be barred from the final exam. Talk to your lecturer, and submit a reason for any absence you can explain.</p>
<?php endforeach; ?>
<?php foreach ($risks['near'] as $c): ?>
<p class="alert alert-warning">&#9888; <strong><?= htmlspecialchars($c['code']) ?></strong> is at <?= $c['rate'] ?>%. One or two more absences could take you below <?= ATTENDANCE_MIN_RATE ?>%.</p>
<?php endforeach; ?>

<?php if ($semester): ?>
<form method="get" class="filter-bar">
<label>Semester
<select name="semester_id" onchange="this.form.submit()">
<?php foreach ($semesters as $sm): ?>
<option value="<?= (int)$sm['id'] ?>" <?= (int)$sm['id'] === $semesterId ? 'selected' : '' ?>><?= htmlspecialchars(semester_label($sm)) ?></option>
<?php endforeach; ?>
</select>
</label>
<noscript><button type="submit">Show</button></noscript>
</form>
<?php endif; ?>

<?php if (!empty($summary)): ?>
<div class="card-grid">
<?php foreach ($summary as $c): ?>
<div class="card">
<h3><?= htmlspecialchars($c['code']) ?></h3>
<p class="stat-value"><span class="badge <?= rate_badge_class($c['rate']) ?>" style="font-size:1.3rem"><?= $c['rate'] ?>%</span></p>
<?= rate_bar($c['rate'], $c['code']) ?>
<p class="stat-label"><?= htmlspecialchars($c['course_name']) ?><br>
<?= $c['present'] ?> present &middot; <?= $c['late'] ?> late &middot; <?= $c['excused'] ?> excused &middot; <?= $c['absent'] ?> absent of <?= $c['held'] ?> class(es)</p>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (empty($rows)): ?>
<div class="empty-state">
<div class="empty-state-icon">&#128203;</div>
<p>No classes yet for your enrolled courses. If you're missing a course, contact the Academic Administration Office.</p>
</div>
<?php else: ?>
<table>
<tr><th>Date</th><th>Time</th><th>Course</th><th>Type</th><th>Venue</th><th>Checked In At</th><th>Status</th></tr>
<?php foreach ($rows as $r): ?>
<tr>
<td><?= htmlspecialchars(date('D, d M Y', strtotime($r['session_date']))) ?></td>
<td><?= htmlspecialchars(format_time_range($r['start_time'], $r['end_time'])) ?></td>
<td><strong><?= htmlspecialchars($r['code']) ?></strong> <?= htmlspecialchars($r['course_name']) ?></td>
<td><?= htmlspecialchars($r['class_type']) ?></td>
<td><?= htmlspecialchars($r['venue']) ?></td>
<td><?= $r['checked_in_at'] ? htmlspecialchars(date('g:i a', strtotime($r['checked_in_at']))) : '&mdash;' ?></td>
<td><span class="badge <?= attendance_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span>
<?php if ($r['marked_by']): ?><br><span class="form-hint">marked by lecturer</span><?php endif; ?>
<?php if ($r['status'] === 'Absent' && $r['request_status']): ?>
<br><a class="form-hint" href="absence_requests.php">Request: <?= htmlspecialchars($r['request_status']) ?></a>
<?php elseif ($r['status'] === 'Absent' && in_array((int)$r['session_id'], $eligibleIds, true)): ?>
<br><a class="btn btn-secondary btn-small" href="absence_request_form.php?session_id=<?= (int)$r['session_id'] ?>">Submit reason</a>
<?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php require 'partials/footer.php'; ?>
