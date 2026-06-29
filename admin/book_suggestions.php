<?php
/**
 * Admin Book Search Suggestions (JSON endpoint)
 *
 * Returns up to 10 matching suggestions from the books table.
 * Used by admin.js for the autocomplete dropdown on the book
 * management page.
 *
 * Search fields: book title, author, category, ISBN, book type
 *
 * Response format (JSON array):
 *   [{"label": "Book Title — Author", "value": "Book Title", "meta": "Category"}]
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';

// Ensure clean JSON output — no PHP warnings or errors should leak
header('Content-Type: application/json; charset=utf-8');

$query = trim($_GET['q'] ?? '');
if (mb_strlen($query) < 2) {
    echo json_encode([]);
    exit();
}

$like  = '%' . $query . '%';
$limit = 10;

$sql = "SELECT book_id, book_title, author, category, isbn, book_type
        FROM books
        WHERE book_title LIKE ?
           OR author LIKE ?
           OR category LIKE ?
           OR isbn LIKE ?
           OR book_type LIKE ?
        ORDER BY book_title ASC
        LIMIT ?";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode([]);
    exit();
}

// 5 string params ($like ×5) + 1 integer param ($limit) = "sssssi"
$stmt->bind_param("sssssi", $like, $like, $like, $like, $like, $limit);
$stmt->execute();
$result = $stmt->get_result();

$suggestions = [];
while ($row = $result->fetch_assoc()) {
    // Build a human-readable label: "Book Title — Author"
    $label = $row['book_title'] . ' — ' . $row['author'];

    // Use the first available meta info: category, or ISBN, or book type
    $meta = '';
    if (!empty($row['category'])) {
        $meta = $row['category'];
    } elseif (!empty($row['isbn'])) {
        $meta = 'ISBN: ' . $row['isbn'];
    } else {
        $meta = ucfirst($row['book_type']);
    }

    $suggestions[] = [
        'label'      => $label,
        'value'      => $row['book_title'],
        'meta'       => $meta,
        'book_title' => $row['book_title'],
        'author'     => $row['author'],
        'category'   => $row['category'] ?? '',
        'book_type'  => $row['book_type'],
    ];
}
$stmt->close();
$conn->close();

echo json_encode($suggestions);
