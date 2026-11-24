<?php
// ---------------------------------------------------------------------------
// Student / staff IDs. The full ID looks like 24PMD05339: 2 digits (intake
// year), 3 capital letters (programme or department), 5 digits. People log in
// with the digits only (24 + 05339 = 2405339), so the login is quick to type
// on a phone's number pad. users.login_id stores those 7 digits (UNIQUE).
// ---------------------------------------------------------------------------
const USER_ID_PATTERN = '^[0-9]{2}[A-Z]{3}[0-9]{5}$';

function is_valid_user_id($id) {
    return (bool)preg_match('/' . USER_ID_PATTERN . '/', $id);
}

// 24PMD05339 -> 2405339
function login_id_from_user_id($id) {
    return substr($id, 0, 2) . substr($id, 5, 5);
}

// What the person typed on the login page -> the 7-digit login ID, or null.
// Accepts "2405339", "24PMD05339" or "24pmd05339" (spaces are ignored).
function normalise_login_input($typed) {
    $typed = strtoupper(preg_replace('/\s+/', '', $typed));
    if (preg_match('/^[0-9]{7}$/', $typed)) {
        return $typed;
    }
    return is_valid_user_id($typed) ? login_id_from_user_id($typed) : null;
}

const AVATAR_MAX_BYTES = 1048576; // 1 MB

// Checks an uploaded profile picture ($_FILES entry). Returns [error, mime, bytes].
// The file's real content is checked (not its name or the browser's claim).
function read_avatar_upload($file) {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['Please choose a picture.', null, null];
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > AVATAR_MAX_BYTES) {
        return ['Picture must be 1 MB or smaller.', null, null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return ['Upload failed. Please try again.', null, null];
    }
    $info = @getimagesize($file['tmp_name']);
    $allowed = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];
    if (!$info || !isset($allowed[$info[2]])) {
        return ['Picture must be a JPG, PNG or WebP image.', null, null];
    }
    return ['', $allowed[$info[2]], file_get_contents($file['tmp_name'])];
}

const MC_MAX_BYTES = 2097152; // 2 MB

// Checks an uploaded MC / supporting letter. PDF only: the file must start
// with %PDF and PHP's fileinfo must agree. Returns [error, bytes, filename].
function read_mc_upload($file, $required) {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [$required ? 'Please attach your MC or supporting letter as a PDF.' : '', null, null];
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > MC_MAX_BYTES) {
        return ['The PDF must be 2 MB or smaller.', null, null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return ['Upload failed. Please try again.', null, null];
    }
    $bytes = file_get_contents($file['tmp_name']);
    // fileinfo is normally on; if a server lacks it, the %PDF check still runs.
    $mime = class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : 'application/pdf';
    if (strncmp($bytes, '%PDF', 4) !== 0 || $mime !== 'application/pdf') {
        return ['Only PDF files are accepted. Scan or save your MC as a PDF.', null, null];
    }
    $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', basename($file['name']));
    if (!preg_match('/\.pdf$/i', $name)) {
        $name .= '.pdf';
    }
    return ['', $bytes, mb_substr($name, 0, 200)];
}

// Small round profile picture, or the person's initial when they have none.
// $user needs id, name, avatar_version (0 = no picture).
function avatar_html($user, $size = 32, $base = '') {
    $size = (int)$size;
    $name = $user['name'] ?? '?';
    if (!empty($user['avatar_version'])) {
        $src = $base . 'avatar.php?id=' . (int)$user['id'] . '&v=' . (int)$user['avatar_version'];
        return '<img class="avatar" src="' . htmlspecialchars($src) . '" alt="" width="' . $size . '" height="' . $size . '" loading="lazy">';
    }
    $initial = mb_strtoupper(mb_substr($name, 0, 1));
    return '<span class="avatar avatar-initial" style="width:' . $size . 'px;height:' . $size . 'px;font-size:' . round($size * 0.45) . 'px">' . htmlspecialchars($initial) . '</span>';
}
// TAR UMT's faculties and centres, used to populate the Faculty dropdown on
// registration and the account page instead of a free-text field.
function tarumt_faculties() {
    return [
        'Faculty of Accountancy, Finance and Business',
        'Faculty of Applied Sciences',
        'Faculty of Computing and Information Technology',
        'Faculty of Built Environment',
        'Faculty of Engineering and Technology',
        'Faculty of Communication and Creative Industries',
        'Faculty of Social Science and Humanities',
        'Centre for Pre-University Studies',
        'Centre for Postgraduate Studies and Research',
        'Centre for Continuing and Professional Education',
        'Centre for Business Incubation and Entrepreneurial Ventures',
        'SME Centre',
        'Student Career Development Centre',
        'Institute of Social Economic Research (ISER)',
    ];
}

// Topics a user can pick when leaving feedback (feedback.php).
function feedback_topics() {
    return [
        'Check-In',
        'Attendance Records',
        'Courses',
        'Website',
    ];
}

// Falls back to a neutral placeholder until an admin uploads a real photo.
//
// An S3-stored photo's image_url is already a full https:// URL - returned
// as-is. A local-disk photo's image_url is root-relative ("/uploads/xxx.jpg")
// and gets turned into a path relative to the current script instead, because
// this app may be hosted as a subdirectory alongside sibling apps (not at the
// web server's document root) - a leading "/uploads/..." would then resolve
// to the wrong app's uploads folder (or nowhere).
function entity_image_url($row) {
    if (!empty($row['image_url'])) {
        if (str_starts_with($row['image_url'], 'https://') || str_starts_with($row['image_url'], 'http://')) {
            return $row['image_url'];
        }

        $relative = ltrim($row['image_url'], '/');
        $prefix = str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/admin/') ? '../' : '';

        $path = __DIR__ . '/' . $relative;
        $version = is_file($path) ? '?v=' . filemtime($path) : '';
        return $prefix . $relative . $version;
    }

    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="300">'
         . '<rect width="100%" height="100%" fill="#e1e5eb"/>'
         . '<text x="50%" y="50%" font-size="18" fill="#626a76" text-anchor="middle" dy=".3em">No photo yet</text>'
         . '</svg>';

    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

// Validates an uploaded photo, then stores it either on S3 (if AWS_S3_BUCKET
// is configured, see config.php) or on local disk (the default). Returns
// [webPath, error] - webPath is either a full S3 https:// URL or a
// root-relative "/uploads/xxx.jpg" path, or null if no file was uploaded or
// it failed.
function handle_image_upload($file, $uploadDir, $prefix = 'photo') {
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [null, 'Image upload failed. Please try again.'];
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        return [null, 'Image must be smaller than 5MB.'];
    }

    // Check the actual file content, not just the extension/MIME the browser
    // claims, so a renamed .php file can't slip through.
    $imageInfo = getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
        return [null, 'The uploaded file is not a valid image.'];
    }

    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];
    if (!isset($allowedMimes[$imageInfo['mime']])) {
        return [null, 'Only JPG, PNG, GIF or WEBP images are allowed.'];
    }

    $filename = uniqid($prefix . '_', true) . '.' . $allowedMimes[$imageInfo['mime']];

    if (AWS_S3_BUCKET !== '') {
        return s3_put_object($filename, file_get_contents($file['tmp_name']), $imageInfo['mime']);
    }

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename)) {
        return [null, 'Could not save the uploaded image.'];
    }

    return ['/uploads/' . $filename, null];
}

// Deletes a previously uploaded image, from S3 or local disk depending on
// which one image_url points at.
function delete_image_file($imageUrl, $uploadDir) {
    if (!$imageUrl) {
        return;
    }
    if (str_starts_with($imageUrl, 'https://') || str_starts_with($imageUrl, 'http://')) {
        s3_delete_object($imageUrl);
        return;
    }
    if (str_starts_with($imageUrl, '/uploads/')) {
        $path = $uploadDir . '/' . basename($imageUrl);
        if (is_file($path)) {
            unlink($path);
        }
    }
}

// ============================================================================
// S3 upload support (Signature Version 4, no AWS SDK/Composer dependency).
// Only used when AWS_S3_BUCKET is set in config.php - local disk is the
// default and needs none of this. The signing logic here is verified
// byte-for-byte against AWS's own published SigV4 test suite.
// ============================================================================

// Builds the canonical request + the list of header names that were signed,
// per the SigV4 spec: https://docs.aws.amazon.com/general/latest/gr/sigv4-create-canonical-request.html
function s3_canonical_request($method, $path, $headers, $payloadHash) {
    $sorted = $headers;
    ksort($sorted);
    $canonicalHeaders = '';
    foreach ($sorted as $name => $value) {
        $canonicalHeaders .= strtolower($name) . ':' . trim($value) . "\n";
    }
    $signedHeaders = implode(';', array_map('strtolower', array_keys($sorted)));
    $canonicalRequest = implode("\n", [$method, $path, '', $canonicalHeaders, $signedHeaders, $payloadHash]);
    return [$canonicalRequest, $signedHeaders];
}

// Signs an S3 request and returns [host, headers] with the Authorization
// header already filled in.
function s3_sign($method, $bucket, $region, $key, $payload, $credentials) {
    $host = "$bucket.s3.$region.amazonaws.com";
    $amzDate = gmdate('Ymd\THis\Z');
    $dateStamp = gmdate('Ymd');
    $payloadHash = hash('sha256', $payload);

    $headers = [
        'Host' => $host,
        'X-Amz-Date' => $amzDate,
        'X-Amz-Content-Sha256' => $payloadHash,
    ];
    if (!empty($credentials['token'])) {
        $headers['X-Amz-Security-Token'] = $credentials['token'];
    }

    [$canonicalRequest, $signedHeaders] = s3_canonical_request($method, '/' . $key, $headers, $payloadHash);

    $service = 's3';
    $credentialScope = "$dateStamp/$region/$service/aws4_request";
    $stringToSign = implode("\n", [
        'AWS4-HMAC-SHA256',
        $amzDate,
        $credentialScope,
        hash('sha256', $canonicalRequest),
    ]);

    $kDate = hash_hmac('sha256', $dateStamp, 'AWS4' . $credentials['secret_key'], true);
    $kRegion = hash_hmac('sha256', $region, $kDate, true);
    $kService = hash_hmac('sha256', $service, $kRegion, true);
    $signingKey = hash_hmac('sha256', 'aws4_request', $kService, true);
    $signature = hash_hmac('sha256', $stringToSign, $signingKey);

    $headers['Authorization'] = "AWS4-HMAC-SHA256 Credential={$credentials['access_key']}/$credentialScope, "
        . "SignedHeaders=$signedHeaders, Signature=$signature";

    return [$host, $headers];
}

// Gets S3 credentials one of two ways: first by asking the EC2 instance's
// own metadata service (IMDSv2) for whatever IAM role is attached - the
// preferred way, since those credentials are temporary and rotated
// automatically with nothing to leak. If there's no role to ask (e.g.
// running locally, or an AWS Academy Learner Lab where you can't attach
// one), falls back to explicit AWS_ACCESS_KEY_ID/AWS_SECRET_ACCESS_KEY/
// AWS_SESSION_TOKEN from config.php (set as environment variables, e.g.
// copied from a Learner Lab's "AWS Details" panel - never hardcoded/
// committed). Returns null if neither is available, quickly (short
// timeouts on the metadata service calls) so this never hangs a request.
function s3_instance_credentials() {
    $credentials = s3_role_credentials();
    if ($credentials) {
        return $credentials;
    }

    if (AWS_ACCESS_KEY_ID !== '' && AWS_SECRET_ACCESS_KEY !== '') {
        return [
            'access_key' => AWS_ACCESS_KEY_ID,
            'secret_key' => AWS_SECRET_ACCESS_KEY,
            'token' => AWS_SESSION_TOKEN,
        ];
    }

    return null;
}

// The IMDSv2 half of s3_instance_credentials() - split out so the fallback
// logic above stays easy to follow.
function s3_role_credentials() {
    $tokenCtx = stream_context_create(['http' => [
        'method' => 'PUT',
        'header' => "X-aws-ec2-metadata-token-ttl-seconds: 21600\r\n",
        'timeout' => 1,
        'ignore_errors' => true,
    ]]);
    $token = @file_get_contents('http://169.254.169.254/latest/api/token', false, $tokenCtx);
    if ($token === false || $token === '') {
        return null;
    }

    $metaCtx = stream_context_create(['http' => [
        'method' => 'GET',
        'header' => "X-aws-ec2-metadata-token: $token\r\n",
        'timeout' => 1,
        'ignore_errors' => true,
    ]]);
    $roleName = trim((string)@file_get_contents(
        'http://169.254.169.254/latest/meta-data/iam/security-credentials/',
        false,
        $metaCtx
    ));
    if ($roleName === '') {
        return null;
    }

    $credsJson = @file_get_contents(
        "http://169.254.169.254/latest/meta-data/iam/security-credentials/$roleName",
        false,
        $metaCtx
    );
    $creds = $credsJson ? json_decode($credsJson, true) : null;
    if (!isset($creds['AccessKeyId'], $creds['SecretAccessKey'], $creds['Token'])) {
        return null;
    }

    return [
        'access_key' => $creds['AccessKeyId'],
        'secret_key' => $creds['SecretAccessKey'],
        'token' => $creds['Token'],
    ];
}

// Uploads $data to S3 under $key. Returns [publicUrl, error], matching the
// shape handle_image_upload()'s callers already expect.
function s3_put_object($key, $data, $contentType) {
    $credentials = s3_instance_credentials();
    if (!$credentials) {
        return [null, 'Could not get S3 credentials: no IAM role is attached to this instance, and '
            . 'AWS_ACCESS_KEY_ID/AWS_SECRET_ACCESS_KEY are not set either. See config.php.'];
    }

    [$host, $headers] = s3_sign('PUT', AWS_S3_BUCKET, AWS_S3_REGION, $key, $data, $credentials);
    $headers['Content-Type'] = $contentType;

    $headerLines = '';
    foreach ($headers as $name => $value) {
        $headerLines .= "$name: $value\r\n";
    }

    $context = stream_context_create(['http' => [
        'method' => 'PUT',
        'header' => $headerLines,
        'content' => $data,
        'timeout' => 20,
        'ignore_errors' => true,
    ]]);

    @file_get_contents("https://$host/$key", false, $context);
    $status = s3_response_status($http_response_header ?? []);

    if ($status !== 200) {
        return [null, "S3 upload failed (HTTP $status)."];
    }

    return ["https://$host/$key", null];
}

// Deletes an object previously uploaded to S3, given the URL stored in
// image_url. Does nothing if the URL doesn't belong to the configured
// bucket (defensive - shouldn't happen in practice).
function s3_delete_object($url) {
    $host = AWS_S3_BUCKET . '.s3.' . AWS_S3_REGION . '.amazonaws.com';
    $prefix = "https://$host/";
    if (!str_starts_with($url, $prefix)) {
        return;
    }
    $key = substr($url, strlen($prefix));

    $credentials = s3_instance_credentials();
    if (!$credentials) {
        return;
    }

    [, $headers] = s3_sign('DELETE', AWS_S3_BUCKET, AWS_S3_REGION, $key, '', $credentials);
    $headerLines = '';
    foreach ($headers as $name => $value) {
        $headerLines .= "$name: $value\r\n";
    }

    $context = stream_context_create(['http' => [
        'method' => 'DELETE',
        'header' => $headerLines,
        'timeout' => 10,
        'ignore_errors' => true,
    ]]);
    @file_get_contents("https://$host/$key", false, $context);
}

// Pulls the HTTP status code out of the $http_response_header array that
// PHP's stream wrapper populates after a file_get_contents() HTTP request.
function s3_response_status($responseHeaders) {
    foreach ($responseHeaders as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
            return (int)$m[1];
        }
    }
    return 0;
}

function class_types() {
    return ['Lecture', 'Tutorial', 'Practical'];
}

// A student who checks in more than this many minutes after the session's
// start time is recorded as Late instead of Present.
const LATE_AFTER_MINUTES = 15;

// Reopening check-in after a class has ended keeps it open this long.
const REOPEN_MINUTES = 15;

// Check-in closes by itself at open_until (normally the session's end time),
// so there's no flag to forget to switch off.
function session_is_open($session) {
    return !empty($session['open_until']) && strtotime($session['open_until']) > time();
}

function session_end_timestamp($session) {
    return strtotime($session['session_date'] . ' ' . $session['end_time']);
}

// Six digits (000000 to 999999), so students can type it on a phone's
// number pad. random_int() is a secure random source, so codes can't be guessed.
function generate_check_in_code() {
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

// Old data may hold a code with letters (e.g. DEMO42). Swap it for a fresh
// 6-digit number so every check-in code is digits only. Returns the session
// row with the new code.
function ensure_numeric_check_in_code($conn, $session) {
    $code = (string)($session['check_in_code'] ?? '');
    if ($code === '' || is_check_in_code($code)) {
        return $session;
    }
    do {
        $new = generate_check_in_code();
        $stmt = $conn->prepare('SELECT 1 FROM class_sessions WHERE check_in_code = ? AND id <> ?');
        $stmt->bind_param('si', $new, $session['id']);
        $stmt->execute();
        $taken = (bool)$stmt->get_result()->fetch_assoc();
        $stmt->close();
    } while ($taken);
    $stmt = $conn->prepare('UPDATE class_sessions SET check_in_code = ? WHERE id = ?');
    $stmt->bind_param('si', $new, $session['id']);
    $stmt->execute();
    $stmt->close();
    $session['check_in_code'] = $new;
    return $session;
}

// True when $code is exactly six digits.
function is_check_in_code($code) {
    return (bool)preg_match('/^[0-9]{6}$/', $code);
}

// A value as a quoted JavaScript string literal, safe to put inside an HTML
// attribute such as onsubmit="return confirm('Delete ' + [js_attr($name) here])".
// Plain htmlspecialchars() isn't enough there: the browser decodes &#039;
// back to ' before running the script, so a name like O'Brien breaks it.
function js_attr($value) {
    return htmlspecialchars(json_encode((string)$value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE), ENT_QUOTES);
}

function attendance_badge_class($status) {
    switch ($status) {
        case 'Present': return 'badge-success';
        case 'Late':    return 'badge-warning';
        case 'Absent':  return 'badge-danger';
        case 'Excused': return 'badge-accent';
        default:        return 'badge-neutral';
    }
}

function format_time_range($start, $end) {
    return date('g:i a', strtotime($start)) . ' - ' . date('g:i a', strtotime($end));
}

// True if this lecturer teaches the given course.
function lecturer_owns_course($conn, $lecturerId, $courseId) {
    $stmt = $conn->prepare('SELECT 1 FROM courses WHERE id = ? AND lecturer_id = ?');
    $stmt->bind_param('ii', $courseId, $lecturerId);
    $stmt->execute();
    $owns = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $owns;
}

// True if anyone has checked in (or been marked) for this class.
function class_has_attendance($conn, $sessionId) {
    $stmt = $conn->prepare('SELECT 1 FROM attendance WHERE session_id = ? LIMIT 1');
    $stmt->bind_param('i', $sessionId);
    $stmt->execute();
    $has = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $has;
}

// Loads a session (with its course) only if the given lecturer teaches it.
function lecturer_session($conn, $lecturerId, $sessionId) {
    $stmt = $conn->prepare('
        SELECT s.*, c.code, c.name AS course_name
        FROM class_sessions s
        JOIN courses c ON c.id = s.course_id
        WHERE s.id = ? AND c.lecturer_id = ?
    ');
    $stmt->bind_param('ii', $sessionId, $lecturerId);
    $stmt->execute();
    $session = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $session;
}

// Last day (Sunday) of a semester.
function semester_end_date($semester) {
    return date('Y-m-d', strtotime($semester['start_date'] . ' +' . ((int)$semester['weeks'] * 7 - 1) . ' days'));
}

function semester_label($semester) {
    return $semester['code'] . ' ' . $semester['name'];
}

// The semester $date falls in, or null if it's between semesters.
function semester_for_date($conn, $date) {
    $stmt = $conn->prepare('SELECT * FROM semesters WHERE ? BETWEEN start_date AND DATE_ADD(start_date, INTERVAL weeks * 7 - 1 DAY)');
    $stmt->bind_param('s', $date);
    $stmt->execute();
    $semester = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $semester;
}

// The semester running today, or else the next one to start, or else the
// most recent one - the sensible default for timetable pages.
function default_semester($conn) {
    $today = date('Y-m-d');
    return semester_for_date($conn, $today)
        ?? $conn->query("SELECT * FROM semesters WHERE start_date > CURDATE() ORDER BY start_date LIMIT 1")->fetch_assoc()
        ?? $conn->query('SELECT * FROM semesters ORDER BY start_date DESC LIMIT 1')->fetch_assoc();
}

// Week number (1-based) of $date within $semester.
// SQL expression for the id of the semester $dateExpr falls in (NULL if
// none), e.g. semester_id_sql('s.session_date') inside a query about
// class_sessions s. Enrolments are per semester, so "students enrolled for
// this session" means enrolments with this semester_id.
function semester_id_sql($dateExpr) {
    return "(SELECT sm.id FROM semesters sm WHERE $dateExpr BETWEEN sm.start_date AND DATE_ADD(sm.start_date, INTERVAL sm.weeks * 7 - 1 DAY) LIMIT 1)";
}

function semester_options($conn) {
    return $conn->query('SELECT * FROM semesters ORDER BY start_date')->fetch_all(MYSQLI_ASSOC);
}

// The semester picked in a ?semester_id= filter, or the default one.
function selected_semester($conn, $semesters) {
    $id = (int)($_GET['semester_id'] ?? 0);
    foreach ($semesters as $s) {
        if ((int)$s['id'] === $id) {
            return $s;
        }
    }
    return default_semester($conn);
}

function course_exists($conn, $courseId) {
    $stmt = $conn->prepare('SELECT 1 FROM courses WHERE id = ?');
    $stmt->bind_param('i', $courseId);
    $stmt->execute();
    $exists = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $exists;
}

// ============================================================================
// Group enhancements (AMIT3253 202609)
// ============================================================================

// --- Enhancement 1: Absence requests (valid reason / MC) --------------------

// Fixed list so reasons can be counted and filtered (not free text).
function absence_reason_types() {
    return ['Medical (MC)', 'Family Emergency', 'University Event', 'Official Duty', 'Other'];
}

function absence_statuses() {
    return ['Pending', 'Approved', 'Rejected'];
}

// A student may submit a request up to this many days after the class.
const ABSENCE_REQUEST_DAYS = 7;

// Detail text limits, checked on both the browser (minlength/maxlength) and
// the server (the browser check alone can be bypassed).
const ABSENCE_DETAILS_MIN = 10;
const ABSENCE_DETAILS_MAX = 500;

function absence_badge_class($status) {
    switch ($status) {
        case 'Approved': return 'badge-success';
        case 'Rejected': return 'badge-danger';
        default:         return 'badge-warning';
    }
}

// Classes this student missed (ended, enrolled that semester, no check-in)
// within the last ABSENCE_REQUEST_DAYS days that don't already have a
// request - i.e. the classes they may submit a new request for.
// $includeSessionId keeps the class of the request being edited in the list.
function absence_eligible_sessions($conn, $userId, $includeSessionId = 0) {
    $days = ABSENCE_REQUEST_DAYS;
    $stmt = $conn->prepare("
        SELECT s.id, s.session_date, s.start_time, s.end_time, s.class_type, c.code, c.name AS course_name
        FROM class_sessions s
        JOIN courses c ON c.id = s.course_id
        JOIN enrolments e ON e.course_id = s.course_id AND e.user_id = ?
             AND e.semester_id = " . semester_id_sql('s.session_date') . "
        LEFT JOIN attendance a ON a.session_id = s.id AND a.user_id = ?
        LEFT JOIN absence_requests r ON r.session_id = s.id AND r.user_id = ?
        WHERE a.id IS NULL
          AND TIMESTAMP(s.session_date, s.end_time) <= NOW()
          AND s.session_date >= DATE_SUB(CURDATE(), INTERVAL $days DAY)
          AND (r.id IS NULL OR s.id = ?)
        ORDER BY s.session_date DESC, s.start_time DESC
    ");
    $stmt->bind_param('iiii', $userId, $userId, $userId, $includeSessionId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function session_option_label($s) {
    return $s['code'] . ' ' . $s['class_type'] . ' - ' . date('D, d M Y', strtotime($s['session_date']))
        . ', ' . format_time_range($s['start_time'], $s['end_time']);
}

// Validates the student's form input. Returns an error message or ''.
function validate_absence_input($sessionId, $reasonType, $details, $eligible) {
    $eligibleIds = array_map(fn($s) => (int)$s['id'], $eligible);
    $len = mb_strlen($details);
    if ($sessionId <= 0 || $reasonType === '' || $details === '') {
        return 'All fields are required.';
    }
    if (!in_array($sessionId, $eligibleIds, true)) {
        return 'You can only request an excuse for a class you missed in the last ' . ABSENCE_REQUEST_DAYS . ' days.';
    }
    if (!in_array($reasonType, absence_reason_types(), true)) {
        return 'Please choose a valid reason.';
    }
    if ($len < ABSENCE_DETAILS_MIN || $len > ABSENCE_DETAILS_MAX) {
        return 'Details must be between ' . ABSENCE_DETAILS_MIN . ' and ' . ABSENCE_DETAILS_MAX . ' characters.';
    }
    return '';
}

// --- Enhancement 2: Attendance report ---------------------------------------

// Students below this attendance rate are flagged (TAR UMT's 80% rule).
const ATTENDANCE_MIN_RATE = 80;

// Per-student (or per-course) attendance counts for one semester.
// A class counts as "held" once it has ended, or earlier if the student has
// already checked in. Excused = no check-in but an Approved absence request.
//   $groupBy = 'student' -> one row per enrolled student of $courseId
//   $groupBy = 'course'  -> one row per course $userId is enrolled in
function attendance_summary($conn, $semesterId, $groupBy, $id) {
    $select = $groupBy === 'student'
        ? 'u.id AS user_id, u.name, u.id_number, u.email, u.avatar_version'
        : 'c.id AS course_id, c.code, c.name AS course_name';
    $where  = $groupBy === 'student' ? 'e.course_id = ?' : 'e.user_id = ?';
    $group  = $groupBy === 'student' ? 'u.id, u.name, u.id_number, u.email, u.avatar_version' : 'c.id, c.code, c.name';

    $stmt = $conn->prepare("
        SELECT $select,
               COUNT(s.id) AS held,
               COALESCE(SUM(a.status = 'Present'), 0) AS present,
               COALESCE(SUM(a.status = 'Late'), 0) AS late,
               COALESCE(SUM(a.id IS NULL AND r.status = 'Approved'), 0) AS excused
        FROM enrolments e
        JOIN users u ON u.id = e.user_id
        JOIN courses c ON c.id = e.course_id
        JOIN semesters sm ON sm.id = e.semester_id
        LEFT JOIN class_sessions s ON s.course_id = e.course_id
             AND s.session_date BETWEEN sm.start_date AND DATE_ADD(sm.start_date, INTERVAL sm.weeks * 7 - 1 DAY)
             AND (TIMESTAMP(s.session_date, s.end_time) <= NOW()
                  OR EXISTS (SELECT 1 FROM attendance a2 WHERE a2.session_id = s.id AND a2.user_id = e.user_id))
        LEFT JOIN attendance a ON a.session_id = s.id AND a.user_id = e.user_id
        LEFT JOIN absence_requests r ON r.session_id = s.id AND r.user_id = e.user_id
        WHERE e.semester_id = ? AND $where
        GROUP BY $group
    ");
    $stmt->bind_param('ii', $semesterId, $id);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($rows as &$r) {
        $r['held'] = (int)$r['held'];
        $r['present'] = (int)$r['present'];
        $r['late'] = (int)$r['late'];
        $r['excused'] = (int)$r['excused'];
        $r['absent'] = max(0, $r['held'] - $r['present'] - $r['late'] - $r['excused']);
        // No class held yet = nothing missed, so show 100% rather than 0%.
        $r['rate'] = $r['held'] > 0
            ? round(($r['present'] + $r['late'] + $r['excused']) * 100 / $r['held'], 1)
            : 100.0;
    }
    unset($r);
    return $rows;
}

// --- Charts (pure HTML/CSS, no JavaScript library) ---------------------------

// Horizontal bar for one attendance %, with a marker at the 80% rule.
function rate_bar($rate, $label = '') {
    $rate = max(0, min(100, (float)$rate));
    $cls = $rate < ATTENDANCE_MIN_RATE ? 'bar-danger' : ($rate < 90 ? 'bar-warning' : 'bar-success');
    return '<div class="rate-bar" title="' . htmlspecialchars($label . ' ' . $rate . '%') . '">'
        . '<div class="rate-bar-fill ' . $cls . '" style="width:' . $rate . '%"></div>'
        . '<div class="rate-bar-min" style="left:' . ATTENDANCE_MIN_RATE . '%"></div></div>';
}

// Counts of students per attendance band, for the lecturer report chart.
function rate_distribution($rows) {
    $bands = ['Below 60%' => 0, '60-69%' => 0, '70-79%' => 0, '80-89%' => 0, '90-100%' => 0];
    foreach ($rows as $r) {
        $x = (float)$r['rate'];
        if ($x < 60) $bands['Below 60%']++;
        elseif ($x < 70) $bands['60-69%']++;
        elseif ($x < 80) $bands['70-79%']++;
        elseif ($x < 90) $bands['80-89%']++;
        else $bands['90-100%']++;
    }
    return $bands;
}

// Attendance % for each class held so far in one course and semester.
function session_trend($conn, $courseId, $semester, $enrolled) {
    if (!$semester || $enrolled < 1) return [];
    $start = $semester['start_date'];
    $end = semester_end_date($semester);
    $stmt = $conn->prepare('
        SELECT s.session_date, s.start_time, s.class_type, COUNT(a.id) AS attended
        FROM class_sessions s
        LEFT JOIN attendance a ON a.session_id = s.id
        WHERE s.course_id = ? AND s.session_date BETWEEN ? AND ?
          AND TIMESTAMP(s.session_date, s.end_time) <= NOW()
        GROUP BY s.id, s.session_date, s.start_time, s.class_type
        ORDER BY s.session_date, s.start_time
    ');
    $stmt->bind_param('iss', $courseId, $start, $end);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($rows as &$r) {
        $r['rate'] = min(100, round((int)$r['attended'] * 100 / $enrolled, 1));
    }
    unset($r);
    return $rows;
}

// Courses where the student is below the 80% rule, or close to it (< 85%).
function attendance_risks($summary) {
    $risks = ['below' => [], 'near' => []];
    foreach ($summary as $c) {
        if ((int)$c['held'] === 0) continue;
        if ($c['rate'] < ATTENDANCE_MIN_RATE) $risks['below'][] = $c;
        elseif ($c['rate'] < ATTENDANCE_MIN_RATE + 5) $risks['near'][] = $c;
    }
    return $risks;
}

function rate_badge_class($rate) {
    if ($rate < ATTENDANCE_MIN_RATE) return 'badge-danger';
    if ($rate < 90) return 'badge-warning';
    return 'badge-success';
}

// --- Cloud demo: which EC2 instance / AZ served this request ----------------

// Reads the instance ID and Availability Zone from the EC2 instance metadata
// service (IMDSv2: get a session token first, then read with it). The result
// is cached in /tmp so only the first request on each instance pays the cost.
// Off EC2 (e.g. local testing) the metadata service isn't there, so it falls
// back to the hostname after a short timeout - and caches that too.
function server_identity() {
    $cache = sys_get_temp_dir() . '/amit3253_identity.json';
    if (is_readable($cache)) {
        $data = json_decode((string)file_get_contents($cache), true);
        if (is_array($data)) {
            return $data;
        }
    }
    $identity = ['instance_id' => gethostname() ?: 'local', 'az' => 'local'];
    $base = 'http://169.254.169.254/latest';
    $token = @file_get_contents("$base/api/token", false, stream_context_create(['http' => [
        'method' => 'PUT', 'timeout' => 1,
        'header' => "X-aws-ec2-metadata-token-ttl-seconds: 300\r\n",
    ]]));
    if ($token) {
        $ctx = stream_context_create(['http' => ['timeout' => 1, 'header' => "X-aws-ec2-metadata-token: $token\r\n"]]);
        $iid = @file_get_contents("$base/meta-data/instance-id", false, $ctx);
        $az  = @file_get_contents("$base/meta-data/placement/availability-zone", false, $ctx);
        if ($iid) $identity['instance_id'] = $iid;
        if ($az)  $identity['az'] = $az;
    }
    @file_put_contents($cache, json_encode($identity));
    return $identity;
}
