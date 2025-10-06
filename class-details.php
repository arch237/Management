<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Get class ID from query parameter
$class_id = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;

if (!$class_id) {
    header('Location: staff.php');
    exit();
}

// Initialize variables
$class = [];
$students = [];
$teacher = [];

// Get class information
try {
    $stmt = $pdo->prepare("
        SELECT c.*, u.first_name, u.last_name 
        FROM classes c 
        LEFT JOIN staff s ON c.teacher_id = s.id 
        LEFT JOIN users u ON s.user_id = u.id 
        WHERE c.id = ?
    ");
    $stmt->execute([$class_id]);
    $class = $stmt->fetch();
    
    if (!$class) {
        header('Location: staff.php');
        exit();
    }
} catch (PDOException $e) {
    die("Error fetching class information: " . $e->getMessage());
}

// Get students in the class
try {
    $stmt = $pdo->prepare("
        SELECT s.*, u.first_name, u.last_name 
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        JOIN class_students cs ON s.id = cs.student_id 
        WHERE cs.class_id = ? AND cs.is_current = TRUE
        ORDER BY u.first_name, u.last_name
    ");
    $stmt->execute([$class_id]);
    $students = $stmt->fetchAll();
} catch (PDOException $e) {
    die("Error fetching students: " . $e->getMessage());
}

// Get class performance statistics
try {
    $stmt = $pdo->prepare("
        SELECT 
            AVG((m.marks_obtained / m.max_marks) * 100) as average_performance,
            COUNT(DISTINCT m.student_id) as students_with_marks
        FROM marks m
        WHERE m.class_id = ? AND m.term = '2nd Term 2023'
    ");
    $stmt->execute([$class_id]);
    $performance = $stmt->fetch();
} catch (PDOException $e) {
    $performance = ['average_performance' => 0, 'students_with_marks' => 0];
}

// Get attendance statistics
try {
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(DISTINCT date) as total_days,
            AVG(CASE WHEN status = 'present' THEN 1 ELSE 0 END) * 100 as attendance_rate
        FROM attendance 
        WHERE class_id = ? AND date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    $stmt->execute([$class_id]);
    $attendance = $stmt->fetch();
} catch (PDOException $e) {
    $attendance = ['total_days' => 0, 'attendance_rate' => 0];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Details</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">CLASS DETAILS</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="admin-dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="admin-users.php"><i class="fas fa-users"></i> User Management</a></li>
            <li><a href="staff.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Class Details: <?php echo htmlspecialchars($class['name']); ?></h1>
        
        <div class="card">
            <div class="form-row">
                <div class="form-group">
                    <label>Class Name</label>
                    <p><?php echo htmlspecialchars($class['name']); ?></p>
                </div>
                
                <div class="form-group">
                    <label>Grade Level</label>
                    <p><?php echo htmlspecialchars($class['grade_level']); ?></p>
                </div>
                
                <div class="form-group">
                    <label>Section</label>
                    <p><?php echo htmlspecialchars($class['section']); ?></p>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Class Teacher</label>
                    <p>
                        <?php if ($class['first_name']): ?>
                            <?php echo htmlspecialchars($class['first_name'] . ' ' . $class['last_name']); ?>
                        <?php else: ?>
                            Not assigned
                        <?php endif; ?>
                    </p>
                </div>
                
                <div class="form-group">
                    <label>Number of Students</label>
                    <p><?php echo count($students); ?></p>
                </div>
            </div>
            
            <div class="dashboard-cards">
                <div class="dashboard-card">
                    <h3>Class Average</h3>
                    <div class="value"><?php echo number_format($performance['average_performance'], 1); ?>%</div>
                    <div><?php echo $performance['students_with_marks']; ?> students with marks</div>
                </div>
                
                <div class="dashboard-card">
                    <h3>Attendance Rate</h3>
                    <div class="value"><?php echo number_format($attendance['attendance_rate'], 1); ?>%</div>
                    <div>Last 30 days</div>
                </div>
            </div>
        </div>
        
        <div class="card">
            <h2>Students in this Class</h2>
            
            <?php if (!empty($students)): ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Matricle Number</th>
                            <th>Student Name</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $student): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($student['matricle_number']); ?></td>
                                <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                                <td>
                                    <a href="student-details.php?id=<?php echo $student['id']; ?>" class="btn btn-secondary">
                                        <i class="fas fa-eye"></i> View
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No students found in this class.</p>
            <?php endif; ?>
        </div>
        
        <div class="card">
            <h2>Class Performance</h2>
            
            <?php
            try {
                $stmt = $pdo->prepare("
                    SELECT 
                        s.name as subject_name,
                        AVG((m.marks_obtained / m.max_marks) * 100) as average_score,
                        COUNT(m.id) as mark_count
                    FROM marks m
                    JOIN subjects s ON m.subject_id = s.id
                    WHERE m.class_id = ? AND m.term = '2nd Term 2023'
                    GROUP BY s.id
                    ORDER BY s.name
                ");
                $stmt->execute([$class_id]);
                $subjectPerformance = $stmt->fetchAll();
            } catch (PDOException $e) {
                $subjectPerformance = [];
            }
            ?>
            
            <?php if (!empty($subjectPerformance)): ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Average Score</th>
                            <th>Number of Marks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subjectPerformance as $subject): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                                <td><?php echo number_format($subject['average_score'], 1); ?>%</td>
                                <td><?php echo $subject['mark_count']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No performance data available for this class.</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>