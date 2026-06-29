<?php
/**
 * Search Books Redirect Handler
 *
 * Browse and Search are now combined in book_list.php.
 * This file remains so existing links to search_book.php keep working.
 */

$keyword = trim($_GET['keyword'] ?? '');
$searchBy = $_GET['search_by'] ?? 'all';

$allowedSearchFields = ['all', 'title', 'author', 'category'];
if (!in_array($searchBy, $allowedSearchFields, true)) {
    $searchBy = 'all';
}

$params = [];
if ($keyword !== '') {
    $params['keyword'] = $keyword;
}
if ($searchBy !== 'all') {
    $params['search_by'] = $searchBy;
}

$target = '/TWT6223_Project/books/book_list.php';
if (!empty($params)) {
    $target .= '?' . http_build_query($params);
}
$target .= '#catalogueSearch';

header('Location: ' . $target);
exit();
