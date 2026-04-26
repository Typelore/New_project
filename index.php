<?php
require __DIR__ . '/bootstrap.php';

// Ensure session is active before setting login state
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'], $_POST['password'])) {
    $email = trim($_POST['email']);
    $stmt = $db->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($_POST['password'], $user['password'] ?? '')) {
        $_SESSION['user'] = $user;
        header('Location: dashboard.php');
        exit;
    }
    $error = 'Invalid email or password.';
}
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Airport Temporary Permit | Login</title>
    <link rel="stylesheet" href="assets/style.css">
</head>

<body>
    <div class="shell">
        <div class="hero">
            <div class="header">
                <div>
                    <div class="pill">University of Hail — Airport Visitor & Contractor Temporary Permit</div>
                    <h1>Secure Permit Desk</h1>
                    <p class="muted">Sign in with your department email and password to continue.</p>
                </div>
            </div>
            <?php if ($error): ?>
                <div class="card" style="border:1px solid rgba(244,63,94,0.4); background:rgba(244,63,94,0.08); color:#fecdd3; margin-bottom:14px;">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>
            <form method="post" class="split">
                <div class="card">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" required placeholder="user@airport.local" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">

                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" required placeholder="••••••••">


                    <button type="submit" style="margin-top:12px;">Sign in</button>
                </div>
                <div class="card">
                    <h3>Accounts</h3>
                    <ul style="line-height:1.6; color:var(--muted); padding-left:18px;">
                        <li>Permit Office Admin — permits@airport.local</li>
                        <li>Security Officer — security@airport.local</li>
                        <li>Sponsor Dept — sponsor@airport.local</li>
                        <li>Gate Officer — gate@airport.local</li>
                        <li>Audit & Compliance — audit@airport.local</li>
                        <li>IT Support — it@airport.local</li>
                        <li>Admin — admin@airport.local</li>
                    </ul>

                </div>
            </form>
        </div>
        <div class="footer">Built with PHP, MySQL, HTML, CSS, and JavaScript — schema in <code>db.sql</code>.</div>
    </div>
</body>

</html>