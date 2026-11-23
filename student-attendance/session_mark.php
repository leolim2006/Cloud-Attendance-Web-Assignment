<?php
// Enhancement 2 (lecturer): manually mark a student Present/Late for a class
// that has started (e.g. the student's phone died). Recorded with marked_by
// so it's auditable, and protected by the same unique key as normal check-in.
require 'config.php';
require 'auth.php';
require 'helpers.php';
require_lecturer();

$sessionId = (int)($_POST['session_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid = current_user_id();
    $studentId = (int)($_POST['user_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $session = lecturer_session($conn, $uid, $sessionId);

    if (!$session) {
        $_SESSION['flash_error'] = 'Class not found or you do not teach this course.';
    } elseif (!in_array($status, ['Present', 'Late'], true)) {
        $_SESSION['flash_error'] = 'Please choose Present or Late.';
    } elseif (strtotime($session['session_date'] . ' ' . $session['start_time']) > time()) {
        $_SESSION['flash_error'] = 'You can only mark attendance once the class has started.';
    } else {
        $semesterId = (int)(semester_for_date($conn, $session['session_date'])['id'] ?? 0);
        $courseId = (int)$session['course_id'];
        $stmt = $conn->prepare('SELECT u.name FROM enrolments e JOIN users u ON u.id = e.user_id WHERE e.user_id = ? AND e.course_id = ? AND e.semester_id = ?');
        $stmt->bind_param('iii', $studentId, $courseId, $semesterId);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$student) {
            $_SESSION['flash_error'] = 'That student is not enrolled in this course for the semester.';
        } else {
            $stmt = $conn->prepare('INSERT INTO attendance (session_id, user_id, status, marked_by) VALUES (?, ?, ?, ?)');
            $stmt->bind_param('iisi', $sessionId, $studentId, $status, $uid);
            if ($stmt->execute()) {
                $_SESSION['flash_success'] = $student['name'] . ' marked ' . $status . '.';
            } else {
                $_SESSION['flash_error'] = $stmt->errno === 1062 ? $student['name'] . ' has already checked in.' : 'Could not save attendance.';
            }
            $stmt->close();
        }
    }
}

header('Location: session_view.php?id=' . $sessionId);
exit;
