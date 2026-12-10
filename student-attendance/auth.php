<?php
// Sessions are stored in the database (not local disk) so that any EC2
// instance behind an ALB/ASG can read a session written by a different
// instance - PHP's default file-based sessions only live on the instance
// that created them, so a request an ALB routes to a different instance
// would otherwise see the user as logged out. See schema.sql's
// `sessions` table.
class DbSessionHandler implements SessionHandlerInterface {
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    public function open($path, $name): bool {
        return true;
    }

    public function close(): bool {
        return true;
    }

    public function read($id): string {
        $stmt = $this->conn->prepare('SELECT data FROM sessions WHERE id = ?');
        $stmt->bind_param('s', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? $row['data'] : '';
    }

    public function write($id, $data): bool {
        $now = time();
        $stmt = $this->conn->prepare('INSERT INTO sessions (id, data, last_activity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE data = VALUES(data), last_activity = VALUES(last_activity)');
        $stmt->bind_param('ssi', $id, $data, $now);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function destroy($id): bool {
        $stmt = $this->conn->prepare('DELETE FROM sessions WHERE id = ?');
        $stmt->bind_param('s', $id);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function gc($maxLifetime): int|false {
        $threshold = time() - $maxLifetime;
        $stmt = $this->conn->prepare('DELETE FROM sessions WHERE last_activity < ?');
        $stmt->bind_param('i', $threshold);
        $stmt->execute();
        $count = $stmt->affected_rows;
        $stmt->close();
        return $count;
    }
}

session_set_save_handler(new DbSessionHandler($conn), true);
register_shutdown_function('session_write_close');
// HttpOnly keeps the session cookie away from JavaScript; SameSite=Lax stops
// the browser sending it on cross-site form posts (basic CSRF protection for
// every POST form in the app). Secure only when the request came over HTTPS
// (directly or via the load balancer), so plain-HTTP local testing still works.
$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
    || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
session_set_cookie_params([
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => $isHttps,
]);
session_start();

// Re-read the user's role on every request, so revoking admin access or
// deleting an account takes effect immediately instead of at next login.
if (!empty($_SESSION['user_id'])) {
    $stmt = $conn->prepare('SELECT name, is_admin, role, id_number, avatar_version FROM users WHERE id = ?');
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $sessionUser = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($sessionUser) {
        $_SESSION['user_name'] = $sessionUser['name'];
        $_SESSION['is_admin'] = (bool)$sessionUser['is_admin'];
        $_SESSION['role'] = $sessionUser['role'];
        $_SESSION['id_number'] = $sessionUser['id_number'];
        $_SESSION['avatar_version'] = (int)$sessionUser['avatar_version'];
    } else {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    unset($sessionUser);
}

function current_user_id() {
    return $_SESSION['user_id'] ?? null;
}

function current_user_name() {
    return $_SESSION['user_name'] ?? null;
}

function current_user_id_number() {
    return $_SESSION['id_number'] ?? '';
}

// For avatar_html(): the logged-in user's id, name and picture version.
function current_user_avatar_info() {
    return ['id' => current_user_id(), 'name' => current_user_name() ?? '?', 'avatar_version' => $_SESSION['avatar_version'] ?? 0];
}

function current_user_is_admin() {
    return !empty($_SESSION['is_admin']);
}

function require_login() {
    if (!current_user_id()) {
        // Remember where they were going (e.g. a scanned QR check-in link) so
        // login.php can send them straight back there afterwards.
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        }
        // Admin pages live one folder down, so send them to ../login.php -
        // a bare 'login.php' from admin/ would 404.
        $inAdmin = basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'admin';
        header('Location: ' . ($inAdmin ? '../' : '') . 'login.php');
        exit;
    }
}

function require_admin() {
    require_login();
    if (!current_user_is_admin()) {
        http_response_code(403);
        die('Admins only.');
    }
}

// 'student' or 'lecturer' - see the users.role column in schema.sql.
// Admins are a separate flag (is_admin), so an admin's role is irrelevant.
function current_user_role() {
    return $_SESSION['role'] ?? 'student';
}

function current_user_is_lecturer() {
    return current_user_id() !== null && current_user_role() === 'lecturer';
}

function require_lecturer() {
    require_login();
    if (!current_user_is_lecturer()) {
        http_response_code(403);
        die('Lecturers only.');
    }
}

// Every page needs a login except these. (healthz.php doesn't load this
// file at all, so the load balancer's health check always works.)
const PUBLIC_PAGES = ['login.php', 'register.php'];
if (!in_array(basename($_SERVER['SCRIPT_FILENAME'] ?? ''), PUBLIC_PAGES, true)) {
    require_login();
}

// Admins work in the admin panel. The student pages below would treat them as
// a student with no courses, so send them to the matching admin page instead.
const ADMIN_REDIRECTS = [
    'index.php' => 'admin/sessions.php',
    'schedule.php' => 'admin/sessions.php',
    'checkin.php' => 'admin/sessions.php',
    'my_attendance.php' => 'admin/sessions.php',
    'absence_requests.php' => 'admin/sessions.php',
    'absence_request_form.php' => 'admin/sessions.php',
    'feedback.php' => 'admin/feedback.php',
];
$scriptName = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
if (current_user_is_admin() && isset(ADMIN_REDIRECTS[$scriptName])
    && basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? '')) !== 'admin') {
    header('Location: ' . ADMIN_REDIRECTS[$scriptName]);
    exit;
}
