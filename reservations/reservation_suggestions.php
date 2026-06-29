<?php
/**
 * User Reservation Search Suggestions (JSON endpoint)
 *
 * Returns up to 8 matching suggestions from the logged-in user's own
 * reservation records. Used by reservations.js for the autocomplete
 * dropdown on the My Reservations page.
 *
 * Search fields: book title, author, reservation status, reservation ID,
 *                reserved date (partial date match)
 */

require_once __DIR__ . '/../includes/auth_check.php';

// Admins should not use this endpoint
if ($_SESSION['role'] === 'admin') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([]);
    exit();
}

require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');

$query = trim($_GET['q'] ?? '');
if (mb_strlen($query) < 2) {
    echo json_encode([]);
    exit();
}

$userId = (int)$_SESSION['user_id'];
$like   = '%' . $query . '%';
$limit  = 8;

$sql = "SELECT DISTINCT r.reservation_id, r.reservation_status, r.reserved_date,
               b.book_title, b.author
        FROM reservations r
        JOIN books b ON r.book_id = b.book_id
        WHERE r.user_id = ?
          AND (
              b.book_title LIKE ?
              OR b.author LIKE ?
              OR r.reservation_status LIKE ?
              OR CAST(r.reservation_id AS CHAR) LIKE ?
              OR DATE_FORMAT(r.reserved_date, '%d %b %Y') LIKE ?
              OR DATE_FORMAT(r.reserved_date, '%Y-%m-%d') LIKE ?
          )
        ORDER BY r.created_at DESC
        LIMIT ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("issssssi", $userId, $like, $like, $like, $like, $like, $like, $limit);
$stmt->execute();
$result = $stmt->get_result();

$suggestions = [];
while ($row = $result->fetch_assoc()) {
    $displayText = htmlspecialchars($row['book_title'])
                   . ' (' . htmlspecialchars($row['author']) . ')'
                   . ' — ' . htmlspecialchars($row['reservation_status']);

    $suggestions[] = [
        'id'          => (int)$row['reservation_id'],
        'text'        => $displayText,
        'book_title'  => $row['book_title'],
        'author'      => $row['author'],
        'status'      => $row['reservation_status'],
        'reserved_date' => $row['reserved_date'],
    ];
}
$stmt->close();
$conn->close();

echo json_encode($suggestions);
