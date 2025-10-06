<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is staff
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'staff') {
    header('Location: index.php');
    exit();
}

// Initialize variables
$staff = [];
$classes = [];
$recentMarks = [];
$error = '';

// Get staff information
try {
    $stmt = $pdo->prepare("
        SELECT s.*, u.first_name, u.last_name, u.email, u.is_approved
        FROM staff s 
        JOIN users u ON s.user_id = u.id 
        WHERE u.id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $staff = $stmt->fetch();
    
    // Check if staff record exists, if not create it
    if (!$staff) {
        // Create staff record - ensure all required fields are included
        $staff_id = 'STF' . str_pad($_SESSION['user_id'], 4, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare("
            INSERT INTO staff (user_id, staff_id, department, position, hire_date, is_approved) 
            VALUES (?, ?, 'General', 'Teacher', CURDATE(), 0)
        ");
        $stmt->execute([$_SESSION['user_id'], $staff_id]);
        
        // Get the last inserted ID
        $newStaffId = $pdo->lastInsertId();
        
        // Refresh staff data using the actual staff ID (primary key)
        $stmt = $pdo->prepare("
            SELECT s.*, u.first_name, u.last_name, u.email, u.is_approved
            FROM staff s 
            JOIN users u ON s.user_id = u.id 
            WHERE s.id = ?
        ");
        $stmt->execute([$newStaffId]);
        $staff = $stmt->fetch();
    }
} catch (PDOException $e) {
    error_log("Error fetching staff info: " . $e->getMessage());
    $error = "Error loading staff information. Please contact administrator.";
}

// Check if staff is approved
if ($staff && !$staff['is_approved']) {
    $error = "Your staff account is pending approval by an administrator.";
}

// Get assigned classes only if staff is approved and exists
if ($staff && $staff['is_approved']) {
    try {
        $stmt = $pdo->prepare("
            SELECT c.* 
            FROM classes c 
            WHERE c.teacher_id = ?
        ");
        $stmt->execute([$staff['id']]);
        $classes = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching classes: " . $e->getMessage());
    }

    // Get recent mark entries
    try {
        $stmt = $pdo->prepare("
            SELECT m.*, s.name as subject_name, c.name as class_name, stu.matricle_number, u.first_name, u.last_name
            FROM marks m
            JOIN subjects s ON m.subject_id = s.id
            JOIN classes c ON m.class_id = c.id
            JOIN students stu ON m.student_id = stu.id
            JOIN users u ON stu.user_id = u.id
            WHERE m.teacher_id = ?
            ORDER BY m.created_at DESC
            LIMIT 5
        ");
        $stmt->execute([$staff['id']]);
        $recentMarks = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching recent marks: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height: 12%;">
        <div class="logo">STAFF INTERFACE</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</li>
            <li><a href="marks.php"><i class="fas fa-edit"></i> Enter Marks</a></li>
            <li><a href="view_timetable.php"><i class="fas fa-calendar-alt"></i> Timetable</a></li>
            <li><a href="my-classes.php"><i class="fas fa-user-graduate"></i> My Classes</a></li>
            <li><a href="attendance.php"><i class="fas fa-clipboard-check"></i> Attendance</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
<li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
<?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'staff'): ?>
<li><a href="send-notification.php"><i class="fas fa-paper-plane"></i> Send Notification</a></li>
<?php endif; ?>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Welcome, <?php echo $_SESSION['first_name']; ?></h1>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($staff && $staff['is_approved']): ?>
            <div class="dashboard-cards">
                <div class="dashboard-card">
                    <h3>Staff ID</h3>
                    <div class="value"><?php echo $staff['staff_id']; ?></div>
                    <div>Your staff identifier</div>
                </div>
                
                <div class="dashboard-card">
                    <h3>Assigned Classes</h3>
                    <div class="value"><?php echo count($classes); ?></div>
                    <div>View your classes</div>
                </div>
                
                <div class="dashboard-card">
                    <h3>Department</h3>
                    <div class="value"><?php echo $staff['department'] ?? 'Not assigned'; ?></div>
                    <div>Your department</div>
                </div>
            </div>
            
            <div class="card">
                <h2>My Classes</h2>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Class Name</th>
                            <th>Grade Level</th>
                            <th>Section</th>
                            <th>Number of Students</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($classes as $class): ?>
                            <?php
                            try {
                                $stmt = $pdo->prepare("SELECT COUNT(*) FROM class_students WHERE class_id = ?");
                                $stmt->execute([$class['id']]);
                                $studentCount = $stmt->fetchColumn();
                            } catch (PDOException $e) {
                                $studentCount = 0;
                                error_log("Error counting class students: " . $e->getMessage());
                            }
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($class['name']); ?></td>
                                <td><?php echo htmlspecialchars($class['grade_level']); ?></td>
                                <td><?php echo htmlspecialchars($class['section']); ?></td>
                                <td><?php echo $studentCount; ?></td>
                                <td>
                                    <a href="class-details.php?id=<?php echo $class['id']; ?>" class="btn btn-secondary">View Details</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <?php if (empty($classes)): ?>
                    <p>No classes assigned to you yet. Please contact the administrator.</p>
                <?php endif; ?>
            </div>
            
            <div class="card">
                <h2>Recent Mark Entries</h2>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Subject</th>
                            <th>Class</th>
                            <th>Marks</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentMarks as $mark): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($mark['first_name'] . ' ' . $mark['last_name'] . ' (' . $mark['matricle_number'] . ')'); ?></td>
                                <td><?php echo htmlspecialchars($mark['subject_name']); ?></td>
                                <td><?php echo htmlspecialchars($mark['class_name']); ?></td>
                                <td><?php echo $mark['marks_obtained'] . '/' . $mark['max_marks']; ?></td>
                                <td><?php echo date('M j, Y', strtotime($mark['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <?php if (empty($recentMarks)): ?>
                    <p>No marks entered yet. <a href="marks.php">Enter marks now</a></p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="card">
                <h2>Account Pending Approval</h2>
                <p>Your staff account is being reviewed by the administration. You will have access to all features once your account is approved.</p>
                <p>In the meantime, you can:</p>
                <ul>
                    <li>Update your profile information</li>
                    <li>Familiarize yourself with the system</li>
                    <li>Contact administrators if you have questions</li>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>