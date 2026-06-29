<?php
/**
 * Admin Access Check
 *
 * Include this file at the top of every admin-only page.
 * If the visitor is not logged in, they are sent to the login page.
 * If the visitor is logged in but is not an admin, they are sent to the
 * normal user dashboard.
 *
 * Usage: require_once __DIR__ . '/../includes/admin_check.php';
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Not logged in → redirect to login page
if (!isset($_SESSION['user_id'])) {
    header('Location: /TWT6223_Project/auth/login.php');
    exit();
}

// Logged in but not admin → redirect to user dashboard
if ($_SESSION['role'] !== 'admin') {
    header('Location: /TWT6223_Project/index.php');
    exit();
}
