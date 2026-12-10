<?php
// Enhancement 2 (lecturer): attendance report for one course - attendance %
// per student, low-attendance warning, search, sort, pagination, CSV export.
require 'config.php';
require 'auth.php';
require 'helpers.php';
require_lecturer();

$uid = current_user_id();
$semesters = semester_options($conn);
$semester = selected_semester($conn, $semesters);
$semesterId = (int)($semester['id'] ?? 0);

$stmt = $conn->prepare('SELECT id, code, name FROM courses WHERE lecturer_id = ? ORDER BY code');
$stmt->bind_param('i', $uid);
$stmt->execute();
$myCourses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$courseId = (int)($_GET['course_id'] ?? ($myCourses[0]['id'] ?? 0));
if ($courseId && !lecturer_owns_course($conn, $uid, $courseId)) {
    http_response_code(403);
    die('You do not teach this course.');
}
$course = null;
foreach ($myCourses as $c) {
    if ((int)$c['id'] === $courseId) $course = $c;
}

$q = trim($_GET['q'] ?? '');
$onlyLow = !empty($_GET['low']);
$sortable = ['name' => 'Name', 'id_number' => 'Student ID', 'rate' => 'Attendance %', 'absent' => 'Absent'];
$sort = array_key_exists($_GET['sort'] ?? '', $sortable) ? $_GET['sort'] : 'rate';
$dir = ($_GET['dir'] ?? ($sort === 'rate' ? 'asc' : 'asc')) === 'desc' ? 'desc' : 'asc';
$perPage = 10;
$page = max(1, (int)($_GET['page'] ?? 1));

$rows = $course ? attendance_summary($conn, $semesterId, 'student', $courseId) : [];
$lowCount = count(array_filter($rows, fn($r) => $r['rate'] < ATTENDANCE_MIN_RATE));
$avgRate = $rows ? round(array_sum(array_column($rows, 'rate')) / count($rows), 1) : 0;
$bands = rate_distribution($rows);
$bandMax = max(1, max($bands));
$trend = $course ? session_trend($conn, $courseId, $semester, count($rows)) : [];
// Count every class held, then chart only the latest 16 so the bars stay readable.
$classesHeld = count($trend);
$trend = array_slice($trend, -16);

// Search (name / ID / email) and low-attendance filter.
$rows = array_values(array_filter($rows, function ($r) use ($q, $onlyLow) {
    if ($onlyLow && $r['rate'] >= ATTENDANCE_MIN_RATE) return false;
    if ($q === '') return true;
    foreach (['name', 'id_number', 'email'] as $f) {
        if (stripos((string)$r[$f], $q) !== false) return true;
    }
    return false;
}));
usort($rows, function ($a, $b) use ($sort, $dir) {
    $cmp = is_numeric($a[$sort]) && is_numeric($b[$sort]) ? $a[$sort] <=> $b[$sort] : strcasecmp((string)$a[$sort], (string)$b[$sort]);
    if ($cmp === 0) $cmp = strcasecmp($a['name'], $b['name']);
    return $dir === 'desc' ? -$cmp : $cmp;
});

// CSV export of the filtered + sorted list (before pagination).
if (($_GET['export'] ?? '') === 'csv' && $course) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="attendance_' . preg_replace('/[^A-Za-z0-9]/', '', $course['code']) . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Student ID', 'Name', 'Email', 'Classes Held', 'Present', 'Late', 'Excused', 'Absent', 'Attendance %', 'Below ' . ATTENDANCE_MIN_RATE . '%'], ",", "\"", "");
    foreach ($rows as $r) {
        fputcsv($out, [$r['id_number'], $r['name'], $r['email'], $r['held'], $r['present'], $r['late'], $r['excused'], $r['absent'], $r['rate'], $r['rate'] < ATTENDANCE_MIN_RATE ? 'YES' : 'NO'], ",", "\"", "");
    }
    fclose($out);
    exit;
}

$total = count($rows);
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$pageRows = array_slice($rows, ($page - 1) * $perPage, $perPage);

function report_url($overrides) {
    $params = array_merge($_GET, $overrides);
    return 'attendance_report.php?' . http_build_query(array_filter($params, fn($v) => $v !== '' && $v !== null && $v !== 0));
}

$pageTitle = 'Attendance Report';
require 'partials/header.php';
?>
<div class="page-header">
<div class="page-header-top">
<div>
<h1>Attendance Report</h1>
<p>Attendance % per student = (Present + Late + Excused) &divide; classes held so far. Students below <?= ATTENDANCE_MIN_RATE ?>% are flagged.</p>
</div>
<?php if ($course): ?>
<a class="btn btn-secondary" href="<?= htmlspecialchars(report_url(['export' => 'csv', 'page' => null])) ?>">&#11015; Export CSV</a>
<?php endif; ?>
</div>
</div>

<form method="get" class="filter-bar">
<label>Semester
<select name="semester_id" onchange="this.form.submit()">
<?php foreach ($semesters as $sm): ?>
<option value="<?= (int)$sm['id'] ?>" <?= (int)$sm['id'] === $semesterId ? 'selected' : '' ?>><?= htmlspecialchars(semester_label($sm)) ?></option>
<?php endforeach; ?>
</select>
</label>
<label>Course
<select name="course_id" onchange="this.form.submit()">
<?php foreach ($myCourses as $c): ?>
<option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $courseId ? 'selected' : '' ?>><?= htmlspecialchars($c['code']) ?> <?= htmlspecialchars($c['name']) ?></option>
<?php endforeach; ?>
</select>
</label>
<label>Search
<input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Name, Student ID or email">
</label>
<label class="checkbox-label"><input type="checkbox" name="low" value="1" <?= $onlyLow ? 'checked' : '' ?> onchange="this.form.submit()"> Below <?= ATTENDANCE_MIN_RATE ?>% only</label>
<input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">
<input type="hidden" name="dir" value="<?= htmlspecialchars($dir) ?>">
<button type="submit">Apply</button>
</form>

<?php if (!$course): ?>
<div class="empty-state"><div class="empty-state-icon">&#128202;</div><p>You are not assigned to any course yet.</p></div>
<?php else: ?>
<div class="card-grid">
<div class="card"><h3>Average Attendance</h3><p class="stat-value"><?= $avgRate ?>%</p><p class="stat-label">across all enrolled students</p></div>
<div class="card"><h3>Below <?= ATTENDANCE_MIN_RATE ?>%</h3><p class="stat-value"><?= $lowCount ?></p><p class="stat-label">students need a warning</p>
<?php if ($lowCount): ?><a class="btn btn-small btn-danger" href="<?= htmlspecialchars(report_url(['low' => 1, 'page' => null])) ?>">Show them</a><?php endif; ?></div>
<div class="card"><h3>Classes Held</h3><p class="stat-value"><?= $classesHeld ?></p><p class="stat-label">so far this semester (latest 16 shown below)</p></div>
</div>

<div class="chart-grid">
<div class="card chart-card">
<h3>Students by attendance band</h3>
<div class="hbar-chart">
<?php foreach ($bands as $label => $n): ?>
<div class="hbar-row"><span class="hbar-label"><?= $label ?></span>
<div class="hbar-track"><div class="hbar-fill <?= strpos($label, '8') === 0 || strpos($label, '9') === 0 ? 'bar-success' : 'bar-danger' ?>" style="width:<?= round($n * 100 / $bandMax) ?>%"></div></div>
<span class="hbar-value"><?= $n ?></span></div>
<?php endforeach; ?>
</div>
</div>
<div class="card chart-card">
<h3>Attendance per class</h3>
<?php if (empty($trend)): ?>
<p class="stat-label">No classes held yet.</p>
<?php else: ?>
<div class="vbar-chart">
<div class="vbar-min" style="bottom:<?= ATTENDANCE_MIN_RATE ?>%"><span><?= ATTENDANCE_MIN_RATE ?>%</span></div>
<?php foreach ($trend as $t): ?>
<div class="vbar" title="<?= htmlspecialchars(date('d M', strtotime($t['session_date'])) . ' ' . $t['class_type'] . ': ' . $t['rate'] . '%') ?>">
<div class="vbar-fill <?= $t['rate'] < ATTENDANCE_MIN_RATE ? 'bar-danger' : 'bar-success' ?>" style="height:<?= max(2, $t['rate']) ?>%"></div>
<span class="vbar-label"><?= htmlspecialchars(date('d/m', strtotime($t['session_date']))) ?></span>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div>
</div>

<?php if (empty($pageRows)): ?>
<div class="empty-state"><div class="empty-state-icon">&#128269;</div><p>No students match your filters.</p></div>
<?php else: ?>
<table>
<tr>
<?php foreach (['id_number' => 'Student ID', 'name' => 'Name'] as $k => $label): ?>
<th><a href="<?= htmlspecialchars(report_url(['sort' => $k, 'dir' => $sort === $k && $dir === 'asc' ? 'desc' : 'asc', 'page' => null])) ?>"><?= $label ?><?= $sort === $k ? ($dir === 'asc' ? ' &#9650;' : ' &#9660;') : '' ?></a></th>
<?php endforeach; ?>
<th>Held</th><th>Present</th><th>Late</th><th>Excused</th>
<?php foreach (['absent' => 'Absent', 'rate' => 'Attendance %'] as $k => $label): ?>
<th><a href="<?= htmlspecialchars(report_url(['sort' => $k, 'dir' => $sort === $k && $dir === 'asc' ? 'desc' : 'asc', 'page' => null])) ?>"><?= $label ?><?= $sort === $k ? ($dir === 'asc' ? ' &#9650;' : ' &#9660;') : '' ?></a></th>
<?php endforeach; ?>
</tr>
<?php foreach ($pageRows as $r): ?>
<tr<?= $r['rate'] < ATTENDANCE_MIN_RATE ? ' class="row-risk"' : '' ?>>
<td><?= htmlspecialchars($r['id_number'] ?? '-') ?></td>
<td><div class="name-cell"><?= avatar_html(['id' => $r['user_id'], 'name' => $r['name'], 'avatar_version' => $r['avatar_version'] ?? 0], 32) ?> <span><strong><?= htmlspecialchars($r['name']) ?></strong><br><span class="form-hint"><?= htmlspecialchars($r['email']) ?></span></span></div></td>
<td><?= $r['held'] ?></td><td><?= $r['present'] ?></td><td><?= $r['late'] ?></td><td><?= $r['excused'] ?></td><td><?= $r['absent'] ?></td>
<td class="rate-cell"><?= rate_bar($r['rate'], $r['name']) ?><span class="badge <?= rate_badge_class($r['rate']) ?>"><?= $r['rate'] ?>%</span><?= $r['rate'] < ATTENDANCE_MIN_RATE ? ' <span class="form-hint">&#9888; warning</span>' : '' ?></td>
</tr>
<?php endforeach; ?>
</table>
<?php if ($pages > 1): ?>
<nav class="pagination">
<?php for ($p = 1; $p <= $pages; $p++): ?>
<a class="btn btn-small <?= $p === $page ? '' : 'btn-secondary' ?>" href="<?= htmlspecialchars(report_url(['page' => $p])) ?>"><?= $p ?></a>
<?php endfor; ?>
</nav>
<?php endif; ?>
<p class="form-hint">Showing <?= count($pageRows) ?> of <?= $total ?> student(s).</p>
<?php endif; ?>
<?php endif; ?>
<?php require 'partials/footer.php'; ?>
