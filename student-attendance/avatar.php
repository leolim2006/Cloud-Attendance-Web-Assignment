<?php
// Serves a user's profile picture from the database. Any logged-in user can
// see any picture (they appear in class lists). ?v= changes when the picture
// changes, so the browser may cache each version for a long time.
require 'config.php';
require 'auth.php';

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare('SELECT avatar, avatar_type FROM users WHERE id = ? AND avatar IS NOT NULL');
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row || !in_array($row['avatar_type'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $row['avatar_type']);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=604800');
echo $row['avatar'];
