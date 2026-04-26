<?php
require __DIR__ . '/bootstrap.php';
$user = require_auth();

$total = (int)$db->query('SELECT COUNT(*) FROM requests')->fetchColumn();
$pending = (int)$db->query("SELECT COUNT(*) FROM requests WHERE status IN ('submitted','sponsor_approved','security_approved')")->fetchColumn();
$issued = (int)$db->query("SELECT COUNT(*) FROM requests WHERE status='issued'")->fetchColumn();
$expired = (int)$db->query("SELECT COUNT(*) FROM requests WHERE status='expired'")->fetchColumn();

$recent = $db->query('SELECT * FROM requests ORDER BY created_at DESC LIMIT 8')->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Permit Desk | Dashboard</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="shell">
    <div class="topbar">
        <div>
            <div class="pill">Signed in as <?= htmlspecialchars($user['name']) ?> (<?= htmlspecialchars($user['role']) ?>)</div>
            <div class="breadcrumb">Airport Visitor & Contractor Temporary Permit Management System</div>
        </div>
        <div class="stack">
            <a class="badge info" href="request_new.php">+ New Request</a>
            <a class="badge" href="gate.php">Gate Scanner</a>
            <a class="badge" href="reports.php">Reports</a>
            <a class="badge red" href="logout.php">Logout</a>
        </div>
    </div>

    <div class="grid" style="margin-bottom:18px;">
        <div class="stat"><h3>Total Requests</h3><strong><?= $total ?></strong></div>
        <div class="stat"><h3>Pending Approvals</h3><strong><?= $pending ?></strong></div>
        <div class="stat"><h3>Issued</h3><strong><?= $issued ?></strong></div>
        <div class="stat"><h3>Expired</h3><strong><?= $expired ?></strong></div>
    </div>

    <div class="card">
        <div class="header">
            <h2>Latest activity</h2>
            <div class="stack">
                <a class="badge" href="request_new.php">Submit</a>
            </div>
        </div>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Visitor / Contractor</th>
                    <th>Host</th>
                    <th>Window</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recent as $r): ?>
                <tr>
                    <td>#<?= $r['id'] ?></td>
                    <td><?= htmlspecialchars($r['requester_name']) ?><br><span class="muted"><?= htmlspecialchars($r['org_type']) ?></span></td>
                    <td><?= htmlspecialchars($r['host_department']) ?></td>
                    <td><?= htmlspecialchars($r['start_date']) ?> → <?= htmlspecialchars($r['end_date']) ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                    <td><?= htmlspecialchars(date('Y-m-d', strtotime($r['created_at']))) ?></td>
                    <td><a href="request_view.php?id=<?= $r['id'] ?>">Open</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<script src="assets/app.js"></script>
</body>
</html>
