<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Check if user is staff
if ($_SESSION['role'] !== 'staff') {
    header('Location: ' . ($_SESSION['role'] === 'admin' ? 'admin.php' : ($_SESSION['role'] === 'student' ? 'student.php' : 'parent.php')));
    exit();
}

$success = '';
$error = '';

// Get user information
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
} catch (PDOException $e) {
    $error = "Error fetching user information: " . $e->getMessage();
}

// Get staff information
try {
    $stmt = $pdo->prepare("SELECT * FROM staff WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $staff = $stmt->fetch();
} catch (PDOException $e) {
    $error = "Error fetching staff information: " . $e->getMessage();
}

// Fix staff account
if (isset($_POST['fix_staff_account'])) {
    try {
        // Check if staff record exists
        if (!$staff) {
            // Create staff record
            $staff_id = 'STF' . str_pad($_SESSION['user_id'], 4, '0', STR_PAD_LEFT);
            $stmt = $pdo->prepare("
                INSERT INTO staff (user_id, staff_id, department, position, hire_date) 
                VALUES (?, ?, 'General', 'Teacher', CURDATE())
            ");
            $stmt->execute([$_SESSION['user_id'], $staff_id]);
            $success = "Staff record created successfully!";
        } else {
            $success = "Staff record already exists.";
        }
        
        // Refresh staff data
        $stmt = $pdo->prepare("SELECT * FROM staff WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $staff = $stmt->fetch();
        
    } catch (PDOException $e) {
        $error = "Error fixing staff account: " . $e->getMessage();
    }
}

// Check approval status
if (isset($_POST['check_approval'])) {
    try {
        $stmt = $pdo->prepare("SELECT is_approved FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $approval_status = $stmt->fetch();
        
        if ($approval_status['is_approved']) {
            $success = "Your account is approved!";
        } else {
            $error = "Your account is still pending approval.";
        }
    } catch (PDOException $e) {
        $error = "Error checking approval status: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fix Staff Account</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">FIX STAFF ACCOUNT</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="staff.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="marks.php"><i class="fas fa-edit"></i> Enter Marks</a></li>
            <li><a href="my-classes.php"><i class="fas fa-user-graduate"></i> My Classes</a></li>
            <li><a href="attendance.php"><i class="fas fa-clipboard-check"></i> Attendance</a></li>
            <li class="active"><a href="fix_staff_account.php"><i class="fas fa-tools"></i> Fix Account</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Fix Staff Account Issues</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <h2>Account Information</h2>
            
            <div class="info-grid">
                <div class="info-item">
                    <strong>Username:</strong> <?php echo htmlspecialchars($user['username']); ?>
                </div>
                <div class="info-item">
                    <strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?>
                </div>
                <div class="info-item">
                    <strong>Status:</strong> 
                    <span class="status-badge <?php echo $user['is_approved'] ? 'active' : 'inactive'; ?>">
                        <?php echo $user['is_approved'] ? 'Approved' : 'Pending Approval'; ?>
                    </span>
                </div>
                <div class="info-item">
                    <strong>Staff Record:</strong> 
                    <?php echo $staff ? 'Exists' : 'Missing'; ?>
                </div>
                <?php if ($staff): ?>
                <div class="info-item">
                    <strong>Staff ID:</strong> <?php echo htmlspecialchars($staff['staff_id']); ?>
                </div>
                <div class="info-item">
                    <strong>Department:</strong> <?php echo htmlspecialchars($staff['department']); ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="card">
            <h2>Fix Account Issues</h2>
            
            <div class="action-buttons">
                <form method="POST" style="display: inline-block;">
                    <button type="submit" name="fix_staff_account" class="btn btn-primary">
                        <i class="fas fa-plus-circle"></i> Create Staff Record
                    </button>
                    <p class="help-text">Creates a staff record if missing</p>
                </form>
                
                <form method="POST" style="display: inline-block;">
                    <button type="submit" name="check_approval" class="btn btn-secondary">
                        <i class="fas fa-check-circle"></i> Check Approval Status
                    </button>
                    <p class="help-text">Verifies if your account is approved</p>
                </form>
                
                <a href="staff.php" class="btn btn-success">
                    <i class="fas fa-arrow-right"></i> Go to Dashboard
                </a>
            </div>
        </div>
        
        <div class="card">
            <h2>Common Issues & Solutions</h2>
            
            <div class="issues-list">
                <div class="issue-item">
                    <h3><i class="fas fa-exclamation-triangle"></i> No Staff Record</h3>
                    <p><strong>Symptoms:</strong> Can't access staff features, missing staff ID</p>
                    <p><strong>Solution:</strong> Use the "Create Staff Record" button above</p>
                </div>
                
                <div class="issue-item">
                    <h3><i class="fas fa-exclamation-triangle"></i> Account Not Approved</h3>
                    <p><strong>Symptoms:</strong> Limited access to features, pending approval message</p>
                    <p><strong>Solution:</strong> Contact administrator for approval</p>
                </div>
                
                <div class="issue-item">
                    <h3><i class="fas fa-exclamation-triangle"></i> Missing Classes</h3>
                    <p><strong>Symptoms:</strong> No classes assigned, empty class list</p>
                    <p><strong>Solution:</strong> Contact administrator to assign classes</p>
                </div>
            </div>
        </div>
        
        <div class="card">
            <h2>Contact Administrator</h2>
            <p>If you're still experiencing issues after using the fix tools, please contact the system administrator:</p>
            
            <div class="contact-info">
                <p><strong>Email:</strong> admin@school.edu</p>
                <p><strong>Phone:</strong> (123) 456-7890</p>
                <p><strong>Office:</strong> Main Administration Building, Room 101</p>
            </div>
        </div>
    </div>

    <style>
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .info-item {
            padding: 15px;
            background-color: #f5f5f5;
            border-radius: 5px;
        }
        
        .action-buttons {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            text-align: center;
        }
        
        .action-buttons form, .action-buttons a {
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        
        .help-text {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
            text-align: center;
        }
        
        .issues-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .issue-item {
            padding: 15px;
            border-left: 4px solid #FFC107;
            background-color: #fff8e1;
            border-radius: 4px;
        }
        
        .issue-item h3 {
            margin: 0 0 10px 0;
            color: #f57c00;
        }
        
        .contact-info {
            padding: 15px;
            background-color: #e3f2fd;
            border-radius: 5px;
        }
        
        @media (max-width: 768px) {
            .action-buttons {
                grid-template-columns: 1fr;
            }
        }
    </style>
</body>
</html>