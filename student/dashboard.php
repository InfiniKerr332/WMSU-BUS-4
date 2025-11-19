<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/session.php';

if (!is_logged_in()) {
    redirect(SITE_URL . 'login.php');
}

if (is_admin()) {
    redirect(SITE_URL . 'admin/dashboard.php');
}

$user = get_logged_user();

$error_message = '';
if (isset($_GET['error']) && $_GET['error'] == 'only_teachers') {
    $error_message = 'Only teachers and employees are allowed to make bus reservations.';
}

$db = new Database();
$conn = $db->connect();

$stmt = $conn->prepare("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
    SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
    FROM reservations WHERE user_id = :user_id");
$stmt->bindParam(':user_id', $_SESSION['user_id']);
$stmt->execute();
$stats = $stmt->fetch();

$stmt = $conn->prepare("SELECT r.*, b.bus_name, b.plate_no, d.name as driver_name 
                        FROM reservations r 
                        LEFT JOIN buses b ON r.bus_id = b.id 
                        LEFT JOIN drivers d ON r.driver_id = d.id 
                        WHERE r.user_id = :user_id 
                        AND r.reservation_date >= CURDATE() 
                        AND r.status IN ('pending', 'approved')
                        ORDER BY r.reservation_date ASC, r.reservation_time ASC 
                        LIMIT 5");
$stmt->bindParam(':user_id', $_SESSION['user_id']);
$stmt->execute();
$upcoming = $stmt->fetchAll();

// Check if this is a new user (no reservations yet)
$is_new_user = ($stats['total'] == 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="../css/main.css">
    <link rel="stylesheet" href="../css/notifications.css">
    <style>
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
            border-top: 4px solid var(--wmsu-maroon);
        }
        
        .stat-card h3 {
            font-size: 36px;
            color: var(--wmsu-maroon);
            margin-bottom: 10px;
        }
        
        .stat-card p {
            color: #666;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .quick-actions {
            display: flex;
            gap: 15px;
            margin-bottom: 30px;
            flex-wrap: wrap;
        }
        
        .action-btn {
            flex: 1;
            min-width: 200px;
        }
        
        .restricted-notice {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 20px;
            margin-bottom: 30px;
            border-radius: 5px;
        }
        
        .restricted-notice h3 {
            color: #856404;
            margin-bottom: 10px;
        }
        
        .restricted-notice p {
            color: #856404;
            margin: 5px 0;
        }
        
        /* FIXED: New user welcome section */
        .welcome-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
        }
        
        .welcome-section h2 {
            font-size: 32px;
            margin-bottom: 15px;
        }
        
        .welcome-section p {
            font-size: 18px;
            opacity: 0.95;
            line-height: 1.6;
        }
        
        .getting-started {
            background: white;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .getting-started h3 {
            color: #800000;
            margin-bottom: 20px;
            font-size: 24px;
        }
        
        .step-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .step-card {
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            padding: 25px;
            text-align: center;
            transition: all 0.3s ease;
        }
        
        .step-card:hover {
            border-color: #800000;
            box-shadow: 0 4px 12px rgba(128, 0, 0, 0.15);
            transform: translateY(-5px);
        }
        
        .step-icon {
            font-size: 48px;
            margin-bottom: 15px;
        }
        
        .step-title {
            color: #800000;
            font-weight: 600;
            font-size: 18px;
            margin-bottom: 10px;
        }
        
        .step-desc {
            color: #666;
            font-size: 14px;
            line-height: 1.6;
        }
    </style>
</head>
<body>
    <header>
        <div class="header-content">
            <div class="logo-section">
                <img src="../images/wmsu.png" alt="WMSU Logo" onerror="this.style.display='none'">
                <h1><?php echo SITE_NAME; ?></h1>
            </div>
            <div class="user-info">
                <div class="notification-bell" id="notificationBell">
                    <span class="notification-bell-icon">🔔</span>
                    <span class="notification-count" id="notificationCount">0</span>
                </div>
                
                <span class="user-name">Welcome, <?php echo htmlspecialchars($user['name']); ?>!</span>
                <a href="../logout.php" class="logout-btn">Logout</a>
            </div>
        </div>
    </header>
    
    <div class="notification-dropdown" id="notificationDropdown">
        <div class="notification-header">Notifications</div>
        <div class="notification-empty">Loading...</div>
    </div>

    <nav class="nav">
        <ul>
            <li><a href="dashboard.php" class="active">Dashboard</a></li>
            <?php if ($user['role'] == 'teacher' || $user['role'] == 'employee'): ?>
                <li><a href="reserve.php">New Reservation</a></li>
            <?php endif; ?>
            <li><a href="my_reservations.php">My Reservations</a></li>
            <li><a href="profile.php">Profile</a></li>
        </ul>
    </nav>

    <div class="container">
        <?php if ($error_message): ?>
            <div class="alert alert-error">
                <?php echo $error_message; ?>
                <span class="alert-close">&times;</span>
            </div>
        <?php endif; ?>
        
        <?php if ($is_new_user): ?>
            <!-- FIXED: New user welcome section -->
            <div class="welcome-section">
                <h2>👋 Welcome to WMSU Bus Reserve System!</h2>
                <p>Hello <strong><?php echo htmlspecialchars($user['name']); ?></strong>, we're excited to have you here. This system makes it easy to book transportation for official trips, field work, and academic activities.</p>
            </div>
            
            <?php if ($user['role'] == 'student'): ?>
            <div class="restricted-notice">
                <h3>⚠️ Reservation Access</h3>
                <p><strong>Only teachers and employees can make bus reservations.</strong></p>
                <p>Students cannot reserve buses directly. Please contact your teacher or department head for bus transportation.</p>
            </div>
            <?php else: ?>
            <div class="getting-started">
                <h3>🚀 Getting Started</h3>
                <p style="color: #666; margin-bottom: 25px;">Follow these simple steps to make your first reservation:</p>
                
                <div class="step-grid">
                    <div class="step-card">
                        <div class="step-icon">📅</div>
                        <div class="step-title">Step 1: Choose Date</div>
                        <div class="step-desc">Select your departure and return dates. Remember: reservations must be made at least 72 hours in advance.</div>
                    </div>
                    
                    <div class="step-card">
                        <div class="step-icon">🚌</div>
                        <div class="step-title">Step 2: Select Bus</div>
                        <div class="step-desc">Choose from available buses based on your passenger count and preferred schedule.</div>
                    </div>
                    
                    <div class="step-card">
                        <div class="step-icon">✍️</div>
                        <div class="step-title">Step 3: Fill Details</div>
                        <div class="step-desc">Provide your trip purpose, destination, and number of passengers.</div>
                    </div>
                    
                    <div class="step-card">
                        <div class="step-icon">✅</div>
                        <div class="step-title">Step 4: Wait for Approval</div>
                        <div class="step-desc">Admin will review your request, assign a driver, and approve your reservation.</div>
                    </div>
                </div>
                
                <div style="text-align: center; margin-top: 30px;">
                    <a href="reserve.php" class="btn btn-primary" style="font-size: 18px; padding: 15px 40px;">
                        📋 Make Your First Reservation
                    </a>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <!-- Statistics (always show, even if zero) -->
        <h2 style="margin-bottom: 20px;">Your Reservation Statistics</h2>
        <div class="stats-grid">
            <div class="stat-card">
                <h3><?php echo $stats['total']; ?></h3>
                <p>Total Reservations</p>
            </div>
            <div class="stat-card">
                <h3><?php echo $stats['pending']; ?></h3>
                <p>Pending</p>
            </div>
            <div class="stat-card">
                <h3><?php echo $stats['approved']; ?></h3>
                <p>Approved</p>
            </div>
            <div class="stat-card">
                <h3><?php echo $stats['rejected']; ?></h3>
                <p>Rejected</p>
            </div>
        </div>
        
        <?php if (!$is_new_user): ?>
        <!-- Quick Actions -->
        <div class="quick-actions">
            <?php if ($user['role'] == 'teacher' || $user['role'] == 'employee'): ?>
                <a href="reserve.php" class="btn btn-primary action-btn">📅 New Reservation</a>
            <?php endif; ?>
            <a href="my_reservations.php" class="btn btn-secondary action-btn">📋 View All Reservations</a>
        </div>
        
        <!-- Upcoming Reservations -->
        <div class="card">
            <div class="card-header">
                <h2>📅 Upcoming Reservations</h2>
            </div>
            
            <?php if (count($upcoming) > 0): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Date & Time</th>
                            <th>Purpose</th>
                            <th>Destination</th>
                            <th>Bus</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($upcoming as $res): ?>
                        <tr>
                            <td>
                                <?php echo format_date($res['reservation_date']); ?><br>
                                <small><?php echo format_time($res['reservation_time']); ?></small>
                                <?php if ($res['return_date']): ?>
                                    <br><small style="color: #666;">Return: <?php echo format_date($res['return_date']); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars(substr($res['purpose'], 0, 50)) . '...'; ?></td>
                            <td><?php echo htmlspecialchars($res['destination']); ?></td>
                            <td><?php echo $res['bus_name'] ? htmlspecialchars($res['bus_name']) : 'Not assigned'; ?></td>
                            <td><?php echo get_status_badge($res['status']); ?></td>
                            <td>
                                <a href="my_reservations.php?view=<?php echo $res['id']; ?>" class="btn btn-info" style="font-size: 12px; padding: 6px 12px;">View</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <div style="text-align: center; margin-top: 20px;">
                    <a href="my_reservations.php" class="btn btn-secondary">View All Reservations</a>
                </div>
            <?php else: ?>
                <div style="text-align: center; padding: 40px; color: #666;">
                    <p>No upcoming reservations</p>
                    <?php if ($user['role'] == 'teacher' || $user['role'] == 'employee'): ?>
                        <a href="reserve.php" class="btn btn-primary" style="margin-top: 15px;">Make a Reservation</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <footer>
        <p>&copy; <?php echo date('Y'); ?> Western Mindanao State University. All rights reserved.</p>
    </footer>

    <script src="../js/main.js"></script>
    <script src="../js/notifications.js"></script>
</body>
</html>