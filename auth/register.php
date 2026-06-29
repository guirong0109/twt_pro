<?php
/**
 * Registration Page
 *
 * Normal users can create an account here. Admin accounts are created
 * manually in the database.
 *
 * Validates both email uniqueness and username uniqueness before insert.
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

$username = '';
$email = '';
$errorMessage = '';
$successMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($username === '' || $email === '' || $password === '' || $confirmPassword === '') {
        $errorMessage = 'Please fill in all fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'Please enter a valid email address.';
    } elseif (strlen($password) < 6) {
        $errorMessage = 'Password must be at least 6 characters long.';
    } elseif ($password !== $confirmPassword) {
        $errorMessage = 'Passwords do not match.';
    } else {
        // Check if email is already registered
        $emailCheck = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $emailCheck->bind_param("s", $email);
        $emailCheck->execute();
        $emailCheck->store_result();

        if ($emailCheck->num_rows > 0) {
            $errorMessage = 'This email is already registered. Please use a different email or sign in.';
        } else {
            // Check if username is already taken
            $userCheck = $conn->prepare("SELECT id FROM users WHERE username = ?");
            $userCheck->bind_param("s", $username);
            $userCheck->execute();
            $userCheck->store_result();

            if ($userCheck->num_rows > 0) {
                $errorMessage = 'This username is already taken. Please choose another.';
            } else {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $insertStmt = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, 'user')");
                $insertStmt->bind_param("sss", $username, $email, $hashedPassword);

                if ($insertStmt->execute()) {
                    $successMessage = 'Registration successful! You can now <a href="login.php">sign in</a>.';
                    $username = '';
                    $email = '';
                } else {
                    $errorMessage = 'Something went wrong. Please try again later.';
                }

                $insertStmt->close();
            }

            $userCheck->close();
        }

        $emailCheck->close();
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Digital Library</title>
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
                    <h1>Create Account</h1>
                    <p>Join the Digital Library and start reserving books.</p>
                </div>

                <?php if ($errorMessage !== ''): ?>
                    <div class="alert alert-error">
                        <?php echo htmlspecialchars($errorMessage); ?>
                    </div>
                <?php endif; ?>

                <?php if ($successMessage !== ''): ?>
                    <div class="alert alert-success">
                        <?php echo $successMessage; ?>
                    </div>
                <?php endif; ?>

                <form id="registerForm" method="POST" action="register.php" novalidate>
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            class="form-input"
                            placeholder="Choose a username"
                            value="<?php echo htmlspecialchars($username); ?>"
                            autocomplete="username"
                        >
                    </div>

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
                            placeholder="At least 6 characters"
                            autocomplete="new-password"
                        >
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm Password</label>
                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            class="form-input"
                            placeholder="Re-enter your password"
                            autocomplete="new-password"
                        >
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Create Account</button>
                </form>

                <div class="auth-card-footer">
                    Already have an account?
                    <a href="login.php">Sign in here</a>
                </div>
            </div>
        </div>
    </div>

    <script src="../assets/js/auth.js"></script>
</body>
</html>
