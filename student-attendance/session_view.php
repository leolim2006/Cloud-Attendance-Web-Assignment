<?php
require 'config.php';
require 'auth.php';
require 'helpers.php';
require_lecturer();

$id = (int)($_GET['id'] ?? 0);
$session = lecturer_session($conn, current_user_id(), $id);
if (!$session) {
    http_response_code(404);
    die('Class not found or you do not teach this course.');
}
$session = ensure_numeric_check_in_code($conn, $session);

$flashError = $_SESSION['flash_error'] ?? null;
$flashSuccess = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_error'], $_SESSION['flash_success']);

// Students enrolled in this course for the semester this session falls in.
$semesterId = (int)(semester_for_date($conn, $session['session_date'])['id'] ?? 0);

$courseId = (int)$session['course_id'];

$stmt = $conn->prepare('SELECT COUNT(*) AS c FROM enrolments WHERE course_id = ? AND semester_id = ?');
$stmt->bind_param('ii', $courseId, $semesterId);
$stmt->execute();
$enrolled = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$isToday = $session['session_date'] === date('Y-m-d');

$pageTitle = 'Class - ' . $session['code'];
require 'partials/header.php';
?>
<div class="page-header">
<div class="page-header-top">
<div>
<h1><?= htmlspecialchars($session['code']) ?> <?= htmlspecialchars($session['course_name']) ?></h1>
<p><?= htmlspecialchars($session['class_type']) ?> &middot; <?= htmlspecialchars(date('D, d M Y', strtotime($session['session_date']))) ?> &middot; <?= htmlspecialchars(format_time_range($session['start_time'], $session['end_time'])) ?> &middot; <?= htmlspecialchars($session['venue']) ?></p>
</div>
<a class="btn btn-secondary" href="session_edit.php?id=<?= (int)$session['id'] ?>">Edit Class</a>
</div>
</div>
<?php if ($flashError): ?><p class="alert alert-error"><?= htmlspecialchars($flashError) ?></p><?php endif; ?>
<?php if ($flashSuccess): ?><p class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></p><?php endif; ?>

<section>
<div class="card-grid">
<div class="card">
<h3>Check-In</h3>
<?php if (session_is_open($session)): ?>
<p><span class="badge badge-success">Open</span>
<?= strtotime($session['open_until']) > session_end_timestamp($session) ? 'Reopened' : 'Open' ?> until
<strong><?= htmlspecialchars(date('g:i a', strtotime($session['open_until']))) ?></strong>, then closes automatically. Show this code to the class:</p>
<?php
    $scheme = (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || !empty($_SERVER['HTTPS'])) ? 'https' : 'http';
    $checkinUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/checkin.php?code=' . rawurlencode($session['check_in_code']);
?>
<div class="qr-panel" id="qr-panel">
<div class="qr-box" id="qr-box" data-url="<?= htmlspecialchars($checkinUrl) ?>" role="img" aria-label="QR code for check-in"></div>
<div>
<div class="code-display"><?= htmlspecialchars($session['check_in_code']) ?></div>
<p class="stat-label">Students scan the QR code with their phone camera, or type the code on the Check In page.</p>
<button type="button" class="btn btn-secondary btn-small" id="qr-fullscreen">&#9974; Show on projector</button>
</div>
</div>
<form action="session_toggle.php" method="post">
<input type="hidden" name="id" value="<?= (int)$session['id'] ?>">
<button type="submit" class="btn btn-danger">Close Check-In</button>
</form>
<?php else: ?>
<p><span class="badge badge-neutral">Closed</span></p>
<?php if ($isToday && session_end_timestamp($session) > time()): ?>
<p>Opening check-in generates a fresh 6-digit code. It closes automatically at
<?= htmlspecialchars(date('g:i a', session_end_timestamp($session))) ?>, when the class ends.</p>
<form action="session_toggle.php" method="post">
<input type="hidden" name="id" value="<?= (int)$session['id'] ?>">
<button type="submit">Open Check-In</button>
</form>
<?php elseif ($isToday): ?>
<p>This class has ended. You can reopen check-in for <?= REOPEN_MINUTES ?> minutes with a fresh code,
e.g. for a student who had trouble checking in.</p>
<form action="session_toggle.php" method="post">
<input type="hidden" name="id" value="<?= (int)$session['id'] ?>">
<button type="submit">Reopen for <?= REOPEN_MINUTES ?> Minutes</button>
</form>
<?php else: ?>
<p>Check-in can be opened on the day of the class.</p>
<?php endif; ?>
<?php endif; ?>
</div>
<div class="card">
<h3>Checked In</h3>
<p class="stat-value"><span id="checked-in-count">&hellip;</span> / <span id="enrolled-count"><?= (int)$enrolled ?></span></p>
<p class="stat-label">Updates automatically every 5 seconds.</p>
</div>
</div>
</section>

<section>
<h2>Attendance</h2>
<p class="form-hint" id="manage-hint">You can change anyone's attendance after the class starts, including check-ins the student made themselves. Choose a status and press Save.</p>
<div id="flash" role="status"></div>
<table id="roster" data-no-tools>
<thead><tr><th>Student ID</th><th>Name</th><th>Email</th><th>Status</th><th>Time</th><th>Absence Request</th><th class="manage-col">Manage</th></tr></thead>
<tbody></tbody>
</table>
<p class="form-hint" id="refresh-note">Updates automatically every 5 seconds.</p>
</section>

<script>
(function () {
    var sessionId = <?= (int)$session['id'] ?>;
    var tbody = document.querySelector('#roster tbody');
    var manageCol = document.querySelector('#roster .manage-col');
    var manageHint = document.getElementById('manage-hint');
    var count = document.getElementById('checked-in-count');
    var enrolledEl = document.getElementById('enrolled-count');
    var flash = document.getElementById('flash');
    var note = document.getElementById('refresh-note');
    var badgeClass = { Present: 'badge-success', Late: 'badge-warning' };
    var excuseClass = { Approved: 'badge-success', Rejected: 'badge-danger', Pending: 'badge-warning' };
    var NOTE_OK = 'Updates automatically every 5 seconds.';
    var lastData = null;

    function cell(text) {
        var td = document.createElement('td');
        td.textContent = text;
        return td;
    }

    function badge(text, cls) {
        var span = document.createElement('span');
        span.className = 'badge ' + cls;
        span.textContent = text;
        return span;
    }

    function showFlash(ok, message) {
        flash.className = 'alert ' + (ok ? 'alert-success' : 'alert-error');
        flash.textContent = message;
    }

    // True while the lecturer is part-way through changing a row, so the
    // 5-second refresh doesn't wipe their choice.
    function isEditing() {
        var sel = tbody.querySelectorAll('select');
        for (var i = 0; i < sel.length; i++) {
            if (sel[i].value !== sel[i].getAttribute('data-orig')) return true;
        }
        return tbody.contains(document.activeElement) && document.activeElement.tagName === 'SELECT';
    }

    function manageCell(s) {
        var td = document.createElement('td');
        var form = document.createElement('form');
        form.style.display = 'inline';
        var select = document.createElement('select');
        select.name = 'status';
        select.className = 'select-small';
        var current = s.status || 'Absent';
        select.setAttribute('data-orig', current);
        [['Present', 'Present'], ['Late', 'Late'], ['Absent', 'Not checked in']].forEach(function (o) {
            var opt = document.createElement('option');
            opt.value = o[0];
            opt.textContent = o[1];
            if (o[0] === current) opt.selected = true;
            select.appendChild(opt);
        });
        var btn = document.createElement('button');
        btn.type = 'submit';
        btn.className = 'btn-small';
        btn.textContent = s.status ? 'Save' : 'Mark';
        form.appendChild(select);
        form.appendChild(document.createTextNode(' '));
        form.appendChild(btn);
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var chosen = select.value;
            if (chosen === current) {
                showFlash(true, s.name + ' is already ' + (s.status || 'not checked in') + '.');
                return;
            }
            var label = select.options[select.selectedIndex].textContent;
            var question = !s.status
                ? 'Mark ' + s.name + ' as ' + label + '?'
                : chosen === 'Absent'
                    ? 'Set ' + s.name + ' to not checked in? This removes their ' + s.status + ' record.'
                    : 'Change ' + s.name + ' from ' + s.status + ' to ' + label + '?';
            if (!confirm(question)) return;
            var body = new FormData();
            body.append('ajax', '1');
            body.append('session_id', sessionId);
            body.append('user_id', s.user_id);
            body.append('status', chosen);
            btn.disabled = true;
            fetch('session_mark.php', { method: 'POST', body: body, credentials: 'same-origin' })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    showFlash(data.ok, data.message);
                    select.setAttribute('data-orig', chosen); // stop isEditing() holding the refresh back
                    refresh(true);
                })
                .catch(function () {
                    showFlash(false, 'Could not save. Reload the page and log in again if your session expired.');
                    btn.disabled = false;
                });
        });
        td.appendChild(form);
        return td;
    }

    function render(data) {
        var canMark = data.can_mark;
        manageCol.style.display = canMark ? '' : 'none';
        manageHint.textContent = canMark
            ? 'You can change anyone’s attendance, including check-ins the student made themselves. Choose a status and press Save.'
            : 'You can mark or change attendance once the class has started.';
        while (tbody.rows.length) tbody.deleteRow(0);
        if (!data.students.length) {
            var tr0 = document.createElement('tr');
            var td0 = cell('No students are enrolled in this course for this semester.');
            td0.colSpan = 7;
            tr0.appendChild(td0);
            tbody.appendChild(tr0);
            return;
        }
        data.students.forEach(function (s) {
            var tr = document.createElement('tr');
            tr.appendChild(cell(s.id_number || '-'));
            var nameTd = document.createElement('td');
            var nameBox = document.createElement('div');
            nameBox.className = 'name-cell';
            nameTd.appendChild(nameBox);
            if (s.avatar) {
                var img = document.createElement('img');
                img.className = 'avatar'; img.src = s.avatar; img.width = 28; img.height = 28; img.alt = '';
                nameBox.appendChild(img);
            } else {
                var ini = document.createElement('span');
                ini.className = 'avatar avatar-initial';
                ini.style.cssText = 'width:28px;height:28px;font-size:13px';
                ini.textContent = (s.name || '?').charAt(0).toUpperCase();
                nameBox.appendChild(ini);
            }
            nameBox.appendChild(document.createTextNode(s.name));
            tr.appendChild(nameTd);
            tr.appendChild(cell(s.email));
            var st = document.createElement('td');
            st.appendChild(s.status ? badge(s.status, badgeClass[s.status] || 'badge-neutral') : badge('Not checked in', 'badge-neutral'));
            tr.appendChild(st);
            var time = s.time ? s.time + (s.marked_by ? ' (by ' + s.marked_by + ')' : '') : '—';
            tr.appendChild(cell(time));
            var ex = document.createElement('td');
            if (s.excuse_status) ex.appendChild(badge(s.excuse_status, excuseClass[s.excuse_status] || 'badge-neutral'));
            else ex.textContent = '—';
            tr.appendChild(ex);
            if (canMark) tr.appendChild(manageCell(s));
            tbody.appendChild(tr);
        });
    }

    function refresh(force) {
        fetch('session_status.php?id=' + sessionId, { cache: 'no-store', credentials: 'same-origin' })
            .then(function (res) {
                if (!res.ok) throw new Error('status ' + res.status);
                return res.json();
            })
            .then(function (data) {
                count.textContent = data.checked_in;
                enrolledEl.textContent = data.enrolled;
                note.textContent = NOTE_OK;
                note.className = 'form-hint';
                if (!force && isEditing()) return;
                lastData = JSON.stringify(data);
                render(data);
            })
            .catch(function () {
                note.textContent = 'Could not refresh the list. Check your connection; if you were logged out, reload the page.';
                note.className = 'form-hint alert-error';
            });
    }

    refresh(true);
    setInterval(function () { refresh(false); }, 5000);
})();
</script>
<p><a class="btn btn-secondary btn-small" href="sessions.php">Back to my classes</a></p>
<script src="assets/js/qrcode.js"></script>
<script>
(function () {
    var box = document.getElementById('qr-box');
    if (!box || typeof qrcode !== 'function') return;
    var qr = qrcode(0, 'M');
    qr.addData(box.getAttribute('data-url'));
    qr.make();
    box.innerHTML = qr.createSvgTag({ cellSize: 6, margin: 2, scalable: true });
    var panel = document.getElementById('qr-panel');
    var btn = document.getElementById('qr-fullscreen');
    var card = panel.closest('.card');
    // The card lifts on hover (CSS transform), which would trap the fixed
    // full-screen view inside the card - qr-active turns that off while the
    // projector is showing, and qr-open stops the page scrolling behind it.
    function setProjector(on) {
        panel.classList.toggle('qr-projector', on);
        if (card) card.classList.toggle('qr-active', on);
        document.body.classList.toggle('qr-open', on);
        btn.innerHTML = on ? '&#10005; Close' : '&#9974; Show on projector';
    }
    btn.addEventListener('click', function () {
        setProjector(!panel.classList.contains('qr-projector'));
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && panel.classList.contains('qr-projector')) setProjector(false);
    });
})();
</script>
<?php require 'partials/footer.php'; ?>
