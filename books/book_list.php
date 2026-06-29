<?php
/**
 * Book Catalogue Page
 *
 * This page combines Browse Books and Search Books into one catalogue.
 * - Empty keyword: show every book.
 * - Keyword entered: search by all fields, title, author, or category.
 * - Search suggestions are loaded by assets/js/books.js from search_suggestions.php.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

$keyword = trim($_GET['keyword'] ?? '');
$searchBy = $_GET['search_by'] ?? 'all';

$allowedSearchFields = [
    'all' => 'All Fields',
    'title' => 'Title',
    'author' => 'Author',
    'category' => 'Category',
];

if (!array_key_exists($searchBy, $allowedSearchFields)) {
    $searchBy = 'all';
}

$books = [];
$searched = ($keyword !== '');

$baseSelect = "SELECT book_id, book_title, author, category, book_type, total_copies,
                      available_copies, cover_image, online_book_url
               FROM books";

if ($keyword === '') {
    $result = $conn->query($baseSelect . " ORDER BY book_title ASC");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $books[] = $row;
        }
    }
} else {
    $likeKeyword = '%' . $keyword . '%';

    if ($searchBy === 'title') {
        $stmt = $conn->prepare($baseSelect . " WHERE book_title LIKE ? ORDER BY book_title ASC");
        $stmt->bind_param("s", $likeKeyword);
    } elseif ($searchBy === 'author') {
        $stmt = $conn->prepare($baseSelect . " WHERE author LIKE ? ORDER BY book_title ASC");
        $stmt->bind_param("s", $likeKeyword);
    } elseif ($searchBy === 'category') {
        $stmt = $conn->prepare($baseSelect . " WHERE category LIKE ? ORDER BY book_title ASC");
        $stmt->bind_param("s", $likeKeyword);
    } else {
        $stmt = $conn->prepare(
            $baseSelect . " WHERE book_title LIKE ? OR author LIKE ? OR category LIKE ?
                            ORDER BY book_title ASC"
        );
        $stmt->bind_param("sss", $likeKeyword, $likeKeyword, $likeKeyword);
    }

    if (isset($stmt)) {
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $books[] = $row;
        }
        $stmt->close();
    }
}

$conn->close();

function getBookCoverSrc(array $book): string
{
    if (empty($book['cover_image'])) {
        return '';
    }

    if (strpos($book['cover_image'], 'http') === 0) {
        return $book['cover_image'];
    }

    return '/TWT6223_Project/' . ltrim($book['cover_image'], '/');
}

function getBookInitial(string $title): string
{
    $title = trim($title);
    return $title !== '' ? strtoupper(substr($title, 0, 1)) : 'B';
}

function getBookTypeLabel(string $type): string
{
    if ($type === 'physical') {
        return 'Physical';
    }

    if ($type === 'digital') {
        return 'Digital';
    }

    return 'Physical + Digital';
}

function getBookTypeBadgeClass(string $type): string
{
    return $type === 'both' ? 'badge-both' : 'badge-' . $type;
}

$resultCount = count($books);
$pageTitle = 'Book Catalogue';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header catalogue-header">
    <div>
        <h1>Book Catalogue</h1>
        <p>
            <?php if ($searched): ?>
                <?php echo $resultCount; ?> result<?php echo $resultCount !== 1 ? 's' : ''; ?>
                for "<?php echo htmlspecialchars($keyword); ?>"
            <?php else: ?>
                Browse every physical and digital title in the library.
            <?php endif; ?>
        </p>
    </div>
    <a href="/TWT6223_Project/reservations/my_reservations.php" class="btn btn-outline">
        My Reservations
    </a>
</div>

<section class="catalogue-toolbar" id="catalogueSearch" aria-label="Book catalogue search">
    <form method="GET" action="/TWT6223_Project/books/book_list.php#catalogueSearch" id="catalogueSearchForm" novalidate>
        <div class="search-bar catalogue-search-bar">
            <div class="search-input-wrap">
                <label for="keyword" class="sr-only">Search keyword</label>
                <input
                    type="text"
                    name="keyword"
                    id="keyword"
                    class="form-input"
                    placeholder="Search by title, author, or category..."
                    value="<?php echo htmlspecialchars($keyword); ?>"
                    autocomplete="off"
                    data-suggestions-url="/TWT6223_Project/books/search_suggestions.php"
                    aria-describedby="searchHelp"
                >
                <div class="suggestion-list" id="suggestionList" role="listbox" aria-label="Search suggestions"></div>
            </div>

            <label for="search_by" class="sr-only">Search type</label>
            <select name="search_by" id="search_by" class="form-select">
                <?php foreach ($allowedSearchFields as $value => $label): ?>
                    <option value="<?php echo $value; ?>" <?php echo $searchBy === $value ? 'selected' : ''; ?>>
                        <?php echo $label; ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn btn-primary">Search</button>
            <?php if ($searched): ?>
                <a href="/TWT6223_Project/books/book_list.php" class="btn btn-secondary">Clear</a>
            <?php endif; ?>
        </div>
        <p class="form-hint" id="searchHelp">
            Leave the keyword empty to show all books. Suggestions come from the current library records.
        </p>
    </form>
</section>

<?php if (empty($books)): ?>
    <div class="empty-state empty-card">
        <div class="empty-icon">No Results</div>
        <?php if ($searched): ?>
            <h2>No books matched your search.</h2>
            <p>Try another title, author, or category.</p>
            <a href="/TWT6223_Project/books/book_list.php" class="btn btn-primary mt-2">Browse All Books</a>
        <?php else: ?>
            <h2>No books available yet.</h2>
            <p>The catalogue is empty. Please check back later.</p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="catalogue-summary">
        <span><?php echo $resultCount; ?> book<?php echo $resultCount !== 1 ? 's' : ''; ?> shown</span>
        <?php if ($searched): ?>
            <span>Search type: <?php echo htmlspecialchars($allowedSearchFields[$searchBy]); ?></span>
        <?php else: ?>
            <span>Showing the full catalogue</span>
        <?php endif; ?>
    </div>

    <div class="book-grid catalogue-grid">
        <?php foreach ($books as $book): ?>
            <?php
            $coverSrc = getBookCoverSrc($book);
            $hasDigital = !empty($book['online_book_url']);
            $hasPhysical = in_array($book['book_type'], ['physical', 'both'], true);
            $isAvailable = ($book['book_type'] === 'digital') || ((int)$book['available_copies'] > 0);
            $detailsUrl = '/TWT6223_Project/books/book_details.php?id=' . (int)$book['book_id'];
            ?>

            <article class="book-card catalogue-card">
                <a href="<?php echo $detailsUrl; ?>" class="book-cover-link" aria-label="View details for <?php echo htmlspecialchars($book['book_title']); ?>">
                    <div class="book-cover-wrapper">
                        <?php if ($coverSrc): ?>
                            <img
                                src="<?php echo htmlspecialchars($coverSrc); ?>"
                                alt="<?php echo htmlspecialchars($book['book_title']); ?>"
                                class="book-cover-img"
                                loading="lazy"
                            >
                        <?php else: ?>
                            <div class="book-cover-placeholder">
                                <?php echo htmlspecialchars(getBookInitial($book['book_title'])); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </a>

                <div class="book-card-info">
                    <div class="book-card-category"><?php echo htmlspecialchars($book['category'] ?: 'General'); ?></div>
                    <h2 class="book-card-title">
                        <a href="<?php echo $detailsUrl; ?>"><?php echo htmlspecialchars($book['book_title']); ?></a>
                    </h2>
                    <div class="book-card-author">by <?php echo htmlspecialchars($book['author']); ?></div>

                    <div class="book-card-badges">
                        <span class="badge <?php echo getBookTypeBadgeClass($book['book_type']); ?>">
                            <?php echo getBookTypeLabel($book['book_type']); ?>
                        </span>
                        <?php if ($isAvailable): ?>
                            <span class="badge badge-available">Available</span>
                        <?php else: ?>
                            <span class="badge badge-unavailable">Unavailable</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($hasPhysical): ?>
                        <p class="book-card-copies">
                            <?php echo (int)$book['available_copies']; ?> of <?php echo (int)$book['total_copies']; ?> physical copies available
                        </p>
                    <?php else: ?>
                        <p class="book-card-copies">Digital access available online</p>
                    <?php endif; ?>
                </div>

                <div class="book-card-actions">
                    <a href="<?php echo $detailsUrl; ?>" class="btn btn-sm btn-outline">View Details</a>
                    <?php if ($hasDigital): ?>
                        <a href="<?php echo htmlspecialchars($book['online_book_url']); ?>"
                           class="btn btn-sm btn-success"
                           target="_blank"
                           rel="noopener noreferrer">Read Online</a>
                    <?php endif; ?>
                    <?php if ($hasPhysical && (int)$book['available_copies'] > 0): ?>
                        <a href="<?php echo $detailsUrl; ?>#reserve" class="btn btn-sm btn-primary">Reserve</a>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script src="/TWT6223_Project/assets/js/books.js"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
