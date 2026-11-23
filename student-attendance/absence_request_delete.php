<?php
// Enhancement 1 (student): withdraw (delete) your own request while Pending.
// Confirmation is asked in the browser before this POST is sent.
require 'config.php';
require 'auth.php';
require 'helpers.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $uid = current_user_id();
    $stmt = $conn->prepare("DELETE FROM absence_requests WHERE id = ? AND user_id = ? AND status = 'Pending'");
    $stmt->bind_param('ii', $id, $uid);
    $stmt->execute();
    if ($stmt->affected_rows > 0) {
        $_SESSION['flash_success'] = 'Absence request withdrawn.';
    } else {
        $_SESSION['flash_error'] = 'Only your own pending requests can be withdrawn.';
    }
    $stmt->close();
}

header('Location: absence_requests.php');
exit;
