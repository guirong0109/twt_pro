<?php
/**
 * Admin Dashboard
 *
 * Entry point for the admin after login.
 * Shows quick statistics, recent reservations, and alerts.
 * Only accessible by users with role = 'admin'.
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';

// --- Collect quick statistics ---

// Total number of books
$totalBooks = 0;
$r = $conn->query("SELECT COUNT(*) AS cnt FROM books");
if ($r) { $totalBooks = $r->fetch_assoc()['cnt']; }

// Total registered users (non-admin)
$totalUsers = 0;
$r = $conn->query("SELECT COUNT(*) AS cnt FROM users WHERE role = 'user'");
if ($r) { $totalUsers = $r->fetch_assoc()['cnt']; }

// Pending reservations (need admin action)
$pendingCount = 0;
$r = $conn->query("SELECT COUNT(*) AS cnt FROM reservations WHERE reservation_status = 'Pending'");
if ($r) { $pendingCount = $r->fetch_assoc()['cnt']; }

// Approved reservations (waiting to be claimed)
$approvedCount = 0;
$r = $conn->query("SELECT COUNT(*) AS cnt FROM reservations WHERE reservation_status = 'Approved'");
if ($r) { $approvedCount = $r->fetch_assoc()['cnt']; }

// Claimed (currently borrowed)
$claimedCount = 0;
$r = $conn->query("SELECT COUNT(*) AS cnt FROM reservations WHERE reservation_status = 'Claimed'");
if ($r) { $claimedCount = $r->fetch_assoc()['cnt']; }

// Overdue approved reservations (deadline has passed but not yet claimed)
$overdueCount = 0;
$r = $conn->query(
    "SELECT COUNT(*) AS cnt FROM reservations
     WHERE reservation_status = 'Approved'
     AND pickup_deadline IS NOT NULL
     AND pickup_deadline < NOW()"
);
if ($r) { $overdueCount = $r->fetch_assoc()['cnt']; }

// Books with zero available copies
$zeroStockCount = 0;
$r = $conn->query(
    "SELECT COUNT(*) AS cnt FROM books
     WHERE book_type IN ('physical','both')
     AND available_copies <= 0"
);
if ($r) { $zeroStockCount = $r->fetch_assoc()['cnt']; }

// Available physical books count
$availablePhysical = 0;
$r = $conn->query(
    "SELECT SUM(available_copies) AS cnt FROM books WHERE book_type IN ('physical','both')"
);
if ($r) {
    $row = $r->fetch_assoc();
    $availablePhysical = (int)($row['cnt'] ?? 0);
}

// --- Recent reservation requests (latest 10) ---
$recentReservations = [];
$recentSql = "SELECT r.reservation_id, r.reservation_status, r.reserved_date,
                     u.username, u.email, b.book_title
              FROM reservations r
              JOIN users u ON r.user_id = u.id
              JOIN books b ON r.book_id = b.book_id
              ORDER BY r.created_at DESC
              LIMIT 10";
$rr = $conn->query($recentSql);
if ($rr) {
    while ($row = $rr->fetch_assoc()) {
        $recentReservations[] = $row;
    }
}

// --- Alerts section ---
$alerts = [];

if ($pendingCount > 0) {
    $alerts[] = [
        'type' => 'warning',
        'icon' => '&#9888;',
        'text' => $pendingCount . ' reservation(s) waiting for approval.',
        'link' => '/TWT6223_Project/admin/manage_reservations.php?filter=Pending',
    ];
}
if ($overdueCount > 0) {
    $alerts[] = [
        'type' => 'danger',
        'icon' => '&#9200;',
        'text' => $overdueCount . ' approved reservation(s) have passed the pickup deadline and may need to be marked as Expired.',
        'link' => '/TWT6223_Project/admin/manage_reservations.php?filter=Approved',
    ];
}
if ($zeroStockCount > 0) {
    $alerts[] = [
        'type' => 'info',
        'icon' => '&#128196;',
        'text' => $zeroStockCount . ' physical book(s) have zero available copies.',
        'link' => '/TWT6223_Project/admin/manage_books.php',
    ];
}

$conn->close();

$pageTitle = 'Admin Dashboard';
$extraCss  = ['admin'];
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Welcome Banner -->
<div class="dashboard-welcome">
    <div class="dashboard-welcome-inner">
        <h1>Admin Dashboard</h1>
        <p>Welcome back, <?php echo htmlspecialchars($_SESSION['username']); ?>. Manage books and reservations below.</p>
    </div>
</div>

<!-- Dashboard Content Area: Library Overview -> Alerts -> Quick Actions -> Reservations -->
<section class="dashboard-content-area">
    <div class="dashboard-content-inner">

<!-- Statistics Cards -->
<div class="admin-stats">
    <h2>Library Overview</h2>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-number"><?php echo $totalBooks; ?></div>
            <div class="stat-label">Total Books</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?php echo $totalUsers; ?></div>
            <div class="stat-label">Registered Users</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?php echo $availablePhysical; ?></div>
            <div class="stat-label">Available Physical Copies</div>
        </div>
        <div class="stat-card stat-warning">
            <div class="stat-number"><?php echo $pendingCount; ?></div>
            <div class="stat-label">Pending Reservations</div>
        </div>
        <div class="stat-card stat-success">
            <div class="stat-number"><?php echo $approvedCount; ?></div>
            <div class="stat-label">Awaiting Collection</div>
        </div>
        <div class="stat-card stat-warning">
            <div class="stat-number"><?php echo $claimedCount; ?></div>
            <div class="stat-label">Currently Borrowed</div>
        </div>
        <?php if ($overdueCount > 0): ?>
        <div class="stat-card stat-danger">
            <div class="stat-number"><?php echo $overdueCount; ?></div>
            <div class="stat-label">Overdue Collection</div>
        </div>
        <?php endif; ?>
        <?php if ($zeroStockCount > 0): ?>
        <div class="stat-card stat-danger">
            <div class="stat-number"><?php echo $zeroStockCount; ?></div>
            <div class="stat-label">Out of Stock</div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Attention / Alerts Section -->
<div class="admin-section">
    <h2 class="section-heading">&#128276; Alerts</h2>
    <?php if (empty($alerts)): ?>
        <div class="empty-state empty-state-sm">
            <div class="empty-icon">&#128276;</div>
            <p>No alerts at the moment.</p>
            <p style="font-size:0.85rem; margin-top:4px;">All reservations and book records are currently up to date.</p>
        </div>
    <?php else: ?>
        <div class="alert-list-cards">
            <?php foreach ($alerts as $alert): ?>
                <div class="alert-card alert-card-<?php echo $alert['type']; ?>">
                    <div class="alert-card-icon"><?php echo $alert['icon']; ?></div>
                    <div class="alert-card-body">
                        <?php echo $alert['text']; ?>
                    </div>
                    <?php if ($alert['link']): ?>
                        <a href="<?php echo $alert['link']; ?>" class="btn btn-sm btn-outline">View</a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Quick Navigation -->
<h2 class="section-heading">Quick Actions</h2>
<div class="quick-links-grid">

    <a href="/TWT6223_Project/admin/manage_books.php" class="quick-link-card">
        <div class="ql-icon">&#128196;</div>
        <div class="ql-title">Manage Books</div>
        <div class="ql-desc">Add, edit, or remove book records</div>
    </a>

    <a href="/TWT6223_Project/admin/add_book.php" class="quick-link-card">
        <div class="ql-icon">&#10133;</div>
        <div class="ql-title">Add New Book</div>
        <div class="ql-desc">Register a new book in the library</div>
    </a>

    <a href="/TWT6223_Project/admin/manage_reservations.php" class="quick-link-card">
        <div class="ql-icon">&#128203;</div>
        <div class="ql-title">Manage Reservations</div>
        <div class="ql-desc">Approve, reject, claim, or return reservations</div>
    </a>

    <a href="/TWT6223_Project/admin/manage_announcements.php" class="quick-link-card">
        <div class="ql-icon">&#128227;</div>
        <div class="ql-title">Manage Announcements</div>
        <div class="ql-desc">Create and manage banners and notices</div>
    </a>

    <a href="/TWT6223_Project/auth/profile.php" class="quick-link-card">
        <div class="ql-icon"><img src="/TWT6223_Project/assets/images/homepage/profile.png" alt="My Profile"></div>
        <div class="ql-title">My Profile</div>
        <div class="ql-desc">Update admin details and profile photo</div>
    </a>

    <a href="#" class="quick-link-card quick-link-logout"
       onclick="openLogoutModal(); return false;">
        <div class="ql-icon"><img src="/TWT6223_Project/assets/images/homepage/logout.png" alt="Logout"></div>
        <div class="ql-title">Logout</div>
        <div class="ql-desc">Sign out of the admin panel</div>
    </a>

</div>

<!-- Recent Reservation Requests -->
<div class="admin-section">
    <h2 class="section-heading">&#128337; Recent Reservation Requests</h2>
    <?php if (empty($recentReservations)): ?>
        <div class="empty-state empty-state-sm">
            <div class="empty-icon">&#128203;</div>
            <p>No reservation requests yet.</p>
        </div>
    <?php else: ?>
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Book</th>
                        <th>User</th>
                        <th>Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentReservations as $rec): ?>
                        <tr class="row-<?php echo strtolower($rec['reservation_status']); ?>">
                            <td style="color:var(--text-muted);">#<?php echo (int)$rec['reservation_id']; ?></td>
                            <td>
                                <div style="font-weight:600;"><?php echo htmlspecialchars($rec['book_title']); ?></div>
                            </td>
                            <td>
                                <div style="font-weight:600;"><?php echo htmlspecialchars($rec['username']); ?></div>
                                <div class="res-user-info"><?php echo htmlspecialchars($rec['email']); ?></div>
                            </td>
                            <td class="date-cell"><?php echo date('d M Y, h:i A', strtotime($rec['reserved_date'])); ?></td>
                            <td>
                                <span class="badge badge-<?php echo strtolower($rec['reservation_status']); ?>">
                                    <?php echo $rec['reservation_status']; ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <a href="/TWT6223_Project/admin/manage_reservations.php" class="btn btn-outline btn-sm mt-2">View All Reservations</a>
    <?php endif; ?>
</div>

    </div><!-- /dashboard-content-inner -->
</section><!-- /dashboard-content-area -->

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
