<?php
require __DIR__ . '/bootstrap.php';
$user = require_auth(['gate', 'permit_office', 'security', 'audit', 'sponsor', 'admin', 'it']);

$found = null;
$message = null;

$code = '';

// Support QR scan via URL (?code=...)
if (isset($_GET['code'])) {
    $code = trim($_GET['code']);
}

// Or manual input
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['code'] ?? '');
}

if ($code !== '') {
    $stmt = $db->prepare('SELECT * FROM requests WHERE permit_code = ?');
    $stmt->execute([$code]);
    $found = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$found) {
        $message = 'Permit not found.';
    } elseif ($found['status'] === 'revoked') {
        $message = 'Permit has been revoked.';
    } elseif ($found['status'] === 'expired') {
        $message = 'Permit expired.';
    } elseif ($found['status'] !== 'issued') {
        $message = 'Permit is not issued/active yet.';
    }
}
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Gate Scanner</title>
    <link rel="stylesheet" href="assets/style.css">
</head>

<body>
    <div class="shell">
        <div class="topbar">
            <div class="pill">Gate entry / exit logging</div>
            <div class="stack">
                <a class="badge" href="dashboard.php">Dashboard</a>
            </div>
        </div>

        <div class="card">
            <form method="post" class="split">
                <div>
                    <label>Permit code / QR data</label>
                    <input name="code" placeholder="Scan QR or type code" required autofocus>
                    <button type="submit" style="margin-top:10px;">Verify</button>
                </div>
                <?php if ($message): ?>
                    <div class="muted"><?= e($message) ?></div>
                <?php endif; ?>
            </form>
        </div>

        <?php if ($found): ?>
            <div class="card">
                <div class="header">
                    <h3>Permit holder</h3>
                    <div class="badge"><?= status_badge($found['status']) ?></div>
                </div>
                <p><strong><?= e($found['requester_name']) ?></strong> — <?= e($found['org_type']) ?></p>
                <p class="muted">Valid: <?= e($found['start_date']) ?> → <?= e($found['end_date']) ?></p>
                <a class="badge info" href="request_view.php?id=<?= $found['id'] ?>">Open request</a>
            </div>
        <?php endif; ?>
    </div>
    <script src="assets/app.js"></script>
</body>

</html>