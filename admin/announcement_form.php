<?php
/**
 * Admin — Add / Edit Announcement
 *
 * Combined form for creating and editing announcements.
 * Uses confirmation modals before submit (create or update).
 * When $_GET['id'] is present the form pre-fills for editing.
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';

$adminId    = (int)$_SESSION['user_id'];
$editId     = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$isEdit     = $editId > 0;
$pageTitle  = $isEdit ? 'Edit Announcement' : 'Add Announcement';

// Check if announcements table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'announcements'");
$announcementsTableExists = ($tableCheck && $tableCheck->num_rows > 0);

// Default values
$defaults = [
    'title'             => '',
    'content'           => '',
    'announcement_type' => 'notice',
    'image_path'        => '',
    'is_active'         => 1,
    'display_order'     => 0,
    'start_date'        => '',
    'end_date'          => '',
];

// If editing, fetch existing record
if ($isEdit && $announcementsTableExists) {
    $stmt = $conn->prepare("SELECT * FROM announcements WHERE id = ?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existing) {
        $defaults = array_merge($defaults, $existing);
    } else {
        $_SESSION['flash_error'] = 'Announcement not found.';
        header('Location: /TWT6223_Project/admin/manage_announcements.php');
        exit();
    }
} elseif ($isEdit && !$announcementsTableExists) {
    $_SESSION['flash_error'] = 'The announcements table does not exist yet. Please run the database migration first.';
    header('Location: /TWT6223_Project/admin/manage_announcements.php');
    exit();
}

// --- Handle form submission ---
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $announcementsTableExists) {

    $title             = trim($_POST['title'] ?? '');
    $content           = trim($_POST['content'] ?? '');
    $announcementType  = in_array($_POST['announcement_type'] ?? '', ['banner','notice'], true)
                         ? $_POST['announcement_type'] : 'notice';
    $isActive          = isset($_POST['is_active']) ? 1 : 0;
    $displayOrder      = (int)($_POST['display_order'] ?? 0);
    $startDate         = trim($_POST['start_date'] ?? '');
    $endDate           = trim($_POST['end_date'] ?? '');

    $allowedIcons = ['reminder.png', 'booking.png', 'search.png', 'world-wide-web.png'];

    // --- Validation ---
    if ($title === '') {
        $errors[] = 'Title is required.';
    } elseif (mb_strlen($title) > 255) {
        $errors[] = 'Title must be 255 characters or fewer.';
    }

    if ($announcementType === 'notice') {
        if ($content === '') {
            $errors[] = 'Content is required for notice announcements.';
        }
        $noticeIcon = trim($_POST['notice_icon'] ?? '');
        if (!in_array($noticeIcon, $allowedIcons, true)) {
            $errors[] = 'Please select an icon for this notice.';
        }
    } else {
        // Banner: image is optional; content required only when no image present
        $hasUploadedImage = isset($_FILES['announcement_image']) && $_FILES['announcement_image']['error'] === UPLOAD_ERR_OK;
        $hasExistingImage = !empty($defaults['image_path'])
                            && strpos($defaults['image_path'], 'assets/images/homepage/') === false
                            && !(isset($_POST['remove_image']) && $_POST['remove_image'] === '1');
        $willHaveImage    = $hasUploadedImage || $hasExistingImage;

        if ($content === '' && !$willHaveImage) {
            $errors[] = 'Content is required for banners without an uploaded image.';
        }
    }

    if ($startDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
        $errors[] = 'Start date must be in YYYY-MM-DD format.';
    }
    if ($endDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        $errors[] = 'End date must be in YYYY-MM-DD format.';
    }
    if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
        $errors[] = 'Start date must be before or equal to end date.';
    }

    // Handle image / icon
    $imagePath = $defaults['image_path']; // keep existing by default

    if ($announcementType === 'notice') {
        // Store the selected homepage icon path
        if (isset($noticeIcon) && in_array($noticeIcon, $allowedIcons, true)) {
            $imagePath = 'assets/images/homepage/' . $noticeIcon;
        }
    } else {
        // Banner: handle optional image upload
        if (!empty($hasUploadedImage)) {
            $file = $_FILES['announcement_image'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];

            if (!in_array($ext, $allowedExts, true)) {
                $errors[] = 'Image must be JPG, PNG, or WebP.';
            } elseif ($file['size'] > 2 * 1024 * 1024) {
                $errors[] = 'Image must be under 2 MB.';
            } else {
                $uploadDir = __DIR__ . '/../assets/uploads/announcements/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $newName = 'ann_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                $dest = $uploadDir . $newName;
                if (move_uploaded_file($file['tmp_name'], $dest)) {
                    if (!empty($defaults['image_path']) && strpos($defaults['image_path'], 'assets/images/homepage/') === false) {
                        $oldPath = __DIR__ . '/../' . $defaults['image_path'];
                        if (file_exists($oldPath)) { @unlink($oldPath); }
                    }
                    $imagePath = 'assets/uploads/announcements/' . $newName;
                } else {
                    $errors[] = 'Failed to upload image. Please check folder permissions.';
                }
            }
        }

        // Remove existing image if checkbox ticked
        if (isset($_POST['remove_image']) && $_POST['remove_image'] === '1') {
            if (!empty($defaults['image_path']) && strpos($defaults['image_path'], 'assets/images/homepage/') === false) {
                $oldPath = __DIR__ . '/../' . $defaults['image_path'];
                if (file_exists($oldPath)) { @unlink($oldPath); }
            }
            $imagePath = '';
        }
    }

    if (empty($errors)) {
        $startDateVal = $startDate !== '' ? $startDate : null;
        $endDateVal   = $endDate !== '' ? $endDate : null;

        if ($isEdit) {
            $upd = $conn->prepare(
                "UPDATE announcements
                 SET title=?, content=?, announcement_type=?, image_path=?,
                     is_active=?, display_order=?, start_date=?, end_date=?
                 WHERE id=?"
            );
            $upd->bind_param("ssssiissi",
                $title, $content, $announcementType, $imagePath,
                $isActive, $displayOrder, $startDateVal, $endDateVal,
                $editId
            );
            $upd->execute();
            $upd->close();
            $_SESSION['flash_success'] = 'Announcement updated successfully.';
        } else {
            $ins = $conn->prepare(
                "INSERT INTO announcements
                 (title, content, announcement_type, image_path, is_active, display_order, start_date, end_date, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $ins->bind_param("ssssiissi",
                $title, $content, $announcementType, $imagePath,
                $isActive, $displayOrder, $startDateVal, $endDateVal,
                $adminId
            );
            $ins->execute();
            $ins->close();
            $_SESSION['flash_success'] = 'Announcement created successfully.';
        }

        $conn->close();
        header('Location: /TWT6223_Project/admin/manage_announcements.php');
        exit();
    }

    // Update defaults with submitted values on error
    $defaults['title']             = $title;
    $defaults['content']           = $content;
    $defaults['announcement_type'] = $announcementType;
    $defaults['is_active']         = $isActive;
    $defaults['display_order']     = $displayOrder;
    $defaults['start_date']        = $startDate;
    $defaults['end_date']          = $endDate;
    $defaults['image_path']        = $imagePath;
    $defaults['notice_icon']       = $_POST['notice_icon'] ?? '';
}

$conn->close();

// Detect pre-selected icon (for edit mode or repopulation on error)
$allowedIcons = ['reminder.png', 'booking.png', 'search.png', 'world-wide-web.png'];
$currentIcon  = '';
if (!empty($defaults['image_path']) && strpos($defaults['image_path'], 'assets/images/homepage/') === 0) {
    $currentIcon = basename($defaults['image_path']);
}
if (!empty($defaults['notice_icon'])) {
    $currentIcon = $defaults['notice_icon'];
}

$iconLabels = [
    'reminder.png'       => 'Reminder',
    'booking.png'        => 'Booking',
    'search.png'         => 'Search / Books',
    'world-wide-web.png' => 'Online / Web',
];

$extraCss = ['admin'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="admin-page-header">
    <h1><?php echo $isEdit ? 'Edit Announcement' : 'Add Announcement'; ?></h1>
    <a href="/TWT6223_Project/admin/manage_announcements.php" class="btn btn-outline">&#8592; Back to List</a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <strong>Please fix the following:</strong>
        <ul style="margin:8px 0 0 18px; padding:0;">
            <?php foreach ($errors as $err): ?>
                <li><?php echo htmlspecialchars($err); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="admin-form-card">
    <h2><?php echo $isEdit ? 'Edit' : 'New'; ?> Announcement</h2>

    <form method="POST" action="" enctype="multipart/form-data" novalidate id="announcementForm">

        <!-- Announcement Type -->
        <div class="form-group">
            <label for="announcement_type">Type <span class="required-star">*</span></label>
            <select name="announcement_type" id="announcement_type" class="form-select"
                    onchange="toggleBannerFields()">
                <option value="notice" <?php echo $defaults['announcement_type'] === 'notice' ? 'selected' : ''; ?>>Notice</option>
                <option value="banner" <?php echo $defaults['announcement_type'] === 'banner' ? 'selected' : ''; ?>>Banner (Carousel Poster)</option>
            </select>
            <span class="form-hint">
                <strong>Banner:</strong> appears as a poster in the homepage carousel. Best used with a wide image (recommended size: <strong>1600 × 500 px</strong> or <strong>1200 × 400 px</strong>).<br>
                <strong>Notice:</strong> appears as a text card in the Library Notices section on the user dashboard.
            </span>
        </div>

        <!-- Title -->
        <div class="form-group">
            <label for="title">Title <span class="required-star">*</span></label>
            <input type="text" name="title" id="title" class="form-input"
                   value="<?php echo htmlspecialchars($defaults['title']); ?>"
                   maxlength="255" placeholder="e.g. New Arrivals This Month" required>
        </div>

        <!-- Content -->
        <div class="form-group" id="contentGroup">
            <label for="content">
                Content
                <span id="contentRequired" class="required-star" style="display:<?php echo $defaults['announcement_type'] === 'notice' ? 'inline' : 'none'; ?>;">*</span>
            </label>
            <textarea name="content" id="content" class="form-textarea" rows="5"
                      placeholder="Announcement description or body text..."><?php echo htmlspecialchars($defaults['content']); ?></textarea>
            <span class="form-hint" id="contentHintNotice" style="display:<?php echo $defaults['announcement_type'] === 'notice' ? 'block' : 'none'; ?>;">
                Required for notices. This is the main text shown to users.
            </span>
            <span class="form-hint" id="contentHintBanner" style="display:<?php echo $defaults['announcement_type'] === 'banner' ? 'block' : 'none'; ?>;">
                Optional for banners with an uploaded image. If you upload a poster image that already contains text, you can leave this blank.
            </span>
        </div>

        <!-- Notice Icon Selector (visible for Notice type only) -->
        <div class="form-group" id="iconGroup" style="display:<?php echo $defaults['announcement_type'] === 'notice' ? 'block' : 'none'; ?>;">
            <label>Notice Icon <span class="required-star">*</span></label>
            <div class="notice-icon-selector">
                <?php foreach ($iconLabels as $file => $label):
                    $isSelected = ($currentIcon === $file);
                ?>
                <label class="icon-option<?php echo $isSelected ? ' selected' : ''; ?>">
                    <input type="radio" name="notice_icon" value="<?php echo $file; ?>"
                           <?php echo $isSelected ? 'checked' : ''; ?>
                           onchange="selectIcon(this)">
                    <img src="/TWT6223_Project/assets/images/homepage/<?php echo $file; ?>"
                         alt="<?php echo htmlspecialchars($label); ?>"
                         width="20" height="20"
                         style="width:20px;height:20px;max-width:20px;max-height:20px;object-fit:contain;display:block;">
                    <span><?php echo htmlspecialchars($label); ?></span>
                </label>
                <?php endforeach; ?>
            </div>
            <span class="form-hint">Select the icon that will appear next to this notice on the dashboard.</span>
        </div>

        <!-- Banner Image (visible for Banner type only, optional) -->
        <div class="form-group" id="imageGroup" style="display:<?php echo $defaults['announcement_type'] === 'banner' ? 'block' : 'none'; ?>;">
            <label for="announcement_image">
                Banner Image <span style="color:var(--text-muted); font-weight:400; font-size:0.85rem;">(optional)</span>
            </label>
            <input type="file" name="announcement_image" id="announcement_image"
                   class="form-input form-input-file" accept="image/jpeg,image/png,image/webp">
            <span class="form-hint">
                JPG, PNG, or WebP only. Max <strong>2 MB</strong>.
                Recommended size: <strong>1600 × 500 px</strong> or <strong>1200 × 400 px</strong>.
                The image displays as a poster in the homepage carousel.
            </span>

            <?php
            $hasBannerImage = !empty($defaults['image_path'])
                              && strpos($defaults['image_path'], 'assets/images/homepage/') === false;
            if ($hasBannerImage): ?>
                <div class="current-image-preview">
                    <p style="font-weight:600; margin-bottom:8px; font-size:0.9rem;">Current image:</p>
                    <img src="/TWT6223_Project/<?php echo htmlspecialchars($defaults['image_path']); ?>"
                         alt="Banner preview" class="banner-preview-img">
                    <label style="display:flex; align-items:center; gap:6px; margin-top:10px; font-size:0.88rem; cursor:pointer; color:var(--danger);">
                        <input type="checkbox" name="remove_image" value="1">
                        Remove current image
                    </label>
                </div>
            <?php endif; ?>
        </div>

        <!-- Display Order -->
        <div class="form-group">
            <label for="display_order">Display Order</label>
            <input type="number" name="display_order" id="display_order" class="form-input"
                   value="<?php echo (int)$defaults['display_order']; ?>" min="0" style="max-width:120px;">
            <span class="form-hint">Lower numbers appear first. Use 0 for highest priority.</span>
        </div>

        <!-- Date Range -->
        <div class="form-row">
            <div class="form-group">
                <label for="start_date">Start Date</label>
                <input type="date" name="start_date" id="start_date" class="form-input"
                       value="<?php echo htmlspecialchars($defaults['start_date']); ?>">
                <span class="form-hint">Leave blank to show immediately.</span>
            </div>
            <div class="form-group">
                <label for="end_date">End Date</label>
                <input type="date" name="end_date" id="end_date" class="form-input"
                       value="<?php echo htmlspecialchars($defaults['end_date']); ?>">
                <span class="form-hint">Leave blank for no expiry.</span>
            </div>
        </div>

        <!-- Active Toggle -->
        <div class="form-group">
            <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-weight:600;">
                <input type="checkbox" name="is_active" value="1"
                       <?php echo $defaults['is_active'] ? 'checked' : ''; ?>>
                Active (visible to users)
            </label>
            <span class="form-hint">Inactive announcements are hidden from the user dashboard.</span>
        </div>

        <!-- Buttons — trigger confirmation modal, not direct submit -->
        <div class="form-group" style="margin-top:24px; display:flex; gap:12px; flex-wrap:wrap;">
            <button type="button" class="btn btn-primary btn-lg" id="submitTriggerBtn">
                <?php echo $isEdit ? 'Update Announcement' : 'Create Announcement'; ?>
            </button>
            <a href="/TWT6223_Project/admin/manage_announcements.php" class="btn btn-secondary">Cancel</a>
        </div>

    </form>
</div>

<!-- ============================================================
     Confirmation Modal for Create / Update
     ============================================================ -->
<div class="modal-overlay" id="confirmSubmitModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="confirmSubmitTitle">Confirm</h3>
        </div>
        <div class="modal-body" id="confirmSubmitMessage">
            Are you sure?
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeConfirmSubmitModal()">Cancel</button>
            <button class="btn btn-primary" id="confirmSubmitBtn">Confirm</button>
        </div>
    </div>
</div>

<script>
var isEdit = <?php echo $isEdit ? 'true' : 'false'; ?>;

// Show/hide fields based on selected announcement type
function toggleBannerFields() {
    var type       = document.getElementById('announcement_type').value;
    var contentReq = document.getElementById('contentRequired');
    var hintNotice = document.getElementById('contentHintNotice');
    var hintBanner = document.getElementById('contentHintBanner');
    var iconGroup  = document.getElementById('iconGroup');
    var imageGroup = document.getElementById('imageGroup');

    if (type === 'notice') {
        contentReq.style.display = 'inline';
        hintNotice.style.display = 'block';
        hintBanner.style.display = 'none';
        iconGroup.style.display  = 'block';
        imageGroup.style.display = 'none';
    } else {
        contentReq.style.display = 'none';
        hintNotice.style.display = 'none';
        hintBanner.style.display = 'block';
        iconGroup.style.display  = 'none';
        imageGroup.style.display = 'block';
    }
}

// Highlight selected icon card
function selectIcon(radio) {
    document.querySelectorAll('.notice-icon-selector .icon-option').forEach(function (el) {
        el.classList.remove('selected');
    });
    radio.closest('.icon-option').classList.add('selected');
}

// Confirmation modal handlers
function closeConfirmSubmitModal() {
    document.getElementById('confirmSubmitModal').classList.remove('active');
}

document.getElementById('submitTriggerBtn').addEventListener('click', function () {
    var title = document.getElementById('title').value.trim();
    if (title === '') {
        alert('Please enter a title before submitting.');
        return;
    }

    var modalTitle = document.getElementById('confirmSubmitTitle');
    var modalMsg   = document.getElementById('confirmSubmitMessage');
    var confirmBtn = document.getElementById('confirmSubmitBtn');

    if (isEdit) {
        modalTitle.textContent = 'Update Announcement';
        modalMsg.innerHTML = 'Are you sure you want to <strong>update</strong> this announcement?';
        confirmBtn.textContent = 'Confirm Update';
    } else {
        modalTitle.textContent = 'Create Announcement';
        modalMsg.innerHTML = 'Are you sure you want to <strong>create</strong> this announcement?';
        confirmBtn.textContent = 'Confirm Create';
    }

    document.getElementById('confirmSubmitModal').classList.add('active');
});

document.getElementById('confirmSubmitBtn').addEventListener('click', function () {
    closeConfirmSubmitModal();
    document.getElementById('announcementForm').submit();
});

// Close modal on overlay click
document.addEventListener('DOMContentLoaded', function () {
    var overlay = document.getElementById('confirmSubmitModal');
    if (overlay) {
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) {
                closeConfirmSubmitModal();
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
