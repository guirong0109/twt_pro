<?php
/**
 * Admin — Add Book
 *
 * Allows the admin to add a new book to the library.
 * Cover image: admin can either upload a file OR paste a URL.
 *              Uploaded files are stored in assets/images/covers/.
 *              If both are given, the uploaded file takes priority.
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';

$errors      = [];
$formData    = [];   // Keeps field values populated if form fails validation

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // --- Collect and trim all form inputs ---
    $formData['title']            = trim($_POST['title']           ?? '');
    $formData['author']           = trim($_POST['author']          ?? '');
    $formData['isbn']             = trim($_POST['isbn']            ?? '');
    $formData['category']         = trim($_POST['category']        ?? '');
    $formData['description']      = trim($_POST['description']     ?? '');
    $formData['type']             = $_POST['type']                 ?? 'physical';
    $formData['total_copies']     = trim($_POST['total_copies']    ?? '');
    $formData['available_copies'] = trim($_POST['available_copies'] ?? '');
    $formData['online_book_url']  = trim($_POST['online_book_url'] ?? '');
    $formData['cover_image_url']  = trim($_POST['cover_image_url'] ?? '');

    // --- Validation ---
    if ($formData['title'] === '') {
        $errors[] = 'Book title is required.';
    }
    if ($formData['author'] === '') {
        $errors[] = 'Author name is required.';
    }

    // Validate book type
    $allowedTypes = ['physical', 'digital', 'both'];
    if (!in_array($formData['type'], $allowedTypes, true)) {
        $errors[] = 'Invalid book type selected.';
    }

    // For physical or both: total_copies and available_copies must be valid numbers
    if ($formData['type'] !== 'digital') {
        if (!is_numeric($formData['total_copies']) || (int)$formData['total_copies'] < 1) {
            $errors[] = 'Total copies must be a positive number for physical books.';
        }
        if (!is_numeric($formData['available_copies']) || (int)$formData['available_copies'] < 0) {
            $errors[] = 'Available copies must be 0 or more.';
        }
        if (empty($errors) && (int)$formData['available_copies'] > (int)$formData['total_copies']) {
            $errors[] = 'Available copies cannot exceed total copies.';
        }
    } else {
        // Digital-only book has no physical copies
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

    // --- Handle cover image ---
    $coverImageValue = null;

    // Check if a file was uploaded
    if (isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/../assets/images/covers/';

        // Create the upload directory if it doesn't exist
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // Check file type (only allow common image formats)
        $allowedMimes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
        $fileMime     = mime_content_type($_FILES['cover_image']['tmp_name']);

        if (!in_array($fileMime, $allowedMimes, true)) {
            $errors[] = 'Cover image must be a JPEG, PNG, GIF, or WebP file.';
        } elseif ($_FILES['cover_image']['size'] > 5 * 1024 * 1024) {
            // Maximum 5 MB
            $errors[] = 'Cover image file size must not exceed 5 MB.';
        } else {
            // Generate a unique filename to prevent overwrites
            $ext      = pathinfo($_FILES['cover_image']['name'], PATHINFO_EXTENSION);
            $newName  = 'cover_' . uniqid() . '.' . strtolower($ext);
            $destPath = $uploadDir . $newName;

            if (move_uploaded_file($_FILES['cover_image']['tmp_name'], $destPath)) {
                // Store the relative path from project root
                $coverImageValue = 'assets/images/covers/' . $newName;
            } else {
                $errors[] = 'Failed to save the uploaded cover image. Check folder permissions.';
            }
        }

    } elseif ($formData['cover_image_url'] !== '') {
        // No file uploaded — use the URL if one was provided
        if (!filter_var($formData['cover_image_url'], FILTER_VALIDATE_URL)) {
            $errors[] = 'Please enter a valid URL for the cover image.';
        } else {
            $coverImageValue = $formData['cover_image_url'];
        }
    }
    // If neither file nor URL → $coverImageValue stays null (no cover)

    // --- Insert into database if no validation errors ---
    if (empty($errors)) {
        $totalCopies     = (int)$formData['total_copies'];
        $availableCopies = (int)$formData['available_copies'];
        $onlineUrl       = $formData['online_book_url'] !== '' ? $formData['online_book_url'] : null;

        $stmt = $conn->prepare(
            "INSERT INTO books
                (book_title, author, isbn, category, description, cover_image, book_type,
                 total_copies, available_copies, online_book_url)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param(
            "sssssssiis",
            $formData['title'],
            $formData['author'],
            $formData['isbn'],
            $formData['category'],
            $formData['description'],
            $coverImageValue,
            $formData['type'],
            $totalCopies,
            $availableCopies,
            $onlineUrl
        );

        if ($stmt->execute()) {
            $stmt->close();
            $conn->close();
            $_SESSION['flash_success'] = 'Book "' . $formData['title'] . '" added successfully.';
            header('Location: /TWT6223_Project/admin/manage_books.php');
            exit();
        } else {
            $errors[] = 'Database error. Please try again.';
        }
        $stmt->close();
    }
}

$conn->close();

$pageTitle = 'Add Book';
$extraCss  = ['admin'];
require_once __DIR__ . '/../includes/header.php';
?>

<a href="/TWT6223_Project/admin/manage_books.php" class="back-link">&#8592; Back to Manage Books</a>

<div class="admin-form-card">
    <h2>Add New Book</h2>

    <!-- Validation Errors -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <ul style="margin:0; padding-left:18px;">
                <?php foreach ($errors as $err): ?>
                    <li><?php echo htmlspecialchars($err); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Add Book Form -->
    <!-- enctype="multipart/form-data" is required for file upload -->
    <form method="POST" action="add_book.php" enctype="multipart/form-data" novalidate>

        <div class="form-row">
            <div class="form-group">
                <label for="title">Book Title <span style="color:var(--danger)">*</span></label>
                <input type="text" id="title" name="title" class="form-input"
                       value="<?php echo htmlspecialchars($formData['title'] ?? ''); ?>"
                       placeholder="e.g. Introduction to PHP" required>
            </div>
            <div class="form-group">
                <label for="author">Author <span style="color:var(--danger)">*</span></label>
                <input type="text" id="author" name="author" class="form-input"
                       value="<?php echo htmlspecialchars($formData['author'] ?? ''); ?>"
                       placeholder="e.g. John Smith" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="isbn">ISBN</label>
                <input type="text" id="isbn" name="isbn" class="form-input"
                       value="<?php echo htmlspecialchars($formData['isbn'] ?? ''); ?>"
                       placeholder="e.g. 978-3-16-148410-0">
            </div>
            <div class="form-group">
                <label for="category">Category</label>
                <input type="text" id="category" name="category" class="form-input"
                       value="<?php echo htmlspecialchars($formData['category'] ?? ''); ?>"
                       placeholder="e.g. Programming, Literature">
            </div>
        </div>

        <div class="form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description" class="form-textarea"
                      placeholder="Brief description of the book..."><?php echo htmlspecialchars($formData['description'] ?? ''); ?></textarea>
        </div>

        <!-- Book Type selection changes which fields are relevant -->
        <div class="form-group">
            <label for="type">Book Type <span style="color:var(--danger)">*</span></label>
            <select id="type" name="type" class="form-select" onchange="toggleCopyFields()">
                <option value="physical" <?php echo ($formData['type'] ?? '') === 'physical' ? 'selected' : ''; ?>>Physical Only</option>
                <option value="digital"  <?php echo ($formData['type'] ?? '') === 'digital'  ? 'selected' : ''; ?>>Digital Only</option>
                <option value="both"     <?php echo ($formData['type'] ?? '') === 'both'     ? 'selected' : ''; ?>>Physical + Digital (Both)</option>
            </select>
        </div>

        <!-- Physical copy counts (hidden for digital-only) -->
        <div id="copyFields">
            <div class="form-row">
                <div class="form-group">
                    <label for="total_copies">Total Physical Copies</label>
                    <input type="number" id="total_copies" name="total_copies" class="form-input"
                           min="1" value="<?php echo htmlspecialchars($formData['total_copies'] ?? '1'); ?>"
                           placeholder="e.g. 3">
                </div>
                <div class="form-group">
                    <label for="available_copies">Available Copies</label>
                    <input type="number" id="available_copies" name="available_copies" class="form-input"
                           min="0" value="<?php echo htmlspecialchars($formData['available_copies'] ?? '1'); ?>"
                           placeholder="e.g. 3">
                    <span class="form-hint">Must not exceed total copies.</span>
                </div>
            </div>
        </div>

        <!-- Online book URL (shown for digital / both) -->
        <div id="onlineUrlField" style="display:none;">
            <div class="form-group">
                <label for="online_book_url">Online Book URL</label>
                <input type="url" id="online_book_url" name="online_book_url" class="form-input"
                       value="<?php echo htmlspecialchars($formData['online_book_url'] ?? ''); ?>"
                       placeholder="https://example.com/book">
                <span class="form-hint">Paste the link where users can read this book online.</span>
            </div>
        </div>

        <!-- Cover Image: upload OR paste URL -->
        <div class="form-group">
            <label>Cover Image</label>
            <div style="margin-bottom:10px;">
                <label for="cover_image" style="font-weight:normal; font-size:0.9rem;">Upload image file:</label>
                <input type="file" id="cover_image" name="cover_image" accept="image/*"
                       class="form-input" style="padding:8px;" onchange="previewCover(this)">
                <span class="form-hint">JPEG, PNG, GIF or WebP. Max 5 MB.</span>
            </div>
            <!-- Preview of uploaded cover -->
            <div id="coverPreviewBox" style="display:none;" class="mb-2">
                <div class="cover-preview">
                    <img id="coverPreviewImg" src="" alt="Cover preview">
                </div>
            </div>
            <div>
                <label for="cover_image_url" style="font-weight:normal; font-size:0.9rem;">OR paste a cover image URL:</label>
                <input type="url" id="cover_image_url" name="cover_image_url" class="form-input"
                       value="<?php echo htmlspecialchars($formData['cover_image_url'] ?? ''); ?>"
                       placeholder="https://example.com/cover.jpg">
            </div>
            <span class="form-hint">If you upload a file, the URL field will be ignored.</span>
        </div>

        <div style="display:flex; gap:12px; margin-top:8px;">
            <button type="button" class="btn btn-primary" onclick="openBookFormModal('add')">Add Book</button>
            <a href="/TWT6223_Project/admin/manage_books.php" class="btn btn-secondary">Cancel</a>
        </div>

    </form>
</div>

<!-- Add Book Confirmation Modal -->
<div class="modal-overlay" id="bookFormModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="bookFormModalTitle">Add New Book</h3>
        </div>
        <div class="modal-body" id="bookFormModalMessage">
            Are you sure you want to add this book?
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeBookFormModal()">Cancel</button>
            <button class="btn btn-primary" id="bookFormModalConfirmBtn" onclick="confirmBookForm()">Add Book</button>
        </div>
    </div>
</div>

<script src="/TWT6223_Project/assets/js/admin.js"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
