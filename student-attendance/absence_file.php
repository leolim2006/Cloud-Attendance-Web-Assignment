<?php
// Opens the MC / supporting PDF of an absence request. Allowed: the student
// who sent it, the lecturer of that course, and admins.
require 'config.php';
require 'auth.php';

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare('
    SELECT r.user_id, r.mc_file, r.mc_filename, c.lecturer_id
    FROM absence_requests r
    JOIN class_sessions s ON s.id = r.session_id
    JOIN courses c ON c.id = s.course_id
    WHERE r.id = ? AND r.mc_file IS NOT NULL
');
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$me = (int)current_user_id();
if (!$row || !((int)$row['user_id'] === $me || (int)$row['lecturer_id'] === $me || current_user_is_admin())) {
    http_response_code(404);
    die('File not found.');
}
$name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $row['mc_filename'] ?: 'MC.pdf');
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $name . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
echo $row['mc_file'];
