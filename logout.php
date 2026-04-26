
<?php
require __DIR__ . '/bootstrap.php';

// Ensure session is started before destroying it
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Destroy session safely
$_SESSION = [];
session_unset();
session_destroy();

// Redirect to login page
header('Location: index.php');
exit;
