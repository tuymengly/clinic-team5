<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hospital Management System</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm sticky-top" style="background: linear-gradient(135deg, #1c6ea4, #1a5f8e) !important;">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold d-flex align-items-center" href="../dashboard/index.php">
            <i class="bi bi-hospital me-2"></i>
            <?php if (session_status() === PHP_SESSION_NONE) session_start(); ?>
            <?php 
                $nav_role = $_SESSION['role'] ?? 'guest';
                $nav_name = $_SESSION['username'] ?? 'Guest';
                $role_labels = ['admin' => 'Administrator', 'doctor' => 'Doctor', 'patient' => 'Patient'];
                $nav_role_label = $role_labels[$nav_role] ?? 'Guest';
            ?>
            ClinicCare
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center">
                <li class="nav-item me-3">
                    <form class="d-flex" action="../patients/index.php" method="GET">
                        <div class="input-group input-group-sm" style="width: 280px;">
                            <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" name="search" class="form-control border-start-0 ps-0" placeholder="Search patients..." style="background: #f8fafc;">
                        </div>
                    </form>
                </li>

                <li class="nav-item dropdown">
                    <a class="nav-link d-flex align-items-center gap-2" href="#" data-bs-toggle="dropdown" style="padding: 6px 12px; border-radius: 30px; background: rgba(255,255,255,0.1);">
                        <span class="rounded-circle bg-white text-primary d-flex align-items-center justify-content-center fw-bold" style="width: 32px; height: 32px; font-size: 13px;">
                            <?= strtoupper(substr($nav_name, 0, 1)) ?>
                        </span>
                        <div class="d-none d-md-block">
                            <span class="fw-medium" style="font-size: 13px;"><?= htmlspecialchars($nav_name) ?></span><br>
                            <small class="text-light opacity-75" style="font-size: 11px;"><?= htmlspecialchars($nav_role_label) ?></small>
                        </div>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0" style="border-radius: 12px;">
                        <li><a class="dropdown-item py-2" href="../dashboard/index.php"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item py-2 text-danger" href="../auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>
