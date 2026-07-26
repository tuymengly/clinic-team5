<?php
// modules/dashboard/index.php
// Role-aware dashboard:
//   admin   → full clinic overview
//   doctor  → their patients & appointments
//   patient → personal profile & own appointments only

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../middleware/auth.php';
requireLogin();

$user_role = $_SESSION['role'] ?? 'guest';
$user_name = $_SESSION['username'] ?? 'User';
$user_id   = (int) ($_SESSION['user_id'] ?? 0);

// ============================================================
//  ADMIN DASHBOARD DATA
// ============================================================
if ($user_role === 'admin') {
    $stats = [
        'total_patients'     => (int) $pdo->query("SELECT COUNT(*) FROM patients")->fetchColumn(),
        'total_doctors'      => (int) $pdo->query("SELECT COUNT(*) FROM doctors")->fetchColumn(),
        'total_appointments' => (int) $pdo->query("SELECT COUNT(*) FROM appointments")->fetchColumn(),
        'total_departments'  => (int) $pdo->query("SELECT COUNT(*) FROM departments")->fetchColumn(),
        'pending_appts'      => (int) $pdo->query("SELECT COUNT(*) FROM appointments WHERE status='Pending'")->fetchColumn(),
        'today_appts'        => (int) $pdo->query("SELECT COUNT(*) FROM appointments WHERE appointment_date = CURDATE()")->fetchColumn(),
    ];

    $todayAppointments = $pdo->query("
        SELECT a.id, a.appointment_time, a.status,
               p.name AS patient_name, d.name AS doctor_name
        FROM appointments a
        JOIN patients p ON a.patient_id = p.id
        JOIN doctors d ON a.doctor_id = d.id
        WHERE a.appointment_date = CURDATE()
        ORDER BY a.appointment_time ASC
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);

    $recentAppointments = $pdo->query("
        SELECT a.id, a.appointment_date, a.appointment_time, a.status,
               p.name AS patient_name, d.name AS doctor_name
        FROM appointments a
        JOIN patients p ON a.patient_id = p.id
        JOIN doctors d ON a.doctor_id = d.id
        ORDER BY a.created_at DESC
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);

    $recentPatients = $pdo->query("
        SELECT id, name, phone, created_at
        FROM patients
        ORDER BY created_at DESC
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
}

// ============================================================
//  DOCTOR DASHBOARD DATA
// ============================================================
if ($user_role === 'doctor') {
    $doctor_id = getDoctorId($pdo);

    if ($doctor_id) {
        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT patient_id) FROM appointments WHERE doctor_id = ?");
        $stmt->execute([$doctor_id]);
        $myPatients = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE doctor_id = ?");
        $stmt->execute([$doctor_id]);
        $myAppointments = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND status = 'Pending'");
        $stmt->execute([$doctor_id]);
        $myPending = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND appointment_date = CURDATE()");
        $stmt->execute([$doctor_id]);
        $myToday = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("
            SELECT a.id, a.appointment_time, a.status, a.notes,
                   p.name AS patient_name, p.phone AS patient_phone
            FROM appointments a
            JOIN patients p ON a.patient_id = p.id
            WHERE a.doctor_id = ? AND a.appointment_date = CURDATE()
            ORDER BY a.appointment_time ASC
            LIMIT 10
        ");
        $stmt->execute([$doctor_id]);
        $todayAppointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare("
            SELECT a.id, a.appointment_date, a.appointment_time, a.status,
                   p.name AS patient_name
            FROM appointments a
            JOIN patients p ON a.patient_id = p.id
            WHERE a.doctor_id = ?
            ORDER BY a.appointment_date DESC, a.appointment_time DESC
            LIMIT 8
        ");
        $stmt->execute([$doctor_id]);
        $recentAppointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Patients this doctor has seen
        $stmt = $pdo->prepare("
            SELECT DISTINCT p.id, p.name, p.phone, p.gender,
                   MAX(a.appointment_date) AS last_visit
            FROM patients p
            JOIN appointments a ON a.patient_id = p.id
            WHERE a.doctor_id = ?
            GROUP BY p.id, p.name, p.phone, p.gender
            ORDER BY last_visit DESC
            LIMIT 5
        ");
        $stmt->execute([$doctor_id]);
        $myPatientList = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $myPatients = $myAppointments = $myPending = $myToday = 0;
        $todayAppointments = $recentAppointments = $myPatientList = [];
    }

    $stats = [
        'my_patients'     => $myPatients,
        'my_appointments' => $myAppointments,
        'pending'         => $myPending,
        'today'           => $myToday,
    ];
}

// ============================================================
//  PATIENT DASHBOARD DATA
// ============================================================
if ($user_role === 'patient') {
    $patient_id = getPatientId($pdo);
    $profile = null;
    $myAppointments = [];
    $upcomingCount = 0;
    $completedCount = 0;
    $pendingCount = 0;

    if ($patient_id) {
        $stmt = $pdo->prepare("SELECT * FROM patients WHERE id = ?");
        $stmt->execute([$patient_id]);
        $profile = $stmt->fetch(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare("
            SELECT a.id, a.appointment_date, a.appointment_time, a.status, a.notes,
                   d.name AS doctor_name, d.specialization,
                   dep.name AS department_name
            FROM appointments a
            JOIN doctors d ON a.doctor_id = d.id
            LEFT JOIN departments dep ON d.department_id = dep.id
            WHERE a.patient_id = ?
            ORDER BY a.appointment_date DESC, a.appointment_time DESC
            LIMIT 15
        ");
        $stmt->execute([$patient_id]);
        $myAppointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND status = 'Pending'");
        $stmt->execute([$patient_id]);
        $pendingCount = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND status = 'Completed'");
        $stmt->execute([$patient_id]);
        $completedCount = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM appointments
            WHERE patient_id = ? AND appointment_date >= CURDATE()
              AND status IN ('Pending', 'Approved')
        ");
        $stmt->execute([$patient_id]);
        $upcomingCount = (int) $stmt->fetchColumn();
    }

    $stats = [
        'upcoming'  => $upcomingCount,
        'pending'   => $pendingCount,
        'completed' => $completedCount,
        'total'     => count($myAppointments),
    ];
}

function statusBadge(string $status): string
{
    $map = [
        'Pending'   => 'bg-warning text-dark',
        'Approved'  => 'bg-info text-dark',
        'Completed' => 'bg-success',
        'Cancelled' => 'bg-danger',
    ];
    $cls = $map[$status] ?? 'bg-secondary';
    return '<span class="badge ' . $cls . '">' . htmlspecialchars($status) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Team5 Clinic</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../../assets/css/style.css" rel="stylesheet">
    <style>
        .main-content { margin-left: 260px; padding: 32px 40px; min-height: 100vh; background: #f8fafc; }
        .stat-card { border: 0; border-radius: 16px; box-shadow: 0 4px 12px rgba(0,0,0,.04); }
        .activity-list { list-style: none; margin: 0; padding: 0; }
        .activity-list li { display: flex; gap: 12px; align-items: flex-start; padding: 12px 0; border-bottom: 1px solid #f1f5f9; }
        .activity-list li:last-child { border-bottom: none; }
        .activity-dot { width: 10px; height: 10px; border-radius: 50%; margin-top: 6px; flex-shrink: 0; }
        .activity-dot.green { background: #22c55e; }
        .activity-dot.yellow { background: #eab308; }
        .activity-dot.red { background: #ef4444; }
        .activity-dot.blue { background: #3b82f6; }
        .dashboard-table { width: 100%; border-collapse: collapse; }
        .dashboard-table th { font-size: 11px; text-transform: uppercase; color: #64748b; padding: 12px 16px; background: #f8fafc; border-bottom: 1px solid #f1f5f9; }
        .dashboard-table td { padding: 14px 16px; border-bottom: 1px solid #f8fafc; font-size: 14px; color: #334155; }
        .profile-card { border-radius: 16px; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/sidebar.php'; ?>

    <div class="main-content">

<?php if ($user_role === 'admin'): ?>
        <!-- ===================== ADMIN DASHBOARD ===================== -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="mb-1">Admin Dashboard</h2>
                <p class="text-muted mb-0">Welcome back, <?= htmlspecialchars($user_name) ?>! Here's your clinic overview.</p>
            </div>
            <span class="badge bg-primary fs-6 px-3 py-2">
                <i class="bi bi-calendar-check me-1"></i><?= date('l, F j, Y') ?>
            </span>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-3 col-6">
                <div class="card stat-card p-3 h-100">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-primary bg-opacity-10 p-3 me-3"><i class="bi bi-people fs-4 text-primary"></i></div>
                        <div><h3 class="mb-0 fw-bold"><?= $stats['total_patients'] ?></h3><small class="text-muted">Total Patients</small></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="card stat-card p-3 h-100">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-success bg-opacity-10 p-3 me-3"><i class="bi bi-person-badge fs-4 text-success"></i></div>
                        <div><h3 class="mb-0 fw-bold"><?= $stats['total_doctors'] ?></h3><small class="text-muted">Total Doctors</small></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="card stat-card p-3 h-100">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-warning bg-opacity-10 p-3 me-3"><i class="bi bi-calendar3 fs-4 text-warning"></i></div>
                        <div><h3 class="mb-0 fw-bold"><?= $stats['total_appointments'] ?></h3><small class="text-muted">Appointments</small></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="card stat-card p-3 h-100">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-info bg-opacity-10 p-3 me-3"><i class="bi bi-building fs-4 text-info"></i></div>
                        <div><h3 class="mb-0 fw-bold"><?= $stats['total_departments'] ?></h3><small class="text-muted">Departments</small></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card stat-card p-3">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-danger bg-opacity-10 p-3 me-3"><i class="bi bi-clock-history fs-4 text-danger"></i></div>
                        <div><h3 class="mb-0 fw-bold"><?= $stats['pending_appts'] ?></h3><small class="text-muted">Pending Appointments</small></div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card stat-card p-3">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-success bg-opacity-10 p-3 me-3"><i class="bi bi-calendar-check fs-4 text-success"></i></div>
                        <div><h3 class="mb-0 fw-bold"><?= $stats['today_appts'] ?></h3><small class="text-muted">Today's Appointments</small></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-md-7">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-calendar-day text-primary me-2"></i>Today's Appointments</h5>
                        <a href="../appointments/index.php" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>
                    <div class="card-body p-0">
                        <?php if (count($todayAppointments) > 0): ?>
                        <div class="table-responsive">
                            <table class="dashboard-table mb-0">
                                <thead><tr><th>Time</th><th>Patient</th><th>Doctor</th><th>Status</th></tr></thead>
                                <tbody>
                                    <?php foreach ($todayAppointments as $appt): ?>
                                    <tr>
                                        <td><?= date('h:i A', strtotime($appt['appointment_time'])) ?></td>
                                        <td><?= htmlspecialchars($appt['patient_name']) ?></td>
                                        <td><?= htmlspecialchars($appt['doctor_name']) ?></td>
                                        <td><?= statusBadge($appt['status']) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-5">
                            <i class="bi bi-calendar-check text-muted" style="font-size: 3rem;"></i>
                            <p class="text-muted mt-2 mb-0">No appointments scheduled for today.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-md-5">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-bottom py-3">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-activity text-success me-2"></i>Recent Activity</h5>
                    </div>
                    <div class="card-body p-0">
                        <ul class="activity-list px-3 py-2">
                            <?php foreach ($recentAppointments as $ra): ?>
                            <li>
                                <span class="activity-dot <?= strtolower($ra['status']) === 'completed' ? 'green' : (strtolower($ra['status']) === 'pending' ? 'yellow' : 'red') ?>"></span>
                                <div>
                                    <strong><?= htmlspecialchars($ra['patient_name']) ?></strong>
                                    <small class="text-muted d-block">
                                        with <?= htmlspecialchars($ra['doctor_name']) ?> —
                                        <?= date('M d, h:i A', strtotime($ra['appointment_date'] . ' ' . $ra['appointment_time'])) ?>
                                    </small>
                                </div>
                            </li>
                            <?php endforeach; ?>
                            <?php if (count($recentAppointments) === 0): ?>
                            <li class="text-muted text-center py-3">No recent activity</li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
                <div class="card border-0 shadow-sm mt-4">
                    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-person-plus text-primary me-2"></i>Recent Patients</h5>
                        <a href="../patients/index.php" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>
                    <div class="card-body p-0">
                        <ul class="activity-list px-3 py-2">
                            <?php foreach ($recentPatients as $rp): ?>
                            <li>
                                <span class="activity-dot blue"></span>
                                <div>
                                    <strong><?= htmlspecialchars($rp['name']) ?></strong>
                                    <small class="text-muted d-block">
                                        <?= htmlspecialchars($rp['phone']) ?> — Registered <?= date('M d', strtotime($rp['created_at'])) ?>
                                    </small>
                                </div>
                            </li>
                            <?php endforeach; ?>
                            <?php if (count($recentPatients) === 0): ?>
                            <li class="text-muted text-center py-3">No patients registered yet</li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

<?php elseif ($user_role === 'doctor'): ?>
        <!-- ===================== DOCTOR DASHBOARD ===================== -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="mb-1">Doctor Dashboard</h2>
                <p class="text-muted mb-0">Welcome, Dr. <?= htmlspecialchars($user_name) ?>! Here's your schedule overview.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="../appointments/create.php" class="btn btn-primary">
                    <i class="bi bi-plus-lg me-1"></i> New Appointment
                </a>
                <span class="badge bg-primary fs-6 px-3 py-2 align-self-center">
                    <i class="bi bi-calendar-check me-1"></i><?= date('l, F j, Y') ?>
                </span>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-3 col-6">
                <div class="card stat-card p-3 h-100">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-primary bg-opacity-10 p-3 me-3"><i class="bi bi-people fs-4 text-primary"></i></div>
                        <div><h3 class="mb-0 fw-bold"><?= $stats['my_patients'] ?></h3><small class="text-muted">My Patients</small></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="card stat-card p-3 h-100">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-info bg-opacity-10 p-3 me-3"><i class="bi bi-calendar3 fs-4 text-info"></i></div>
                        <div><h3 class="mb-0 fw-bold"><?= $stats['my_appointments'] ?></h3><small class="text-muted">Total Appointments</small></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="card stat-card p-3 h-100">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-warning bg-opacity-10 p-3 me-3"><i class="bi bi-clock-history fs-4 text-warning"></i></div>
                        <div><h3 class="mb-0 fw-bold"><?= $stats['pending'] ?></h3><small class="text-muted">Pending</small></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="card stat-card p-3 h-100">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-success bg-opacity-10 p-3 me-3"><i class="bi bi-calendar-check fs-4 text-success"></i></div>
                        <div><h3 class="mb-0 fw-bold"><?= $stats['today'] ?></h3><small class="text-muted">Today</small></div>
                    </div>
                </div>
            </div>
        </div>

        <?php if (!$doctor_id): ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            Your account is not linked to a doctor profile yet. Please contact an administrator.
        </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-md-7">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-calendar-day text-primary me-2"></i>Today's Appointments</h5>
                        <a href="../appointments/index.php" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>
                    <div class="card-body p-0">
                        <?php if (count($todayAppointments) > 0): ?>
                        <div class="table-responsive">
                            <table class="dashboard-table mb-0">
                                <thead><tr><th>Time</th><th>Patient</th><th>Phone</th><th>Status</th></tr></thead>
                                <tbody>
                                    <?php foreach ($todayAppointments as $appt): ?>
                                    <tr>
                                        <td><?= date('h:i A', strtotime($appt['appointment_time'])) ?></td>
                                        <td><?= htmlspecialchars($appt['patient_name']) ?></td>
                                        <td><?= htmlspecialchars($appt['patient_phone'] ?? '-') ?></td>
                                        <td><?= statusBadge($appt['status']) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-5">
                            <i class="bi bi-calendar-check text-muted" style="font-size: 3rem;"></i>
                            <p class="text-muted mt-2 mb-0">No appointments for today.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card border-0 shadow-sm mt-4">
                    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-clock-history text-info me-2"></i>Recent Appointments</h5>
                    </div>
                    <div class="card-body p-0">
                        <ul class="activity-list px-3 py-2">
                            <?php foreach ($recentAppointments as $ra): ?>
                            <li>
                                <span class="activity-dot <?= strtolower($ra['status']) === 'completed' ? 'green' : (strtolower($ra['status']) === 'pending' ? 'yellow' : 'red') ?>"></span>
                                <div>
                                    <strong><?= htmlspecialchars($ra['patient_name']) ?></strong>
                                    <small class="text-muted d-block">
                                        <?= date('M d, Y h:i A', strtotime($ra['appointment_date'] . ' ' . $ra['appointment_time'])) ?>
                                        — <?= htmlspecialchars($ra['status']) ?>
                                    </small>
                                </div>
                            </li>
                            <?php endforeach; ?>
                            <?php if (count($recentAppointments) === 0): ?>
                            <li class="text-muted text-center py-3">No appointments yet</li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="col-md-5">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-people text-primary me-2"></i>My Patients</h5>
                        <a href="../patients/index.php" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>
                    <div class="card-body p-0">
                        <ul class="activity-list px-3 py-2">
                            <?php foreach ($myPatientList as $mp): ?>
                            <li>
                                <span class="activity-dot blue"></span>
                                <div>
                                    <strong><?= htmlspecialchars($mp['name']) ?></strong>
                                    <small class="text-muted d-block">
                                        <?= htmlspecialchars($mp['phone']) ?> —
                                        Last visit <?= date('M d, Y', strtotime($mp['last_visit'])) ?>
                                    </small>
                                </div>
                            </li>
                            <?php endforeach; ?>
                            <?php if (count($myPatientList) === 0): ?>
                            <li class="text-muted text-center py-3">No patients assigned yet</li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>

                <div class="card border-0 shadow-sm mt-4 p-3">
                    <h6 class="fw-bold mb-3">Quick Actions</h6>
                    <div class="d-grid gap-2">
                        <a href="../appointments/create.php" class="btn btn-outline-primary text-start">
                            <i class="bi bi-calendar-plus me-2"></i> Create Appointment
                        </a>
                        <a href="../patients/index.php" class="btn btn-outline-secondary text-start">
                            <i class="bi bi-people me-2"></i> View Patients
                        </a>
                        <a href="../patients/create.php" class="btn btn-outline-secondary text-start">
                            <i class="bi bi-person-plus me-2"></i> Register Patient
                        </a>
                    </div>
                </div>
            </div>
        </div>

<?php elseif ($user_role === 'patient'): ?>
        <!-- ===================== PATIENT DASHBOARD ===================== -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="mb-1">My Dashboard</h2>
                <p class="text-muted mb-0">Welcome, <?= htmlspecialchars($profile['name'] ?? $user_name) ?>! Here is your health overview.</p>
            </div>
            <span class="badge bg-primary fs-6 px-3 py-2">
                <i class="bi bi-calendar-check me-1"></i><?= date('l, F j, Y') ?>
            </span>
        </div>

        <?php if (!$patient_id || !$profile): ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            Your account is not linked to a patient profile yet. Please contact the clinic.
        </div>
        <?php else: ?>

        <div class="row g-3 mb-4">
            <div class="col-md-4 col-6">
                <div class="card stat-card p-3 h-100">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-primary bg-opacity-10 p-3 me-3"><i class="bi bi-calendar-event fs-4 text-primary"></i></div>
                        <div><h3 class="mb-0 fw-bold"><?= $stats['upcoming'] ?></h3><small class="text-muted">Upcoming</small></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 col-6">
                <div class="card stat-card p-3 h-100">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-warning bg-opacity-10 p-3 me-3"><i class="bi bi-hourglass-split fs-4 text-warning"></i></div>
                        <div><h3 class="mb-0 fw-bold"><?= $stats['pending'] ?></h3><small class="text-muted">Pending</small></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 col-6">
                <div class="card stat-card p-3 h-100">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-success bg-opacity-10 p-3 me-3"><i class="bi bi-check-circle fs-4 text-success"></i></div>
                        <div><h3 class="mb-0 fw-bold"><?= $stats['completed'] ?></h3><small class="text-muted">Completed</small></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="card border-0 shadow-sm profile-card">
                    <div class="card-header bg-white border-bottom py-3">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-person-circle text-primary me-2"></i>My Profile</h5>
                    </div>
                    <div class="card-body">
                        <div class="text-center mb-3">
                            <div class="rounded-circle bg-primary bg-opacity-10 d-inline-flex align-items-center justify-content-center" style="width:72px;height:72px;">
                                <span class="fs-3 fw-bold text-primary"><?= strtoupper(substr($profile['name'], 0, 1)) ?></span>
                            </div>
                            <h5 class="mt-2 mb-0"><?= htmlspecialchars($profile['name']) ?></h5>
                            <small class="text-muted"><?= htmlspecialchars($_SESSION['email'] ?? '') ?></small>
                        </div>
                        <hr>
                        <table class="table table-borderless table-sm mb-0">
                            <tr><td class="text-muted">Gender</td><td class="fw-medium text-end"><?= htmlspecialchars($profile['gender'] ?? '-') ?></td></tr>
                            <tr><td class="text-muted">Phone</td><td class="fw-medium text-end"><?= htmlspecialchars($profile['phone'] ?? '-') ?></td></tr>
                            <tr><td class="text-muted">Date of Birth</td><td class="fw-medium text-end"><?= htmlspecialchars($profile['dob'] ?? '-') ?></td></tr>
                            <tr><td class="text-muted">Address</td><td class="fw-medium text-end"><?= htmlspecialchars($profile['address'] ?? '-') ?></td></tr>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-md-8">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-bottom py-3">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-calendar3 text-primary me-2"></i>My Appointments</h5>
                    </div>
                    <div class="card-body p-0">
                        <?php if (count($myAppointments) > 0): ?>
                        <div class="table-responsive">
                            <table class="dashboard-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Time</th>
                                        <th>Doctor</th>
                                        <th>Department</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($myAppointments as $appt): ?>
                                    <tr>
                                        <td><?= date('M d, Y', strtotime($appt['appointment_date'])) ?></td>
                                        <td><?= date('h:i A', strtotime($appt['appointment_time'])) ?></td>
                                        <td>
                                            <?= htmlspecialchars($appt['doctor_name']) ?>
                                            <?php if (!empty($appt['specialization'])): ?>
                                            <small class="text-muted d-block"><?= htmlspecialchars($appt['specialization']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($appt['department_name'] ?? '-') ?></td>
                                        <td><?= statusBadge($appt['status']) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-5">
                            <i class="bi bi-calendar-x text-muted" style="font-size: 3rem;"></i>
                            <p class="text-muted mt-2 mb-0">You have no appointments yet.</p>
                            <p class="text-muted small">Please contact the clinic to schedule one.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

<?php else: ?>
        <div class="alert alert-danger">Unknown role. Please contact the administrator.</div>
<?php endif; ?>

    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
