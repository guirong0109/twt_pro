<?php
/**
 * Normal User Dashboard (Homepage after login)
 *
 * Layout: Welcome Banner → Featured Banner Carousel → Library Overview
 *         → Quick Actions → Library Notices + Recent Activity (two-col)
 *
 * Announcements are now stored in the `announcements` table.
 * Banners (announcement_type='banner') appear in the carousel.
 * Notices (announcement_type='notice') appear in the Library Notices list.
 */

require_once __DIR__ . '/includes/auth_check.php';

if ($_SESSION['role'] === 'admin') {
    header('Location: /TWT6223_Project/admin/dashboard.php');
    exit();
}

require_once __DIR__ . '/config/database.php';

$userId = (int)$_SESSION['user_id'];
$today  = date('Y-m-d');

// --- Statistics ---

$totalBooks = 0;
$r = $conn->query("SELECT COUNT(*) AS cnt FROM books");
if ($r) { $totalBooks = $r->fetch_assoc()['cnt']; }

$availablePhysical = 0;
$r = $conn->query("SELECT SUM(available_copies) AS cnt FROM books WHERE book_type IN ('physical','both')");
if ($r) {
    $row = $r->fetch_assoc();
    $availablePhysical = (int)($row['cnt'] ?? 0);
}

$digitalBooks = 0;
$r = $conn->query("SELECT COUNT(*) AS cnt FROM books WHERE book_type IN ('digital','both')");
if ($r) { $digitalBooks = $r->fetch_assoc()['cnt']; }

$activeCount = 0;
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS cnt FROM reservations
     WHERE user_id = ? AND reservation_status IN ('Pending','Approved','Claimed')"
);
$stmt->bind_param("i", $userId);
$stmt->execute();
$activeCount = $stmt->get_result()->fetch_assoc()['cnt'];
$stmt->close();

$pendingCount = 0;
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS cnt FROM reservations WHERE user_id = ? AND reservation_status = 'Pending'"
);
$stmt->bind_param("i", $userId);
$stmt->execute();
$pendingCount = $stmt->get_result()->fetch_assoc()['cnt'];
$stmt->close();

$approvedCount = 0;
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS cnt FROM reservations WHERE user_id = ? AND reservation_status = 'Approved'"
);
$stmt->bind_param("i", $userId);
$stmt->execute();
$approvedCount = $stmt->get_result()->fetch_assoc()['cnt'];
$stmt->close();

// --- Check if announcements table exists ---
$announcementsTableExists = false;
$check = $conn->query("SHOW TABLES LIKE 'announcements'");
if ($check && $check->num_rows > 0) {
    $announcementsTableExists = true;
}

// --- Banner Announcements for Carousel ---
$banners = [];
if ($announcementsTableExists) {
    $bannerSql = "SELECT id, title, content, image_path
                  FROM announcements
                  WHERE announcement_type = 'banner'
                    AND is_active = 1
                    AND (start_date IS NULL OR start_date <= ?)
                    AND (end_date IS NULL OR end_date >= ?)
                  ORDER BY display_order ASC, created_at DESC";
    $bStmt = $conn->prepare($bannerSql);
    $bStmt->bind_param("ss", $today, $today);
    $bStmt->execute();
    $banners = $bStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $bStmt->close();
}

// --- Notice Announcements ---
$notices = [];
if ($announcementsTableExists) {
    $noticeSql = "SELECT title, content, image_path
                  FROM announcements
                  WHERE announcement_type = 'notice'
                    AND is_active = 1
                    AND (start_date IS NULL OR start_date <= ?)
                    AND (end_date IS NULL OR end_date >= ?)
                  ORDER BY display_order ASC, created_at DESC";
    $nStmt = $conn->prepare($noticeSql);
    $nStmt->bind_param("ss", $today, $today);
    $nStmt->execute();
    $notices = $nStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $nStmt->close();
}

// Fallback notices if table is missing or no active notices
if (empty($notices)) {
    $notices = [
        ['title' => 'New Digital Books Available', 'content' => 'Explore our growing collection of digital books. Read online anytime, anywhere.',        'image_path' => 'assets/images/homepage/search.png'],
        ['title' => 'Pickup Reminder',             'content' => 'Please collect your approved books before the pickup deadline to avoid expiration.',       'image_path' => 'assets/images/homepage/reminder.png'],
        ['title' => 'Check Reservation Status',    'content' => 'Keep an eye on your reservation status. Approved books must be collected within 3 days.', 'image_path' => 'assets/images/homepage/booking.png'],
        ['title' => 'Online Reading Available',    'content' => 'Selected books offer online reading links. No reservation needed for digital titles.',     'image_path' => 'assets/images/homepage/world-wide-web.png'],
    ];
}

// --- Recent Activity: latest 5 ---
$recentActivity = [];
$actStmt = $conn->prepare(
    "SELECT r.reservation_id, r.reservation_status, r.reserved_date, r.approved_date,
            r.claimed_date, r.returned_date, r.cancelled_date, r.pickup_deadline,
            b.book_title, b.cover_image
     FROM reservations r
     JOIN books b ON r.book_id = b.book_id
     WHERE r.user_id = ?
     ORDER BY r.created_at DESC
     LIMIT 5"
);
$actStmt->bind_param("i", $userId);
$actStmt->execute();
$recentActivity = $actStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$actStmt->close();

$conn->close();

// --- Display name and avatar ---
$displayName = trim($_SESSION['full_name'] ?? '') !== ''
    ? $_SESSION['full_name']
    : ($_SESSION['username'] ?? 'User');
$avatarInitial = strtoupper(substr(trim($displayName), 0, 1)) ?: 'U';
$profilePhoto = $_SESSION['profile_photo'] ?? '';
$profilePhotoSrc = '';
if ($profilePhoto !== '') {
    $profilePhotoSrc = strpos($profilePhoto, 'http') === 0
        ? $profilePhoto
        : '/TWT6223_Project/' . ltrim($profilePhoto, '/');
}

// Fallback notice icons (cycled when a notice has no stored image_path)
$noticeIcons = [
    '/TWT6223_Project/assets/images/homepage/search.png',
    '/TWT6223_Project/assets/images/homepage/reminder.png',
    '/TWT6223_Project/assets/images/homepage/booking.png',
    '/TWT6223_Project/assets/images/homepage/world-wide-web.png',
];

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Welcome Banner -->
<div class="dashboard-welcome dashboard-welcome-user">
    <div class="dashboard-welcome-inner">
        <div class="welcome-content">
            <div class="welcome-avatar">
                <?php if ($profilePhotoSrc): ?>
                    <img src="<?php echo htmlspecialchars($profilePhotoSrc); ?>" alt="Profile photo">
                <?php else: ?>
                    <span class="welcome-avatar-initial"><?php echo htmlspecialchars($avatarInitial); ?></span>
                <?php endif; ?>
            </div>
            <div class="welcome-text">
                <h1>Welcome back, <?php echo htmlspecialchars($displayName); ?>!</h1>
                <p>Explore our digital library, read books online, or reserve a physical copy.</p>
            </div>
        </div>
    </div>
</div>

<!-- Featured Banner Carousel -->
<?php if (!empty($banners)): ?>
    <section class="carousel-section">
        <div class="carousel-container" id="bannerCarousel">
            <div class="carousel-track" id="carouselTrack">
                <?php foreach ($banners as $i => $banner): ?>
                    <?php
                    $hasImage = !empty($banner['image_path']);
                    $imgUrl   = '';
                    if ($hasImage) {
                        $imgUrl = '/TWT6223_Project/' . ltrim($banner['image_path'], '/');
                    }
                    ?>
                    <div class="carousel-slide <?php echo $hasImage ? 'has-image' : 'no-image'; ?>"
                         data-index="<?php echo $i; ?>">
                        <?php if ($hasImage): ?>
                            <!-- Blurred fill behind the poster — echoes the image colours
                                 so empty space on the sides blends with the theme -->
                            <img src="<?php echo htmlspecialchars($imgUrl); ?>"
                                 alt=""
                                 class="carousel-poster-bg"
                                 aria-hidden="true">
                            <img src="<?php echo htmlspecialchars($imgUrl); ?>"
                                 alt="<?php echo htmlspecialchars($banner['title']); ?>"
                                 class="carousel-poster">
                            <div class="carousel-caption">
                                <span class="carousel-caption-title"><?php echo htmlspecialchars($banner['title']); ?></span>
                            </div>
                        <?php else: ?>
                            <div class="carousel-fallback">
                                <h2><?php echo htmlspecialchars($banner['title']); ?></h2>
                                <p><?php echo nl2br(htmlspecialchars($banner['content'])); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (count($banners) > 1): ?>
                <button class="carousel-arrow prev" id="carouselPrev" aria-label="Previous slide">&#10094;</button>
                <button class="carousel-arrow next" id="carouselNext" aria-label="Next slide">&#10095;</button>
                <div class="carousel-dots" id="carouselDots">
                    <?php foreach ($banners as $i => $b): ?>
                        <button class="carousel-dot <?php echo $i === 0 ? 'active' : ''; ?>"
                                data-index="<?php echo $i; ?>"
                                aria-label="Go to slide <?php echo $i + 1; ?>"></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <?php if (count($banners) > 1): ?>
    <script>
    (function () {
        var track       = document.getElementById('carouselTrack');
        var prevBtn     = document.getElementById('carouselPrev');
        var nextBtn     = document.getElementById('carouselNext');
        var dots        = document.querySelectorAll('#carouselDots .carousel-dot');
        var container   = document.getElementById('bannerCarousel');
        var totalSlides = <?php echo count($banners); ?>;
        var current     = 0;
        var interval;
        var intervalMs  = 4500;

        function goTo(index) {
            if (index < 0) { index = totalSlides - 1; }
            if (index >= totalSlides) { index = 0; }
            current = index;
            track.style.transform = 'translateX(-' + (current * 100) + '%)';
            dots.forEach(function (dot, i) {
                dot.classList.toggle('active', i === current);
            });
        }

        function next() { goTo(current + 1); }
        function prev() { goTo(current - 1); }

        function startInterval() {
            stopInterval();
            interval = setInterval(next, intervalMs);
        }

        function stopInterval() {
            if (interval) { clearInterval(interval); interval = null; }
        }

        if (prevBtn) { prevBtn.addEventListener('click', function () { prev(); startInterval(); }); }
        if (nextBtn) { nextBtn.addEventListener('click', function () { next(); startInterval(); }); }

        dots.forEach(function (dot) {
            dot.addEventListener('click', function () {
                goTo(parseInt(this.getAttribute('data-index'), 10));
                startInterval();
            });
        });

        if (container) {
            container.addEventListener('mouseenter', stopInterval);
            container.addEventListener('mouseleave', startInterval);
        }

        var touchStartX = 0;
        var touchEndX = 0;
        if (container) {
            container.addEventListener('touchstart', function (e) {
                touchStartX = e.changedTouches[0].screenX;
            }, { passive: true });
            container.addEventListener('touchend', function (e) {
                touchEndX = e.changedTouches[0].screenX;
                var diff = touchStartX - touchEndX;
                if (Math.abs(diff) > 50) {
                    if (diff > 0) { next(); }
                    else { prev(); }
                    startInterval();
                }
            });
        }

        startInterval();
    })();
    </script>
    <?php endif; ?>

<?php else: ?>
    <div class="banner-static">
        <h2>Welcome to Digital Library</h2>
        <p>Explore our growing collection of digital and physical books. Reserve your copy today!</p>
    </div>
<?php endif; ?>

<!-- Dashboard Content Area: Library Overview -> Quick Actions -> Notices + Activity -->
<section class="dashboard-content-area">
    <div class="dashboard-content-inner">

<!-- Library Summary Stats -->
<h2 class="section-heading">Library Overview</h2>
<div class="stats-grid mb-4">
    <div class="stat-card">
        <div class="stat-number"><?php echo $totalBooks; ?></div>
        <div class="stat-label">Total Books in Library</div>
    </div>
    <div class="stat-card">
        <div class="stat-number"><?php echo $availablePhysical; ?></div>
        <div class="stat-label">Available Physical Copies</div>
    </div>
    <div class="stat-card">
        <div class="stat-number"><?php echo $digitalBooks; ?></div>
        <div class="stat-label">Digital Books Available</div>
    </div>
    <div class="stat-card stat-warning">
        <div class="stat-number"><?php echo $activeCount; ?></div>
        <div class="stat-label">My Active Reservations</div>
    </div>
</div>

<!-- My Reservation Quick Stats (drill-down of "My Active Reservations" above) -->
<?php if ($pendingCount > 0 || $approvedCount > 0): ?>
<h3 class="section-subheading">Reservation Status Breakdown</h3>
<div class="stats-grid mb-4">
    <?php if ($pendingCount > 0): ?>
    <div class="stat-card stat-warning">
        <div class="stat-number"><?php echo $pendingCount; ?></div>
        <div class="stat-label">Pending Approval</div>
    </div>
    <?php endif; ?>
    <?php if ($approvedCount > 0): ?>
    <div class="stat-card stat-success">
        <div class="stat-number"><?php echo $approvedCount; ?></div>
        <div class="stat-label">Ready to Collect</div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Quick Actions -->
<h2 class="section-heading">Quick Actions</h2>
<div class="quick-links-grid">

    <a href="/TWT6223_Project/books/book_list.php" class="quick-link-card">
        <div class="ql-icon"><img src="/TWT6223_Project/assets/images/homepage/search.png" alt="Browse Books" style="width:60px;height:60px;max-width:60px;max-height:60px;object-fit:contain;display:block;margin:0 auto;"></div>
        <div class="ql-title">Browse Books &amp; Search</div>
        <div class="ql-desc">Explore all books and search by title, author, or category</div>
    </a>

    <a href="/TWT6223_Project/reservations/my_reservations.php" class="quick-link-card">
        <div class="ql-icon"><img src="/TWT6223_Project/assets/images/homepage/booking.png" alt="My Reservations" style="width:60px;height:60px;max-width:60px;max-height:60px;object-fit:contain;display:block;margin:0 auto;"></div>
        <div class="ql-title">My Reservations</div>
        <div class="ql-desc">View and manage your reservation history</div>
    </a>

    <a href="/TWT6223_Project/auth/profile.php" class="quick-link-card">
        <div class="ql-icon"><img src="/TWT6223_Project/assets/images/homepage/profile.png" alt="My Profile" style="width:60px;height:60px;max-width:60px;max-height:60px;object-fit:contain;display:block;margin:0 auto;"></div>
        <div class="ql-title">My Profile</div>
        <div class="ql-desc">Update your contact details and profile photo</div>
    </a>

    <a href="#" class="quick-link-card quick-link-logout"
       onclick="openLogoutModal(); return false;">
        <div class="ql-icon"><img src="/TWT6223_Project/assets/images/homepage/logout.png" alt="Logout" style="width:60px;height:60px;max-width:60px;max-height:60px;object-fit:contain;display:block;margin:0 auto;"></div>
        <div class="ql-title">Logout</div>
        <div class="ql-desc">Sign out of your account</div>
    </a>

</div>

<!-- Two-column: Library Notices + Recent Activity -->
<div class="dashboard-two-col">
    <!-- Library Notices -->
    <section class="dashboard-section">
        <?php $notifV = filemtime(__DIR__ . '/assets/images/homepage/notification.png'); ?>
        <h2 class="section-heading"><img src="/TWT6223_Project/assets/images/homepage/notification.png?v=<?php echo $notifV; ?>" alt="Notices" class="section-heading-icon" width="20" height="20" style="width:20px;height:20px;max-width:20px;max-height:20px;object-fit:contain;"> Library Notices</h2>
        <div class="announcement-list">
            <?php foreach ($notices as $i => $notice): ?>
                <div class="announcement-item">
                    <?php
                    $iconSrc = !empty($notice['image_path'])
                        ? '/TWT6223_Project/' . $notice['image_path']
                        : $noticeIcons[$i % count($noticeIcons)];
                    ?>
                    <div class="announcement-icon"><img src="<?php echo htmlspecialchars($iconSrc); ?>" alt="notice icon"></div>
                    <div class="announcement-body">
                        <div class="announcement-title"><?php echo htmlspecialchars($notice['title']); ?></div>
                        <div class="announcement-text"><?php echo htmlspecialchars($notice['content']); ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Recent Activity -->
    <section class="dashboard-section">
        <h2 class="section-heading">&#128337; Recent Activity</h2>
        <?php if (empty($recentActivity)): ?>
            <div class="empty-state empty-state-sm">
                <div class="empty-icon">&#128203;</div>
                <p>No reservation activity yet. <a href="/TWT6223_Project/books/book_list.php">Browse books</a> to get started.</p>
            </div>
        <?php else: ?>
            <div class="activity-list">
                <?php foreach ($recentActivity as $act): ?>
                    <?php
                    switch ($act['reservation_status']) {
                        case 'Pending':   $statusIcon = '&#9203;'; $statusText = 'Reservation submitted for'; break;
                        case 'Approved':  $statusIcon = '&#9989;'; $statusText = 'Reservation approved for'; break;
                        case 'Claimed':   $statusIcon = '&#128214;'; $statusText = 'You collected'; break;
                        case 'Returned':  $statusIcon = '&#128230;'; $statusText = 'You returned'; break;
                        case 'Cancelled': $statusIcon = '&#10060;'; $statusText = 'Cancelled reservation for'; break;
                        case 'Rejected':  $statusIcon = '&#10060;'; $statusText = 'Reservation rejected for'; break;
                        case 'Expired':   $statusIcon = '&#9203;'; $statusText = 'Reservation expired for'; break;
                        default:          $statusIcon = '&#128203;'; $statusText = 'Updated reservation for';
                    }

                    $activityDate = $act['reserved_date'];
                    if ($act['reservation_status'] === 'Approved' && !empty($act['approved_date'])) {
                        $activityDate = $act['approved_date'];
                    } elseif ($act['reservation_status'] === 'Claimed' && !empty($act['claimed_date'])) {
                        $activityDate = $act['claimed_date'];
                    } elseif ($act['reservation_status'] === 'Returned' && !empty($act['returned_date'])) {
                        $activityDate = $act['returned_date'];
                    } elseif ($act['reservation_status'] === 'Cancelled' && !empty($act['cancelled_date'])) {
                        $activityDate = $act['cancelled_date'];
                    }
                    ?>
                    <div class="activity-item">
                        <div class="activity-icon"><?php echo $statusIcon; ?></div>
                        <div class="activity-body">
                            <div class="activity-desc">
                                <?php echo $statusText; ?>
                                <strong><?php echo htmlspecialchars($act['book_title']); ?></strong>
                            </div>
                            <div class="activity-meta">
                                <span class="badge badge-<?php echo strtolower($act['reservation_status']); ?>"><?php echo $act['reservation_status']; ?></span>
                                <span class="activity-date"><?php echo date('d M Y, h:i A', strtotime($activityDate)); ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if (count($recentActivity) >= 5): ?>
                <a href="/TWT6223_Project/reservations/my_reservations.php" class="btn btn-outline btn-sm mt-2">View All Activity</a>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>

    </div><!-- /dashboard-content-inner -->
</section><!-- /dashboard-content-area -->

<?php require_once __DIR__ . '/includes/footer.php'; ?>
