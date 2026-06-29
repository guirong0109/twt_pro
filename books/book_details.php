<?php
/**
 * Book Details Page
 *
 * Displays full information about a single book:
 *   - Cover image (or placeholder)
 *   - Title, author, ISBN, category, description
 *   - Total / available physical copies
 *   - "Read Online" button (if the book has a digital link)
 *   - "Reserve This Book" button (if physical copies are available)
 *
 * Clicking "Reserve This Book" submits a form to reserve_book.php.
 * Available copies are NOT decreased here - that happens when admin approves.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// --- Get book ID from URL ---
$bookId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($bookId <= 0) {
    // No valid ID supplied - go back to book list
    header('Location: /TWT6223_Project/books/book_list.php');
    exit();
}

// --- Fetch book from database ---
$stmt = $conn->prepare(
    "SELECT book_id, book_title, author, isbn, category, description, cover_image,
            book_type, total_copies, available_copies, online_book_url
     FROM books WHERE book_id = ?"
);
$stmt->bind_param("i", $bookId);
$stmt->execute();
$book = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$book) {
    // Book not found
    $conn->close();
    $_SESSION['flash_error'] = 'Book not found.';
    header('Location: /TWT6223_Project/books/book_list.php');
    exit();
}

// --- Check if the logged-in user already has an active reservation for this book ---
$alreadyReserved    = false;
$atReservationLimit = false;

if (isset($_SESSION['user_id'])) {
    // Check for existing reservation on this specific book
    $checkStmt = $conn->prepare(
        "SELECT reservation_id FROM reservations
         WHERE user_id = ? AND book_id = ?
         AND reservation_status IN ('Pending','Approved','Claimed')"
    );
    $checkStmt->bind_param("ii", $_SESSION['user_id'], $bookId);
    $checkStmt->execute();
    $checkStmt->store_result();
    $alreadyReserved = ($checkStmt->num_rows > 0);
    $checkStmt->close();

    // Check total active reservations across ALL books (limit = 3)
    $limitStmt = $conn->prepare(
        "SELECT COUNT(*) AS cnt FROM reservations
         WHERE user_id = ? AND reservation_status IN ('Pending','Approved','Claimed')"
    );
    $limitStmt->bind_param("i", $_SESSION['user_id']);
    $limitStmt->execute();
    $totalActive = $limitStmt->get_result()->fetch_assoc()['cnt'];
    $limitStmt->close();
    $atReservationLimit = ($totalActive >= 3);
}

$conn->close();

// --- Cover image source ---
$coverSrc = '';
if (!empty($book['cover_image'])) {
    $coverSrc = strpos($book['cover_image'], 'http') === 0
        ? $book['cover_image']
        : '/TWT6223_Project/' . $book['cover_image'];
}

// --- Flags for button display ---
$hasDigital  = !empty($book['online_book_url']);
$hasPhysical = in_array($book['book_type'], ['physical', 'both'], true);
$isAvailable = $hasPhysical && ($book['available_copies'] > 0);

$pageTitle = $book['book_title'];
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumb back link -->
<a href="/TWT6223_Project/books/book_list.php" class="back-link">&#8592; Back to Book List</a>

<!-- Book Detail Layout: cover on the left, info on the right -->
<div class="book-detail-layout">

    <!-- LEFT: Cover Image -->
    <div class="book-detail-cover">
        <?php if ($coverSrc): ?>
            <img
                src="<?php echo htmlspecialchars($coverSrc); ?>"
                alt="<?php echo htmlspecialchars($book['book_title']); ?>"
            >
        <?php else: ?>
            <div class="book-cover-placeholder">
                <?php echo htmlspecialchars(mb_strtoupper(mb_substr($book['book_title'], 0, 1))); ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- RIGHT: Book Information -->
    <div class="book-detail-info">

        <!-- Title & Author -->
        <h1><?php echo htmlspecialchars($book['book_title']); ?></h1>
        <p class="book-detail-author">by <?php echo htmlspecialchars($book['author']); ?></p>

        <!-- Type & Availability Badges -->
        <div class="book-detail-badges">
            <?php if ($book['book_type'] === 'physical'): ?>
                <span class="badge badge-physical">Physical Book</span>
            <?php elseif ($book['book_type'] === 'digital'): ?>
                <span class="badge badge-digital">Digital Book</span>
            <?php else: ?>
                <span class="badge badge-physical">Physical</span>
                <span class="badge badge-digital">Digital</span>
            <?php endif; ?>

            <?php if ($isAvailable): ?>
                <span class="badge badge-available">&#10003; Available to Reserve</span>
            <?php elseif ($hasPhysical): ?>
                <span class="badge badge-unavailable">No Copies Available</span>
            <?php endif; ?>
        </div>

        <!-- Book Meta Info -->
        <ul class="book-meta-list">
            <?php if (!empty($book['isbn'])): ?>
                <li>
                    <span class="book-meta-label">ISBN</span>
                    <span><?php echo htmlspecialchars($book['isbn']); ?></span>
                </li>
            <?php endif; ?>
            <?php if (!empty($book['category'])): ?>
                <li>
                    <span class="book-meta-label">Category</span>
                    <span><?php echo htmlspecialchars($book['category']); ?></span>
                </li>
            <?php endif; ?>
            <?php if ($hasPhysical): ?>
                <li>
                    <span class="book-meta-label">Physical Copies</span>
                    <span>
                        <strong><?php echo $book['available_copies']; ?></strong>
                        of <?php echo $book['total_copies']; ?> available
                    </span>
                </li>
            <?php endif; ?>
        </ul>

        <!-- Description -->
        <?php if (!empty($book['description'])): ?>
            <div class="book-description">
                <?php echo nl2br(htmlspecialchars($book['description'])); ?>
            </div>
        <?php endif; ?>

        <!-- Action Buttons -->
        <div class="book-action-buttons" id="reserve">

            <!-- Read Online button (only if digital link exists) -->
            <?php if ($hasDigital): ?>
                <a href="<?php echo htmlspecialchars($book['online_book_url']); ?>"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="btn btn-success">
                    &#128214; Read Online
                </a>
            <?php endif; ?>

            <!-- Reserve button (only for physical books with available copies) -->
            <?php if ($hasPhysical): ?>
                <?php if (!isset($_SESSION['user_id'])): ?>
                    <!-- Not logged in: prompt to login -->
                    <a href="/TWT6223_Project/auth/login.php" class="btn btn-primary">
                        &#128274; Login to Reserve
                    </a>

                <?php elseif ($alreadyReserved): ?>
                    <!-- Already has an active reservation for this book -->
                    <span class="btn btn-secondary btn-static">
                        &#10003; Already Reserved
                    </span>
                    <a href="/TWT6223_Project/reservations/my_reservations.php" class="btn btn-outline">
                        View My Reservations
                    </a>

                <?php elseif ($atReservationLimit): ?>
                    <!-- User has reached the 3-book active reservation limit -->
                    <span class="btn btn-secondary btn-static btn-static-muted">
                        &#128683; Reservation Limit Reached
                    </span>
                    <a href="/TWT6223_Project/reservations/my_reservations.php" class="btn btn-outline">
                        View My Reservations
                    </a>

                <?php elseif ($isAvailable): ?>
                    <!-- Has available copies - show reserve form -->
                    <form method="POST" action="/TWT6223_Project/reservations/reserve_book.php" id="reserveForm">
                        <input type="hidden" name="book_id" value="<?php echo (int)$book['book_id']; ?>">
                        <button type="submit" class="btn btn-primary" id="reserveBtn">
                            &#128203; Reserve This Book
                        </button>
                    </form>

                <?php else: ?>
                    <!-- No copies available -->
                    <span class="btn btn-secondary btn-static btn-static-muted">
                        &#128683; Currently Unavailable
                    </span>
                <?php endif; ?>
            <?php endif; ?>

        </div><!-- end .book-action-buttons -->

        <?php if ($hasPhysical && $isAvailable && isset($_SESSION['user_id']) && !$alreadyReserved && !$atReservationLimit): ?>
            <p class="form-hint mt-2 help-muted">
                Reserving this book will create a <strong>Pending</strong> request.
                Available copies are updated only after an administrator approves your request.
            </p>
        <?php elseif ($atReservationLimit && !$alreadyReserved): ?>
            <p class="form-hint mt-2 help-danger">
                You have <strong>3 active reservations</strong> (Pending / Approved / Claimed).
                You can reserve another book once one of your current books is returned.
            </p>
        <?php endif; ?>

    </div><!-- end .book-detail-info -->

</div><!-- end .book-detail-layout -->

<!-- Reserve Confirmation Modal -->
<div class="modal-overlay" id="reserveModal" role="dialog" aria-modal="true" aria-labelledby="reserveModalTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="reserveModalTitle">Reserve This Book</h3>
        </div>
        <div class="modal-body">
            Submit a reservation request for <strong><?php echo htmlspecialchars($book['book_title']); ?></strong>?
            Your request will be Pending until a librarian approves it.
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeReserveModal()">Not Now</button>
            <button type="button" class="btn btn-primary" onclick="confirmReserve()">Submit Request</button>
        </div>
    </div>
</div>

<script src="/TWT6223_Project/assets/js/books.js"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
