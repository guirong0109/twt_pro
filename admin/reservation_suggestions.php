<?php
/**
 * Admin Reservation Search Suggestions (JSON endpoint)
 *
 * Returns up to 8 matching suggestions from the reservations, users, and books
 * tables. Used by admin.js for the autocomplete dropdown on the reservation
 * management page.
 *
 * Search fields: reservation ID, book title, author, username, email, full name
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');

$query = trim($_GET['q'] ?? '');
if (mb_strlen($query) < 2) {
    echo json_encode([]);
    exit();
}

$like   = '%' . $query . '%';
$limit  = 8;

$sql = "SELECT DISTINCT r.reservation_id, b.book_title, b.author, u.username, u.email, u.full_name
        FROM reservations r
        JOIN users u ON r.user_id = u.id
        JOIN books b ON r.book_id = b.book_id
        WHERE r.reservation_id LIKE ?
           OR b.book_title LIKE ?
           OR b.author LIKE ?
           OR u.username LIKE ?
           OR u.email LIKE ?
           OR u.full_name LIKE ?
        ORDER BY r.created_at DESC
        LIMIT ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ssssssi", $like, $like, $like, $like, $like, $like, $limit);
$stmt->execute();
$result = $stmt->get_result();

$suggestions = [];
while ($row = $result->fetch_assoc()) {
    $displayText = '#' . (int)$row['reservation_id'] . ' — '
                   . $row['book_title'] . ' (' . $row['username'] . ')';
    $suggestions[] = [
        'id'          => (int)$row['reservation_id'],
        'text'        => $displayText,
        'book_title'  => $row['book_title'],
        'author'      => $row['author'],
        'username'    => $row['username'],
        'email'       => $row['email'],
        'full_name'   => $row['full_name'],
    ];
}
$stmt->close();
$conn->close();

echo json_encode($suggestions);
