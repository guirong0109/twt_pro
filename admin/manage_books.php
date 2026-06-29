<?php
/**
 * Admin — Manage Books (Enhanced)
 *
 * Lists all books with:
 *   - Search bar with autocomplete suggestions
 *   - Filters: book type, category, availability, copy status
 *   - Sortable table headers with directional indicators
 *   - Pagination (10 records per page)
 *   - Add, Edit, Delete actions with confirmation modals
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';

/**
 * Safely bind dynamic parameters to a prepared statement.
 */
function dynamicBindParams(mysqli_stmt $stmt, string $types, array $params): void
{
    if (empty($params)) {
        return;
    }

    $bindArgs = [$types];
    foreach ($params as $key => $value) {
        $bindArgs[] = &$params[$key];
    }

    @call_user_func_array([$stmt, 'bind_param'], $bindArgs);
}

// ============================================================
// --- Parse and validate GET parameters ---
// ============================================================
$search             = trim($_GET['search']       ?? '');
$typeFilter         = $_GET['type']              ?? 'all';
$categoryFilter     = $_GET['category']          ?? 'all';
$availabilityFilter = $_GET['availability']      ?? 'all';
$copyStatusFilter   = $_GET['copy_status']       ?? 'all';
$sort               = $_GET['sort']              ?? 'title';
$order              = $_GET['order']             ?? 'asc';
$page               = max(1, (int)($_GET['page'] ?? 1));
$perPage            = 10;

// Allowed values
$allowedTypes   = ['all', 'physical', 'digital', 'both'];
$allowedAvail   = ['all', 'has_physical_available', 'no_physical_available', 'has_online', 'no_online'];
$allowedCopy    = ['all', 'available_gt_0', 'available_eq_0', 'total_eq_0'];
$allowedSort    = ['title', 'author', 'category', 'available', 'total', 'newest'];
$allowedOrder   = ['asc', 'desc'];

if (!in_array($typeFilter, $allowedTypes, true))           { $typeFilter = 'all'; }
if (!in_array($availabilityFilter, $allowedAvail, true))   { $availabilityFilter = 'all'; }
if (!in_array($copyStatusFilter, $allowedCopy, true))      { $copyStatusFilter = 'all'; }
if (!in_array($sort, $allowedSort, true))                  { $sort = 'title'; }
if (!in_array($order, $allowedOrder, true))                { $order = 'asc'; }

// ============================================================
// --- Load distinct categories for the filter dropdown ---
// ============================================================
$categories = [];
$catResult = $conn->query(
    "SELECT DISTINCT category FROM books
     WHERE category IS NOT NULL AND category != ''
     ORDER BY category ASC"
);
if ($catResult) {
    while ($catRow = $catResult->fetch_assoc()) {
        $categories[] = $catRow['category'];
    }
}

// Validate the selected category actually exists
if ($categoryFilter !== 'all' && !in_array($categoryFilter, $categories, true)) {
    $categoryFilter = 'all';
}

// ============================================================
// --- Build WHERE clause ---
// ============================================================
$whereClauses = [];
$params       = [];
$types        = '';

// Search: title, author, category, ISBN, book type
if ($search !== '') {
    $likeSearch = '%' . $search . '%';
    $whereClauses[] = "(b.book_title LIKE ? OR b.author LIKE ? OR b.category LIKE ?
                        OR b.isbn LIKE ? OR b.book_type LIKE ?)";
    $params[] = $likeSearch;
    $params[] = $likeSearch;
    $params[] = $likeSearch;
    $params[] = $likeSearch;
    $params[] = $likeSearch;
    $types   .= 'sssss';
}

// Book type filter
if ($typeFilter !== 'all') {
    $whereClauses[] = "b.book_type = ?";
    $params[]       = $typeFilter;
    $types         .= 's';
}

// Category filter
if ($categoryFilter !== 'all') {
    $whereClauses[] = "b.category = ?";
    $params[]       = $categoryFilter;
    $types         .= 's';
}

// Availability filter
if ($availabilityFilter === 'has_physical_available') {
    $whereClauses[] = "b.available_copies > 0";
} elseif ($availabilityFilter === 'no_physical_available') {
    $whereClauses[] = "(b.available_copies = 0 AND b.total_copies > 0)";
} elseif ($availabilityFilter === 'has_online') {
    $whereClauses[] = "(b.online_book_url IS NOT NULL AND b.online_book_url != '')";
} elseif ($availabilityFilter === 'no_online') {
    $whereClauses[] = "(b.online_book_url IS NULL OR b.online_book_url = '')";
}

// Copy status filter
if ($copyStatusFilter === 'available_gt_0') {
    $whereClauses[] = "b.available_copies > 0";
} elseif ($copyStatusFilter === 'available_eq_0') {
    $whereClauses[] = "b.available_copies = 0";
} elseif ($copyStatusFilter === 'total_eq_0') {
    $whereClauses[] = "b.total_copies = 0";
}

$whereSQL = '';
if (!empty($whereClauses)) {
    $whereSQL = 'WHERE ' . implode(' AND ', $whereClauses);
}

// ============================================================
// --- Count total matching records ---
// ============================================================
$countSql  = "SELECT COUNT(*) AS cnt FROM books b $whereSQL";
$countStmt = $conn->prepare($countSql);
if (!empty($params)) {
    dynamicBindParams($countStmt, $types, $params);
}
$countStmt->execute();
$totalRecords = (int)$countStmt->get_result()->fetch_assoc()['cnt'];
$countStmt->close();

$totalPages = max(1, (int)ceil($totalRecords / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// ============================================================
// --- Build ORDER BY clause ---
// ============================================================
$orderDir = ($order === 'asc') ? 'ASC' : 'DESC';

switch ($sort) {
    case 'title':
        $orderSQL = "ORDER BY b.book_title $orderDir";
        break;
    case 'author':
        $orderSQL = "ORDER BY b.author $orderDir, b.book_title ASC";
        break;
    case 'category':
        $orderSQL = "ORDER BY b.category $orderDir, b.book_title ASC";
        break;
    case 'available':
        $orderSQL = "ORDER BY b.available_copies $orderDir, b.book_title ASC";
        break;
    case 'total':
        $orderSQL = "ORDER BY b.total_copies $orderDir, b.book_title ASC";
        break;
    case 'newest':
        $orderSQL = "ORDER BY b.created_at $orderDir, b.book_title ASC";
        break;
    default:
        $orderSQL = "ORDER BY b.book_title ASC";
}

// ============================================================
// --- Fetch books for the current page ---
// ============================================================
$dataSql = "SELECT b.book_id, b.book_title, b.author, b.category, b.book_type,
                   b.total_copies, b.available_copies, b.cover_image,
                   b.online_book_url, b.isbn, b.created_at
            FROM books b
            $whereSQL
            $orderSQL
            LIMIT $perPage OFFSET $offset";

$dataStmt = $conn->prepare($dataSql);
if (!empty($params)) {
    dynamicBindParams($dataStmt, $types, $params);
}
$dataStmt->execute();
$result = $dataStmt->get_result();

$books = [];
while ($row = $result->fetch_assoc()) {
    $books[] = $row;
}
$dataStmt->close();
$conn->close();

// ============================================================
// --- Helper: Build query string for filter/sort/pagination links ---
// ============================================================
function bookBuildQuery(array $overrides = []): string
{
    global $search, $typeFilter, $categoryFilter, $availabilityFilter,
           $copyStatusFilter, $sort, $order, $page;

    $p = [
        'search'       => $overrides['search']       ?? $search,
        'type'         => $overrides['type']         ?? $typeFilter,
        'category'     => $overrides['category']     ?? $categoryFilter,
        'availability' => $overrides['availability'] ?? $availabilityFilter,
        'copy_status'  => $overrides['copy_status']  ?? $copyStatusFilter,
        'sort'         => $overrides['sort']         ?? $sort,
        'order'        => $overrides['order']        ?? $order,
        'page'         => $overrides['page']         ?? (isset($overrides['noPage']) ? null : $page),
    ];

    // Strip defaults to keep URLs clean
    if ($p['search'] === '')        unset($p['search']);
    if ($p['type'] === 'all')       unset($p['type']);
    if ($p['category'] === 'all')   unset($p['category']);
    if ($p['availability'] === 'all') unset($p['availability']);
    if ($p['copy_status'] === 'all')  unset($p['copy_status']);
    if ($p['sort'] === 'title')     unset($p['sort']);
    if ($p['order'] === 'asc')      unset($p['order']);
    if (!isset($p['page']) || $p['page'] <= 1) unset($p['page']);
    unset($p['noPage']);

    return !empty($p) ? '?' . http_build_query($p) : '';
}

// ============================================================
// --- Helper: Sort arrow indicator ---
// ============================================================
function bookSortArrow(string $col): string
{
    global $sort, $order;
    if ($sort !== $col) {
        return '&#8693;';   // ↕ neutral
    }
    return $order === 'asc' ? '&#9650;' : '&#9660;';   // ▲ / ▼
}

// ============================================================
// Render page
// ============================================================
$pageTitle = 'Manage Books';
$extraCss  = ['admin'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="admin-page-header">
    <div>
        <h1>&#128196; Manage Books</h1>
        <p style="color:var(--text-muted); font-size:0.9rem; margin-top:4px;">
            <?php echo $totalRecords; ?> book<?php echo $totalRecords !== 1 ? 's' : ''; ?> found
            <?php if ($search !== ''): ?>
                for &ldquo;<?php echo htmlspecialchars($search); ?>&rdquo;
            <?php endif; ?>
            <?php if ($typeFilter !== 'all' || $categoryFilter !== 'all' || $availabilityFilter !== 'all' || $copyStatusFilter !== 'all'): ?>
                &mdash; filtered
            <?php endif; ?>
        </p>
    </div>
    <a href="/TWT6223_Project/admin/add_book.php" class="btn btn-primary">
        + Add New Book
    </a>
</div>

<!-- ============================================================
     Filter Panel: Search + Type + Category + Availability + Copy Status + Sort + Order
     ============================================================ -->
<div class="filter-panel">
    <form method="GET" action="manage_books.php" class="filter-panel-form">
        <!-- Row 1: Search + Type + Category + Apply/Reset -->
        <div class="filter-row" style="margin-bottom:10px;">
            <div class="search-input-wrap filter-search" style="flex:1; min-width:220px;">
                <input
                    type="text"
                    name="search"
                    id="bookSearchInput"
                    class="form-input"
                    placeholder="Search by book title, author, category, ISBN, or type..."
                    value="<?php echo htmlspecialchars($search); ?>"
                    autocomplete="off"
                >
                <div class="suggestion-list" id="bookSuggestions"></div>
            </div>

            <select name="type" class="form-select filter-select">
                <option value="all"      <?php echo $typeFilter === 'all'      ? 'selected' : ''; ?>>All Types</option>
                <option value="physical" <?php echo $typeFilter === 'physical' ? 'selected' : ''; ?>>Physical Only</option>
                <option value="digital"  <?php echo $typeFilter === 'digital'  ? 'selected' : ''; ?>>Digital Only</option>
                <option value="both"     <?php echo $typeFilter === 'both'     ? 'selected' : ''; ?>>Physical + Digital</option>
            </select>

            <select name="category" class="form-select filter-select">
                <option value="all" <?php echo $categoryFilter === 'all' ? 'selected' : ''; ?>>All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo htmlspecialchars($cat); ?>"
                        <?php echo $categoryFilter === $cat ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($cat); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                <a href="manage_books.php" class="btn btn-secondary btn-sm">Reset</a>
            </div>
        </div>

        <!-- Row 2: Availability + Copy Status + Sort + Order -->
        <div class="filter-row">
            <select name="availability" class="form-select filter-select">
                <option value="all"                    <?php echo $availabilityFilter === 'all'                    ? 'selected' : ''; ?>>All Availability</option>
                <option value="has_physical_available" <?php echo $availabilityFilter === 'has_physical_available' ? 'selected' : ''; ?>>Has Available Physical Copies</option>
                <option value="no_physical_available"  <?php echo $availabilityFilter === 'no_physical_available'  ? 'selected' : ''; ?>>No Physical Copies Available</option>
                <option value="has_online"             <?php echo $availabilityFilter === 'has_online'             ? 'selected' : ''; ?>>Has Online Book Link</option>
                <option value="no_online"              <?php echo $availabilityFilter === 'no_online'              ? 'selected' : ''; ?>>No Online Book Link</option>
            </select>

            <select name="copy_status" class="form-select filter-select">
                <option value="all"            <?php echo $copyStatusFilter === 'all'            ? 'selected' : ''; ?>>All Copy Status</option>
                <option value="available_gt_0" <?php echo $copyStatusFilter === 'available_gt_0' ? 'selected' : ''; ?>>Available Copies &gt; 0</option>
                <option value="available_eq_0" <?php echo $copyStatusFilter === 'available_eq_0' ? 'selected' : ''; ?>>Available Copies = 0</option>
                <option value="total_eq_0"     <?php echo $copyStatusFilter === 'total_eq_0'     ? 'selected' : ''; ?>>Total Copies = 0</option>
            </select>

            <select name="sort" class="form-select filter-select">
                <option value="title"     <?php echo $sort === 'title'     ? 'selected' : ''; ?>>Sort: Title A-Z</option>
                <option value="author"    <?php echo $sort === 'author'    ? 'selected' : ''; ?>>Sort: Author A-Z</option>
                <option value="category"  <?php echo $sort === 'category'  ? 'selected' : ''; ?>>Sort: Category A-Z</option>
                <option value="available" <?php echo $sort === 'available' ? 'selected' : ''; ?>>Sort: Available Copies</option>
                <option value="total"     <?php echo $sort === 'total'     ? 'selected' : ''; ?>>Sort: Total Copies</option>
                <option value="newest"    <?php echo $sort === 'newest'    ? 'selected' : ''; ?>>Sort: Recently Added</option>
            </select>

            <select name="order" class="form-select filter-select">
                <option value="asc"  <?php echo $order === 'asc'  ? 'selected' : ''; ?>>Ascending</option>
                <option value="desc" <?php echo $order === 'desc' ? 'selected' : ''; ?>>Descending</option>
            </select>
        </div>
    </form>
</div>

<!-- ============================================================
     Book List or Empty State
     ============================================================ -->
<?php if (empty($books)): ?>
    <div class="empty-state empty-card">
        <div class="empty-icon">&#128196;</div>
        <?php if ($search !== '' || $typeFilter !== 'all' || $categoryFilter !== 'all' || $availabilityFilter !== 'all' || $copyStatusFilter !== 'all'): ?>
            <h2>No matching books</h2>
            <p>No books match your current search or filters.</p>
            <p><a href="manage_books.php" class="btn btn-outline mt-2">Reset All Filters</a></p>
        <?php else: ?>
            <p>No books in the library yet. <a href="/TWT6223_Project/admin/add_book.php">Add one now</a>.</p>
        <?php endif; ?>
    </div>

<?php else: ?>
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:70px;">Cover</th>
                    <th class="sortable-header <?php echo $sort === 'title' ? 'sorted' : ''; ?>">
                        Book
                        <a href="manage_books.php<?php echo bookBuildQuery(['sort' => 'title', 'order' => ($sort === 'title' && $order === 'asc') ? 'desc' : 'asc', 'noPage' => true]); ?>"
                           class="sort-link" title="Sort by book title"><?php echo bookSortArrow('title'); ?></a>
                    </th>
                    <th class="sortable-header <?php echo $sort === 'category' ? 'sorted' : ''; ?>">
                        Category
                        <a href="manage_books.php<?php echo bookBuildQuery(['sort' => 'category', 'order' => ($sort === 'category' && $order === 'asc') ? 'desc' : 'asc', 'noPage' => true]); ?>"
                           class="sort-link" title="Sort by category"><?php echo bookSortArrow('category'); ?></a>
                    </th>
                    <th>Type</th>
                    <th class="sortable-header <?php echo $sort === 'available' ? 'sorted' : ''; ?>">
                        Available
                        <a href="manage_books.php<?php echo bookBuildQuery(['sort' => 'available', 'order' => ($sort === 'available' && $order === 'asc') ? 'desc' : 'asc', 'noPage' => true]); ?>"
                           class="sort-link" title="Sort by available copies"><?php echo bookSortArrow('available'); ?></a>
                    </th>
                    <th class="sortable-header <?php echo $sort === 'total' ? 'sorted' : ''; ?>">
                        Total
                        <a href="manage_books.php<?php echo bookBuildQuery(['sort' => 'total', 'order' => ($sort === 'total' && $order === 'asc') ? 'desc' : 'asc', 'noPage' => true]); ?>"
                           class="sort-link" title="Sort by total copies"><?php echo bookSortArrow('total'); ?></a>
                    </th>
                    <th>Online</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($books as $book): ?>
                    <?php
                    $coverSrc = '';
                    if (!empty($book['cover_image'])) {
                        $coverSrc = strpos($book['cover_image'], 'http') === 0
                            ? $book['cover_image']
                            : '/TWT6223_Project/' . $book['cover_image'];
                    }

                    // Available copies colour coding
                    $availColor = '';
                    if ((int)$book['total_copies'] > 0) {
                        if ((int)$book['available_copies'] > 0) {
                            $availColor = 'color:var(--success); font-weight:700;';
                        } else {
                            $availColor = 'color:var(--danger); font-weight:700;';
                        }
                    }
                    ?>
                    <tr>
                        <!-- Cover thumbnail -->
                        <td style="width:70px;">
                            <?php if ($coverSrc): ?>
                                <img src="<?php echo htmlspecialchars($coverSrc); ?>"
                                     alt="Cover" class="book-thumb" loading="lazy">
                            <?php else: ?>
                                <div class="book-thumb-placeholder">
                                    <?php echo htmlspecialchars(mb_strtoupper(mb_substr($book['book_title'], 0, 1))); ?>
                                </div>
                            <?php endif; ?>
                        </td>

                        <!-- Book title + author -->
                        <td>
                            <div class="book-title-cell" style="gap:0; flex-direction:column; align-items:flex-start;">
                                <div style="font-weight:700;"><?php echo htmlspecialchars($book['book_title']); ?></div>
                                <div style="font-size:0.83rem; color:var(--text-muted);">
                                    by <?php echo htmlspecialchars($book['author']); ?>
                                </div>
                                <?php if (!empty($book['isbn'])): ?>
                                    <div style="font-size:0.75rem; color:var(--text-muted);">
                                        ISBN: <?php echo htmlspecialchars($book['isbn']); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </td>

                        <!-- Category -->
                        <td>
                            <?php if (!empty($book['category'])): ?>
                                <span style="font-size:0.85rem; color:var(--primary); font-weight:600;">
                                    <?php echo htmlspecialchars($book['category']); ?>
                                </span>
                            <?php else: ?>
                                <span style="color:var(--text-muted);">—</span>
                            <?php endif; ?>
                        </td>

                        <!-- Type badge -->
                        <td>
                            <?php if ($book['book_type'] === 'physical'): ?>
                                <span class="badge badge-physical">Physical</span>
                            <?php elseif ($book['book_type'] === 'digital'): ?>
                                <span class="badge badge-digital">Digital</span>
                            <?php else: ?>
                                <span class="badge badge-both">Both</span>
                            <?php endif; ?>
                        </td>

                        <!-- Available copies -->
                        <td style="white-space:nowrap;">
                            <span style="<?php echo $availColor; ?>">
                                <?php echo (int)$book['available_copies']; ?>
                            </span>
                        </td>

                        <!-- Total copies -->
                        <td style="white-space:nowrap;">
                            <?php echo (int)$book['total_copies']; ?>
                        </td>

                        <!-- Online link badge -->
                        <td>
                            <?php if (!empty($book['online_book_url'])): ?>
                                <span class="badge badge-digital" title="<?php echo htmlspecialchars($book['online_book_url']); ?>">
                                    &#10003; Online
                                </span>
                            <?php else: ?>
                                <span style="color:var(--text-muted); font-size:0.85rem;">—</span>
                            <?php endif; ?>
                        </td>

                        <!-- Action buttons -->
                        <td>
                            <div class="table-actions">
                                <a href="/TWT6223_Project/admin/edit_book.php?id=<?php echo (int)$book['book_id']; ?>"
                                   class="btn btn-sm btn-info">Edit</a>
                                <button class="btn btn-sm btn-danger"
                                        onclick="openDeleteModal(<?php echo (int)$book['book_id']; ?>, '<?php echo htmlspecialchars($book['book_title'], ENT_QUOTES); ?>')">
                                    Delete
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- ============================================================
         Pagination
         ============================================================ -->
    <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
                <a href="manage_books.php<?php echo bookBuildQuery(['page' => $page - 1]); ?>"
                   class="pagination-btn">&laquo; Previous</a>
            <?php else: ?>
                <span class="pagination-btn pagination-disabled">&laquo; Previous</span>
            <?php endif; ?>

            <span class="pagination-info">Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>

            <?php if ($page < $totalPages): ?>
                <a href="manage_books.php<?php echo bookBuildQuery(['page' => $page + 1]); ?>"
                   class="pagination-btn">Next &raquo;</a>
            <?php else: ?>
                <span class="pagination-btn pagination-disabled">Next &raquo;</span>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- ============================================================
     Delete Confirmation Modal
     ============================================================ -->
<div class="modal-overlay" id="deleteModal" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="deleteModalTitle">&#128465; Delete Book</h3>
        </div>
        <div class="modal-body" id="deleteModalMessage">
            Are you sure you want to delete this book?
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeDeleteModal()">Cancel</button>
            <form method="POST" action="/TWT6223_Project/admin/delete_book.php" id="deleteForm">
                <input type="hidden" name="book_id" id="deleteBookId" value="">
                <button type="submit" class="btn btn-danger">Delete Book</button>
            </form>
        </div>
    </div>
</div>

<script src="/TWT6223_Project/assets/js/admin.js"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
