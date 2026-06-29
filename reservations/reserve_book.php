<?php
/**
 * Reserve Book Handler
 *
 * Receives a POST request from book_details.php and inserts a new
 * reservation record with status = 'Pending'.
 *
 * Rules:
 *  - User must be logged in.
 *  - Book must exist and have available physical copies.
 *  - User must not already have an active (Pending/Approved/Claimed)
 *    reservation for the same book.
 *  - Available copies are NOT reduced here — that only happens when
 *    the admin approves the reservation.
 */

// Require login before anything else
require_once __DIR__ . '/../includes/auth_check.php';

// Admins should manage reservations from the admin panel, not this page
if ($_SESSION['role'] === 'admin') {
    header('Location: /TWT6223_Project/admin/manage_reservations.php');
    exit();
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /TWT6223_Project/books/book_list.php');
    exit();
}

require_once __DIR__ . '/../config/database.php';

// --- Get and validate book_id from the POST data ---
$bookId = isset($_POST['book_id']) ? (int)$_POST['book_id'] : 0;

if ($bookId <= 0) {
    $_SESSION['flash_error'] = 'Invalid book. Please try again.';
    header('Location: /TWT6223_Project/books/book_list.php');
    exit();
}

// --- Check the book exists and can be reserved physically ---
$stmt = $conn->prepare(
    "SELECT book_id, book_title, book_type, available_copies FROM books WHERE book_id = ?"
);
$stmt->bind_param("i", $bookId);
$stmt->execute();
$book = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$book) {
    $_SESSION['flash_error'] = 'Book not found.';
    header('Location: /TWT6223_Project/books/book_list.php');
    exit();
}

// Book must be physical or both (digital-only books cannot be reserved)
if (!in_array($book['book_type'], ['physical', 'both'], true)) {
    $_SESSION['flash_error'] = 'This book is only available online and cannot be reserved.';
    header('Location: /TWT6223_Project/books/book_details.php?id=' . $bookId);
    exit();
}

// There must be at least one available copy
if ($book['available_copies'] <= 0) {
    $_SESSION['flash_error'] = 'Sorry, there are no available copies of this book at the moment.';
    header('Location: /TWT6223_Project/books/book_details.php?id=' . $bookId);
    exit();
}

// --- Check if the user already has an active reservation for this book ---
$userId = (int)$_SESSION['user_id'];

$checkStmt = $conn->prepare(
    "SELECT reservation_id FROM reservations
     WHERE user_id = ? AND book_id = ?
     AND reservation_status IN ('Pending','Approved','Claimed')"
);
$checkStmt->bind_param("ii", $userId, $bookId);
$checkStmt->execute();
$checkStmt->store_result();
$alreadyExists = ($checkStmt->num_rows > 0);
$checkStmt->close();

if ($alreadyExists) {
    $_SESSION['flash_error'] = 'You already have an active reservation for this book.';
    header('Location: /TWT6223_Project/reservations/my_reservations.php');
    exit();
}

// --- Enforce the 3-reservation limit (Pending + Approved + Claimed combined) ---
$limitStmt = $conn->prepare(
    "SELECT COUNT(*) AS cnt FROM reservations
     WHERE user_id = ? AND reservation_status IN ('Pending','Approved','Claimed')"
);
$limitStmt->bind_param("i", $userId);
$limitStmt->execute();
$totalActive = $limitStmt->get_result()->fetch_assoc()['cnt'];
$limitStmt->close();

if ($totalActive >= 3) {
    $_SESSION['flash_error'] = 'You have reached the maximum of 3 active reservations (Pending / Approved / Claimed). Please return a book before making a new reservation.';
    header('Location: /TWT6223_Project/books/book_details.php?id=' . $bookId);
    exit();
}

// --- Insert the new reservation with status = 'Pending' ---
$insertStmt = $conn->prepare(
    "INSERT INTO reservations (user_id, book_id, reservation_status)
     VALUES (?, ?, 'Pending')"
);
$insertStmt->bind_param("ii", $userId, $bookId);

if ($insertStmt->execute()) {
    $_SESSION['flash_success'] = 'Reservation submitted! Your request for "' . $book['book_title'] . '" is now Pending. Please wait for librarian approval.';
    $insertStmt->close();
    $conn->close();
    header('Location: /TWT6223_Project/reservations/my_reservations.php');
    exit();
} else {
    // Database error during insert
    $_SESSION['flash_error'] = 'Something went wrong. Please try again later.';
    $insertStmt->close();
    $conn->close();
    header('Location: /TWT6223_Project/books/book_details.php?id=' . $bookId);
    exit();
}
