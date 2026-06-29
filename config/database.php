<?php
/**
 * Database Configuration and Connection
 *
 * This file creates a MySQLi connection to the digital_library database.
 * Include this file in any PHP page that needs database access.
 * So, every page that need this code would not have to repeat the same connection code.
 *
 * Usage: require_once __DIR__ . '/../config/database.php';
 */

// Database credentials for XAMPP (default: root with no password)
$dbHost = 'localhost';        // Hostname of the MySQL server
$dbUser = 'root';             // Username for the MySQL server
$dbPass = '';                 // Empty password is default in XAMPP
$dbName = 'digital_library';  // Name of the database to connect to

// Create a new MySQLi connection
$conn = new mysqli($dbHost, $dbUser, $dbPass, $dbName);

// Check if the connection failed
if ($conn->connect_error) {
    // Stop execution and show a clear error message
    die("Database connection failed: " . $conn->connect_error);
}

// Optional: Set charset to UTF-8 for consistent encoding
$conn->set_charset("utf8mb4");
