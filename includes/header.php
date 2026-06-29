<?php
/**
 * Common Page Header
 *
 * Include at the top of standard application pages. Auth pages keep their own
 * layout because they use a full-screen video background.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$basePath = '/TWT6223_Project';
$fullTitle = isset($pageTitle)
    ? htmlspecialchars($pageTitle) . ' - Digital Library'
    : 'Digital Library - Book Reservation System';

$currentUri = $_SERVER['REQUEST_URI'] ?? '';
$isLoggedIn = isset($_SESSION['user_id']);
$isAdmin = $isLoggedIn && ($_SESSION['role'] ?? '') === 'admin';
$displayName = trim($_SESSION['full_name'] ?? '') !== ''
    ? $_SESSION['full_name']
    : ($_SESSION['username'] ?? 'Account');
$avatarInitial = strtoupper(substr(trim($displayName), 0, 1)) ?: 'U';
$profilePhoto = $_SESSION['profile_photo'] ?? '';
$profilePhotoSrc = '';

if ($profilePhoto !== '') {
    $profilePhotoSrc = strpos($profilePhoto, 'http') === 0
        ? $profilePhoto
        : $basePath . '/' . ltrim($profilePhoto, '/');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $fullTitle; ?></title>
    <link rel="stylesheet" href="<?php echo $basePath; ?>/assets/css/style.css">

    <?php if (isset($extraCss) && is_array($extraCss)): ?>
        <?php foreach ($extraCss as $cssFile): ?>
            <link rel="stylesheet" href="<?php echo $basePath; ?>/assets/css/<?php echo htmlspecialchars($cssFile); ?>.css">
        <?php endforeach; ?>
    <?php endif; ?>
</head>
<body>

<nav class="navbar">
    <div class="navbar-container">
        <a href="<?php echo $isAdmin ? $basePath . '/admin/dashboard.php' : $basePath . '/index.php'; ?>" class="navbar-brand">
            <span class="brand-icon" aria-hidden="true"><span></span></span>
            <span>Digital Library</span>
        </a>

        <button class="navbar-toggle" id="navbarToggle" aria-label="Toggle navigation" type="button">
            <span></span><span></span><span></span>
        </button>

        <ul class="navbar-links" id="navbarLinks">
            <?php if ($isLoggedIn): ?>
                <?php if ($isAdmin): ?>
                    <?php
                    $isAdminDash = strpos($currentUri, '/admin/dashboard.php') !== false;
                    $isAdminBooks = strpos($currentUri, '/admin/manage_books.php') !== false
                        || strpos($currentUri, '/admin/add_book.php') !== false
                        || strpos($currentUri, '/admin/edit_book.php') !== false
                        || strpos($currentUri, '/admin/delete_book.php') !== false;
                    $isAdminRes = strpos($currentUri, '/admin/manage_reservations.php') !== false;
                    $isAdminAnn = strpos($currentUri, '/admin/manage_announcements.php') !== false
                        || strpos($currentUri, '/admin/announcement_form.php') !== false;
                    $isProfile = strpos($currentUri, '/auth/profile.php') !== false;
                    ?>
                    <li><a href="<?php echo $basePath; ?>/admin/dashboard.php" class="<?php echo $isAdminDash ? 'active' : ''; ?>">Dashboard</a></li>
                    <li><a href="<?php echo $basePath; ?>/admin/manage_books.php" class="<?php echo $isAdminBooks ? 'active' : ''; ?>">Manage Books</a></li>
                    <li><a href="<?php echo $basePath; ?>/admin/manage_reservations.php" class="<?php echo $isAdminRes ? 'active' : ''; ?>">Reservations</a></li>
                    <li><a href="<?php echo $basePath; ?>/admin/manage_announcements.php" class="<?php echo $isAdminAnn ? 'active' : ''; ?>">Announcements</a></li>
                    <li class="navbar-divider"></li>
                    <li>
                        <a href="<?php echo $basePath; ?>/auth/profile.php" class="navbar-profile <?php echo $isProfile ? 'active' : ''; ?>">
                            <span class="avatar avatar-sm">
                                <?php if ($profilePhotoSrc): ?>
                                    <img src="<?php echo htmlspecialchars($profilePhotoSrc); ?>" alt="">
                                <?php else: ?>
                                    <?php echo htmlspecialchars($avatarInitial); ?>
                                <?php endif; ?>
                            </span>
                            <span><?php echo htmlspecialchars($displayName); ?></span>
                        </a>
                    </li>
                    <li><a href="#" class="btn-nav-logout" onclick="openLogoutModal(); return false;">Logout</a></li>
                <?php else: ?>
                    <?php
                    $isHome = strpos($currentUri, '/index.php') !== false
                        || rtrim($currentUri, '/') === $basePath;
                    $isBrowse = strpos($currentUri, '/books/book_list.php') !== false
                        || strpos($currentUri, '/books/book_details.php') !== false
                        || strpos($currentUri, '/books/search_book.php') !== false;
                    $isMyRes = strpos($currentUri, '/reservations/') !== false;
                    $isProfile = strpos($currentUri, '/auth/profile.php') !== false;
                    ?>
                    <li><a href="<?php echo $basePath; ?>/index.php" class="<?php echo $isHome ? 'active' : ''; ?>">Home</a></li>
                    <li><a href="<?php echo $basePath; ?>/books/book_list.php" class="<?php echo $isBrowse ? 'active' : ''; ?>">Browse Books &amp; Search</a></li>
                    <li><a href="<?php echo $basePath; ?>/reservations/my_reservations.php" class="<?php echo $isMyRes ? 'active' : ''; ?>">My Reservations</a></li>
                    <li class="navbar-divider"></li>
                    <li>
                        <a href="<?php echo $basePath; ?>/auth/profile.php" class="navbar-profile <?php echo $isProfile ? 'active' : ''; ?>">
                            <span class="avatar avatar-sm">
                                <?php if ($profilePhotoSrc): ?>
                                    <img src="<?php echo htmlspecialchars($profilePhotoSrc); ?>" alt="">
                                <?php else: ?>
                                    <?php echo htmlspecialchars($avatarInitial); ?>
                                <?php endif; ?>
                            </span>
                            <span><?php echo htmlspecialchars($displayName); ?></span>
                        </a>
                    </li>
                    <li><a href="#" class="btn-nav-logout" onclick="openLogoutModal(); return false;">Logout</a></li>
                <?php endif; ?>
            <?php else: ?>
                <li><a href="<?php echo $basePath; ?>/auth/login.php">Login</a></li>
                <li><a href="<?php echo $basePath; ?>/auth/register.php" class="btn-nav-register">Register</a></li>
            <?php endif; ?>
        </ul>
    </div>
</nav>

<div class="toast-container" id="toastContainer">
    <?php if (isset($_SESSION['flash_success'])): ?>
        <div class="toast toast-success">
            <div class="toast-icon">&#10003;</div>
            <div class="toast-body">
                <div class="toast-title">Success</div>
                <div class="toast-msg"><?php echo htmlspecialchars($_SESSION['flash_success']); unset($_SESSION['flash_success']); ?></div>
            </div>
            <button class="toast-close" onclick="dismissToast(this.closest('.toast'))" aria-label="Close">&times;</button>
            <div class="toast-progress"></div>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['flash_error'])): ?>
        <div class="toast toast-error">
            <div class="toast-icon">!</div>
            <div class="toast-body">
                <div class="toast-title">Error</div>
                <div class="toast-msg"><?php echo htmlspecialchars($_SESSION['flash_error']); unset($_SESSION['flash_error']); ?></div>
            </div>
            <button class="toast-close" onclick="dismissToast(this.closest('.toast'))" aria-label="Close">&times;</button>
            <div class="toast-progress"></div>
        </div>
    <?php endif; ?>
</div>

<script>
// Toasts are rendered by PHP flash messages, then dismissed with a small CSS animation.
function dismissToast(toastEl) {
    if (!toastEl) return;
    toastEl.classList.add('toast-hiding');
    setTimeout(function () {
        if (toastEl.parentElement) {
            toastEl.parentElement.removeChild(toastEl);
        }
    }, 380);
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.toast').forEach(function (toast) {
        setTimeout(function () { dismissToast(toast); }, 4000);
    });
});
</script>

<div class="modal-overlay" id="logoutModal" role="dialog" aria-modal="true" aria-labelledby="logoutModalTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="logoutModalTitle">Confirm Logout</h3>
        </div>
        <div class="modal-body">
            Are you sure you want to log out of Digital Library?
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" type="button" onclick="closeLogoutModal()">Stay Logged In</button>
            <a href="<?php echo $basePath; ?>/auth/logout.php" class="btn btn-danger">Yes, Logout</a>
        </div>
    </div>
</div>

<script>
function openLogoutModal() {
    var modal = document.getElementById('logoutModal');
    if (modal) {
        modal.classList.add('active');
    }
}
function closeLogoutModal() {
    var modal = document.getElementById('logoutModal');
    if (modal) {
        modal.classList.remove('active');
    }
}
document.addEventListener('DOMContentLoaded', function () {
    var overlay = document.getElementById('logoutModal');
    if (overlay) {
        overlay.addEventListener('click', function (event) {
            if (event.target === overlay) {
                closeLogoutModal();
            }
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeLogoutModal();
        }
    });
});
</script>

<main class="main-content">
