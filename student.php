<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is student
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header('Location: index.php');
    exit();
}

// Initialize variables
$student = [];
$currentClass = [];
$recentMarks = [];
$attendance = [];

// Get student information
try {
    $stmt = $pdo->prepare("
        SELECT s.*, u.first_name, u.last_name, u.email, u.is_approved
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        WHERE u.id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $student = $stmt->fetch();
    
    // Check if student record exists, if not create it
    if (!$student) {
        // Create student record
        $matricle_number = 'STU' . date('Y') . str_pad($_SESSION['user_id'], 4, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare("
            INSERT INTO students (user_id, matricle_number, class) 
            VALUES (?, ?, 'Not assigned')
        ");
        $stmt->execute([$_SESSION['user_id'], $matricle_number]);
        
        // Refresh student data
        $stmt = $pdo->prepare("
            SELECT s.*, u.first_name, u.last_name, u.email, u.is_approved
            FROM students s 
            JOIN users u ON s.user_id = u.id 
            WHERE u.id = ?
        ");
        $stmt->execute([$_SESSION['user_id']]);
        $student = $stmt->fetch();
    }
} catch (PDOException $e) {
    error_log("Error fetching student info: " . $e->getMessage());
}

// Check if student is approved
if (!$student['is_approved']) {
    $error = "Your student account is pending approval by an administrator.";
}

// Get current class
try {
    $stmt = $pdo->prepare("
        SELECT c.* 
        FROM classes c 
        JOIN class_students cs ON c.id = cs.class_id 
        WHERE cs.student_id = ? AND cs.is_current = TRUE
    ");
    $stmt->execute([$student['id']]);
    $currentClass = $stmt->fetch();
} catch (PDOException $e) {
    error_log("Error fetching current class: " . $e->getMessage());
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
        LIMIT 5
    ");
    $stmt->execute([$student['id']]);
    $recentMarks = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching recent marks: " . $e->getMessage());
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
    $stmt->execute([$student['id']]);
    $attendance = $stmt->fetch();
} catch (PDOException $e) {
    error_log("Error fetching attendance: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height: 12%;">
        <div class="logo">STUDENT INTERFACE</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</li>
            <li><a href="my-grades.php"><i class="fas fa-file-alt"></i> My Grades</a></li>
                   <li><a href="view_report_cards.php"><i class="fas fa-file-alt"></i> Report Cards</a></li>
            <li><a href="my-attendance.php"><i class="fas fa-calendar-alt"></i> Attendance</a></li>
             <li><a href="view_timetable.php"><i class="fas fa-calendar-alt"></i> Timetable</a></li>
            <li><a href="my-subjects.php"><i class="fas fa-book"></i> Subjects</a></li>
            <li><a href="my-performance.php"><i class="fas fa-chart-line"></i> Performance</a></li>
             <li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
        <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Welcome, <?php echo $_SESSION['first_name']; ?></h1>
        
        <?php if (isset($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($student && $student['is_approved']): ?>
            <div class="dashboard-cards">
                <div class="dashboard-card">
                    <h3>Matricle Number</h3>
                    <div class="value"><?php echo $student['matricle_number']; ?></div>
                    <div>Your student ID</div>
                </div>
                
                <div class="dashboard-card">
                    <h3>Current Class</h3>
                    <div class="value"><?php echo $currentClass ? htmlspecialchars($currentClass['name']) : 'Not assigned'; ?></div>
                    <div><?php echo $currentClass ? htmlspecialchars($currentClass['grade_level'] . $currentClass['section']) : ''; ?></div>
                </div>
                
                <div class="dashboard-card">
                    <h3>Attendance</h3>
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
            
            <div class="card">
                <h2>Recent Grades</h2>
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
                        <?php foreach ($recentMarks as $mark): ?>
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
                
                <?php if (empty($recentMarks)): ?>
                    <p>No grades recorded yet.</p>
                <?php endif; ?>
            </div>
            
            <div class="card">
                <h2>Attendance Summary (Last 30 Days)</h2>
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
                            <td><?php echo $attendance['total_days'] ?? 0; ?></td>
                            <td><?php echo $attendance['present_days'] ?? 0; ?></td>
                            <td><?php echo $attendance['absent_days'] ?? 0; ?></td>
                            <td><?php echo $attendance['late_days'] ?? 0; ?></td>
                            <td>
                                <?php 
                                if ($attendance && $attendance['total_days'] > 0) {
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
            </div>
        <?php else: ?>
            <div class="card">
                <h2>Account Pending Approval</h2>
                <p>Your student account is being reviewed by the administration. You will have access to all features once your account is approved.</p>
                <p>In the meantime, you can:</p>
                <ul>
                    <li>Update your profile information</li>
                    <li>Explore the student portal</li>
                    <li>Contact administrators if you have questions</li>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>