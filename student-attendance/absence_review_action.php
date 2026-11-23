<?php
// Enhancement 1 (lecturer): approve or reject a pending request.
require 'config.php';
require 'auth.php';
require 'helpers.php';
require_lecturer();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $note = trim($_POST['note'] ?? '');
    $uid = current_user_id();

    if (!in_array($decision, ['Approved', 'Rejected'], true)) {
        $_SESSION['flash_error'] = 'Invalid decision.';
    } elseif ($decision === 'Rejected' && $note === '') {
        $_SESSION['flash_error'] = 'Please give a reason when rejecting a request.';
    } elseif (mb_strlen($note) > 255) {
        $_SESSION['flash_error'] = 'The note must be 255 characters or fewer.';
    } else {
        $noteValue = $note === '' ? null : $note;
        // Only Pending requests for a course this lecturer teaches.
        $stmt = $conn->prepare("
            UPDATE absence_requests r
            JOIN class_sessions s ON s.id = r.session_id
            JOIN courses c ON c.id = s.course_id
            SET r.status = ?, r.lecturer_note = ?, r.reviewed_by = ?, r.reviewed_at = NOW()
            WHERE r.id = ? AND r.status = 'Pending' AND c.lecturer_id = ?
        ");
        $stmt->bind_param('ssiii', $decision, $noteValue, $uid, $id, $uid);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $_SESSION['flash_success'] = 'Request ' . strtolower($decision) . '.';
        } else {
            $_SESSION['flash_error'] = 'That request was not found or has already been reviewed.';
        }
        $stmt->close();
    }
}

header('Location: absence_review.php');
exit;
