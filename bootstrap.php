<?php
// Shared bootstrap: MySQL (MAMP/PhpMyAdmin) connection, auto-migration, and common helpers.

date_default_timezone_set('Asia/Riyadh');

$cfg = [
    'host'    => getenv('DB_HOST') ?: '127.0.0.1',
    'port'    => getenv('DB_PORT') ?: '8889', // MAMP default MySQL port
    'name'    => getenv('DB_NAME') ?: 'airport_permits',
    'user'    => getenv('DB_USER') ?: 'root',
    'pass'    => getenv('DB_PASS') ?: 'root',
    'charset' => 'utf8mb4',
];

$baseDsn = sprintf('mysql:host=%s;port=%s;charset=%s', $cfg['host'], $cfg['port'], $cfg['charset']);
$db = new PDO($baseDsn, $cfg['user'], $cfg['pass'], [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Ensure DB exists then switch to it
$db->exec("CREATE DATABASE IF NOT EXISTS `{$cfg['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$db->exec("USE `{$cfg['name']}`");
$db->exec("SET time_zone = '+03:00'");

function migrate(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL,
        email VARCHAR(160) UNIQUE,
        role VARCHAR(50) NOT NULL,
        password VARCHAR(255) DEFAULT "",
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB');

    $db->exec('CREATE TABLE IF NOT EXISTS requests (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        requester_name VARCHAR(160) NOT NULL,
        requester_id VARCHAR(120),
        org_type VARCHAR(40),
        host_department VARCHAR(160),
        host_contact VARCHAR(160),
        start_date DATETIME,
        end_date DATETIME,
        reason TEXT,
        vehicle VARCHAR(160),
        attachments TEXT,
        status VARCHAR(40) DEFAULT "submitted",
        permit_code VARCHAR(80),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_status (status),
        INDEX idx_permit_code (permit_code)
    ) ENGINE=InnoDB');

    $db->exec('CREATE TABLE IF NOT EXISTS approvals (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        request_id INT UNSIGNED NOT NULL,
        step VARCHAR(40) NOT NULL,
        decision VARCHAR(20) DEFAULT "pending",
        comment TEXT,
        decided_at DATETIME,
        user_id INT UNSIGNED,
        CONSTRAINT fk_approvals_request FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
        INDEX idx_request_step (request_id, step)
    ) ENGINE=InnoDB');

    $db->exec('CREATE TABLE IF NOT EXISTS gate_logs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        request_id INT UNSIGNED,
        permit_code VARCHAR(80),
        gate VARCHAR(80),
        direction VARCHAR(20),
        officer_name VARCHAR(160),
        notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_gate_request FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE SET NULL,
        INDEX idx_gate_request (request_id),
        INDEX idx_gate_permit (permit_code)
    ) ENGINE=InnoDB');

    $db->exec('CREATE TABLE IF NOT EXISTS audit_logs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        request_id INT UNSIGNED,
        user_id INT UNSIGNED,
        action VARCHAR(120) NOT NULL,
        meta JSON NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_audit_request (request_id)
    ) ENGINE=InnoDB');

    seedUsers($db);
    ensurePasswords($db);
}

function seedUsers(PDO $db): void
{
    $count = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($count > 0) {
        return;
    }
    $defaultPass = password_hash('Pass@123', PASSWORD_DEFAULT);
    $users = [
        ['Permit Office Admin', 'permits@airport.local', 'permit_office', $defaultPass],
        ['Security Officer', 'security@airport.local', 'security', $defaultPass],
        ['Sponsor Dept', 'sponsor@airport.local', 'sponsor', $defaultPass],
        ['Gate Officer', 'gate@airport.local', 'gate', $defaultPass],
        ['Audit & Compliance', 'audit@airport.local', 'audit', $defaultPass],
        ['IT Support', 'it@airport.local', 'it', $defaultPass],
        ['Admin', 'admin@airport.local', 'admin', $defaultPass],
    ];
    $stmt = $db->prepare('INSERT INTO users(name,email,role,password) VALUES (?,?,?,?)');
    foreach ($users as $u) {
        $stmt->execute($u);
    }
}

function ensurePasswords(PDO $db): void
{
    $defaultPass = password_hash('Pass@123', PASSWORD_DEFAULT);
    $stmt = $db->prepare('UPDATE users SET password=? WHERE password IS NULL OR password=""');
    $stmt->execute([$defaultPass]);
}

function current_user(): ?array
{
    if (!session_id()) {
        session_start();
    }
    return $_SESSION['user'] ?? null;
}

function require_auth(array $roles = []): array
{
    $user = current_user();
    if (!$user) {
        header('Location: /index.php');
        exit;
    }
    if ($roles && !in_array($user['role'], $roles, true)) {
        http_response_code(403);
        echo 'Access denied for role ' . htmlspecialchars($user['role']);
        exit;
    }
    return $user;
}

function add_audit(PDO $db, int $requestId, ?int $userId, string $action, array $meta = []): void
{
    $stmt = $db->prepare('INSERT INTO audit_logs(request_id,user_id,action,meta) VALUES (?,?,?,?)');
    $stmt->execute([$requestId, $userId, $action, $meta ? json_encode($meta) : null]);
}

function status_badge(string $status): string
{
    $map = [
        'draft'             => 'badge',
        'submitted'         => 'badge info',
        'sponsor_approved'  => 'badge blue',
        'security_approved' => 'badge teal',
        'approved'          => 'badge teal',
        'issued'            => 'badge green',
        'rejected'          => 'badge red',
        'expired'           => 'badge gray',
        'revoked'           => 'badge red',
        'closed'            => 'badge',
    ];
    $cls = $map[$status] ?? 'badge';
    return '<span class="' . $cls . '">' . htmlspecialchars(str_replace('_', ' ', $status)) . '</span>';
}


function e($value)
{
    return htmlspecialchars($value ?? '');
} // Generate QR image (no library needed)
function qr_img(string $data): string
{

    $encoded = urlencode($data);
    $url = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data={$encoded}";
    return '<img src="' . $url . '" alt="QR Code">';
}
migrate($db);
