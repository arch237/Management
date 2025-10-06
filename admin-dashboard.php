<?php
session_start();
require_once 'config/database.php';
require_once 'config/jwt_helper.php';

// Check if user is logged in via session or JWT token
if (!isset($_SESSION['user_id'])) {
    // Check for JWT token in cookie
    if (isset($_COOKIE['auth_token'])) {
        $payload = JWT_Helper::validateToken($_COOKIE['auth_token']);
        if ($payload) {
            // Token is valid, set session variables
            $_SESSION['user_id'] = $payload['user_id'];
            $_SESSION['username'] = $payload['username'];
            $_SESSION['role'] = $payload['role'];
            $_SESSION['first_name'] = $payload['first_name'];
            $_SESSION['last_name'] = $payload['last_name'];
            
            // Refresh user data from database
            try {
                $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch();
                
                if ($user) {
                    $_SESSION['profile_image'] = $user['profile_image'];
                }
            } catch (PDOException $e) {
                // Log error but continue
                error_log("Error refreshing user data: " . $e->getMessage());
            }
        } else {
            // Invalid token, redirect to login
            header('Location: index.php');
            exit();
        }
    } else {
        // No session or token, redirect to login
        header('Location: index.php');
        exit();
    }
}

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: index.php');
    exit();
}

// Initialize messages
$success = '';
$error = '';

// Handle individual user approval
if (isset($_GET['approve'])) {
    $userId = filter_var($_GET['approve'], FILTER_VALIDATE_INT);
    if ($userId) {
        try {
            // First get user role
            $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $userRole = $stmt->fetchColumn();
            
            // Update approval status
            $stmt = $pdo->prepare("UPDATE users SET is_approved = TRUE WHERE id = ?");
            $stmt->execute([$userId]);
            
            // If user is staff, create staff record if it doesn't exist
            if ($userRole === 'staff') {
                $stmt = $pdo->prepare("SELECT id FROM staff WHERE user_id = ?");
                $stmt->execute([$userId]);
                $staffExists = $stmt->fetch();
                
                if (!$staffExists) {
                    $staff_id = 'STF' . str_pad($userId, 4, '0', STR_PAD_LEFT);
                    $stmt = $pdo->prepare("
                        INSERT INTO staff (user_id, staff_id, department, position, hire_date, is_approved) 
                        VALUES (?, ?, 'General', 'Teacher', CURDATE(), 1)
                    ");
                    $stmt->execute([$userId, $staff_id]);
                }
            }
            
            $success = "User approved successfully";
            // Refresh page to update stats
            header("Location: admin-dashboard.php?success=" . urlencode($success));
            exit();
        } catch (PDOException $e) {
            $error = "Error approving user: " . $e->getMessage();
        }
    } else {
        $error = "Invalid user ID";
    }
}

// Handle user rejection
if (isset($_GET['reject'])) {
    $userId = filter_var($_GET['reject'], FILTER_VALIDATE_INT);
    if ($userId) {
        try {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND is_approved = FALSE");
            $stmt->execute([$userId]);
            $success = "User rejected successfully";
            // Refresh page to update stats
            header("Location: admin-dashboard.php?success=" . urlencode($success));
            exit();
        } catch (PDOException $e) {
            $error = "Error rejecting user: " . $e->getMessage();
        }
    } else {
        $error = "Invalid user ID";
    }
}

// Handle quick actions
if (isset($_GET['approve_all'])) {
    try {
        // First get all pending users and their roles
        $pendingUsers = $pdo->query("SELECT id, role FROM users WHERE is_approved = FALSE")->fetchAll();
        
        // Update approval status for all
        $stmt = $pdo->prepare("UPDATE users SET is_approved = TRUE WHERE is_approved = FALSE");
        $stmt->execute();
        
        // Create staff records for approved staff users
        foreach ($pendingUsers as $user) {
            if ($user['role'] === 'staff') {
                $stmt = $pdo->prepare("SELECT id FROM staff WHERE user_id = ?");
                $stmt->execute([$user['id']]);
                $staffExists = $stmt->fetch();
                
                if (!$staffExists) {
                    $staff_id = 'STF' . str_pad($user['id'], 4, '0', STR_PAD_LEFT);
                    $stmt = $pdo->prepare("
                        INSERT INTO staff (user_id, staff_id, department, position, hire_date, is_approved) 
                        VALUES (?, ?, 'General', 'Teacher', CURDATE(), 1)
                    ");
                    $stmt->execute([$user['id'], $staff_id]);
                }
            }
        }
        
        $success = "All pending users approved successfully";
        // Refresh page to update stats
        header("Location: admin-dashboard.php?success=" . urlencode($success));
        exit();
    } catch (PDOException $e) {
        $error = "Error approving all users: " . $e->getMessage();
    }
}

// Get dashboard statistics
try {
    // Total users count
    $totalUsers = $pdo->query("SELECT COUNT(*) FROM users WHERE is_approved = TRUE")->fetchColumn();
    
    // Pending approvals count
    $pendingApprovals = $pdo->query("SELECT COUNT(*) FROM users WHERE is_approved = FALSE")->fetchColumn();
    
    // Students count
    $totalStudents = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student' AND is_approved = TRUE")->fetchColumn();
    
    // Staff count
    $totalStaff = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'staff' AND is_approved = TRUE")->fetchColumn();
    
    // Parents count
    $totalParents = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'parent' AND is_approved = TRUE")->fetchColumn();
    
    // Classes count
    $totalClasses = $pdo->query("SELECT COUNT(*) FROM classes")->fetchColumn();
    
    // Subjects count
    $totalSubjects = $pdo->query("SELECT COUNT(*) FROM subjects")->fetchColumn();
    
    // Recent pending users (last 5)
    $recentPendingUsers = $pdo->query("
        SELECT * FROM users 
        WHERE is_approved = FALSE 
        ORDER BY created_at DESC 
        LIMIT 5
    ")->fetchAll();
    
    // Recent activities (last 10)
    $recentActivities = $pdo->query("
        SELECT 'user_registered' as type, first_name, last_name, created_at 
        FROM users 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        UNION ALL
        SELECT 'class_created' as type, '' as first_name, '' as last_name, created_at 
        FROM classes 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        ORDER BY created_at DESC 
        LIMIT 10
    ")->fetchAll();
    
    // Get class distribution
    $classDistribution = $pdo->query("
        SELECT grade_level, COUNT(*) as count 
        FROM classes 
        GROUP BY grade_level 
        ORDER BY grade_level
    ")->fetchAll();
    
    // Get user registration trends (last 30 days)
    $registrationTrends = $pdo->query("
        SELECT DATE(created_at) as date, COUNT(*) as count 
        FROM users 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY DATE(created_at) 
        ORDER BY date
    ")->fetchAll();

} catch (PDOException $e) {
    $error = "Error fetching dashboard data: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .stat-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .stat-card i {
            font-size: 2.5rem;
            margin-bottom: 10px;
            color: #3f51b5;
        }
        
        .stat-card h3 {
            margin: 0;
            font-size: 2rem;
            color: #333;
        }
        
        .stat-card p {
            margin: 5px 0 0;
            color: #666;
        }
        
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .quick-action-btn {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: white;
            border-radius: 8px;
            text-decoration: none;
            color: #333;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.2s, box-shadow 0.2s;
        }
        
        .quick-action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.15);
            color: #3f51b5;
        }
        
        .quick-action-btn i {
            font-size: 2rem;
            margin-bottom: 10px;
        }
        
        .chart-container {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .chart-placeholder {
            height: 200px;
            background: linear-gradient(45deg, #f5f5f5, #e0e0e0);
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #666;
            font-style: italic;
        }
        
        .recent-activities {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .activity-item {
            display: flex;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #eee;
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e3f2fd;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            color: #1976d2;
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-time {
            color: #999;
            font-size: 0.9em;
        }
        
        .dashboard-section {
            margin-bottom: 30px;
        }
        
        .dashboard-section h2 {
            margin-bottom: 15px;
            color: #333;
            border-bottom: 2px solid #3f51b5;
            padding-bottom: 10px;
        }
    </style>
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">ADMIN DASHBOARD</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li class="active"><a href="admin-dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="admin.php"><i class="fas fa-users"></i> User Management</a></li>
            <li><a href="admin-classes-subjects.php"><i class="fas fa-book"></i> Classes & Subjects</a></li>
            <li><a href="staff-management.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="timetable.php"><i class="fas fa-calendar-alt"></i> Timetable</a></li>
            <li><a href="school-calendar.php"><i class="fas fa-calendar-day"></i> School Calendar</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
<li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
<?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'staff'): ?>
<li><a href="send-notification.php"><i class="fas fa-paper-plane"></i> Send Notification</a></li>
<?php endif; ?>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Admin Dashboard</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <!-- Statistics Cards -->
        <div class="dashboard-section">
            <h2>Overview</h2>
            <div class="dashboard-grid">
                <div class="stat-card">
                    <i class="fas fa-users"></i>
                    <h3><?php echo $totalUsers; ?></h3>
                    <p>Total Users</p>
                </div>
                
                <div class="stat-card">
                    <i class="fas fa-user-graduate"></i>
                    <h3><?php echo $totalStudents; ?></h3>
                    <p>Students</p>
                </div>
                
                <div class="stat-card">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <h3><?php echo $totalStaff; ?></h3>
                    <p>Staff Members</p>
                </div>
                
                <div class="stat-card">
                    <i class="fas fa-user-friends"></i>
                    <h3><?php echo $totalParents; ?></h3>
                    <p>Parents</p>
                </div>
                
                <div class="stat-card">
                    <i class="fas fa-book"></i>
                    <h3><?php echo $totalClasses; ?></h3>
                    <p>Classes</p>
                </div>
                
                <div class="stat-card">
                    <i class="fas fa-book-open"></i>
                    <h3><?php echo $totalSubjects; ?></h3>
                    <p>Subjects</p>
                </div>
                
                <div class="stat-card">
                    <i class="fas fa-clock"></i>
                    <h3><?php echo $pendingApprovals; ?></h3>
                    <p>Pending Approvals</p>
                </div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="dashboard-section">
            <h2>Quick Actions</h2>
            <div class="quick-actions">
                <a href="admin.php" class="quick-action-btn">
                    <i class="fas fa-user-plus"></i>
                    <span>Manage Users</span>
                </a>
                
                <a href="admin-classes-subjects.php" class="quick-action-btn">
                    <i class="fas fa-book"></i>
                    <span>Classes & Subjects</span>
                </a>
                
                <a href="admin-dashboard.php?approve_all=true" class="quick-action-btn" onclick="return confirm('Are you sure you want to approve ALL pending users?')">
                    <i class="fas fa-check-circle"></i>
                    <span>Approve All Users</span>
                </a>
                
                <a href="staff.php" class="quick-action-btn">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <span>Staff Management</span>
                </a>
                
                <a href="students.php" class="quick-action-btn">
                    <i class="fas fa-user-graduate"></i>
                    <span>Student Records</span>
                </a>
                
                <a href="timetable.php" class="quick-action-btn">
                    <i class="fas fa-calendar-alt"></i>
                    <span>Timetable</span>
                </a>
                
                <a href="school-calendar.php" class="quick-action-btn">
                    <i class="fas fa-calendar-day"></i>
                    <span>School Calendar</span>
                </a>
                
                <a href="report-cards.php" class="quick-action-btn">
                    <i class="fas fa-clipboard-list"></i>
                    <span>Report Cards</span>
                </a>
            </div>
        </div>
        
        <!-- Charts and Graphs -->
        <div class="dashboard-section">
            <h2>Statistics</h2>
            <div class="dashboard-grid">
                <div class="chart-container">
                    <h3>Class Distribution by Grade</h3>
                    <div class="chart-placeholder">
                        <?php if (!empty($classDistribution)): ?>
                            <div style="width: 100%; height: 100%; padding: 10px;">
                                <?php foreach ($classDistribution as $class): ?>
                                    <div style="margin-bottom: 5px;">
                                        <strong>Grade <?php echo $class['grade_level']; ?>:</strong> 
                                        <?php echo $class['count']; ?> classes
                                        <div style="background: #3f51b5; height: 10px; width: <?php echo ($class['count'] / max(array_column($classDistribution, 'count')) * 100); ?>%; border-radius: 2px;"></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <span>No class data available</span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="chart-container">
                    <h3>User Registration Trends (30 days)</h3>
                    <div class="chart-placeholder">
                        <?php if (!empty($registrationTrends)): ?>
                            <div style="width: 100%; height: 100%; padding: 10px; display: flex; align-items: flex-end; gap: 5px;">
                                <?php 
                                $maxCount = max(array_column($registrationTrends, 'count'));
                                foreach ($registrationTrends as $trend): 
                                    $height = $maxCount > 0 ? ($trend['count'] / $maxCount * 100) : 0;
                                ?>
                                    <div style="display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%;">
                                        <div style="background: #3f51b5; width: 15px; height: <?php echo $height; ?>%; border-radius: 2px 2px 0 0;"></div>
                                        <div style="font-size: 10px; margin-top: 5px;"><?php echo date('M j', strtotime($trend['date'])); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <span>No registration data available</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Recent Activities -->
        <div class="dashboard-section">
            <h2>Recent Activities</h2>
            <div class="recent-activities">
                <?php if (!empty($recentActivities)): ?>
                    <?php foreach ($recentActivities as $activity): ?>
                        <div class="activity-item">
                            <div class="activity-icon">
                                <i class="fas fa-<?php echo $activity['type'] === 'user_registered' ? 'user-plus' : 'book'; ?>"></i>
                            </div>
                            <div class="activity-content">
                                <p>
                                    <?php if ($activity['type'] === 'user_registered'): ?>
                                        <strong><?php echo htmlspecialchars($activity['first_name'] . ' ' . $activity['last_name']); ?></strong> registered as a new user
                                    <?php else: ?>
                                        A new class was created
                                    <?php endif; ?>
                                </p>
                                <span class="activity-time">
                                    <?php echo date('M j, Y g:i A', strtotime($activity['created_at'])); ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p>No recent activities</p>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Pending Approvals -->
        <?php if (!empty($recentPendingUsers)): ?>
        <div class="dashboard-section">
            <h2>Pending Approvals</h2>
            <div class="card">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Requested Role</th>
                            <th>Registration Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentPendingUsers as $user): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></td>
                                <td><?php echo htmlspecialchars($user['email']); ?></td>
                                <td>
                                    <span class="status-badge"><?php echo ucfirst($user['role']); ?></span>
                                </td>
                                <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                                <td>
                                    <a href="admin-dashboard.php?approve=<?php echo $user['id']; ?>" class="btn btn-primary">Approve</a>
                                    <a href="admin-dashboard.php?reject=<?php echo $user['id']; ?>" class="btn btn-secondary" onclick="return confirm('Are you sure you want to reject this user?')">Reject</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div style="text-align: center; margin-top: 15px;">
                    <a href="admin-users.php" class="btn btn-primary">View All Pending Users</a>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Add confirmation for approve all action
            const approveAllBtn = document.querySelector('a[href*="approve_all=true"]');
            if (approveAllBtn) {
                approveAllBtn.addEventListener('click', function(e) {
                    if (!confirm('Are you sure you want to approve ALL pending users?')) {
                        e.preventDefault();
                    }
                });
            }
            
            // Auto-hide success/error messages after 5 seconds
            setTimeout(function() {
                const messages = document.querySelectorAll('.success-message, .error-message');
                messages.forEach(function(message) {
                    message.style.opacity = '0';
                    message.style.transition = 'opacity 0.5s';
                    setTimeout(function() {
                        message.remove();
                    }, 500);
                });
            }, 5000);
        });
    </script>
</body>
</html>