<?php
require __DIR__ . '/bootstrap.php';
$user = require_auth();

$filters = [
    'status'   => trim($_GET['status'] ?? ''),
    'org_type' => trim($_GET['org_type'] ?? ''),
    'from'     => trim($_GET['from'] ?? ''),
    'to'       => trim($_GET['to'] ?? ''),
];

$where = [];
$params = [];
if ($filters['status'] !== '') {
    $where[] = 'r.status = ?';
    $params[] = $filters['status'];
}
if ($filters['org_type'] !== '') {
    $where[] = 'r.org_type = ?';
    $params[] = $filters['org_type'];
}
if ($filters['from'] !== '') {
    $where[] = 'r.start_date >= ?';
    $params[] = $filters['from'];
}
if ($filters['to'] !== '') {
    $where[] = 'r.end_date <= ?';
    $params[] = $filters['to'];
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Status breakdown (filtered)
$statusStmt = $db->prepare("SELECT status, COUNT(*) c FROM requests r $whereSql GROUP BY status");
$statusStmt->execute($params);
$byStatus = $statusStmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Requests list (filtered)
$listStmt = $db->prepare(
    "SELECT r.*,
            (SELECT GROUP_CONCAT(CONCAT(a.step, ':', a.decision) SEPARATOR ';') FROM approvals a WHERE a.request_id=r.id) AS approvals_blob
     FROM requests r
     $whereSql
     ORDER BY r.created_at DESC"
);
$listStmt->execute($params);
$rows = $listStmt->fetchAll(PDO::FETCH_ASSOC);
$total = count($rows);

function percentWidth(int $count, int $max): int
{
    if ($max <= 0) return 0;
    return max(6, (int)round(($count / $max) * 100)); // keep small bars visible
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Reports</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        .bar {height: 12px; border-radius: 999px; background: linear-gradient(120deg, var(--accent), #2dd4bf);} 
        .bar-row {display:flex; align-items:center; gap:10px;}
        .bar-label {width:120px; color:var(--muted); font-size:13px;}
    </style>
</head>
<body>
<div class="shell">
    <div class="topbar">
        <div class="pill">Management Reports</div>
        <a class="badge" href="dashboard.php">Back</a>
    </div>

    <div class="card" style="margin-bottom:14px;">
        <form method="get" class="split">
            <div>
                <label>Status</label>
                <select name="status">
                    <option value="">Any</option>
                    <?php foreach (['submitted','sponsor_approved','security_approved','issued','rejected','expired','revoked','closed'] as $st): ?>
                        <option value="<?= htmlspecialchars($st) ?>" <?= $filters['status']===$st ? 'selected' : '' ?>><?= htmlspecialchars($st) ?></option>
                    <?php endforeach; ?>
                </select>

                <label>Type</label>
                <select name="org_type">
                    <option value="">Any</option>
                    <option value="visitor" <?= $filters['org_type']==='visitor' ? 'selected' : '' ?>>Visitor</option>
                    <option value="contractor" <?= $filters['org_type']==='contractor' ? 'selected' : '' ?>>Contractor</option>
                </select>
            </div>
            <div>
                <label>From (start)</label>
                <input type="datetime-local" name="from" value="<?= htmlspecialchars($filters['from']) ?>">

                <label>To (end)</label>
                <input type="datetime-local" name="to" value="<?= htmlspecialchars($filters['to']) ?>">

                <div class="stack" style="margin-top:12px;">
                    <button type="submit">Apply filters</button>
                    <a class="badge" href="reports.php">Reset</a>
                </div>
            </div>
        </form>
    </div>

    <div class="grid" style="margin-bottom:18px;">
        <div class="stat"><h3>Filtered Requests</h3><strong><?= $total ?></strong></div>
        <?php foreach ($byStatus as $status => $c): ?>
            <div class="stat"><h3><?= htmlspecialchars($status) ?></h3><strong><?= (int)$c ?></strong></div>
        <?php endforeach; ?>
    </div>

    <?php if ($byStatus): ?>
    <div class="card" style="margin-bottom:18px;">
        <h3>Status breakdown</h3>
        <?php $max = max($byStatus); ?>
        <div class="stack" style="flex-direction:column; gap:10px; margin-top:10px;">
            <?php foreach ($byStatus as $status => $c): ?>
                <div class="bar-row">
                    <div class="bar-label"><?= htmlspecialchars($status) ?> (<?= (int)$c ?>)</div>
                    <div style="flex:1; background:rgba(255,255,255,0.06); border-radius:999px;">
                        <div class="bar" style="width: <?= percentWidth((int)$c, (int)$max) ?>%;"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="card">
        <div class="header">
            <h2>Filtered requests</h2>
            <div class="stack">
                <span class="badge">Showing <?= $total ?> rows</span>
            </div>
        </div>
        <?php if (!$rows): ?>
            <p class="muted">No data for the selected filters.</p>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Visitor / Contractor</th>
                    <th>Host</th>
                    <th>Window</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td>#<?= (int)$r['id'] ?></td>
                    <td><?= htmlspecialchars($r['requester_name']) ?><br><span class="muted"><?= htmlspecialchars($r['org_type']) ?></span></td>
                    <td><?= htmlspecialchars($r['host_department']) ?></td>
                    <td><?= htmlspecialchars($r['start_date']) ?> → <?= htmlspecialchars($r['end_date']) ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                    <td><a href="request_view.php?id=<?= (int)$r['id'] ?>">Open</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <div class="card" style="margin-top:18px;">
        <h3>Raw export</h3>
        <p class="muted">Use the SQL below to move data into your preferred BI tool (MySQL, PostgreSQL, etc.). Filters are not applied to this snippet.</p>
<pre style="background:rgba(255,255,255,0.04); padding:12px; border-radius:12px; overflow:auto;">
SELECT r.*, a.step, a.decision, a.decided_at
FROM requests r
LEFT JOIN approvals a ON a.request_id = r.id;
</pre>
    </div>
</div>
</body>
</html>
