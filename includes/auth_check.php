<?php
/**
 * Authentication Check
 *
 * Include this file at the top of any page that requires the user
 * to be logged in (both normal users and admins).
 * If the user is not logged in, they will be redirected to the login page.
 *
 * Usage: require_once __DIR__ . '/../includes/auth_check.php';
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// If no user session exists, redirect to login page
if (!isset($_SESSION['user_id'])) {
    header('Location: /TWT6223_Project/auth/login.php');
    exit();
}
