<?php
// middleware/auth.php
// Session-based auth guard. Include this at the top of any page that requires login.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Path to the login page, relative to the web root.
 */
define('LOGIN_REDIRECT_DEFAULT', '/S_ETEC/PHP + LARAVEL/PHP/Team5-Clinic/auth/login.php');
define('BASE_URL', '/S_ETEC/PHP + LARAVEL/PHP/Team5-Clinic');

/**
 * Require that a user is logged in. If not, redirect to the login page.
 */
function requireLogin(): void
{
    if (!isset($_SESSION['user_id'])) {
        header("Location: " . LOGIN_REDIRECT_DEFAULT);
        exit;
    }
}

/**
 * Require that the logged-in user has one of the given roles.
 *
 * Usage:
 *   requireRole('admin');
 *   requireRole(['admin', 'doctor']);
 */
function requireRole($roles): void
{
    requireLogin();

    $allowed = is_array($roles) ? $roles : [$roles];

    if (!in_array($_SESSION['role'] ?? '', $allowed, true)) {
        denyAccess();
    }
}

function denyAccess(): void
{
    http_response_code(403);
    echo "<!DOCTYPE html><html><head><title>Access Denied</title>";
    echo "<style>body{font-family:system-ui;display:flex;align-items:center;justify-content:center;min-height:100vh;background:#f8fafc;margin:0}";
    echo ".box{text-align:center;background:#fff;padding:40px;border-radius:16px;box-shadow:0 4px 20px rgba(0,0,0,.06)}";
    echo "h2{color:#dc2626;margin:0 0 8px}p{color:#64748b}a{color:#2563eb;text-decoration:none;font-weight:600}</style></head><body>";
    echo "<div class='box'><h2>403 - Access Denied</h2>";
    echo "<p>You don't have permission to view this page.</p>";
    echo "<a href='" . BASE_URL . "/modules/dashboard/index.php'>&larr; Back to Dashboard</a></div>";
    echo "</body></html>";
    exit;
}

/**
 * Helper: get the current logged-in user's data from the session.
 * Returns null if not logged in.
 */
function currentUser(): ?array
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    return [
        'id'       => $_SESSION['user_id'],
        'username' => $_SESSION['username'] ?? null,
        'email'    => $_SESSION['email'] ?? null,
        'role'     => $_SESSION['role'] ?? null,
    ];
}

/**
 * Helper: check if the current user is logged in, without redirecting.
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']);
}

/**
 * Check if the current user has a specific role (or any of the given roles).
 */
function hasRole($roles): bool
{
    if (!isLoggedIn()) {
        return false;
    }
    $allowed = is_array($roles) ? $roles : [$roles];
    return in_array($_SESSION['role'] ?? '', $allowed, true);
}

function isAdmin(): bool
{
    return hasRole('admin');
}

function isDoctor(): bool
{
    return hasRole('doctor');
}

function isPatient(): bool
{
    return hasRole('patient');
}

/**
 * Get the doctors.id linked to the current user (via doctors.user_id).
 * Returns null if not a doctor or no linked record.
 */
function getDoctorId(PDO $pdo): ?int
{
    if (!isDoctor() && !isAdmin()) {
        return null;
    }

    // Cache in session to avoid repeated queries
    if (isset($_SESSION['doctor_id'])) {
        return (int) $_SESSION['doctor_id'] ?: null;
    }

    $stmt = $pdo->prepare("SELECT id FROM doctors WHERE user_id = ? LIMIT 1");
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch();

    $_SESSION['doctor_id'] = $row ? (int) $row['id'] : 0;
    return $row ? (int) $row['id'] : null;
}

function requireDoctorProfile(PDO $pdo): int
{
    $doctorId = getDoctorId($pdo);

    if (!$doctorId) {
        denyAccess();
    }

    return $doctorId;
}

/**
 * Get the patients.id linked to the current user (via patients.user_id).
 * Returns null if not a patient or no linked record.
 */
function getPatientId(PDO $pdo): ?int
{
    if (!isPatient() && !isAdmin()) {
        return null;
    }

    if (isset($_SESSION['patient_id'])) {
        return (int) $_SESSION['patient_id'] ?: null;
    }

    $stmt = $pdo->prepare("SELECT id FROM patients WHERE user_id = ? LIMIT 1");
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch();

    $_SESSION['patient_id'] = $row ? (int) $row['id'] : 0;
    return $row ? (int) $row['id'] : null;
}

function requirePatientProfile(PDO $pdo): int
{
    $patientId = getPatientId($pdo);

    if (!$patientId) {
        denyAccess();
    }

    return $patientId;
}

/**
 * Redirect the current user to the correct home page for their role.
 */
function redirectByRole(): void
{
    $role = $_SESSION['role'] ?? 'patient';

    // All roles land on the dashboard; the dashboard itself adapts by role.
    header("Location: " . BASE_URL . "/modules/dashboard/index.php");
    exit;
}
