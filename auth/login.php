<?php
/**
 * Login Page
 *
 * Handles login for both normal users and admins.
 *
 * Error messages:
 *  - Empty fields       → "Please enter both email and password."
 *  - Email not found    → "No account was found with this email address. Please create an account first."
 *  - Wrong password     → "Incorrect password. Please try again."
 */

session_start();

if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: ../admin/dashboard.php');
    } else {
        header('Location: ../index.php');
    }
    exit();
}

require_once __DIR__ . '/../config/database.php';

$email = '';
$errorMessage = '';

function loginHasProfileColumns(mysqli $conn): bool
{
    $fullName = $conn->query("SHOW COLUMNS FROM users LIKE 'full_name'");
    $profilePhoto = $conn->query("SHOW COLUMNS FROM users LIKE 'profile_photo'");

    return $fullName && $fullName->num_rows > 0
        && $profilePhoto && $profilePhoto->num_rows > 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $errorMessage = 'Please enter both email and password.';
    } else {
        $extraColumns = loginHasProfileColumns($conn) ? ", full_name, profile_photo" : "";

        $stmt = $conn->prepare("SELECT id, username, email, password, role $extraColumns FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            if (password_verify($password, $user['password'])) {
                // Login successful — populate session
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['full_name'] = $user['full_name'] ?? '';
                $_SESSION['profile_photo'] = $user['profile_photo'] ?? '';

                if ($user['role'] === 'admin') {
                    header('Location: ../admin/dashboard.php');
                } else {
                    header('Location: ../index.php');
                }
                exit();
            } else {
                // Email exists but password is wrong
                $errorMessage = 'Incorrect password. Please try again.';
            }
        } else {
            // No user found with this email
            $errorMessage = 'No account was found with this email address. Please create an account first.';
        }

        $stmt->close();
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Digital Library</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="auth-page">
        <video class="auth-bg-video" autoplay muted loop playsinline poster="Login Background.png">
            <source src="../assets/background/login-bg.mp4" type="video/mp4">
        </video>
        <div class="auth-overlay"></div>

        <div class="auth-container">
            <div class="auth-card">
                <div class="auth-card-header">
                    <div class="auth-icon">
                        <span class="brand-icon brand-icon-large" aria-hidden="true"><span></span></span>
                    </div>
                    <h1>Welcome Back</h1>
                    <p>Sign in to Digital Library and manage your reading.</p>
                </div>

                <?php if ($errorMessage !== ''): ?>
                    <div class="alert alert-error">
                        <?php echo htmlspecialchars($errorMessage); ?>
                    </div>
                <?php endif; ?>

                <form id="loginForm" method="POST" action="login.php" novalidate>
                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-input"
                            placeholder="you@example.com"
                            value="<?php echo htmlspecialchars($email); ?>"
                            autocomplete="email"
                        >
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-input"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                        >
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Sign In</button>
                </form>

                <div class="auth-card-footer">
                    Don't have an account?
                    <a href="register.php">Create one here</a>
                </div>
            </div>
        </div>
    </div>

    <script src="../assets/js/auth.js"></script>
</body>
</html>
