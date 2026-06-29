<?php
/**
 * Search Suggestions Endpoint
 *
 * Returns JSON suggestions from the books table for the catalogue search box.
 * The selected search type controls which columns are checked.
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';

$keyword = trim($_GET['q'] ?? '');
$searchBy = $_GET['search_by'] ?? 'all';
$limit = 10;

$allowedSearchFields = ['all', 'title', 'author', 'category'];
if (!in_array($searchBy, $allowedSearchFields, true)) {
    $searchBy = 'all';
}

if ($keyword === '') {
    echo json_encode(['suggestions' => []]);
    $conn->close();
    exit();
}

$fieldMap = [
    'title' => ['column' => 'book_title', 'type' => 'Title'],
    'author' => ['column' => 'author', 'type' => 'Author'],
    'category' => ['column' => 'category', 'type' => 'Category'],
];

$suggestions = [];
$seen = [];

function addSuggestions(mysqli $conn, string $column, string $type, string $keyword, int $limit, array &$suggestions, array &$seen): void
{
    $remaining = $limit - count($suggestions);
    if ($remaining <= 0) {
        return;
    }

    // $column is chosen only from the trusted $fieldMap above.
    $sql = "SELECT DISTINCT $column AS suggestion
            FROM books
            WHERE $column IS NOT NULL AND $column <> '' AND $column LIKE ?
            ORDER BY $column ASC
            LIMIT ?";

    $likeKeyword = '%' . $keyword . '%';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $likeKeyword, $remaining);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $value = trim($row['suggestion'] ?? '');
        if ($value === '') {
            continue;
        }

        $key = strtolower($type . '|' . $value);
        if (isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $suggestions[] = [
            'value' => $value,
            'label' => $value,
            'type' => $type,
        ];

        if (count($suggestions) >= $limit) {
            break;
        }
    }

    $stmt->close();
}

if ($searchBy === 'all') {
    foreach ($fieldMap as $field) {
        addSuggestions($conn, $field['column'], $field['type'], $keyword, $limit, $suggestions, $seen);
    }
} else {
    $field = $fieldMap[$searchBy];
    addSuggestions($conn, $field['column'], $field['type'], $keyword, $limit, $suggestions, $seen);
}

$conn->close();
echo json_encode(['suggestions' => $suggestions]);
