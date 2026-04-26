<?php
require __DIR__ . '/bootstrap.php';
$user = require_auth();

$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare('SELECT * FROM requests WHERE id = ?');
$stmt->execute([$id]);
$req = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$req) {
    http_response_code(404);
    echo 'Request not found';
    exit;
}

// auto‑expire
if ($req['status'] === 'issued' && strtotime($req['end_date'] ?? '') < time()) {
    $db->prepare("UPDATE requests SET status='expired' WHERE id=?")->execute([$id]);
    $req['status'] = 'expired';
    add_audit($db, $id, $user['id'] ?? null, 'auto_expired');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'set_decision') {
        $step = $_POST['step'] ?? '';
        $decision = $_POST['decision'] ?? '';
        $comment = $_POST['comment'] ?? '';

        $allowedSteps = ['sponsor', 'security', 'permit_office'];
        if (!in_array($step, $allowedSteps, true)) {
            http_response_code(400);
            exit('Invalid step');
        }
        if (!in_array($decision, ['approved', 'pending', 'rejected'], true)) {
            http_response_code(400);
            exit('Invalid decision');
        }
        if (!($user['role'] === $step || $user['role'] === 'admin')) {
            http_response_code(403);
            exit('Access denied');
        }

        $decidedAt = $decision === 'pending' ? null : 'CURRENT_TIMESTAMP';
        $userId    = $decision === 'pending' ? null : $user['id'];

        $db->prepare('UPDATE approvals SET decision=?, comment=?, decided_at=' . ($decidedAt ?: 'NULL') . ', user_id=? WHERE request_id=? AND step=?')
            ->execute([$decision, $comment, $userId, $id, $step]);

        if ($decision === 'rejected') {
            $db->prepare("UPDATE requests SET status='rejected' WHERE id=?")->execute([$id]);
        } elseif ($decision === 'approved') {
            if ($step === 'sponsor')        $db->prepare("UPDATE requests SET status='sponsor_approved' WHERE id=?")->execute([$id]);
            elseif ($step === 'security')       $db->prepare("UPDATE requests SET status='security_approved' WHERE id=?")->execute([$id]);
            elseif ($step === 'permit_office') {
                $code = $req['permit_code'] ?: ('P' . $id . '-' . substr(bin2hex(random_bytes(3)), 0, 6));
                $db->prepare("UPDATE requests SET status='issued', permit_code=? WHERE id=?")->execute([$code, $id]);
                add_audit($db, $id, $user['id'] ?? null, 'issued', ['permit_code' => $code]);
            }
        } elseif ($decision === 'pending') {
            if ($step === 'sponsor')        $db->prepare("UPDATE requests SET status='submitted' WHERE id=?")->execute([$id]);
            elseif ($step === 'security')       $db->prepare("UPDATE requests SET status='sponsor_approved' WHERE id=?")->execute([$id]);
            elseif ($step === 'permit_office')  $db->prepare("UPDATE requests SET status='security_approved' WHERE id=?")->execute([$id]);
        }
        add_audit($db, $id, $user['id'] ?? null, $decision . '_' . $step, ['comment' => $comment]);
        header('Location: request_view.php?id=' . $id);
        exit;
    }

    if ($action === 'revoke' && in_array($user['role'], ['permit_office', 'security', 'admin'], true)) {
        $reason = trim($_POST['comment'] ?? '');
        $db->prepare("UPDATE requests SET status='revoked' WHERE id=?")->execute([$id]);
        add_audit($db, $id, $user['id'] ?? null, 'revoked', ['reason' => $reason]);
        header('Location: request_view.php?id=' . $id);
        exit;
    }

    if ($action === 'close' && in_array($user['role'], ['audit', 'admin', 'permit_office'], true)) {
        $db->prepare("UPDATE requests SET status='closed' WHERE id=?")->execute([$id]);
        add_audit($db, $id, $user['id'] ?? null, 'closed');
        header('Location: request_view.php?id=' . $id);
        exit;
    }

    if ($action === 'log_gate' && $user['role'] === 'gate') {
        if ($req['status'] !== 'issued' || !$req['permit_code']) {
            header('Location: request_view.php?id=' . $id);
            exit;
        }
        $db->prepare('INSERT INTO gate_logs(request_id, permit_code, gate, direction, officer_name, notes) VALUES (?,?,?,?,?,?)')
            ->execute([$id, $req['permit_code'], $_POST['gate'] ?? 'Gate A', $_POST['direction'] ?? 'entry', $user['name'], $_POST['notes'] ?? '']);
        add_audit($db, $id, $user['id'] ?? null, 'gate_' . ($_POST['direction'] ?? ''), ['gate' => $_POST['gate'] ?? '']);
        header('Location: request_view.php?id=' . $id);
        exit;
    }
}

$apprStmt = $db->prepare('SELECT * FROM approvals WHERE request_id=? ORDER BY CASE step WHEN "sponsor" THEN 1 WHEN "security" THEN 2 ELSE 3 END');
$apprStmt->execute([$id]);
$approvals = $apprStmt->fetchAll(PDO::FETCH_ASSOC);

$gateLogs = $db->prepare('SELECT * FROM gate_logs WHERE request_id=? ORDER BY created_at DESC');
$gateLogs->execute([$id]);
$gateLogs = $gateLogs->fetchAll(PDO::FETCH_ASSOC);

$audit = $db->prepare('SELECT * FROM audit_logs WHERE request_id=? ORDER BY created_at DESC');
$audit->execute([$id]);
$audit = $audit->fetchAll(PDO::FETCH_ASSOC);

$attachments = json_decode($req['attachments'] ?: '[]', true) ?: [];
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Request #<?= e($id) ?></title>
    <link rel="stylesheet" href="assets/style.css">
</head>

<body>
    <div class="shell">
        <div class="topbar">
            <div>
                <div class="pill">Request #<?= e($id) ?> — <?= e($req['requester_name']) ?></div>
                <div class="breadcrumb">Status: <?= status_badge($req['status']) ?></div>
            </div>
            <div class="stack">
                <a class="badge" href="dashboard.php">Back</a>
                <a class="badge" href="request_new.php">New Request</a>
                <a class="badge" href="gate.php">Gate</a>
            </div>
        </div>

        <div class="grid">
            <div class="card">
                <h3>Request details</h3>
                <p><strong>Visitor/Contractor:</strong> <?= e($req['requester_name']) ?> (<?= e($req['org_type'] ?? '') ?>)</p>
                <p><strong>ID / Passport:</strong> <?= e($req['requester_id'] ?? '') ?></p>
                <p><strong>Host department:</strong> <?= e($req['host_department'] ?? '') ?></p>
                <p><strong>Host contact:</strong> <?= e($req['host_contact'] ?? '') ?></p>
                <p><strong>Window:</strong> <?= e($req['start_date']) ?> → <?= e($req['end_date']) ?></p>
                <p><strong>Reason:</strong> <?= nl2br(e($req['reason'])) ?></p>
                <p><strong>Vehicle:</strong> <?= e($req['vehicle'] ?? '') ?></p>
                <?php if ($attachments): ?>
                    <p><strong>Attachments:</strong></p>
                    <ul>
                        <?php foreach ($attachments as $f): ?>
                            <li><a href="uploads/<?= urlencode($f) ?>" target="_blank"><?= e($f) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="card">
                <h3>Approvals</h3>
                <table>
                    <thead>
                        <tr>
                            <th>Step</th>
                            <th>Decision</th>
                            <th>Comment</th>
                            <th>When</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($approvals as $a): ?>
                            <tr>
                                <td><?= e($a['step']) ?></td>
                                <td><?= status_badge($a['decision']) ?></td>
                                <td><?= e($a['comment'] ?? '') ?></td>
                                <td><?= e($a['decided_at'] ?? '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php foreach ($approvals as $a): ?>
                    <?php if ($user['role'] === $a['step'] || $user['role'] === 'admin'): ?>
                        <form method="post" style="margin-top:10px; border-top:1px solid rgba(255,255,255,0.06); padding-top:10px;">
                            <input type="hidden" name="step" value="<?= e($a['step']) ?>">
                            <label>Update <?= e($a['step']) ?> decision</label>
                            <select name="decision">
                                <option value="approved">Approve</option>
                                <option value="pending">Mark Pending</option>
                                <option value="rejected">Reject</option>
                            </select>
                            <label>Comment</label>
                            <textarea name="comment" placeholder="Reason / conditions"></textarea>
                            <div class="stack" style="margin-top:8px;">
                                <button name="action" value="set_decision">Save</button>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if (!empty($req['permit_code']) || true): ?>
            <div class="card">
                <div class="header">
                    <h3>Permit</h3>
                    <div class="stack">
                        <span class="badge">Code: <?= e($req['permit_code']) ?></span>
                        <span class="badge">Valid <?= e($req['start_date']) ?> → <?= e($req['end_date']) ?></span>
                    </div>
                </div>
                <div class="stack" style="align-items:center; gap:20px;">
                    <?php
                    if (empty($req['permit_code'])) {
                        $code = 'TEMP-' . $id;

                        $db->prepare("UPDATE requests SET permit_code=? WHERE id=?")
                            ->execute([$code, $id]);

                        $req['permit_code'] = $code;
                    } else {
                        $code = $req['permit_code'];
                    }

                    echo qr_img("http://localhost:8888/New%20project/gate.php?code=" . $code);
                    ?>
                    <div>
                        <p><strong>Holder:</strong> <?= e($req['requester_name']) ?></p>
                        <p class="muted">Show this QR at the gate. Status: <?= status_badge($req['status']) ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($user['role'] === 'gate' && $req['status'] === 'issued'): ?>
            <div class="card">
                <h3>Gate logging</h3>
                <form method="post" class="split">
                    <div>
                        <label>Gate</label>
                        <input name="gate" placeholder="Gate A / South Gate" value="Gate A">
                    </div>
                    <div>
                        <label>Direction</label>
                        <select name="direction">
                            <option value="entry">Entry</option>
                            <option value="exit">Exit</option>
                        </select>
                    </div>
                    <div style="grid-column: 1 / -1;">
                        <label>Notes</label>
                        <textarea name="notes" placeholder="Plate verified, badge checked, etc."></textarea>
                        <button name="action" value="log_gate" style="margin-top:10px;">Log gate event</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="grid">
            <div class="card">
                <h3>Gate history</h3>
                <?php if (!$gateLogs): ?>
                    <p class="muted">No scans yet.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>When</th>
                                <th>Gate</th>
                                <th>Dir</th>
                                <th>Officer</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($gateLogs as $g): ?>
                                <tr>
                                    <td><?= e($g['created_at']) ?></td>
                                    <td><?= e($g['gate']) ?></td>
                                    <td><?= e($g['direction']) ?></td>
                                    <td><?= e($g['officer_name']) ?></td>
                                    <td><?= e($g['notes']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
            <div class="card">
                <h3>Audit trail</h3>
                <table>
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>Action</th>
                            <th>Meta</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($audit as $a): ?>
                            <tr>
                                <td><?= e($a['created_at']) ?></td>
                                <td><?= e($a['action']) ?></td>
                                <td><span class="muted"><?= e($a['meta'] ?? '') ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <script src="assets/app.js"></script>
</body>

</html>