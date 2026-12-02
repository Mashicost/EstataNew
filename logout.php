<?php
session_start();

// Clear all session data, then destroy the session itself
$_SESSION = [];

// Remove the session cookie client-side too, if one is set
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

session_destroy();

header("Location: loginpage.php");
exit();
?>