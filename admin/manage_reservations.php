<?php
/**
 * Admin - Manage Reservations
 *
 * Lists all reservation records joined with user and book data.
 * Admin can perform the following actions through confirmation modals:
 *   - Approve   (Pending -> Approved, reduces available_copies, sets pickup_deadline)
 *   - Reject    (Pending -> Rejected)
 *   - Cancel    (Approved -> Cancelled, restores available_copies)
 *   - Claimed   (Approved -> Claimed, sets claimed_date)
 *   - Returned  (Claimed -> Returned, sets returned_date, restores available_copies)
 *   - Expired   (Approved + deadline passed -> Expired, restores available_copies)
 *
 * Filter panel: search with autocomplete, status, sort by, order, pagination.
 * All state changes involving available_copies use database transactions.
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
// --- Handle POST actions (status changes) ---
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action        = $_POST['action']         ?? '';
    $reservationId = isset($_POST['reservation_id']) ? (int)$_POST['reservation_id'] : 0;

    if ($reservationId > 0) {

        $stmt = $conn->prepare(
            "SELECT r.reservation_id, r.book_id, r.reservation_status, r.pickup_deadline, b.book_title
             FROM reservations r JOIN books b ON r.book_id = b.book_id
             WHERE r.reservation_id = ?"
        );
        $stmt->bind_param("i", $reservationId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($res) {
            $currentStatus = $res['reservation_status'];
            $bookId        = (int)$res['book_id'];
            $now           = date('Y-m-d H:i:s');

            $conn->begin_transaction();

            try {

                if ($action === 'approve' && $currentStatus === 'Pending') {

                    $copyStmt = $conn->prepare("SELECT available_copies FROM books WHERE book_id = ?");
                    $copyStmt->bind_param("i", $bookId);
                    $copyStmt->execute();
                    $copyRow = $copyStmt->get_result()->fetch_assoc();
                    $copyStmt->close();

                    if (!$copyRow || $copyRow['available_copies'] < 1) {
                        $conn->rollback();
                        $_SESSION['flash_error'] = 'Cannot approve - no available copies left for "' . $res['book_title'] . '".';
                    } else {
                        $pickupDeadline = date('Y-m-d H:i:s', strtotime('+3 days'));

                        $upd = $conn->prepare(
                            "UPDATE reservations
                             SET reservation_status='Approved', approved_date=?, pickup_deadline=?
                             WHERE reservation_id=?"
                        );
                        $upd->bind_param("ssi", $now, $pickupDeadline, $reservationId);
                        $upd->execute();
                        $upd->close();

                        $bUpd = $conn->prepare(
                            "UPDATE books SET available_copies = available_copies - 1 WHERE book_id = ?"
                        );
                        $bUpd->bind_param("i", $bookId);
                        $bUpd->execute();
                        $bUpd->close();

                        $conn->commit();
                        $_SESSION['flash_success'] = '"' . $res['book_title'] . '" reservation approved. Pickup deadline: ' . date('d M Y, h:i A', strtotime($pickupDeadline)) . '.';
                    }

                } elseif ($action === 'reject' && $currentStatus === 'Pending') {

                    $upd = $conn->prepare(
                        "UPDATE reservations SET reservation_status='Rejected' WHERE reservation_id=?"
                    );
                    $upd->bind_param("i", $reservationId);
                    $upd->execute();
                    $upd->close();
                    $conn->commit();
                    $_SESSION['flash_success'] = 'Reservation for "' . $res['book_title'] . '" rejected.';

                } elseif ($action === 'cancel' && in_array($currentStatus, ['Pending', 'Approved'], true)) {

                    $upd = $conn->prepare(
                        "UPDATE reservations
                         SET reservation_status='Cancelled', cancelled_date=?
                         WHERE reservation_id=?"
                    );
                    $upd->bind_param("si", $now, $reservationId);
                    $upd->execute();
                    $upd->close();

                    if ($currentStatus === 'Approved') {
                        $bUpd = $conn->prepare(
                            "UPDATE books SET available_copies = available_copies + 1 WHERE book_id=?"
                        );
                        $bUpd->bind_param("i", $bookId);
                        $bUpd->execute();
                        $bUpd->close();
                    }

                    $conn->commit();
                    $_SESSION['flash_success'] = 'Reservation for "' . $res['book_title'] . '" cancelled.';

                } elseif ($action === 'claimed' && $currentStatus === 'Approved') {

                    $upd = $conn->prepare(
                        "UPDATE reservations SET reservation_status='Claimed', claimed_date=? WHERE reservation_id=?"
                    );
                    $upd->bind_param("si", $now, $reservationId);
                    $upd->execute();
                    $upd->close();
                    $conn->commit();
                    $_SESSION['flash_success'] = '"' . $res['book_title'] . '" marked as Claimed.';

                } elseif ($action === 'returned' && $currentStatus === 'Claimed') {

                    $upd = $conn->prepare(
                        "UPDATE reservations SET reservation_status='Returned', returned_date=? WHERE reservation_id=?"
                    );
                    $upd->bind_param("si", $now, $reservationId);
                    $upd->execute();
                    $upd->close();

                    $bUpd = $conn->prepare(
                        "UPDATE books SET available_copies = available_copies + 1 WHERE book_id=?"
                    );
                    $bUpd->bind_param("i", $bookId);
                    $bUpd->execute();
                    $bUpd->close();

                    $conn->commit();
                    $_SESSION['flash_success'] = '"' . $res['book_title'] . '" marked as Returned. Copy added back to available pool.';

                } elseif ($action === 'expired' && $currentStatus === 'Approved') {

                    if (!empty($res['pickup_deadline']) && strtotime($res['pickup_deadline']) < time()) {
                        $upd = $conn->prepare(
                            "UPDATE reservations SET reservation_status='Expired' WHERE reservation_id=?"
                        );
                        $upd->bind_param("i", $reservationId);
                        $upd->execute();
                        $upd->close();

                        $bUpd = $conn->prepare(
                            "UPDATE books SET available_copies = available_copies + 1 WHERE book_id=?"
                        );
                        $bUpd->bind_param("i", $bookId);
                        $bUpd->execute();
                        $bUpd->close();

                        $conn->commit();
                        $_SESSION['flash_success'] = 'Reservation for "' . $res['book_title'] . '" marked as Expired.';
                    } else {
                        $conn->rollback();
                        $_SESSION['flash_error'] = 'Cannot mark as Expired - pickup deadline has not passed yet.';
                    }

                } else {
                    $conn->rollback();
                    $_SESSION['flash_error'] = 'Invalid action or reservation status mismatch.';
                }

            } catch (Exception $e) {
                $conn->rollback();
                $_SESSION['flash_error'] = 'An error occurred. Please try again.';
            }

        } else {
            $_SESSION['flash_error'] = 'Reservation not found.';
        }
    }

    // Redirect back (PRG pattern: prevents resubmit on refresh)
    $redirectParams = [];
    if (isset($_POST['current_filter']) && $_POST['current_filter'] !== 'all') {
        $redirectParams['status'] = $_POST['current_filter'];
    }
    if (isset($_POST['current_search']) && $_POST['current_search'] !== '') {
        $redirectParams['search'] = $_POST['current_search'];
    }
    if (isset($_POST['current_sort']) && $_POST['current_sort'] !== 'default') {
        $redirectParams['sort'] = $_POST['current_sort'];
    }
    if (isset($_POST['current_order']) && $_POST['current_order'] !== 'asc') {
        $redirectParams['order'] = $_POST['current_order'];
    }
    if (isset($_POST['current_page']) && (int)$_POST['current_page'] > 1) {
        $redirectParams['page'] = $_POST['current_page'];
    }
    $queryString = !empty($redirectParams) ? '?' . http_build_query($redirectParams) : '';
    header('Location: /TWT6223_Project/admin/manage_reservations.php' . $queryString);
    exit();
}

// ============================================================
// --- GET: Display reservations with filter, search, sort, pagination ---
// ============================================================
$statusFilter = $_GET['status'] ?? 'all';
$allowedStatus = ['all', 'active', 'history', 'Pending', 'Approved', 'Claimed', 'Returned', 'Cancelled', 'Rejected', 'Expired'];
if (!in_array($statusFilter, $allowedStatus, true)) { $statusFilter = 'all'; }

$sort     = $_GET['sort'] ?? 'default';
$allowedSort = ['default', 'id', 'title', 'user', 'date'];
if (!in_array($sort, $allowedSort, true)) { $sort = 'default'; }

$order    = $_GET['order'] ?? 'asc';
$allowedOrder = ['asc', 'desc'];
if (!in_array($order, $allowedOrder, true)) { $order = 'asc'; }

$search  = trim($_GET['search'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

// Build WHERE clause and params
$whereClauses = [];
$params = [];
$types = '';

if ($statusFilter === 'all') {
    // no condition
} elseif ($statusFilter === 'active') {
    $whereClauses[] = "r.reservation_status IN ('Pending','Approved','Claimed')";
} elseif ($statusFilter === 'history') {
    $whereClauses[] = "r.reservation_status IN ('Returned','Cancelled','Rejected','Expired')";
} else {
    $whereClauses[] = "r.reservation_status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

if ($search !== '') {
    $likeSearch = '%' . $search . '%';
    $whereClauses[] = "(u.username LIKE ? OR u.email LIKE ? OR b.book_title LIKE ?)";
    $params[] = $likeSearch;
    $params[] = $likeSearch;
    $params[] = $likeSearch;
    $types .= 'sss';
}

$whereSQL = '';
if (!empty($whereClauses)) {
    $whereSQL = 'WHERE ' . implode(' AND ', $whereClauses);
}

// Count total records
$countSql = "SELECT COUNT(*) AS cnt
             FROM reservations r
             JOIN users u ON r.user_id = u.id
             JOIN books b ON r.book_id = b.book_id
             $whereSQL";

$countStmt = $conn->prepare($countSql);
if (!empty($params)) {
    dynamicBindParams($countStmt, $types, $params);
}
$countStmt->execute();
$totalRecords = $countStmt->get_result()->fetch_assoc()['cnt'];
$countStmt->close();

$totalPages = max(1, ceil($totalRecords / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// Build ORDER BY based on sort parameter
$orderDir = ($order === 'asc') ? 'ASC' : 'DESC';

if ($sort === 'default') {
    // Priority sort: Pending first, then Approved, then Claimed, then others; then by deadline, then by most recent
    $orderSQL = "ORDER BY
                 CASE r.reservation_status
                     WHEN 'Pending' THEN 1
                     WHEN 'Approved' THEN 2
                     WHEN 'Claimed' THEN 3
                     ELSE 4
                 END,
                 CASE WHEN r.pickup_deadline IS NOT NULL THEN r.pickup_deadline ELSE '9999-12-31' END ASC,
                 r.created_at DESC";
} elseif ($sort === 'id') {
    $orderSQL = "ORDER BY r.reservation_id $orderDir";
} elseif ($sort === 'title') {
    $orderSQL = "ORDER BY b.book_title $orderDir, r.created_at DESC";
} elseif ($sort === 'user') {
    $orderSQL = "ORDER BY u.username $orderDir, r.created_at DESC";
} elseif ($sort === 'date') {
    $orderSQL = "ORDER BY r.reserved_date $orderDir, r.reservation_id $orderDir";
} else {
    $orderSQL = "ORDER BY r.created_at DESC";
}

$dataSql = "SELECT r.reservation_id, r.user_id, r.book_id, r.reservation_status,
                   r.reserved_date, r.approved_date, r.pickup_deadline,
                   r.claimed_date, r.returned_date, r.cancelled_date,
                   u.username, u.email, b.book_title, b.author, b.cover_image
            FROM reservations r
            JOIN users u ON r.user_id = u.id
            JOIN books b ON r.book_id = b.book_id
            $whereSQL
            $orderSQL
            LIMIT $perPage OFFSET $offset";

$dataStmt = $conn->prepare($dataSql);
if (!empty($params)) {
    dynamicBindParams($dataStmt, $types, $params);
}
$dataStmt->execute();
$result = $dataStmt->get_result();

$reservations = [];
while ($row = $result->fetch_assoc()) {
    $reservations[] = $row;
}
$dataStmt->close();
$conn->close();

// --- Query string builder for filter/sort/pagination links ---
function adminBuildQuery(array $overrides = []): string
{
    global $statusFilter, $sort, $order, $search, $page;
    $p = [
        'status' => $overrides['status'] ?? $statusFilter,
        'sort'   => $overrides['sort']   ?? $sort,
        'order'  => $overrides['order']  ?? $order,
        'search' => $overrides['search'] ?? $search,
        'page'   => $overrides['page']   ?? (isset($overrides['noPage']) ? null : $page),
    ];
    if ($p['status'] === 'all') unset($p['status']);
    if ($p['sort'] === 'default') unset($p['sort']);
    if ($p['order'] === 'asc') unset($p['order']);
    if ($p['search'] === '') unset($p['search']);
    if (!isset($p['page']) || $p['page'] <= 1) unset($p['page']);
    unset($p['noPage']);
    return !empty($p) ? '?' . http_build_query($p) : '';
}

// --- Sort arrow helper ---
function sortArrow(string $col): string
{
    global $sort, $order;
    if ($sort !== $col) return '&#8693;';
    return $order === 'asc' ? '&#9650;' : '&#9660;';
}

$pageTitle = 'Manage Reservations';
$extraCss  = ['admin'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="admin-page-header">
    <div>
        <h1>Manage Reservations</h1>
        <p style="color:var(--text-muted); font-size:0.9rem; margin-top:4px;">
            <?php echo $totalRecords; ?> record(s) found
            <?php if ($search !== ''): ?>
                for "<?php echo htmlspecialchars($search); ?>"
            <?php endif; ?>
            <?php if ($statusFilter !== 'all'): ?>
                - filtered by <?php echo htmlspecialchars($statusFilter); ?>
            <?php endif; ?>
        </p>
    </div>
    <a href="/TWT6223_Project/admin/dashboard.php" class="btn btn-outline">&#8592; Dashboard</a>
</div>

<!-- ============================================================
     Filter Panel: Search + Status + Sort + Order
     ============================================================ -->
<div class="filter-panel">
    <form method="GET" action="manage_reservations.php" class="filter-panel-form">
        <div class="filter-row">
            <!-- Search with autocomplete -->
            <div class="search-input-wrap filter-search" style="flex:1; min-width:220px;">
                <input
                    type="text"
                    name="search"
                    id="reservationSearchInput"
                    class="form-input"
                    placeholder="Search by user name, email, book title, status, or reservation #..."
                    value="<?php echo htmlspecialchars($search); ?>"
                    autocomplete="off"
                >
                <div class="suggestion-list" id="reservationSuggestions"></div>
            </div>

            <!-- Status filter -->
            <select name="status" class="form-select filter-select">
                <option value="all"      <?php echo $statusFilter === 'all'      ? 'selected' : ''; ?>>All Statuses</option>
                <option value="active"   <?php echo $statusFilter === 'active'   ? 'selected' : ''; ?>>Active</option>
                <option value="Pending"  <?php echo $statusFilter === 'Pending'  ? 'selected' : ''; ?>>Pending</option>
                <option value="Approved" <?php echo $statusFilter === 'Approved' ? 'selected' : ''; ?>>Approved</option>
                <option value="Claimed"  <?php echo $statusFilter === 'Claimed'  ? 'selected' : ''; ?>>Claimed</option>
                <option value="history"  <?php echo $statusFilter === 'history'  ? 'selected' : ''; ?>>History</option>
                <option value="Returned" <?php echo $statusFilter === 'Returned' ? 'selected' : ''; ?>>Returned</option>
                <option value="Cancelled"<?php echo $statusFilter === 'Cancelled'? 'selected' : ''; ?>>Cancelled</option>
                <option value="Rejected" <?php echo $statusFilter === 'Rejected' ? 'selected' : ''; ?>>Rejected</option>
                <option value="Expired"  <?php echo $statusFilter === 'Expired'  ? 'selected' : ''; ?>>Expired</option>
            </select>

            <!-- Sort by -->
            <select name="sort" class="form-select filter-select">
                <option value="default" <?php echo $sort === 'default' ? 'selected' : ''; ?>>Sort: Default (Priority)</option>
                <option value="id"      <?php echo $sort === 'id'      ? 'selected' : ''; ?>>Sort: Reservation ID</option>
                <option value="title"   <?php echo $sort === 'title'   ? 'selected' : ''; ?>>Sort: Book Title</option>
                <option value="user"    <?php echo $sort === 'user'    ? 'selected' : ''; ?>>Sort: User</option>
                <option value="date"    <?php echo $sort === 'date'    ? 'selected' : ''; ?>>Sort: Reserved Date</option>
            </select>

            <!-- Order direction -->
            <select name="order" class="form-select filter-select">
                <option value="asc"  <?php echo $order === 'asc'  ? 'selected' : ''; ?>>Ascending</option>
                <option value="desc" <?php echo $order === 'desc' ? 'selected' : ''; ?>>Descending</option>
            </select>

            <!-- Buttons -->
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                <a href="manage_reservations.php" class="btn btn-secondary btn-sm">Reset</a>
            </div>
        </div>
    </form>
</div>

<?php if (empty($reservations)): ?>
    <div class="empty-state empty-card">
        <div class="empty-icon">&#128203;</div>
        <?php if ($search !== '' || $statusFilter !== 'all'): ?>
            <h2>No matching reservations</h2>
            <p>No reservations match your current search or filters.</p>
            <p><a href="manage_reservations.php" class="btn btn-outline mt-2">Reset All Filters</a></p>
        <?php else: ?>
            <h2>No reservations yet</h2>
            <p>No reservations have been made yet.</p>
        <?php endif; ?>
    </div>

<?php else: ?>
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="sortable-header <?php echo $sort === 'id' ? 'sorted' : ''; ?>">
                        #
                        <a href="manage_reservations.php<?php echo adminBuildQuery(['sort' => 'id', 'order' => ($sort === 'id' && $order === 'asc') ? 'desc' : 'asc', 'noPage' => true]); ?>"
                           class="sort-link" title="Sort by reservation ID"><?php echo sortArrow('id'); ?></a>
                    </th>
                    <th class="sortable-header <?php echo $sort === 'title' ? 'sorted' : ''; ?>">
                        Book
                        <a href="manage_reservations.php<?php echo adminBuildQuery(['sort' => 'title', 'order' => ($sort === 'title' && $order === 'asc') ? 'desc' : 'asc', 'noPage' => true]); ?>"
                           class="sort-link" title="Sort by book title"><?php echo sortArrow('title'); ?></a>
                    </th>
                    <th class="sortable-header <?php echo $sort === 'user' ? 'sorted' : ''; ?>">
                        User
                        <a href="manage_reservations.php<?php echo adminBuildQuery(['sort' => 'user', 'order' => ($sort === 'user' && $order === 'asc') ? 'desc' : 'asc', 'noPage' => true]); ?>"
                           class="sort-link" title="Sort by username"><?php echo sortArrow('user'); ?></a>
                    </th>
                    <th class="sortable-header <?php echo $sort === 'date' ? 'sorted' : ''; ?>">
                        Reserved
                        <a href="manage_reservations.php<?php echo adminBuildQuery(['sort' => 'date', 'order' => ($sort === 'date' && $order === 'asc') ? 'desc' : 'asc', 'noPage' => true]); ?>"
                           class="sort-link" title="Sort by reserved date"><?php echo sortArrow('date'); ?></a>
                    </th>
                    <th>Status</th>
                    <th>Deadline / Dates</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reservations as $res): ?>
                    <?php
                    $resStatus  = $res['reservation_status'];
                    $rowClass   = 'row-' . strtolower($resStatus);

                    // Cover thumb
                    $coverSrc = '';
                    if (!empty($res['cover_image'])) {
                        $coverSrc = strpos($res['cover_image'], 'http') === 0
                            ? $res['cover_image']
                            : '/TWT6223_Project/' . $res['cover_image'];
                    }

                    $isOverdue = ($resStatus === 'Approved')
                        && !empty($res['pickup_deadline'])
                        && strtotime($res['pickup_deadline']) < time();
                    ?>
                    <tr class="<?php echo $rowClass; ?>">
                        <td style="font-size:0.82rem; color:var(--text-muted);">#<?php echo (int)$res['reservation_id']; ?></td>

                        <!-- Book -->
                        <td>
                            <div class="book-title-cell">
                                <?php if ($coverSrc): ?>
                                    <img src="<?php echo htmlspecialchars($coverSrc); ?>" alt="Cover" class="book-thumb">
                                <?php else: ?>
                                    <div class="book-thumb-placeholder">
                                        <?php echo htmlspecialchars(mb_strtoupper(mb_substr($res['book_title'], 0, 1))); ?>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <div class="res-book-title"><?php echo htmlspecialchars($res['book_title']); ?></div>
                                    <div class="res-user-info"><?php echo htmlspecialchars($res['author']); ?></div>
                                </div>
                            </div>
                        </td>

                        <!-- User -->
                        <td>
                            <div style="font-weight:600; font-size:0.9rem;"><?php echo htmlspecialchars($res['username']); ?></div>
                            <div class="res-user-info"><?php echo htmlspecialchars($res['email']); ?></div>
                        </td>

                        <!-- Reserved date & time -->
                        <td class="date-cell"><?php echo date('d M Y, h:i A', strtotime($res['reserved_date'])); ?></td>

                        <!-- Status badge -->
                        <td>
                            <span class="badge badge-<?php echo strtolower($resStatus); ?>"><?php echo $resStatus; ?></span>
                        </td>

                        <!-- Relevant dates -->
                        <td class="date-cell">
                            <?php if ($resStatus === 'Approved' && !empty($res['pickup_deadline'])): ?>
                                <div class="<?php echo $isOverdue ? 'date-overdue' : ''; ?>">
                                    <?php echo $isOverdue ? '&#9888; Overdue: ' : 'Deadline: '; ?>
                                    <?php echo date('d M Y, h:i A', strtotime($res['pickup_deadline'])); ?>
                                </div>
                            <?php elseif ($resStatus === 'Claimed' && !empty($res['claimed_date'])): ?>
                                Claimed: <?php echo date('d M Y, h:i A', strtotime($res['claimed_date'])); ?>
                            <?php elseif ($resStatus === 'Returned' && !empty($res['returned_date'])): ?>
                                Returned: <?php echo date('d M Y, h:i A', strtotime($res['returned_date'])); ?>
                            <?php elseif ($resStatus === 'Cancelled' && !empty($res['cancelled_date'])): ?>
                                Cancelled: <?php echo date('d M Y, h:i A', strtotime($res['cancelled_date'])); ?>
                            <?php elseif ($resStatus === 'Approved' && !empty($res['approved_date'])): ?>
                                Approved: <?php echo date('d M Y, h:i A', strtotime($res['approved_date'])); ?>
                            <?php else: ?>
                                <span class="muted-dash">-</span>
                            <?php endif; ?>
                        </td>

                        <!-- Action Buttons -->
                        <td>
                            <div class="table-actions">
                                <?php
                                $filterContext  = htmlspecialchars($statusFilter, ENT_QUOTES);
                                $searchContext  = htmlspecialchars($search, ENT_QUOTES);
                                $sortContext    = htmlspecialchars($sort, ENT_QUOTES);
                                $orderContext   = htmlspecialchars($order, ENT_QUOTES);
                                $pageContext    = $page;
                                $bookTitleJs    = htmlspecialchars($res['book_title'], ENT_QUOTES);
                                $resId          = (int)$res['reservation_id'];
                                ?>

                                <?php if ($resStatus === 'Pending'): ?>
                                    <button class="btn btn-sm action-approve"
                                        onclick="openResModal('approve', <?php echo $resId; ?>, '<?php echo $bookTitleJs; ?>', '<?php echo $filterContext; ?>', '<?php echo $searchContext; ?>', '<?php echo $sortContext; ?>', '<?php echo $orderContext; ?>', <?php echo $pageContext; ?>)">
                                        Approve
                                    </button>
                                    <button class="btn btn-sm action-reject"
                                        onclick="openResModal('reject', <?php echo $resId; ?>, '<?php echo $bookTitleJs; ?>', '<?php echo $filterContext; ?>', '<?php echo $searchContext; ?>', '<?php echo $sortContext; ?>', '<?php echo $orderContext; ?>', <?php echo $pageContext; ?>)">
                                        Reject
                                    </button>
                                    <button class="btn btn-sm action-cancel"
                                        onclick="openResModal('cancel', <?php echo $resId; ?>, '<?php echo $bookTitleJs; ?>', '<?php echo $filterContext; ?>', '<?php echo $searchContext; ?>', '<?php echo $sortContext; ?>', '<?php echo $orderContext; ?>', <?php echo $pageContext; ?>)">
                                        Cancel
                                    </button>

                                <?php elseif ($resStatus === 'Approved'): ?>
                                    <button class="btn btn-sm action-claimed"
                                        onclick="openResModal('claimed', <?php echo $resId; ?>, '<?php echo $bookTitleJs; ?>', '<?php echo $filterContext; ?>', '<?php echo $searchContext; ?>', '<?php echo $sortContext; ?>', '<?php echo $orderContext; ?>', <?php echo $pageContext; ?>)">
                                        Mark Claimed
                                    </button>
                                    <?php if ($isOverdue): ?>
                                        <button class="btn btn-sm action-expired"
                                            onclick="openResModal('expired', <?php echo $resId; ?>, '<?php echo $bookTitleJs; ?>', '<?php echo $filterContext; ?>', '<?php echo $searchContext; ?>', '<?php echo $sortContext; ?>', '<?php echo $orderContext; ?>', <?php echo $pageContext; ?>)">
                                            Mark Expired
                                        </button>
                                    <?php endif; ?>
                                    <button class="btn btn-sm action-cancel"
                                        onclick="openResModal('cancel', <?php echo $resId; ?>, '<?php echo $bookTitleJs; ?>', '<?php echo $filterContext; ?>', '<?php echo $searchContext; ?>', '<?php echo $sortContext; ?>', '<?php echo $orderContext; ?>', <?php echo $pageContext; ?>)">
                                        Cancel
                                    </button>

                                <?php elseif ($resStatus === 'Claimed'): ?>
                                    <button class="btn btn-sm action-returned"
                                        onclick="openResModal('returned', <?php echo $resId; ?>, '<?php echo $bookTitleJs; ?>', '<?php echo $filterContext; ?>', '<?php echo $searchContext; ?>', '<?php echo $sortContext; ?>', '<?php echo $orderContext; ?>', <?php echo $pageContext; ?>)">
                                        Mark Returned
                                    </button>

                                <?php else: ?>
                                    <span class="muted-dash">-</span>
                                <?php endif; ?>
                            </div>
                        </td>

                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
                <a href="manage_reservations.php<?php echo adminBuildQuery(['page' => $page - 1]); ?>" class="pagination-btn">&laquo; Previous</a>
            <?php else: ?>
                <span class="pagination-btn pagination-disabled">&laquo; Previous</span>
            <?php endif; ?>

            <span class="pagination-info">Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>

            <?php if ($page < $totalPages): ?>
                <a href="manage_reservations.php<?php echo adminBuildQuery(['page' => $page + 1]); ?>" class="pagination-btn">Next &raquo;</a>
            <?php else: ?>
                <span class="pagination-btn pagination-disabled">Next &raquo;</span>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- ============================================================
     Confirmation Modal for Reservation Actions
     ============================================================ -->
<div class="modal-overlay" id="resModal" role="dialog" aria-modal="true" aria-labelledby="resModalTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="resModalTitle">Confirm Action</h3>
        </div>
        <div class="modal-body" id="resModalMessage">Are you sure?</div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeResModal()">Cancel</button>
            <form method="POST" action="manage_reservations.php" id="resModalForm">
                <input type="hidden" name="action"         id="resModalAction"        value="">
                <input type="hidden" name="reservation_id" id="resModalReservationId" value="">
                <input type="hidden" name="current_filter" id="resModalCurrentFilter" value="">
                <input type="hidden" name="current_search" id="resModalCurrentSearch" value="">
                <input type="hidden" name="current_sort"   id="resModalCurrentSort"   value="">
                <input type="hidden" name="current_order"  id="resModalCurrentOrder"  value="">
                <input type="hidden" name="current_page"   id="resModalCurrentPage"   value="">
                <button type="submit" class="btn btn-primary" id="resModalConfirmBtn">Confirm</button>
            </form>
        </div>
    </div>
</div>

<script src="/TWT6223_Project/assets/js/admin.js"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
