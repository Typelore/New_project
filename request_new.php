<?php
require __DIR__ . '/bootstrap.php';
$user = require_auth();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $start = $_POST['start_date'] ?? '';
    $end = $_POST['end_date'] ?? '';

    if (empty($_POST['requester_name'])) {
        $errors[] = 'Visitor / Contractor name is required.';
    }
    if (empty($_POST['org_type'])) {
        $errors[] = 'Type (visitor / contractor) is required.';
    }
    if ($start && $end && strtotime($end) < strtotime($start)) {
        $errors[] = 'End date/time must be after start date/time.';
    }

    $hasUploads = !empty($_FILES['attachments']['name'][0]) && array_filter($_FILES['attachments']['tmp_name']);
    if (!$hasUploads) {
        $errors[] = 'Attachments are required before submission (ID, invitation, WO, insurance, etc.).';
    }

    if (!$errors) {
        $attachments = [];
        foreach ($_FILES['attachments']['name'] as $idx => $name) {
            if (!$_FILES['attachments']['tmp_name'][$idx]) {
                continue;
            }
            $safe = time() . '-' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $name);
            $dest = __DIR__ . '/uploads/' . $safe;
            if (move_uploaded_file($_FILES['attachments']['tmp_name'][$idx], $dest)) {
                $attachments[] = $safe;
            }
        }

        $stmt = $db->prepare('INSERT INTO requests(requester_name, requester_id, org_type, host_department, host_contact, start_date, end_date, reason, vehicle, attachments, status) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $_POST['requester_name'],
            $_POST['requester_id'] ?? null,
            $_POST['org_type'],
            $_POST['host_department'],
            $_POST['host_contact'],
            $start,
            $end,
            $_POST['reason'],
            $_POST['vehicle'],
            json_encode($attachments),
            'submitted'
        ]);
        $requestId = (int)$db->lastInsertId();

        $ap = $db->prepare('INSERT INTO approvals(request_id, step, decision) VALUES (?,?,?)');
        foreach (['sponsor', 'security', 'permit_office'] as $step) {
            $ap->execute([$requestId, $step, 'pending']);
        }

        add_audit($db, $requestId, $user['id'] ?? null, 'created', ['by' => $user['role']]);
        header('Location: request_view.php?id=' . $requestId);
        exit;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>New Permit Request</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="shell">
    <div class="topbar">
        <div class="pill">New Visitor / Contractor Request</div>
        <div class="stack">
            <a class="badge" href="dashboard.php">Back</a>
            <a class="badge info" href="reports.php">Reports</a>
        </div>
    </div>

    <?php if ($errors): ?>
        <div class="card" style="border:1px solid rgba(244,63,94,0.4); background:rgba(244,63,94,0.08); color:#fecdd3; margin-bottom:12px;">
            <strong>Fix before submitting:</strong>
            <ul style="margin:8px 0 0 18px; color:inherit;">
                <?php foreach ($errors as $e): ?>
                    <li><?= htmlspecialchars($e) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="card">
        <form method="post" enctype="multipart/form-data" class="split">
            <div>
                <label>Visitor / Contractor Name</label>
                <input required name="requester_name" placeholder="Full legal name" value="<?= htmlspecialchars($_POST['requester_name'] ?? '') ?>">

                <label>National ID / Passport / Company ID</label>
                <input name="requester_id" placeholder="e.g., Passport 123456789" value="<?= htmlspecialchars($_POST['requester_id'] ?? '') ?>">

                <label>Type</label>
                <select name="org_type" required>
                    <option value="">Select type</option>
                    <option value="visitor" <?= (($_POST['org_type'] ?? '') === 'visitor') ? 'selected' : '' ?>>Visitor</option>
                    <option value="contractor" <?= (($_POST['org_type'] ?? '') === 'contractor') ? 'selected' : '' ?>>Contractor</option>
                </select>

                <label>Reason</label>
                <textarea name="reason" placeholder="Purpose, work order, sensitive areas"><?= htmlspecialchars($_POST['reason'] ?? '') ?></textarea>
            </div>
            <div>
                <label>Host department / sponsor</label>
                <input name="host_department" required placeholder="e.g., Facilities / IT Projects" value="<?= htmlspecialchars($_POST['host_department'] ?? '') ?>">

                <label>Host contact</label>
                <input name="host_contact" placeholder="Name, phone, email" value="<?= htmlspecialchars($_POST['host_contact'] ?? '') ?>">

                <label>Start date & time</label>
                <input type="datetime-local" name="start_date" required value="<?= htmlspecialchars($_POST['start_date'] ?? '') ?>">

                <label>End date & time</label>
                <input type="datetime-local" name="end_date" required value="<?= htmlspecialchars($_POST['end_date'] ?? '') ?>">

                <label>Vehicles / Plate</label>
                <input name="vehicle" placeholder="Vehicle make / plate / parking slot" value="<?= htmlspecialchars($_POST['vehicle'] ?? '') ?>">

                <label>Attachments (required)</label>
                <input type="file" name="attachments[]" multiple required>
                <p class="muted" style="margin-top:6px;">Upload ID, invitation, work order, insurance, and any risk clearances before submitting.</p>

                <button type="submit" style="margin-top:12px;">Submit for approvals</button>
            </div>
        </form>
    </div>
</div>
<script src="assets/app.js"></script>
</body>
</html>
