<?php
/**
 * My Reservations Page
 *
 * Displays all reservations belonging to the currently logged-in user.
 * Shows status badges, pickup deadline for approved reservations,
 * and a Cancel button for reservations that can still be cancelled.
 *
 * Filter panel: search (with autocomplete suggestions), status dropdown,
 *               sort by, order, pagination.
 * All params preserved in query string.
 */

require_once __DIR__ . '/../includes/auth_check.php';

// Admins should use manage_reservations.php instead
if ($_SESSION['role'] === 'admin') {
    header('Location: /TWT6223_Project/admin/manage_reservations.php');
    exit();
}

require_once __DIR__ . '/../config/database.php';

$userId = (int)$_SESSION['user_id'];

// --- Parse query string parameters ---
$status  = $_GET['status'] ?? 'all';
$allowedStatus = ['all', 'active', 'history', 'Pending', 'Approved', 'Claimed', 'Returned', 'Cancelled', 'Rejected', 'Expired'];
if (!in_array($status, $allowedStatus, true)) {
    $status = 'all';
}

$sort     = $_GET['sort'] ?? 'date';
$allowedSort = ['date', 'title', 'status'];
if (!in_array($sort, $allowedSort, true)) {
    $sort = 'date';
}

$order    = $_GET['order'] ?? 'desc';
$allowedOrder = ['asc', 'desc'];
if (!in_array($order, $allowedOrder, true)) {
    $order = 'desc';
}

$search   = trim($_GET['search'] ?? '');
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 10;

// --- Build WHERE clause ---
$whereClauses = ["r.user_id = ?"];
$params = [$userId];
$types  = 'i';

if ($status === 'active') {
    $whereClauses[] = "r.reservation_status IN ('Pending','Approved','Claimed')";
} elseif ($status === 'history') {
    $whereClauses[] = "r.reservation_status IN ('Returned','Cancelled','Rejected','Expired')";
} elseif ($status !== 'all') {
    $whereClauses[] = "r.reservation_status = ?";
    $params[] = $status;
    $types   .= 's';
}

if ($search !== '') {
    $likeSearch = '%' . $search . '%';
    $whereClauses[] = "(b.book_title LIKE ? OR b.author LIKE ? OR r.reservation_status LIKE ? OR CAST(r.reservation_id AS CHAR) LIKE ?)";
    $params[] = $likeSearch;
    $params[] = $likeSearch;
    $params[] = $likeSearch;
    $params[] = $likeSearch;
    $types   .= 'ssss';
}

$whereSQL = 'WHERE ' . implode(' AND ', $whereClauses);

// --- Build ORDER BY ---
$sortColumn = 'r.reserved_date';
if ($sort === 'title') {
    $sortColumn = 'b.book_title';
} elseif ($sort === 'status') {
    $sortColumn = "FIELD(r.reservation_status, 'Pending','Approved','Claimed','Returned','Cancelled','Rejected','Expired')";
}
$orderDir = ($order === 'asc') ? 'ASC' : 'DESC';

$orderSQL = "ORDER BY $sortColumn $orderDir";
if ($sort === 'date') {
    $orderSQL .= ", r.reserved_date $orderDir";
}

// --- Helper to bind dynamic params ---
function userBindParams(mysqli_stmt $stmt, string $types, array $params): void
{
    if (empty($params)) return;
    $bindArgs = [$types];
    foreach ($params as $key => $value) {
        $bindArgs[] = &$params[$key];
    }
    @call_user_func_array([$stmt, 'bind_param'], $bindArgs);
}

// --- Count total records ---
$countSql = "SELECT COUNT(*) AS cnt
             FROM reservations r
             JOIN books b ON r.book_id = b.book_id
             $whereSQL";

$countStmt = $conn->prepare($countSql);
if (!empty($params)) {
    userBindParams($countStmt, $types, $params);
}
$countStmt->execute();
$totalRecords = (int)$countStmt->get_result()->fetch_assoc()['cnt'];
$countStmt->close();

$totalPages = max(1, ceil($totalRecords / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// --- Fetch records ---
$dataSql = "SELECT r.reservation_id, r.book_id, r.reservation_status,
                   r.reserved_date, r.approved_date, r.pickup_deadline,
                   r.claimed_date, r.returned_date, r.cancelled_date,
                   b.book_title, b.author, b.cover_image, b.book_type
            FROM reservations r
            JOIN books b ON r.book_id = b.book_id
            $whereSQL
            $orderSQL
            LIMIT $perPage OFFSET $offset";

$dataStmt = $conn->prepare($dataSql);
if (!empty($params)) {
    userBindParams($dataStmt, $types, $params);
}
$dataStmt->execute();
$result = $dataStmt->get_result();

$reservations = [];
while ($row = $result->fetch_assoc()) {
    $reservations[] = $row;
}
$dataStmt->close();
$conn->close();

// --- Query string builder for links ---
function buildQuery(array $overrides = []): string
{
    global $status, $sort, $order, $search, $page;
    $p = [
        'status' => $overrides['status'] ?? $status,
        'sort'   => $overrides['sort']   ?? $sort,
        'order'  => $overrides['order']  ?? $order,
        'search' => $overrides['search'] ?? $search,
        'page'   => $overrides['page']   ?? (isset($overrides['noPage']) ? null : $page),
    ];
    // Remove defaults to keep URLs clean
    if ($p['status'] === 'all') unset($p['status']);
    if ($p['sort'] === 'date') unset($p['sort']);
    if ($p['order'] === 'desc') unset($p['order']);
    if ($p['search'] === '') unset($p['search']);
    if (!isset($p['page']) || $p['page'] <= 1) unset($p['page']);
    unset($p['noPage']);
    return !empty($p) ? '?' . http_build_query($p) : '';
}

// --- Date/time format helper ---
function fmtDateTime(?string $datetime): string
{
    if (empty($datetime)) return '—';
    $ts = strtotime($datetime);
    // If time part is midnight and looks like a date-only value, show just the date
    if (date('H:i:s', $ts) === '00:00:00') {
        return date('d M Y', $ts);
    }
    return date('d M Y, h:i A', $ts);
}

// --- Statuses that the user is allowed to cancel ---
$cancellableStatuses = ['Pending', 'Approved'];

$pageTitle = 'My Reservations';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>My Reservations</h1>
        <p>
            <?php echo $totalRecords; ?> reservation(s) found
            <?php if ($search !== ''): ?>
                for "<?php echo htmlspecialchars($search); ?>"
            <?php endif; ?>
            <?php if ($status !== 'all'): ?>
                &mdash; filtered by <?php echo htmlspecialchars($status); ?>
            <?php endif; ?>
        </p>
    </div>
    <a href="/TWT6223_Project/books/book_list.php" class="btn btn-outline">
        Browse Books
    </a>
</div>

<!-- ============================================================
     Filter Panel
     ============================================================ -->
<div class="filter-panel">
    <form method="GET" action="my_reservations.php" class="filter-panel-form">
        <div class="filter-row">
            <div class="search-input-wrap filter-search" style="flex:1; min-width:200px;">
                <input
                    type="text"
                    name="search"
                    id="userReservationSearch"
                    class="form-input"
                    placeholder="Search by book title, author, or status"
                    value="<?php echo htmlspecialchars($search); ?>"
                    autocomplete="off"
                >
                <div class="suggestion-list" id="userReservationSuggestions"></div>
            </div>
            <div class="filter-select-group">
                <select name="status" class="form-select filter-select">
                    <option value="all"      <?php echo $status === 'all'      ? 'selected' : ''; ?>>All Statuses</option>
                    <option value="active"   <?php echo $status === 'active'   ? 'selected' : ''; ?>>Active (Pending/Approved/Claimed)</option>
                    <option value="Pending"  <?php echo $status === 'Pending'  ? 'selected' : ''; ?>>Pending</option>
                    <option value="Approved" <?php echo $status === 'Approved' ? 'selected' : ''; ?>>Approved</option>
                    <option value="Claimed"  <?php echo $status === 'Claimed'  ? 'selected' : ''; ?>>Claimed</option>
                    <option value="history"  <?php echo $status === 'history'  ? 'selected' : ''; ?>>History</option>
                    <option value="Returned" <?php echo $status === 'Returned' ? 'selected' : ''; ?>>Returned</option>
                    <option value="Cancelled"<?php echo $status === 'Cancelled'? 'selected' : ''; ?>>Cancelled</option>
                    <option value="Rejected" <?php echo $status === 'Rejected' ? 'selected' : ''; ?>>Rejected</option>
                    <option value="Expired"  <?php echo $status === 'Expired'  ? 'selected' : ''; ?>>Expired</option>
                </select>
            </div>
            <div class="filter-select-group">
                <select name="sort" class="form-select filter-select">
                    <option value="date"   <?php echo $sort === 'date'   ? 'selected' : ''; ?>>Sort: Reserved Date</option>
                    <option value="title"  <?php echo $sort === 'title'  ? 'selected' : ''; ?>>Sort: Book Title</option>
                    <option value="status" <?php echo $sort === 'status' ? 'selected' : ''; ?>>Sort: Status</option>
                </select>
            </div>
            <div class="filter-select-group">
                <select name="order" class="form-select filter-select">
                    <option value="desc" <?php echo $order === 'desc' ? 'selected' : ''; ?>>Descending</option>
                    <option value="asc"  <?php echo $order === 'asc'  ? 'selected' : ''; ?>>Ascending</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                <a href="my_reservations.php" class="btn btn-secondary btn-sm">Reset</a>
            </div>
        </div>
    </form>
</div>

<?php if (empty($reservations)): ?>
    <div class="empty-state empty-card">
        <div class="empty-icon">&#128203;</div>
        <?php if ($search !== '' || $status !== 'all'): ?>
            <h2>No matching reservations</h2>
            <p>No reservations match your current filters. Try adjusting your search or filters.</p>
            <p><a href="my_reservations.php" class="btn btn-outline mt-2">Reset All Filters</a></p>
        <?php else: ?>
            <h2>No reservations yet</h2>
            <p>You haven't made any reservations. <a href="/TWT6223_Project/books/book_list.php">Browse books</a> to get started.</p>
        <?php endif; ?>
    </div>

<?php else: ?>
    <!-- Reservations Table -->
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="sortable-header <?php echo $sort === 'title' ? 'sorted' : ''; ?>">
                        Book
                        <a href="my_reservations.php<?php echo buildQuery(['sort' => 'title', 'order' => ($sort === 'title' && $order === 'asc') ? 'desc' : 'asc', 'noPage' => true]); ?>"
                           class="sort-link" title="Sort by book title">
                            <?php echo $sort === 'title' ? ($order === 'asc' ? '&#9650;' : '&#9660;') : '&#8693;'; ?>
                        </a>
                    </th>
                    <th class="sortable-header <?php echo $sort === 'date' ? 'sorted' : ''; ?>">
                        Reserved On
                        <a href="my_reservations.php<?php echo buildQuery(['sort' => 'date', 'order' => ($sort === 'date' && $order === 'asc') ? 'desc' : 'asc', 'noPage' => true]); ?>"
                           class="sort-link" title="Sort by reserved date">
                            <?php echo $sort === 'date' ? ($order === 'asc' ? '&#9650;' : '&#9660;') : '&#8693;'; ?>
                        </a>
                    </th>
                    <th class="sortable-header <?php echo $sort === 'status' ? 'sorted' : ''; ?>">
                        Status
                        <a href="my_reservations.php<?php echo buildQuery(['sort' => 'status', 'order' => ($sort === 'status' && $order === 'asc') ? 'desc' : 'asc', 'noPage' => true]); ?>"
                           class="sort-link" title="Sort by status">
                            <?php echo $sort === 'status' ? ($order === 'asc' ? '&#9650;' : '&#9660;') : '&#8693;'; ?>
                        </a>
                    </th>
                    <th>Details</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reservations as $res): ?>
                    <?php
                    // Cover image
                    $coverSrc = '';
                    if (!empty($res['cover_image'])) {
                        $coverSrc = strpos($res['cover_image'], 'http') === 0
                            ? $res['cover_image']
                            : '/TWT6223_Project/' . $res['cover_image'];
                    }

                    $resStatus = $res['reservation_status'];

                    // Is this reservation still cancellable?
                    $canCancel = in_array($resStatus, $cancellableStatuses, true);

                    // Check if pickup deadline has passed (for approved reservations)
                    $isOverdue = false;
                    if ($resStatus === 'Approved' && !empty($res['pickup_deadline'])) {
                        $isOverdue = strtotime($res['pickup_deadline']) < time();
                    }
                    ?>
                    <tr class="row-<?php echo strtolower($resStatus); ?>">
                        <!-- Book info with mini cover -->
                        <td>
                            <div class="book-title-cell">
                                <?php if ($coverSrc): ?>
                                    <img src="<?php echo htmlspecialchars($coverSrc); ?>"
                                         alt="<?php echo htmlspecialchars($res['book_title']); ?>"
                                         class="reservation-book-cover">
                                <?php else: ?>
                                    <div class="book-thumb-placeholder">
                                        <?php echo htmlspecialchars(mb_strtoupper(mb_substr($res['book_title'], 0, 1))); ?>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <div class="res-book-title">
                                        <a href="/TWT6223_Project/books/book_details.php?id=<?php echo (int)$res['book_id']; ?>"
                                           style="color:var(--primary);">
                                            <?php echo htmlspecialchars($res['book_title']); ?>
                                        </a>
                                    </div>
                                    <div class="res-user-info"><?php echo htmlspecialchars($res['author']); ?></div>
                                </div>
                            </div>
                        </td>

                        <!-- Reserved date & time -->
                        <td class="date-cell">
                            <?php echo fmtDateTime($res['reserved_date']); ?>
                        </td>

                        <!-- Status badge -->
                        <td>
                            <span class="badge badge-<?php echo strtolower($resStatus); ?>">
                                <?php echo $resStatus; ?>
                            </span>
                        </td>

                        <!-- Relevant dates / deadline info -->
                        <td class="date-cell">
                            <?php if ($resStatus === 'Approved' && !empty($res['pickup_deadline'])): ?>
                                <?php if ($isOverdue): ?>
                                    <div class="deadline-box deadline-overdue">
                                        &#9888; Pickup deadline passed: <?php echo date('d M Y, h:i A', strtotime($res['pickup_deadline'])); ?>
                                    </div>
                                <?php else: ?>
                                    <div class="deadline-box">
                                        &#128337; Please collect before: <strong><?php echo date('d M Y, h:i A', strtotime($res['pickup_deadline'])); ?></strong>
                                    </div>
                                <?php endif; ?>
                            <?php elseif ($resStatus === 'Returned' && !empty($res['returned_date'])): ?>
                                Returned on <?php echo fmtDateTime($res['returned_date']); ?>.
                            <?php elseif ($resStatus === 'Claimed' && !empty($res['claimed_date'])): ?>
                                Collected on <?php echo fmtDateTime($res['claimed_date']); ?>.
                            <?php elseif ($resStatus === 'Cancelled' && !empty($res['cancelled_date'])): ?>
                                Cancelled on <?php echo fmtDateTime($res['cancelled_date']); ?>.
                            <?php elseif ($resStatus === 'Rejected'): ?>
                                This reservation has been rejected by the librarian.
                            <?php elseif ($resStatus === 'Expired'): ?>
                                This reservation has expired. The pickup deadline was missed.
                            <?php elseif ($resStatus === 'Pending'): ?>
                                <span style="color:var(--text-muted);">Awaiting librarian approval.</span>
                            <?php else: ?>
                                <span style="color:var(--text-muted);">—</span>
                            <?php endif; ?>
                        </td>

                        <!-- Cancel button (only for Pending / Approved) -->
                        <td>
                            <?php if ($canCancel): ?>
                                <button
                                    class="btn btn-sm btn-outline-danger"
                                    onclick="openCancelModal(<?php echo (int)$res['reservation_id']; ?>, '<?php echo htmlspecialchars($res['book_title'], ENT_QUOTES); ?>', '<?php echo $resStatus; ?>')">
                                    Cancel
                                </button>
                            <?php else: ?>
                                <span style="color:var(--text-muted); font-size:0.85rem;">—</span>
                            <?php endif; ?>
                        </td>

                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div><!-- end .table-wrapper -->

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
                <a href="my_reservations.php<?php echo buildQuery(['page' => $page - 1]); ?>" class="pagination-btn">&laquo; Previous</a>
            <?php else: ?>
                <span class="pagination-btn pagination-disabled">&laquo; Previous</span>
            <?php endif; ?>

            <span class="pagination-info">Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>

            <?php if ($page < $totalPages): ?>
                <a href="my_reservations.php<?php echo buildQuery(['page' => $page + 1]); ?>" class="pagination-btn">Next &raquo;</a>
            <?php else: ?>
                <span class="pagination-btn pagination-disabled">Next &raquo;</span>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>


<!-- ============================================================
     Confirmation Modal for Cancel Reservation
     ============================================================ -->
<div class="modal-overlay" id="cancelModal" role="dialog" aria-modal="true" aria-labelledby="cancelModalTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="cancelModalTitle">Cancel Reservation</h3>
        </div>
        <div class="modal-body" id="cancelModalMessage">
            Are you sure you want to cancel this reservation?
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeCancelModal()">Keep Reservation</button>
            <form method="POST" action="/TWT6223_Project/reservations/cancel_reservation.php" id="cancelForm">
                <input type="hidden" name="reservation_id" id="cancelReservationId" value="">
                <button type="submit" class="btn btn-danger">Yes, Cancel It</button>
            </form>
        </div>
    </div>
</div>

<script src="/TWT6223_Project/assets/js/reservations.js"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
