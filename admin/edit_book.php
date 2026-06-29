<?php
/**
 * Admin — Edit Book
 *
 * Loads an existing book's details and allows the admin to update them.
 * Cover image: admin can upload a new file, paste a new URL, or keep
 * the existing cover image by leaving both blank.
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';

$errors   = [];
$book     = null;
$bookId   = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// If a POST was submitted, read the ID from POST instead (for re-display after error)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bookId = isset($_POST['book_id']) ? (int)$_POST['book_id'] : 0;
}

if ($bookId <= 0) {
    $_SESSION['flash_error'] = 'Invalid book ID.';
    header('Location: /TWT6223_Project/admin/manage_books.php');
    exit();
}

// --- Fetch the current book record ---
$fetchStmt = $conn->prepare(
    "SELECT book_id, book_title, author, isbn, category, description, cover_image,
            book_type, total_copies, available_copies, online_book_url
     FROM books WHERE book_id = ?"
);
$fetchStmt->bind_param("i", $bookId);
$fetchStmt->execute();
$book = $fetchStmt->get_result()->fetch_assoc();
$fetchStmt->close();

if (!$book) {
    $conn->close();
    $_SESSION['flash_error'] = 'Book not found.';
    header('Location: /TWT6223_Project/admin/manage_books.php');
    exit();
}

// Use a separate array for form display values (pre-filled from POST or DB)
$formData = ($_SERVER['REQUEST_METHOD'] === 'POST') ? [
    'title'            => trim($_POST['title']            ?? ''),
    'author'           => trim($_POST['author']           ?? ''),
    'isbn'             => trim($_POST['isbn']             ?? ''),
    'category'         => trim($_POST['category']         ?? ''),
    'description'      => trim($_POST['description']      ?? ''),
    'type'             => $_POST['type']                  ?? 'physical',
    'total_copies'     => trim($_POST['total_copies']     ?? ''),
    'available_copies' => trim($_POST['available_copies'] ?? ''),
    'online_book_url'  => trim($_POST['online_book_url']  ?? ''),
    'cover_image_url'  => trim($_POST['cover_image_url']  ?? ''),
] : [
    'title'            => $book['book_title'],
    'author'           => $book['author'],
    'isbn'             => $book['isbn']             ?? '',
    'category'         => $book['category']         ?? '',
    'description'      => $book['description']      ?? '',
    'type'             => $book['book_type'],
    'total_copies'     => $book['total_copies'],
    'available_copies' => $book['available_copies'],
    'online_book_url'  => $book['online_book_url']  ?? '',
    'cover_image_url'  => '',
];

// --- Handle form submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validation
    if ($formData['title'] === '') { $errors[] = 'Book title is required.'; }
    if ($formData['author'] === '') { $errors[] = 'Author name is required.'; }

    $allowedTypes = ['physical', 'digital', 'both'];
    if (!in_array($formData['type'], $allowedTypes, true)) {
        $errors[] = 'Invalid book type.';
    }

    if ($formData['type'] !== 'digital') {
        if (!is_numeric($formData['total_copies']) || (int)$formData['total_copies'] < 1) {
            $errors[] = 'Total copies must be a positive number.';
        }
        if (!is_numeric($formData['available_copies']) || (int)$formData['available_copies'] < 0) {
            $errors[] = 'Available copies must be 0 or more.';
        }
        if (empty($errors) && (int)$formData['available_copies'] > (int)$formData['total_copies']) {
            $errors[] = 'Available copies cannot exceed total copies.';
        }
    } else {
        $formData['total_copies']     = 0;
        $formData['available_copies'] = 0;
    }

    // For digital or both: an online URL is required
    if (in_array($formData['type'], ['digital', 'both'], true)) {
        if ($formData['online_book_url'] === '') {
            $errors[] = 'An online book URL is required for digital books.';
        } elseif (!filter_var($formData['online_book_url'], FILTER_VALIDATE_URL)) {
            $errors[] = 'Please enter a valid URL for the online book link.';
        }
    }

    // --- Handle cover image update ---
    // Default: keep the existing cover image
    $newCoverImage = $book['cover_image'];

    if (isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] === UPLOAD_ERR_OK) {
        // New file uploaded
        $uploadDir = __DIR__ . '/../assets/images/covers/';
        if (!is_dir($uploadDir)) { mkdir($uploadDir, 0755, true); }

        $allowedMimes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
        $fileMime     = mime_content_type($_FILES['cover_image']['tmp_name']);

        if (!in_array($fileMime, $allowedMimes, true)) {
            $errors[] = 'Cover image must be a JPEG, PNG, GIF, or WebP file.';
        } elseif ($_FILES['cover_image']['size'] > 5 * 1024 * 1024) {
            $errors[] = 'Cover image must not exceed 5 MB.';
        } else {
            $ext     = pathinfo($_FILES['cover_image']['name'], PATHINFO_EXTENSION);
            $newName = 'cover_' . uniqid() . '.' . strtolower($ext);
            if (move_uploaded_file($_FILES['cover_image']['tmp_name'], $uploadDir . $newName)) {
                $newCoverImage = 'assets/images/covers/' . $newName;
            } else {
                $errors[] = 'Failed to save the uploaded image. Check folder permissions.';
            }
        }

    } elseif ($formData['cover_image_url'] !== '') {
        // New URL provided
        if (!filter_var($formData['cover_image_url'], FILTER_VALIDATE_URL)) {
            $errors[] = 'Please enter a valid URL for the cover image.';
        } else {
            $newCoverImage = $formData['cover_image_url'];
        }
    }
    // If neither → keep the old $newCoverImage value (no change)

    // --- Update database ---
    if (empty($errors)) {
        $totalCopies     = (int)$formData['total_copies'];
        $availableCopies = (int)$formData['available_copies'];
        $onlineUrl       = $formData['online_book_url'] !== '' ? $formData['online_book_url'] : null;

        $stmt = $conn->prepare(
            "UPDATE books SET
                book_title = ?, author = ?, isbn = ?, category = ?, description = ?,
                cover_image = ?, book_type = ?, total_copies = ?, available_copies = ?,
                online_book_url = ?
             WHERE book_id = ?"
        );
        $stmt->bind_param(
            "sssssssiisi",
            $formData['title'],
            $formData['author'],
            $formData['isbn'],
            $formData['category'],
            $formData['description'],
            $newCoverImage,
            $formData['type'],
            $totalCopies,
            $availableCopies,
            $onlineUrl,
            $bookId
        );

        if ($stmt->execute()) {
            $stmt->close();
            $conn->close();
            $_SESSION['flash_success'] = 'Book "' . $formData['title'] . '" updated successfully.';
            header('Location: /TWT6223_Project/admin/manage_books.php');
            exit();
        } else {
            $errors[] = 'Database error. Please try again.';
        }
        $stmt->close();
    }
}

$conn->close();

// Build current cover preview source for the edit form
$currentCoverSrc = '';
if (!empty($book['cover_image'])) {
    $currentCoverSrc = strpos($book['cover_image'], 'http') === 0
        ? $book['cover_image']
        : '/TWT6223_Project/' . $book['cover_image'];
}

$pageTitle = 'Edit Book';
$extraCss  = ['admin'];
require_once __DIR__ . '/../includes/header.php';
?>

<a href="/TWT6223_Project/admin/manage_books.php" class="back-link">&#8592; Back to Manage Books</a>

<div class="admin-form-card">
    <h2>Edit Book</h2>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <ul style="margin:0; padding-left:18px;">
                <?php foreach ($errors as $err): ?>
                    <li><?php echo htmlspecialchars($err); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="edit_book.php" enctype="multipart/form-data" novalidate>
        <!-- Hidden: the book ID being edited -->
        <input type="hidden" name="book_id" value="<?php echo $bookId; ?>">

        <div class="form-row">
            <div class="form-group">
                <label for="title">Book Title <span style="color:var(--danger)">*</span></label>
                <input type="text" id="title" name="title" class="form-input"
                       value="<?php echo htmlspecialchars($formData['title']); ?>" required>
            </div>
            <div class="form-group">
                <label for="author">Author <span style="color:var(--danger)">*</span></label>
                <input type="text" id="author" name="author" class="form-input"
                       value="<?php echo htmlspecialchars($formData['author']); ?>" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="isbn">ISBN</label>
                <input type="text" id="isbn" name="isbn" class="form-input"
                       value="<?php echo htmlspecialchars($formData['isbn']); ?>">
            </div>
            <div class="form-group">
                <label for="category">Category</label>
                <input type="text" id="category" name="category" class="form-input"
                       value="<?php echo htmlspecialchars($formData['category']); ?>">
            </div>
        </div>

        <div class="form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description" class="form-textarea"><?php echo htmlspecialchars($formData['description']); ?></textarea>
        </div>

        <div class="form-group">
            <label for="type">Book Type <span style="color:var(--danger)">*</span></label>
            <select id="type" name="type" class="form-select" onchange="toggleCopyFields()">
                <option value="physical" <?php echo $formData['type'] === 'physical' ? 'selected' : ''; ?>>Physical Only</option>
                <option value="digital"  <?php echo $formData['type'] === 'digital'  ? 'selected' : ''; ?>>Digital Only</option>
                <option value="both"     <?php echo $formData['type'] === 'both'     ? 'selected' : ''; ?>>Physical + Digital (Both)</option>
            </select>
        </div>

        <div id="copyFields">
            <div class="form-row">
                <div class="form-group">
                    <label for="total_copies">Total Physical Copies</label>
                    <input type="number" id="total_copies" name="total_copies" class="form-input"
                           min="1" value="<?php echo (int)$formData['total_copies']; ?>">
                </div>
                <div class="form-group">
                    <label for="available_copies">Available Copies</label>
                    <input type="number" id="available_copies" name="available_copies" class="form-input"
                           min="0" value="<?php echo (int)$formData['available_copies']; ?>">
                    <span class="form-hint">Must not exceed total copies.</span>
                </div>
            </div>
        </div>

        <div id="onlineUrlField" style="display:none;">
            <div class="form-group">
                <label for="online_book_url">Online Book URL</label>
                <input type="url" id="online_book_url" name="online_book_url" class="form-input"
                       value="<?php echo htmlspecialchars($formData['online_book_url']); ?>"
                       placeholder="https://example.com/book">
            </div>
        </div>

        <!-- Cover image: show current image, allow replacing -->
        <div class="form-group">
            <label>Cover Image</label>

            <?php if ($currentCoverSrc): ?>
                <p style="font-size:0.85rem; color:var(--text-muted); margin-bottom:8px;">Current cover image:</p>
                <div class="cover-preview mb-2">
                    <img src="<?php echo htmlspecialchars($currentCoverSrc); ?>"
                         alt="Current cover" id="coverPreviewImg">
                </div>
                <p style="font-size:0.83rem; color:var(--text-muted);">Upload a new file or paste a new URL below to replace it. Leave both blank to keep the current image.</p>
            <?php else: ?>
                <p style="font-size:0.85rem; color:var(--text-muted); margin-bottom:8px;">No cover image set. Upload a file or paste a URL.</p>
                <div id="coverPreviewBox" style="display:none;" class="mb-2">
                    <div class="cover-preview">
                        <img id="coverPreviewImg" src="" alt="Cover preview">
                    </div>
                </div>
            <?php endif; ?>

            <div style="margin-top:10px;">
                <label for="cover_image" style="font-weight:normal; font-size:0.9rem;">Upload new image:</label>
                <input type="file" id="cover_image" name="cover_image" accept="image/*"
                       class="form-input" style="padding:8px;" onchange="previewCover(this)">
                <span class="form-hint">JPEG, PNG, GIF or WebP. Max 5 MB.</span>
            </div>
            <div style="margin-top:10px;">
                <label for="cover_image_url" style="font-weight:normal; font-size:0.9rem;">OR paste a new cover image URL:</label>
                <input type="url" id="cover_image_url" name="cover_image_url" class="form-input"
                       value="" placeholder="https://example.com/cover.jpg">
            </div>
        </div>

        <div style="display:flex; gap:12px; margin-top:8px;">
            <button type="button" class="btn btn-primary" onclick="openBookFormModal('edit')">Save Changes</button>
            <a href="/TWT6223_Project/admin/manage_books.php" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<!-- Edit Book Confirmation Modal -->
<div class="modal-overlay" id="bookFormModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="bookFormModalTitle">Update Book</h3>
        </div>
        <div class="modal-body" id="bookFormModalMessage">
            Are you sure you want to update this book?
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeBookFormModal()">Cancel</button>
            <button class="btn btn-primary" id="bookFormModalConfirmBtn" onclick="confirmBookForm()">Save Changes</button>
        </div>
    </div>
</div>

<script src="/TWT6223_Project/assets/js/admin.js"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
