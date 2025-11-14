<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? $page_title : 'ระบบจัดการหอพัก'; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <style>
        .sidebar {
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .sidebar .nav-link {
            color: rgba(255,255,255,0.8);
            padding: 0.75rem 1rem;
            margin: 0.25rem 0;
            border-radius: 0.5rem;
            transition: all 0.3s ease;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            color: white;
            background-color: rgba(255,255,255,0.1);
        }
        .main-content {
            background-color: #f8f9fa;
            min-height: 100vh;
        }
        .card {
            border: none;
            border-radius: 1rem;
            box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075);
        }
        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .stats-card .card-body {
            padding: 2rem;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block sidebar collapse">
                <div class="position-sticky pt-3">
                    <div class="text-center mb-4">
                        <h4 class="text-white"><i class="fas fa-building"></i> หอพักNJR </h4>
                    </div>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : ''; ?>" href="/projectLinebook/admin/index.php">
                                <i class="fas fa-tachometer-alt"></i> แดชบอร์ด
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="/projectLinebook/admin/tenants/index.php">
                                <i class="fas fa-users"></i> จัดการผู้เช่า
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="/projectLinebook/admin/rooms/index.php">
                                <i class="fas fa-door-open"></i> จัดการห้องพัก
                            </a>
                        </li>
                      
                        <li class="nav-item">
                            <a class="nav-link" href="/projectLinebook/admin/bills/index.php">
                                <i class="fas fa-file-invoice-dollar"></i> จัดการใบแจ้งหนี้
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="/projectLinebook/admin/payments/index.php">
                                <i class="fas fa-credit-card"></i> จัดการการชำระเงิน
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="/projectLinebook/admin/maintenance/index.php">
                                <i class="fas fa-tools"></i> แจ้งซ่อม
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="/projectLinebook/admin/notifications/index.php">
                                <i class="fas fa-bell"></i> การแจ้งเตือน
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="/projectLinebook/admin/reports/index.php">
                                <i class="fas fa-chart-bar"></i> รายงาน
                            </a>
                        </li>
                        <!--
                        <li class="nav-item">
                            <a class="nav-link" href="/projectLinebook/admin/line/index.php">
                                <i class="fab fa-line"></i> LINE Integration
                            </a>
                        </li>
                        -->

                        <!--
                        <li class="nav-item">
                            <a class="nav-link" href="/projectLinebook/admin/settings/index.php">
                                <i class="fas fa-cog"></i> ตั้งค่าระบบ
                            </a>
                        </li>
                        -->

                        <li class="nav-item mt-3">
                            <a class="nav-link" href="/projectLinebook/logout.php">
                                <i class="fas fa-sign-out-alt"></i> ออกจากระบบ
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>
            
            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="pt-3 pb-2 mb-3">
                    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center">
                        <div>
                            <h1 class="h2"><?php echo isset($page_title) ? $page_title : 'แดชบอร์ด'; ?></h1>
                            <?php if (isset($user)): ?>
                                <p class="text-muted">ยินดีต้อนรับ, <?php echo htmlspecialchars($user['full_name'] ?? $user['username']); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="btn-toolbar mb-2 mb-md-0">
                            <div class="btn-group me-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary">
                                    <i class="fas fa-calendar"></i> <?php echo date('d/m/Y'); ?>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>