<?php
session_start();
require_once 'config/jwt_helper.php';

// Clear session
session_unset();
session_destroy();

// Clear auth cookie
if (isset($_COOKIE['auth_token'])) {
    setcookie('auth_token', '', time() - 3600, "/", "", false, true);
    unset($_COOKIE['auth_token']);
}
header('Location: index.php');
exit();
?>
