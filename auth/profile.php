<?php
/**
 * Profile Page
 *
 * Lets both normal users and admins edit their own profile and upload a
 * profile photo. Registration stays simple; optional fields are edited here.
 *
 * Enhancements:
 *  - Confirmation modal before saving
 *  - Malaysian phone number validation (client + server)
 *  - Username duplicate checking
 *  - Email duplicate checking
 *  - Safe profile photo upload with validation
 */

require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.php';

$userId = (int)$_SESSION['user_id'];
$errors = [];
$currentUser = null;

function profileColumnsReady(mysqli $conn): bool
{
    $requiredColumns = ['full_name', 'phone', 'profile_photo', 'updated_at'];

    foreach ($requiredColumns as $column) {
        $safeColumn = $conn->real_escape_string($column);
        $result = $conn->query("SHOW COLUMNS FROM users LIKE '$safeColumn'");
        if (!$result || $result->num_rows === 0) {
            return false;
        }
    }

    return true;
}

function profilePhotoSrc(?string $path): string
{
    if (!$path) {
        return '';
    }

    if (strpos($path, 'http') === 0) {
        return $path;
    }

    return '/TWT6223_Project/' . ltrim($path, '/');
}

/**
 * Validate Malaysian phone number format.
 * Accepts: 0123456789, 012-3456789, 011-12345678, +60123456789, +60 12-3456789
 */
function isValidMalaysianPhone(string $phone): bool
{
    $digitsOnly = preg_replace('/[^0-9]/', '', $phone);

    // After stripping, should be: 0xxxxxxxxx (10-11 digits) or 60xxxxxxxxx (11-12 digits)
    if (preg_match('/^0[1-9][0-9]{7,9}$/', $digitsOnly)) {
        return true;
    }
    if (preg_match('/^60[1-9][0-9]{7,9}$/', $digitsOnly)) {
        return true;
    }
    return false;
}

$profileReady = profileColumnsReady($conn);

if ($profileReady) {
    $stmt = $conn->prepare(
        "SELECT id, username, email, role, full_name, phone, profile_photo
         FROM users
         WHERE id = ?"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $currentUser = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$currentUser) {
        $conn->close();
        session_destroy();
        header('Location: /TWT6223_Project/auth/login.php');
        exit();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $profileReady && $currentUser) {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $fullName = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $newProfilePhoto = $currentUser['profile_photo'];

    // --- Username validation ---
    if ($username === '') {
        $errors[] = 'Username is required.';
    } elseif (strlen($username) < 3) {
        $errors[] = 'Username must be at least 3 characters long.';
    }

    // --- Email validation ---
    if ($email === '') {
        $errors[] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    // --- Phone validation (Malaysian format) ---
    if ($phone !== '') {
        if (strlen($phone) > 30) {
            $errors[] = 'Phone number must be 30 characters or fewer.';
        } elseif (!isValidMalaysianPhone($phone)) {
            $errors[] = 'Please enter a valid Malaysian phone number (e.g. 0123456789, 012-3456789, +60123456789).';
        }
    }

    // --- Username duplicate check (exclude current user) ---
    if (empty($errors)) {
        $unameStmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id <> ?");
        $unameStmt->bind_param("si", $username, $userId);
        $unameStmt->execute();
        $unameStmt->store_result();
        if ($unameStmt->num_rows > 0) {
            $errors[] = 'This username is already taken. Please choose another username.';
        }
        $unameStmt->close();
    }

    // --- Email duplicate check (exclude current user) ---
    if (empty($errors)) {
        $checkStmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id <> ?");
        $checkStmt->bind_param("si", $email, $userId);
        $checkStmt->execute();
        $checkStmt->store_result();
        if ($checkStmt->num_rows > 0) {
            $errors[] = 'This email address is already used by another account.';
        }
        $checkStmt->close();
    }

    // --- Profile photo upload ---
    if (
        empty($errors)
        && isset($_FILES['profile_photo'])
        && $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        if ($_FILES['profile_photo']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Profile photo upload failed. Please choose another file.';
        } elseif ($_FILES['profile_photo']['size'] > 2 * 1024 * 1024) {
            $errors[] = 'Profile photo must not exceed 2 MB.';
        } else {
            $originalName = $_FILES['profile_photo']['name'];
            $tmpName = $_FILES['profile_photo']['tmp_name'];
            $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
            $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
            $mimeType = function_exists('mime_content_type') ? mime_content_type($tmpName) : '';

            if (!in_array($extension, $allowedExtensions, true)) {
                $errors[] = 'Profile photo must be JPG, JPEG, PNG, or WebP.';
            } elseif ($mimeType !== '' && !in_array($mimeType, $allowedMimes, true)) {
                $errors[] = 'Profile photo file type is not allowed.';
            } else {
                $uploadDir = __DIR__ . '/../assets/uploads/profile_photos/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }

                $safeName = 'profile_' . $userId . '_' . uniqid('', true) . '.' . $extension;
                $destination = $uploadDir . $safeName;

                if (move_uploaded_file($tmpName, $destination)) {
                    $newProfilePhoto = 'assets/uploads/profile_photos/' . $safeName;
                } else {
                    $errors[] = 'Could not save the profile photo. Please check folder permissions.';
                }
            }
        }
    }

    // --- Update database if no errors ---
    if (empty($errors)) {
        $fullNameValue = $fullName !== '' ? $fullName : null;
        $phoneValue = $phone !== '' ? $phone : null;

        $updateStmt = $conn->prepare(
            "UPDATE users
             SET username = ?, email = ?, full_name = ?, phone = ?, profile_photo = ?, updated_at = NOW()
             WHERE id = ?"
        );
        $updateStmt->bind_param(
            "sssssi",
            $username,
            $email,
            $fullNameValue,
            $phoneValue,
            $newProfilePhoto,
            $userId
        );

        if ($updateStmt->execute()) {
            $_SESSION['username'] = $username;
            $_SESSION['email'] = $email;
            $_SESSION['full_name'] = $fullNameValue ?: '';
            $_SESSION['profile_photo'] = $newProfilePhoto ?: '';
            $_SESSION['flash_success'] = 'Profile updated successfully.';
            $updateStmt->close();
            $conn->close();
            header('Location: /TWT6223_Project/auth/profile.php');
            exit();
        }

        $errors[] = 'Profile update failed. Please try again later.';
        $updateStmt->close();
    }

    // Keep form data populated on error
    $currentUser['username'] = $username;
    $currentUser['email'] = $email;
    $currentUser['full_name'] = $fullName;
    $currentUser['phone'] = $phone;
    $currentUser['profile_photo'] = $newProfilePhoto;
}

$conn->close();

$pageTitle = 'My Profile';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>My Profile</h1>
        <p>Update your account details and profile photo.</p>
    </div>
    <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
        <a href="/TWT6223_Project/admin/dashboard.php" class="btn btn-outline">Back to Dashboard</a>
    <?php else: ?>
        <a href="/TWT6223_Project/index.php" class="btn btn-outline">Back to Dashboard</a>
    <?php endif; ?>
</div>

<?php if (!$profileReady): ?>
    <div class="alert alert-warning">
        Profile fields are not available in the database yet. Run the users table migration from README.md, then reload this page.
    </div>
<?php else: ?>
    <?php
    $photoSrc = profilePhotoSrc($currentUser['profile_photo'] ?? '');
    $displayName = trim($currentUser['full_name'] ?? '') !== ''
        ? $currentUser['full_name']
        : $currentUser['username'];
    $initial = strtoupper(substr(trim($displayName), 0, 1)) ?: 'U';
    ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <ul class="alert-list">
                <?php foreach ($errors as $error): ?>
                    <li><?php echo htmlspecialchars($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="profile-layout">
        <!-- Left: Photo Panel -->
        <aside class="profile-photo-panel">
            <div class="profile-photo-large" id="profilePhotoPreviewBox">
                <?php if ($photoSrc): ?>
                    <img src="<?php echo htmlspecialchars($photoSrc); ?>" alt="Profile photo" id="profilePhotoPreview">
                <?php else: ?>
                    <span id="profilePhotoInitial"><?php echo htmlspecialchars($initial); ?></span>
                    <img src="" alt="Profile photo preview" id="profilePhotoPreview" style="display:none;">
                <?php endif; ?>
            </div>
            <h2><?php echo htmlspecialchars($displayName); ?></h2>
            <p class="profile-role-badge"><?php echo htmlspecialchars(ucfirst($currentUser['role'])); ?> Account</p>
            <?php if (!empty($currentUser['email'])): ?>
                <p class="profile-email"><?php echo htmlspecialchars($currentUser['email']); ?></p>
            <?php endif; ?>
        </aside>

        <!-- Right: Edit Form -->
        <section class="profile-form-card">
            <form method="POST" action="/TWT6223_Project/auth/profile.php" enctype="multipart/form-data" id="profileForm" novalidate>
                <h3 class="profile-form-title">Account Information</h3>

                <div class="form-row">
                    <div class="form-group">
                        <label for="username">Username <span class="required-star">*</span></label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            class="form-input"
                            value="<?php echo htmlspecialchars($currentUser['username']); ?>"
                            placeholder="Your username"
                            required
                            minlength="3"
                        >
                    </div>
                    <div class="form-group">
                        <label for="email">Email Address <span class="required-star">*</span></label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-input"
                            value="<?php echo htmlspecialchars($currentUser['email']); ?>"
                            placeholder="you@example.com"
                            required
                        >
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="full_name">Full Name</label>
                        <input
                            type="text"
                            id="full_name"
                            name="full_name"
                            class="form-input"
                            value="<?php echo htmlspecialchars($currentUser['full_name'] ?? ''); ?>"
                            placeholder="e.g. Ahmad bin Ali"
                        >
                    </div>
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input
                            type="text"
                            id="phone"
                            name="phone"
                            class="form-input"
                            value="<?php echo htmlspecialchars($currentUser['phone'] ?? ''); ?>"
                            placeholder="e.g. 0123456789"
                        >
                        <span class="form-hint">Malaysian format: 0123456789, 012-3456789, or +60123456789</span>
                    </div>
                </div>

                <div class="form-group">
                    <label for="profile_photo">Profile Photo</label>
                    <input
                        type="file"
                        id="profile_photo"
                        name="profile_photo"
                        class="form-input form-input-file"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >
                    <span class="form-hint">Allowed: JPG, JPEG, PNG, or WebP. Maximum size: 2 MB.</span>
                </div>

                <div class="profile-actions">
                    <button type="button" class="btn btn-primary" id="profileSaveBtn">Save Profile</button>
                    <a href="/TWT6223_Project/auth/profile.php" class="btn btn-secondary">Reset</a>
                </div>
            </form>
        </section>
    </div>

    <!-- Profile Save Confirmation Modal -->
    <div class="modal-overlay" id="profileSaveModal" role="dialog" aria-modal="true" aria-labelledby="profileSaveModalTitle">
        <div class="modal">
            <div class="modal-header">
                <h3 id="profileSaveModalTitle">Save Profile Changes</h3>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to update your profile information?</p>
                <p class="help-muted">This includes changes to your username, email, full name, phone number, and profile photo.</p>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" type="button" onclick="closeProfileSaveModal()">Cancel</button>
                <button class="btn btn-primary" type="button" onclick="confirmProfileSave()">Yes, Save Changes</button>
            </div>
        </div>
    </div>
<?php endif; ?>

<script src="/TWT6223_Project/assets/js/auth.js"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
