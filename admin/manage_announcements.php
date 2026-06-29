<?php
/**
 * Admin - Manage Announcements
 *
 * Lists all announcements. Supports toggle (activate/deactivate) through
 * a confirmation modal, edit via link, and delete via confirmation modal.
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';

// --- Check if announcements table exists ---
$tableCheck = $conn->query("SHOW TABLES LIKE 'announcements'");
$announcementsTableExists = ($tableCheck && $tableCheck->num_rows > 0);

// --- Handle toggle active/inactive via POST (from modal) ---
if ($announcementsTableExists && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_id'])) {
    $toggleId = (int)$_POST['toggle_id'];
    $stmt = $conn->prepare("SELECT id, title, is_active FROM announcements WHERE id = ?");
    $stmt->bind_param("i", $toggleId);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($res) {
        $newStatus = $res['is_active'] ? 0 : 1;
        $upd = $conn->prepare("UPDATE announcements SET is_active = ? WHERE id = ?");
        $upd->bind_param("ii", $newStatus, $toggleId);
        $upd->execute();
        $upd->close();
        $verb = $newStatus ? 'activated' : 'deactivated';
        $_SESSION['flash_success'] = 'Announcement "' . $res['title'] . '" ' . $verb . '.';
    }
    $conn->close();
    header('Location: /TWT6223_Project/admin/manage_announcements.php');
    exit();
}

// --- Fetch all announcements ordered by display_order ---
$announcements = [];
if ($announcementsTableExists) {
    $r = $conn->query("SELECT a.*, u.username AS created_by_name
                       FROM announcements a
                       JOIN users u ON a.created_by = u.id
                       ORDER BY a.display_order ASC, a.created_at DESC");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $announcements[] = $row;
        }
    }
}
$conn->close();

$pageTitle = 'Manage Announcements';
$extraCss  = ['admin'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="admin-page-header">
    <div>
        <h1>Manage Announcements</h1>
        <p style="color:var(--text-muted); font-size:0.9rem; margin-top:4px;">
            <?php echo count($announcements); ?> announcement(s) -
            Banners appear in the homepage carousel; Notices appear in the Library Notices list.
        </p>
    </div>
    <div style="display:flex; gap:10px;">
        <a href="/TWT6223_Project/admin/announcement_form.php" class="btn btn-primary">+ Add Announcement</a>
        <a href="/TWT6223_Project/admin/dashboard.php" class="btn btn-outline">&#8592; Dashboard</a>
    </div>
</div>

<?php if (empty($announcements)): ?>
    <div class="empty-state empty-card">
        <div class="empty-icon">&#128227;</div>
        <h2>No announcements yet</h2>
        <p>Create your first announcement to display on the user dashboard. Banners appear as poster slides in the carousel; notices appear as cards in the Library Notices section.</p>
        <a href="/TWT6223_Project/admin/announcement_form.php" class="btn btn-primary mt-2">+ Add Announcement</a>
    </div>
<?php else: ?>
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Order</th>
                    <th>Title</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th>Schedule</th>
                    <th>Image</th>
                    <th>Created By</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($announcements as $ann): ?>
                    <?php
                    $isBanner     = $ann['announcement_type'] === 'banner';
                    $typeLabel    = $isBanner ? 'Banner' : 'Notice';
                    $typeBadge    = $isBanner ? 'badge-approved' : 'badge-pending';
                    $isActive     = (int)$ann['is_active'] === 1;
                    $activeLabel  = $isActive ? 'Active' : 'Inactive';
                    $activeBadge  = $isActive ? 'badge-returned' : 'badge-cancelled';

                    $schedule = '';
                    if (!empty($ann['start_date']) && !empty($ann['end_date'])) {
                        $schedule = date('d M Y', strtotime($ann['start_date'])) . ' - ' . date('d M Y', strtotime($ann['end_date']));
                    } elseif (!empty($ann['start_date'])) {
                        $schedule = 'From ' . date('d M Y', strtotime($ann['start_date']));
                    } elseif (!empty($ann['end_date'])) {
                        $schedule = 'Until ' . date('d M Y', strtotime($ann['end_date']));
                    } else {
                        $schedule = '<span style="color:var(--text-muted);">Always shown</span>';
                    }

                    $hasImage = !empty($ann['image_path']);
                    $imageIndicator = $hasImage
                        ? '<span style="color:var(--success);" title="Image uploaded">&#128444; Yes</span>'
                        : '<span class="muted-dash">-</span>';

                    $annTitleJs = htmlspecialchars($ann['title'], ENT_QUOTES);
                    $annId      = (int)$ann['id'];
                    $toggleVerb = $isActive ? 'Deactivate' : 'Activate';
                    $toggleBtnClass = $isActive ? 'btn-secondary' : 'btn-success';
                    ?>
                    <tr>
                        <td style="color:var(--text-muted);font-size:0.82rem;">#<?php echo $annId; ?></td>
                        <td style="color:var(--text-muted);"><?php echo (int)$ann['display_order']; ?></td>
                        <td>
                            <strong><?php echo htmlspecialchars($ann['title']); ?></strong>
                        </td>
                        <td><span class="badge <?php echo $typeBadge; ?>"><?php echo $typeLabel; ?></span></td>
                        <td><span class="badge <?php echo $activeBadge; ?>"><?php echo $activeLabel; ?></span></td>
                        <td class="date-cell"><?php echo $schedule; ?></td>
                        <td><?php echo $imageIndicator; ?></td>
                        <td><?php echo htmlspecialchars($ann['created_by_name']); ?></td>
                        <td>
                            <div class="table-actions">
                                <a href="/TWT6223_Project/admin/announcement_form.php?id=<?php echo $annId; ?>"
                                   class="btn btn-sm btn-outline">Edit</a>
                                <button class="btn btn-sm <?php echo $toggleBtnClass; ?>"
                                    onclick="openToggleModal(<?php echo $annId; ?>, '<?php echo $annTitleJs; ?>', <?php echo $isActive ? 'true' : 'false'; ?>)">
                                    <?php echo $toggleVerb; ?>
                                </button>
                                <button class="btn btn-sm btn-outline-danger"
                                    onclick="openDeleteModal(<?php echo $annId; ?>, '<?php echo $annTitleJs; ?>')">
                                    Delete
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<!-- ============================================================
     Delete Confirmation Modal
     ============================================================ -->
<div class="modal-overlay" id="deleteModal" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="deleteModalTitle">Delete Announcement</h3>
        </div>
        <div class="modal-body" id="deleteModalMessage">
            Are you sure?
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeDeleteModal()">Cancel</button>
            <form method="POST" action="/TWT6223_Project/admin/delete_announcement.php">
                <input type="hidden" name="announcement_id" id="deleteAnnouncementId" value="">
                <button type="submit" class="btn btn-danger">Confirm Delete</button>
            </form>
        </div>
    </div>
</div>

<!-- ============================================================
     Toggle Active/Inactive Confirmation Modal
     ============================================================ -->
<div class="modal-overlay" id="toggleModal" role="dialog" aria-modal="true" aria-labelledby="toggleModalTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="toggleModalTitle">Confirm</h3>
        </div>
        <div class="modal-body" id="toggleModalMessage">
            Are you sure?
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeToggleModal()">Cancel</button>
            <form method="POST" action="/TWT6223_Project/admin/manage_announcements.php">
                <input type="hidden" name="toggle_id" id="toggleAnnouncementId" value="">
                <button type="submit" class="btn btn-primary" id="toggleConfirmBtn">Confirm</button>
            </form>
        </div>
    </div>
</div>

<script>
// --- Delete Modal ---
function openDeleteModal(id, title) {
    document.getElementById('deleteAnnouncementId').value = id;
    document.getElementById('deleteModalMessage').innerHTML =
        'Are you sure you want to delete <strong>"' + title + '"</strong>?<br><br><strong>This action cannot be undone.</strong>';
    document.getElementById('deleteModal').classList.add('active');
}
function closeDeleteModal() {
    document.getElementById('deleteModal').classList.remove('active');
    document.getElementById('deleteAnnouncementId').value = '';
}

// --- Toggle Modal ---
function openToggleModal(id, title, currentlyActive) {
    document.getElementById('toggleAnnouncementId').value = id;
    var verb = currentlyActive ? 'deactivate' : 'activate';
    document.getElementById('toggleModalTitle').textContent =
        currentlyActive ? 'Deactivate Announcement' : 'Activate Announcement';
    document.getElementById('toggleModalMessage').innerHTML =
        'Are you sure you want to <strong>' + verb + '</strong> the announcement <strong>"' + title + '"</strong>?';
    var confirmBtn = document.getElementById('toggleConfirmBtn');
    confirmBtn.textContent = currentlyActive ? 'Confirm Deactivate' : 'Confirm Activate';
    confirmBtn.className = currentlyActive ? 'btn btn-secondary' : 'btn btn-success';
    document.getElementById('toggleModal').classList.add('active');
}
function closeToggleModal() {
    document.getElementById('toggleModal').classList.remove('active');
    document.getElementById('toggleAnnouncementId').value = '';
}

// --- Overlay click to close ---
document.addEventListener('DOMContentLoaded', function () {
    ['deleteModal', 'toggleModal'].forEach(function (modalId) {
        var overlay = document.getElementById(modalId);
        if (overlay) {
            overlay.addEventListener('click', function (e) {
                if (e.target === overlay) {
                    overlay.classList.remove('active');
                }
            });
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeDeleteModal();
            closeToggleModal();
        }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
