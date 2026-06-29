<?php
/**
 * Admin — Delete Announcement Handler
 *
 * Deletes an announcement by ID. Only accepts POST.
 * Redirects back to manage_announcements.php with a flash message.
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /TWT6223_Project/admin/manage_announcements.php');
    exit();
}

// Check if announcements table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'announcements'");
$announcementsTableExists = ($tableCheck && $tableCheck->num_rows > 0);

if (!$announcementsTableExists) {
    $_SESSION['flash_error'] = 'The announcements table does not exist yet. Please run the database migration first.';
    $conn->close();
    header('Location: /TWT6223_Project/admin/manage_announcements.php');
    exit();
}

$announcementId = isset($_POST['announcement_id']) ? (int)$_POST['announcement_id'] : 0;

if ($announcementId <= 0) {
    $_SESSION['flash_error'] = 'Invalid announcement ID.';
    header('Location: /TWT6223_Project/admin/manage_announcements.php');
    exit();
}

$stmt = $conn->prepare("SELECT id, title, image_path FROM announcements WHERE id = ?");
$stmt->bind_param("i", $announcementId);
$stmt->execute();
$ann = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$ann) {
    $_SESSION['flash_error'] = 'Announcement not found.';
    header('Location: /TWT6223_Project/admin/manage_announcements.php');
    exit();
}

$conn->begin_transaction();

try {
    $del = $conn->prepare("DELETE FROM announcements WHERE id = ?");
    $del->bind_param("i", $announcementId);
    $del->execute();
    $del->close();
    $conn->commit();

    // Remove the image file if it exists
    if (!empty($ann['image_path'])) {
        $fullPath = __DIR__ . '/../' . $ann['image_path'];
        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }
    }

    $_SESSION['flash_success'] = 'Announcement "' . $ann['title'] . '" deleted.';
} catch (Exception $e) {
    $conn->rollback();
    $_SESSION['flash_error'] = 'Failed to delete announcement.';
}

$conn->close();
header('Location: /TWT6223_Project/admin/manage_announcements.php');
exit();
