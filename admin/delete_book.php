<?php
/**
 * Admin — Delete Book Handler
 *
 * Receives a POST from manage_books.php (via the delete confirmation modal).
 * Before deleting, checks if the book has any active reservations
 * (Pending, Approved, or Claimed).  If yes, deletion is blocked.
 */

require_once __DIR__ . '/../includes/admin_check.php';

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /TWT6223_Project/admin/manage_books.php');
    exit();
}

require_once __DIR__ . '/../config/database.php';

$bookId = isset($_POST['book_id']) ? (int)$_POST['book_id'] : 0;

if ($bookId <= 0) {
    $_SESSION['flash_error'] = 'Invalid book ID.';
    header('Location: /TWT6223_Project/admin/manage_books.php');
    exit();
}

// --- Verify the book exists ---
$fetchStmt = $conn->prepare("SELECT book_id, book_title FROM books WHERE book_id = ?");
$fetchStmt->bind_param("i", $bookId);
$fetchStmt->execute();
$book = $fetchStmt->get_result()->fetch_assoc();
$fetchStmt->close();

if (!$book) {
    $_SESSION['flash_error'] = 'Book not found.';
    header('Location: /TWT6223_Project/admin/manage_books.php');
    exit();
}

// --- Block deletion if the book has active (ongoing) reservations ---
$checkStmt = $conn->prepare(
    "SELECT COUNT(*) AS cnt FROM reservations
     WHERE book_id = ? AND reservation_status IN ('Pending','Approved','Claimed')"
);
$checkStmt->bind_param("i", $bookId);
$checkStmt->execute();
$activeCount = $checkStmt->get_result()->fetch_assoc()['cnt'];
$checkStmt->close();

if ($activeCount > 0) {
    $_SESSION['flash_error'] =
        'Cannot delete "' . $book['book_title'] . '" — it has ' . $activeCount .
        ' active reservation(s). Please resolve them before deleting.';
    $conn->close();
    header('Location: /TWT6223_Project/admin/manage_books.php');
    exit();
}

// --- Safe to delete ---
$deleteStmt = $conn->prepare("DELETE FROM books WHERE book_id = ?");
$deleteStmt->bind_param("i", $bookId);

if ($deleteStmt->execute()) {
    $_SESSION['flash_success'] = 'Book "' . $book['book_title'] . '" has been deleted.';
} else {
    $_SESSION['flash_error'] = 'Failed to delete the book. Please try again.';
}

$deleteStmt->close();
$conn->close();

header('Location: /TWT6223_Project/admin/manage_books.php');
exit();
