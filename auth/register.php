<?php
// auth/register.php
session_start();
require_once __DIR__ . '/../config/db.php';

$errors = [];
$success = false;

// Fetch departments for doctor registration
$departments = $pdo->query("SELECT id, name FROM departments ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    $role     = $_POST['role'] ?? 'patient';

    $name    = trim($_POST['name'] ?? '');
    $gender  = $_POST['gender'] ?? '';
    $phone   = trim($_POST['phone'] ?? '');
    $dob     = $_POST['dob'] ?? '';
    $address = trim($_POST['address'] ?? '');

    // Doctor-specific fields
    $department_id  = intval($_POST['department_id'] ?? 0);
    $specialization = trim($_POST['specialization'] ?? '');

    // Validation
    if ($username === '') {
        $errors[] = "Username is required.";
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "A valid email is required.";
    }
    if (strlen($password) < 6) {
        $errors[] = "Password must be at least 6 characters.";
    }
    if ($password !== $confirm) {
        $errors[] = "Passwords do not match.";
    }
    if ($name === '') {
        $errors[] = "Full name is required.";
    }
    if ($phone === '') {
        $errors[] = "Phone number is required.";
    }

    if ($role === 'patient') {
        if (!in_array($gender, ['Male', 'Female', 'Other'])) {
            $errors[] = "Please select a gender.";
        }
    }

    if ($role === 'doctor') {
        if ($department_id <= 0) {
            $errors[] = "Please select a department.";
        }
    }

    // Check if username or email already exists
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            $errors[] = "An account with this username or email already exists.";
        }
    }

    // Insert new user + profile record (transaction)
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare(
                "INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([$username, $email, $hashed_password, $role]);
            $user_id = $pdo->lastInsertId();

            if ($role === 'patient') {
                $stmt = $pdo->prepare(
                    "INSERT INTO patients (user_id, name, gender, phone, dob, address) VALUES (?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([
                    $user_id,
                    $name,
                    $gender,
                    $phone,
                    $dob !== '' ? $dob : null,
                    $address !== '' ? $address : null
                ]);
            } elseif ($role === 'doctor') {
                $stmt = $pdo->prepare(
                    "INSERT INTO doctors (user_id, department_id, name, phone, email, specialization) VALUES (?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([
                    $user_id,
                    $department_id,
                    $name,
                    $phone,
                    $email,
                    $specialization !== '' ? $specialization : null
                ]);
            }

            $pdo->commit();
            $success = true;
        } catch (PDOException $e) {
            $pdo->rollBack();
            $errors[] = "Something went wrong. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Team5 Clinic</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .role-toggle {
            display: flex;
            gap: 12px;
            margin-bottom: 8px;
        }
        .role-option {
            flex: 1;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s ease;
            background: #f8fafc;
            font-weight: 600;
            font-size: 14px;
            color: #64748b;
        }
        .role-option:hover {
            border-color: #93c5fd;
            background: #eff6ff;
        }
        .role-option.selected {
            border-color: #2563eb;
            background: #eff6ff;
            color: #2563eb;
        }
        .role-option input {
            display: none;
        }
        .role-fields {
            display: none;
        }
        .role-fields.active {
            display: block;
        }
    </style>
</head>
<body>

    <div class="auth-container">
        <h2>Create an Account</h2>

        <?php if ($success): ?>
            <div class="alert alert-success">
                Registration successful! You can now <a href="login.php">log in</a>.
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (!$success): ?>
        <form action="register.php" method="POST" class="auth-form">
            
            <!-- Role Selection -->
            <div class="form-group">
                <label>I am registering as</label>
                <div class="role-toggle">
                    <label class="role-option <?= ($_POST['role'] ?? 'patient') === 'patient' ? 'selected' : '' ?>" onclick="toggleRole('patient')">
                        <input type="radio" name="role" value="patient" <?= ($_POST['role'] ?? 'patient') === 'patient' ? 'checked' : '' ?>>
                        🏥 Patient
                    </label>
                    <label class="role-option <?= ($_POST['role'] ?? '') === 'doctor' ? 'selected' : '' ?>" onclick="toggleRole('doctor')">
                        <input type="radio" name="role" value="doctor" <?= ($_POST['role'] ?? '') === 'doctor' ? 'checked' : '' ?>>
                        👨‍⚕️ Doctor
                    </label>
                </div>
            </div>

            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username"
                       value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" required>
            </div>

            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email"
                       value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <input type="password" id="confirm_password" name="confirm_password" required>
            </div>

            <div class="form-group">
                <label for="name">Full Name</label>
                <input type="text" id="name" name="name"
                       value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required>
            </div>

            <!-- Patient Fields -->
            <div id="patientFields" class="role-fields <?= ($_POST['role'] ?? 'patient') === 'patient' ? 'active' : '' ?>">
                <div class="form-group">
                    <label for="gender">Gender</label>
                    <select id="gender" name="gender">
                        <option value="">-- Select --</option>
                        <option value="Male" <?= ($_POST['gender'] ?? '') === 'Male' ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= ($_POST['gender'] ?? '') === 'Female' ? 'selected' : '' ?>>Female</option>
                        <option value="Other" <?= ($_POST['gender'] ?? '') === 'Other' ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="phone">Phone</label>
                    <input type="text" id="phone" name="phone"
                           value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>" required>
                </div>

                <div class="form-group">
                    <label for="dob">Date of Birth</label>
                    <input type="date" id="dob" name="dob"
                           value="<?php echo htmlspecialchars($_POST['dob'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label for="address">Address</label>
                    <input type="text" id="address" name="address"
                           value="<?php echo htmlspecialchars($_POST['address'] ?? ''); ?>">
                </div>
            </div>

            <!-- Doctor Fields -->
            <div id="doctorFields" class="role-fields <?= ($_POST['role'] ?? '') === 'doctor' ? 'active' : '' ?>">
                <div class="form-group">
                    <label for="department_id">Department</label>
                    <select id="department_id" name="department_id">
                        <option value="">-- Select Department --</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= $dept['id'] ?>" <?= ($_POST['department_id'] ?? 0) == $dept['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($dept['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="specialization">Specialization</label>
                    <input type="text" id="specialization" name="specialization"
                           value="<?php echo htmlspecialchars($_POST['specialization'] ?? ''); ?>"
                           placeholder="e.g. Cardiologist, Pediatrician">
                </div>

                <div class="form-group">
                    <label for="phone">Phone</label>
                    <input type="text" id="phone_doctor" name="phone"
                           value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>" required>
                </div>
            </div>

            <button type="submit" class="btn-submit">Register</button>
        </form>
        <?php endif; ?>

        <p class="auth-switch">Already have an account? <a href="login.php">Login here</a></p>
    </div>

    <script>
    function toggleRole(role) {
        // Update radio button
        document.querySelectorAll('input[name="role"]').forEach(r => {
            r.checked = r.value === role;
        });

        // Update visual selection
        document.querySelectorAll('.role-option').forEach(el => {
            const input = el.querySelector('input');
            el.classList.toggle('selected', input && input.checked);
        });

        // Toggle field sections
        document.getElementById('patientFields').classList.toggle('active', role === 'patient');
        document.getElementById('doctorFields').classList.toggle('active', role === 'doctor');

        // Toggle required attributes
        document.querySelectorAll('#patientFields [required]').forEach(el => el.required = role === 'patient');
        document.querySelectorAll('#doctorFields [required]').forEach(el => el.required = role === 'doctor');
    }

    // Initialize on page load
    document.addEventListener('DOMContentLoaded', function() {
        const selectedRole = document.querySelector('input[name="role"]:checked');
        if (selectedRole) {
            toggleRole(selectedRole.value);
        }
    });
    </script>

</body>
</html>