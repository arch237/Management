<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Get student ID from query parameter
$student_id = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;

if (!$student_id) {
    header('Location: students.php');
    exit();
}

// Initialize variables
$student = [];
$user = [];
$marks = [];
$attendance = [];

// Get student information
try {
    $stmt = $pdo->prepare("
        SELECT s.*, u.first_name, u.last_name, u.email, u.username, u.profile_image, u.is_active
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        WHERE s.id = ?
    ");
    $stmt->execute([$student_id]);
    $student = $stmt->fetch();
    
    if (!$student) {
        header('Location: students.php');
        exit();
    }
    
    $user = $student; // For consistency
} catch (PDOException $e) {
    die("Error fetching student information: " . $e->getMessage());
}

// Get recent marks
try {
    $stmt = $pdo->prepare("
        SELECT m.*, s.name as subject_name, t.first_name as teacher_first_name, t.last_name as teacher_last_name
        FROM marks m
        JOIN subjects s ON m.subject_id = s.id
        JOIN staff st ON m.teacher_id = st.id
        JOIN users t ON st.user_id = t.id
        WHERE m.student_id = ?
        ORDER BY m.created_at DESC
        LIMIT 10
    ");
    $stmt->execute([$student_id]);
    $marks = $stmt->fetchAll();
} catch (PDOException $e) {
    // Continue without marks if there's an error
}

// Get attendance summary
try {
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_days,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_days,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late_days
        FROM attendance 
        WHERE student_id = ? AND date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    $stmt->execute([$student_id]);
    $attendance = $stmt->fetch();
} catch (PDOException $e) {
    // Continue without attendance if there's an error
}

// Get parent information if exists
$parent = [];
if ($student['parent_id']) {
    try {
        $stmt = $pdo->prepare("SELECT first_name, last_name, email FROM users WHERE id = ?");
        $stmt->execute([$student['parent_id']]);
        $parent = $stmt->fetch();
    } catch (PDOException $e) {
        // Continue without parent information if there's an error
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Details</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">STUDENT DETAILS</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="admin.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="admin-users.php"><i class="fas fa-users"></i> User Management</a></li>
            <li><a href="staff.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
            <li class="active"><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Student Details: <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></h1>
        
        <div class="card">
            <div class="form-row">
                <div class="form-group">
                    <label>Profile Image</label>
                    <div>
                        <img src="uploads/<?php echo $student['profile_image'] ?? 'default.png'; ?>" alt="Student" style="width: 100px; height: 100px; border-radius: 50%; object-fit: cover;">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Status</label>
                    <p>
                        <span class="status-badge <?php echo $student['is_active'] ? 'active' : 'inactive'; ?>">
                            <?php echo $student['is_active'] ? 'Active' : 'Inactive'; ?>
                        </span>
                    </p>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Matricle Number</label>
                    <p><?php echo htmlspecialchars($student['matricle_number']); ?></p>
                </div>
                
                <div class="form-group">
                    <label>Class</label>
                    <p><?php echo htmlspecialchars($student['class']); ?></p>
                </div>
                
                <div class="form-group">
                    <label>Date of Birth</label>
                    <p><?php echo !empty($student['date_of_birth']) ? date('M j, Y', strtotime($student['date_of_birth'])) : 'Not set'; ?></p>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Email</label>
                    <p><?php echo htmlspecialchars($student['email']); ?></p>
                </div>
                
                <div class="form-group">
                    <label>Username</label>
                    <p><?php echo htmlspecialchars($student['username']); ?></p>
                </div>
            </div>
            
            <?php if (!empty($parent)): ?>
                <h3>Parent Information</h3>
                <div class="form-row">
                    <div class="form-group">
                        <label>Parent Name</label>
                        <p><?php echo htmlspecialchars($parent['first_name'] . ' ' . $parent['last_name']); ?></p>
                    </div>
                    
                    <div class="form-group">
                        <label>Parent Email</label>
                        <p><?php echo htmlspecialchars($parent['email']); ?></p>
                    </div>
                </div>
            <?php endif; ?>
            
            <div class="action-buttons">
                <a href="student-form.php?id=<?php echo $student_id; ?>" class="btn btn-primary">Edit Student</a>
                <a href="admin-user-edit.php?id=<?php echo $student['user_id']; ?>" class="btn btn-secondary">Edit User Account</a>
            </div>
        </div>
        
        <div class="card">
            <h2>Academic Performance</h2>
            
            <div class="dashboard-cards">
                <div class="dashboard-card">
                    <h3>Average Grade</h3>
                    <div class="value">
                        <?php
                        try {
                            $stmt = $pdo->prepare("
                                SELECT AVG((marks_obtained / max_marks) * 100) as average 
                                FROM marks 
                                WHERE student_id = ?
                            ");
                            $stmt->execute([$student_id]);
                            $average = $stmt->fetchColumn();
                            echo $average ? number_format($average, 1) . '%' : 'N/A';
                        } catch (PDOException $e) {
                            echo 'N/A';
                        }
                        ?>
                    </div>
                </div>
                
                <div class="dashboard-card">
                    <h3>Attendance Rate</h3>
                    <div class="value">
                        <?php 
                        if ($attendance && $attendance['total_days'] > 0) {
                            $attendanceRate = ($attendance['present_days'] / $attendance['total_days']) * 100;
                            echo number_format($attendanceRate, 1) . '%';
                        } else {
                            echo 'N/A';
                        }
                        ?>
                    </div>
                    <div>Last 30 days</div>
                </div>
            </div>
            
            <h3>Recent Marks</h3>
            <?php if (!empty($marks)): ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Marks</th>
                            <th>Grade</th>
                            <th>Teacher</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($marks as $mark): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($mark['subject_name']); ?></td>
                                <td><?php echo $mark['marks_obtained'] . '/' . $mark['max_marks']; ?></td>
                                <td>
                                    <?php
                                    $percentage = ($mark['marks_obtained'] / $mark['max_marks']) * 100;
                                    if ($percentage >= 90) echo 'A+';
                                    elseif ($percentage >= 80) echo 'A';
                                    elseif ($percentage >= 70) echo 'B+';
                                    elseif ($percentage >= 60) echo 'B';
                                    elseif ($percentage >= 50) echo 'C';
                                    else echo 'F';
                                    ?>
                                </td>
                                <td><?php echo htmlspecialchars($mark['teacher_first_name'] . ' ' . $mark['teacher_last_name']); ?></td>
                                <td><?php echo date('M j, Y', strtotime($mark['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No marks recorded for this student yet.</p>
            <?php endif; ?>
        </div>
        
        <div class="card">
            <h2>Attendance Summary (Last 30 Days)</h2>
            <?php if ($attendance): ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Total Days</th>
                            <th>Present</th>
                            <th>Absent</th>
                            <th>Late</th>
                            <th>Attendance Rate</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><?php echo $attendance['total_days']; ?></td>
                            <td><?php echo $attendance['present_days']; ?></td>
                            <td><?php echo $attendance['absent_days']; ?></td>
                            <td><?php echo $attendance['late_days']; ?></td>
                            <td>
                                <?php 
                                if ($attendance['total_days'] > 0) {
                                    $attendanceRate = ($attendance['present_days'] / $attendance['total_days']) * 100;
                                    echo number_format($attendanceRate, 1) . '%';
                                } else {
                                    echo 'N/A';
                                }
                                ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No attendance records found for the last 30 days.</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>