<?php
// Enhancement 2 (lecturer): manage a student's attendance for a class that
// has started (e.g. the student's phone died, or the lecturer needs to
// correct a mistake). A lecturer can:
//   - mark a student Present or Late,
//   - change an existing record (including one the student made themselves),
//   - set a student back to "Not checked in" (removes the record).
// Every change records who made it in marked_by so it's auditable, and the
// unique key on (class, student) still means a student never has two records.
//
// Called by fetch() from session_view.php (ajax=1, replies with JSON) and
// still works as a plain form post (redirects back with a flash message).
require 'config.php';
require 'auth.php';
require 'helpers.php';
require_lecturer();

$ajax = !empty($_POST['ajax']);

function mark_reply($ajax, $sessionId, $ok, $message) {
    if ($ajax) {
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        if (!$ok) {
            http_response_code(400);
        }
        echo json_encode(['ok' => $ok, 'message' => $message]);
        exit;
    }
    $_SESSION[$ok ? 'flash_success' : 'flash_error'] = $message;
    header('Location: session_view.php?id=' . $sessionId);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: sessions.php');
    exit;
}

$uid = current_user_id();
$sessionId = (int)($_POST['session_id'] ?? 0);
$studentId = (int)($_POST['user_id'] ?? 0);
$status = $_POST['status'] ?? '';
$session = lecturer_session($conn, $uid, $sessionId);

if (!$session) {
    mark_reply($ajax, $sessionId, false, 'Class not found or you do not teach this course.');
}
// "Absent" = not checked in: the record is removed (attendance only stores
// Present and Late).
if (!in_array($status, ['Present', 'Late', 'Absent'], true)) {
    mark_reply($ajax, $sessionId, false, 'Please choose Present, Late or Not checked in.');
}
if (strtotime($session['session_date'] . ' ' . $session['start_time']) > time()) {
    mark_reply($ajax, $sessionId, false, 'You can only change attendance once the class has started.');
}

$semesterId = (int)(semester_for_date($conn, $session['session_date'])['id'] ?? 0);
$courseId = (int)$session['course_id'];

$conn->begin_transaction();

$stmt = $conn->prepare('SELECT u.name, a.status AS current_status
    FROM users u
    LEFT JOIN enrolments e ON e.user_id = u.id AND e.course_id = ? AND e.semester_id = ?
    LEFT JOIN attendance a ON a.session_id = ? AND a.user_id = u.id
    WHERE u.id = ? AND (e.id IS NOT NULL OR a.id IS NOT NULL)
    FOR UPDATE');
$stmt->bind_param('iiii', $courseId, $semesterId, $sessionId, $studentId);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$student) {
    $conn->rollback();
    mark_reply($ajax, $sessionId, false, 'That student is not enrolled in this course for the semester.');
}

$name = $student['name'];
$current = $student['current_status']; // null when there is no record yet

if ($status === 'Absent') {
    if ($current === null) {
        $conn->rollback();
        mark_reply($ajax, $sessionId, true, $name . ' is already not checked in.');
    }
    $stmt = $conn->prepare('DELETE FROM attendance WHERE session_id = ? AND user_id = ?');
    $stmt->bind_param('ii', $sessionId, $studentId);
    $ok = $stmt->execute();
    $stmt->close();
    $message = $name . ' set to not checked in (was ' . $current . ').';
} elseif ($current === null) {
    $stmt = $conn->prepare('INSERT INTO attendance (session_id, user_id, status, marked_by) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('iisi', $sessionId, $studentId, $status, $uid);
    $ok = $stmt->execute();
    $stmt->close();
    $message = $name . ' marked ' . $status . '.';
} elseif ($current === $status) {
    $conn->rollback();
    mark_reply($ajax, $sessionId, true, $name . ' is already marked ' . $status . '.');
} else {
    $stmt = $conn->prepare('UPDATE attendance SET status = ?, marked_by = ? WHERE session_id = ? AND user_id = ?');
    $stmt->bind_param('siii', $status, $uid, $sessionId, $studentId);
    $ok = $stmt->execute();
    $stmt->close();
    $message = $name . ' changed from ' . $current . ' to ' . $status . '.';
}

if ($ok) {
    $conn->commit();
    mark_reply($ajax, $sessionId, true, $message);
}
$conn->rollback();
mark_reply($ajax, $sessionId, false, 'Could not save attendance. Please try again.');
