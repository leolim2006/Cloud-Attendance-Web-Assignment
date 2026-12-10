<?php
// Enhancement 1 (student): create a new absence request, or edit one that is
// still Pending (?id=). Validated in the browser AND on the server.
require 'config.php';
require 'auth.php';
require 'helpers.php';
require_login();
if (current_user_is_lecturer()) {
    header('Location: absence_review.php');
    exit;
}

$uid = current_user_id();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$error = '';
$request = ['session_id' => (int)($_GET['session_id'] ?? 0), 'reason_type' => '', 'details' => ''];

if ($id > 0) {
    // Ownership check: only your own request, and only while Pending.
    $stmt = $conn->prepare("SELECT * FROM absence_requests WHERE id = ? AND user_id = ?");
    $stmt->bind_param('ii', $id, $uid);
    $stmt->execute();
    $request = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$request) {
        http_response_code(404);
        die('Request not found.');
    }
    if ($request['status'] !== 'Pending') {
        $_SESSION['flash_error'] = 'This request has already been reviewed and can no longer be edited.';
        header('Location: absence_requests.php');
        exit;
    }
}

$eligible = absence_eligible_sessions($conn, $uid, (int)$request['session_id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sessionId  = (int)($_POST['session_id'] ?? 0);
    $reasonType = $_POST['reason_type'] ?? '';
    $details    = trim($_POST['details'] ?? '');
    $error = validate_absence_input($sessionId, $reasonType, $details, $eligible);
    // MC / letter: a PDF is required for a new request; when editing, the
    // old file is kept unless a new one is chosen.
    $mcBytes = null;
    $mcName = null;
    if ($error === '') {
        [$error, $mcBytes, $mcName] = read_mc_upload($_FILES['mc_file'] ?? [], $id === 0 || empty($request['mc_size']));
    }

    if ($error === '') {
        if ($id > 0) {
            // "AND status = 'Pending'" guards against the lecturer reviewing
            // it between this page loading and the form being submitted.
            if ($mcBytes !== null) {
                $null = null;
                $size = strlen($mcBytes);
                $stmt = $conn->prepare("UPDATE absence_requests SET session_id = ?, reason_type = ?, details = ?, mc_file = ?, mc_filename = ?, mc_size = ? WHERE id = ? AND user_id = ? AND status = 'Pending'");
                $stmt->bind_param('issbsiii', $sessionId, $reasonType, $details, $null, $mcName, $size, $id, $uid);
                $stmt->send_long_data(3, $mcBytes);
            } else {
                $stmt = $conn->prepare("UPDATE absence_requests SET session_id = ?, reason_type = ?, details = ? WHERE id = ? AND user_id = ? AND status = 'Pending'");
                $stmt->bind_param('issii', $sessionId, $reasonType, $details, $id, $uid);
            }
            $ok = $stmt->execute();
            $changed = $stmt->affected_rows;
            $errno = $stmt->errno;
            $stmt->close();
            if ($ok) {
                $_SESSION['flash_success'] = $changed > 0 ? 'Absence request updated.' : 'No changes were made.';
                header('Location: absence_requests.php');
                exit;
            }
            $error = $errno === 1062 ? 'You already have a request for that class.' : 'Could not save your request. Please try again.';
        } else {
            $null = null;
            $size = strlen($mcBytes);
            $stmt = $conn->prepare('INSERT INTO absence_requests (session_id, user_id, reason_type, details, mc_file, mc_filename, mc_size) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('iissbsi', $sessionId, $uid, $reasonType, $details, $null, $mcName, $size);
            $stmt->send_long_data(4, $mcBytes);
            $ok = $stmt->execute();
            $errno = $stmt->errno;
            $stmt->close();
            if ($ok) {
                $_SESSION['flash_success'] = 'Absence request submitted. Your lecturer will review it.';
                header('Location: absence_requests.php');
                exit;
            }
            // Unique key (session_id, user_id): a double submit is rejected by
            // the database itself, even if two requests arrive at once on
            // two different EC2 instances behind the load balancer.
            $error = $errno === 1062 ? 'You already have a request for that class.' : 'Could not save your request. Please try again.';
        }
    }
    $request = array_merge($request, ['session_id' => $sessionId, 'reason_type' => $reasonType, 'details' => $details]);
}

$pageTitle = $id > 0 ? 'Edit Absence Request' : 'New Absence Request';
require 'partials/header.php';
?>
<div class="form-card">
<h1><?= $id > 0 ? 'Edit Absence Request' : 'New Absence Request' ?></h1>
<?php if ($error): ?><p class="alert alert-error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<?php if (empty($eligible)): ?>
<p class="alert alert-error">You have no missed classes in the last <?= ABSENCE_REQUEST_DAYS ?> days that need a request.</p>
<p><a class="btn btn-secondary btn-small" href="my_attendance.php">Back to My Attendance</a></p>
<?php else: ?>
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="id" value="<?= $id ?>">
<input type="hidden" name="MAX_FILE_SIZE" value="<?= MC_MAX_BYTES ?>">
<label>Missed Class <span class="required-mark">*</span>
<select name="session_id" required>
<option value="">-- Choose the class you missed --</option>
<?php foreach ($eligible as $s): ?>
<option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === (int)$request['session_id'] ? 'selected' : '' ?>><?= htmlspecialchars(session_option_label($s)) ?></option>
<?php endforeach; ?>
</select>
</label>
<label>Reason <span class="required-mark">*</span>
<select name="reason_type" required>
<option value="">-- Choose a reason --</option>
<?php foreach (absence_reason_types() as $t): ?>
<option value="<?= htmlspecialchars($t) ?>" <?= $request['reason_type'] === $t ? 'selected' : '' ?>><?= htmlspecialchars($t) ?></option>
<?php endforeach; ?>
</select>
</label>
<label>Details <span class="required-mark">*</span>
<textarea name="details" rows="4" required minlength="<?= ABSENCE_DETAILS_MIN ?>" maxlength="<?= ABSENCE_DETAILS_MAX ?>"
 placeholder="e.g. Fever, visited Klinik Kesihatan, MC for 1 day"><?= htmlspecialchars($request['details']) ?></textarea>
<span class="form-hint"><?= ABSENCE_DETAILS_MIN ?>&ndash;<?= ABSENCE_DETAILS_MAX ?> characters. Bring the original MC/letter to your lecturer if asked.</span>
</label>
<label>MC / Supporting Letter (PDF) <?php if ($id === 0 || empty($request['mc_size'])): ?><span class="required-mark">*</span><?php endif; ?>
<input type="file" name="mc_file" accept="application/pdf,.pdf" <?= ($id === 0 || empty($request['mc_size'])) ? 'required' : '' ?>>
<span class="form-hint">PDF only, up to 2 MB.<?php if ($id > 0 && !empty($request['mc_size'])): ?> Current file: <a href="absence_file.php?id=<?= $id ?>" target="_blank"><?= htmlspecialchars($request['mc_filename']) ?></a>. Choose a new PDF only to replace it.<?php endif; ?></span>
</label>
<button type="submit"><?= $id > 0 ? 'Update Request' : 'Submit Request' ?></button>
</form>
<p><a class="btn btn-secondary btn-small" href="absence_requests.php">Back to My Absence Requests</a></p>
<?php endif; ?>
</div>
<?php require 'partials/footer.php'; ?>
