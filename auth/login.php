<?php
// auth/login.php
session_start();
require_once __DIR__ . '/../config/db.php';

// Already logged in → go to dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: ../modules/dashboard/index.php");
    exit;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login    = trim($_POST['login'] ?? ''); // username or email
    $password = $_POST['password'] ?? '';

    if ($login === '') {
        $errors[] = "Username or email is required.";
    }
    if ($password === '') {
        $errors[] = "Password is required.";
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT id, username, email, password, role FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$login, $login]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Login success - store session data
            $_SESSION['user_id']  = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['email']    = $user['email'];
            $_SESSION['role']     = $user['role'];

            // Cache linked profile IDs for doctor / patient roles
            if ($user['role'] === 'doctor') {
                $dStmt = $pdo->prepare("SELECT id FROM doctors WHERE user_id = ? LIMIT 1");
                $dStmt->execute([$user['id']]);
                $doc = $dStmt->fetch();
                $_SESSION['doctor_id'] = $doc ? (int) $doc['id'] : 0;
            } elseif ($user['role'] === 'patient') {
                $pStmt = $pdo->prepare("SELECT id FROM patients WHERE user_id = ? LIMIT 1");
                $pStmt->execute([$user['id']]);
                $pat = $pStmt->fetch();
                $_SESSION['patient_id'] = $pat ? (int) $pat['id'] : 0;
            }

            // All roles go to the dashboard (content adapts by role)
            header("Location: ../modules/dashboard/index.php");
            exit;
        } else {
            $errors[] = "Invalid username/email or password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Team5 Clinic</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

    <div class="auth-container">
        <h2>Welcome Back</h2>
        <p class="auth-subtitle">Sign in to your ClinicCare account</p>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST" class="auth-form">
            <div class="form-group">
                <label for="login">Username or Email</label>
                <input type="text" id="login" name="login"
                       value="<?php echo htmlspecialchars($_POST['login'] ?? ''); ?>" required>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>

            <button type="submit" class="btn-submit">Login</button>
        </form>

        <p class="auth-switch">Don't have an account? <a href="register.php">Register here</a></p>
    </div>

</body>
</html>
