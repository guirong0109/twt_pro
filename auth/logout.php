<?php
/**
 * Logout Handler
 *
 * Destroys the current session and redirects the user to the login page.
 * Works for both normal users and admin users.
 */

// Start the session
session_start();

// Clear all session variables
$_SESSION = array();

// Delete the session cookie if one exists
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Destroy the session on the server
session_destroy();

// Redirect to the login page
header('Location: login.php');
exit();
