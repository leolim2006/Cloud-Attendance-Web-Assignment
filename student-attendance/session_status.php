<?php
require 'config.php';
require 'auth.php';
require 'helpers.php';
require_lecturer();

header('Content-Type: application/json');
header('Cache-Control: no-store');

$id = (int)($_GET['id'] ?? 0);
$session = lecturer_session($conn, current_user_id(), $id);
if (!$session) {
    http_response_code(404);
    echo json_encode(['error' => 'Class not found.']);
    exit;
}

// Polled every few seconds by session_view.php so the lecturer sees
// students appear as they check in, without reloading the page.
//
// One row per student on the class roster (enrolled for the semester the
// class falls in), with their attendance if they have any. A student who has
// an attendance record but was un-enrolled later is still listed, so the
// count here always matches the "Checked In" column on sessions.php.
$courseId = (int)$session['course_id'];
$semesterId = (int)(semester_for_date($conn, $session['session_date'])['id'] ?? 0);

$stmt = $conn->prepare('
    SELECT u.id AS user_id, u.id_number, u.name, u.email, u.avatar_version,
           a.status, a.checked_in_at, a.marked_by, m.name AS marked_by_name,
           r.status AS excuse_status, (e.id IS NOT NULL) AS is_enrolled
    FROM users u
    LEFT JOIN enrolments e ON e.user_id = u.id AND e.course_id = ? AND e.semester_id = ?
    LEFT JOIN attendance a ON a.session_id = ? AND a.user_id = u.id
    LEFT JOIN users m ON m.id = a.marked_by
    LEFT JOIN absence_requests r ON r.session_id = ? AND r.user_id = u.id
    WHERE e.id IS NOT NULL OR a.id IS NOT NULL
    ORDER BY u.name, u.id
');
$stmt->bind_param('iiii', $courseId, $semesterId, $id, $id);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$students = array_map(fn($r) => [
    'user_id'       => (int)$r['user_id'],
    'id_number'     => $r['id_number'],
    'name'          => $r['name'],
    'avatar'        => (int)$r['avatar_version'] ? 'avatar.php?id=' . (int)$r['user_id'] . '&v=' . (int)$r['avatar_version'] : null,
    'email'         => $r['email'],
    'status'        => $r['status'],                       // Present, Late or null (not checked in)
    'time'          => $r['checked_in_at'] ? date('g:i:s a', strtotime($r['checked_in_at'])) : null,
    'marked_by'     => $r['marked_by'] ? ($r['marked_by_name'] ?? 'Lecturer') : null,
    'excuse_status' => $r['excuse_status'],
    'enrolled'      => (bool)$r['is_enrolled'],
], $rows);

$checkedIn = count(array_filter($students, fn($s) => $s['status'] !== null));

echo json_encode([
    'checked_in' => $checkedIn,
    'enrolled'   => count(array_filter($students, fn($s) => $s['enrolled'])),
    // Lecturers can only change attendance once the class has started.
    'can_mark'   => strtotime($session['session_date'] . ' ' . $session['start_time']) <= time(),
    'students'   => $students,
]);
