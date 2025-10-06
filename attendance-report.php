<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Initialize variables
$classes = [];
$students = [];
$attendanceReports = [];
$selectedClass = null;
$selectedStudent = null;
$startDate = date('Y-m-01'); // First day of current month
$endDate = date('Y-m-d');

// Get classes based on user role
try {
    if ($_SESSION['role'] === 'admin') {
        $stmt = $pdo->query("SELECT * FROM classes ORDER BY grade_level, section");
        $classes = $stmt->fetchAll();
    } elseif ($_SESSION['role'] === 'staff') {
        // Get staff ID
        $stmt = $pdo->prepare("SELECT id FROM staff WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $staff = $stmt->fetch();
        
        if ($staff) {
            $stmt = $pdo->prepare("SELECT * FROM classes WHERE teacher_id = ? ORDER BY grade_level, section");
            $stmt->execute([$staff['id']]);
            $classes = $stmt->fetchAll();
        }
    } elseif ($_SESSION['role'] === 'parent') {
        // Get parent's children
        $stmt = $pdo->prepare("
            SELECT s.id, s.matricle_number, u.first_name, u.last_name, c.name as class_name
            FROM students s 
            JOIN users u ON s.user_id = u.id 
            JOIN classes c ON s.class = c.name
            WHERE s.parent_id = ?
        ");
        $stmt->execute([$_SESSION['user_id']]);
        $students = $stmt->fetchAll();
    } elseif ($_SESSION['role'] === 'student') {
        // Get student info
        $stmt = $pdo->prepare("
            SELECT s.id, s.matricle_number, u.first_name, u.last_name, c.name as class_name
            FROM students s 
            JOIN users u ON s.user_id = u.id 
            JOIN classes c ON s.class = c.name
            WHERE s.user_id = ?
        ");
        $stmt->execute([$_SESSION['user_id']]);
        $students = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    error_log("Error fetching data: " . $e->getMessage());
}

// Handle report generation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $startDate = $_POST['start_date'];
    $endDate = $_POST['end_date'];
    
    if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'staff') {
        $selectedClass = filter_var($_POST['class_id'], FILTER_VALIDATE_INT);
    }
    
    // Generate attendance report
    try {
        if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'staff') {
            // Class-based report
            $stmt = $pdo->prepare("
                SELECT 
                    s.id as student_id,
                    s.matricle_number,
                    u.first_name,
                    u.last_name,
                    COUNT(a.id) as total_days,
                    SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present_days,
                    SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent_days,
                    SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late_days
                FROM students s
                JOIN users u ON s.user_id = u.id
                JOIN class_students cs ON s.id = cs.student_id
                LEFT JOIN attendance a ON s.id = a.student_id AND a.date BETWEEN ? AND ?
                WHERE cs.class_id = ? AND cs.is_current = TRUE
                GROUP BY s.id, s.matricle_number, u.first_name, u.last_name
                ORDER BY u.first_name, u.last_name
            ");
            $stmt->execute([$startDate, $endDate, $selectedClass]);
            $attendanceReports = $stmt->fetchAll();
        } else {
            // Individual student report (for parent or student)
            $studentId = $_SESSION['role'] === 'parent' 
                ? filter_var($_POST['student_id'], FILTER_VALIDATE_INT)
                : $students[0]['id'];
            
            $stmt = $pdo->prepare("
                SELECT 
                    date,
                    status,
                    remarks
                FROM attendance 
                WHERE student_id = ? AND date BETWEEN ? AND ?
                ORDER BY date DESC
            ");
            $stmt->execute([$studentId, $startDate, $endDate]);
            $attendanceReports = $stmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log("Error generating attendance report: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Reports</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">ATTENDANCE REPORTS</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="<?php echo $_SESSION['role'] === 'admin' ? 'admin.php' : ($_SESSION['role'] === 'staff' ? 'staff.php' : ($_SESSION['role'] === 'student' ? 'student.php' : 'parent.php')); ?>">
                <i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="attendance.php"><i class="fas fa-clipboard-check"></i> Attendance</a></li>
            <li class="active"><a href="attendance-report.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Attendance Reports</h1>
        
        <div class="card">
            <h2>Generate Report</h2>
            <form method="POST">
                <div class="form-row">
                    <div class="form-group">
                        <label for="start_date">Start Date</label>
                        <input type="date" id="start_date" name="start_date" class="form-control" 
                               value="<?php echo $startDate; ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="end_date">End Date</label>
                        <input type="date" id="end_date" name="end_date" class="form-control" 
                               value="<?php echo $endDate; ?>" required>
                    </div>
                    
                    <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'staff'): ?>
                        <div class="form-group">
                            <label for="class_id">Class</label>
                            <select id="class_id" name="class_id" class="form-control" required>
                                <option value="">Select Class</option>
                                <?php foreach ($classes as $class): ?>
                                    <option value="<?php echo $class['id']; ?>" 
                                        <?php echo $selectedClass == $class['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($class['name'] . ' - ' . $class['grade_level'] . $class['section']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php elseif ($_SESSION['role'] === 'parent' && !empty($students)): ?>
                        <div class="form-group">
                            <label for="student_id">Student</label>
                            <select id="student_id" name="student_id" class="form-control" required>
                                <?php foreach ($students as $student): ?>
                                    <option value="<?php echo $student['id']; ?>">
                                        <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name'] . ' (' . $student['class_name'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-chart-bar"></i> Generate Report
                </button>
            </form>
        </div>
        
        <?php if (!empty($attendanceReports)): ?>
            <div class="card">
                <h2>Attendance Report: <?php echo date('M j, Y', strtotime($startDate)); ?> to <?php echo date('M j, Y', strtotime($endDate)); ?></h2>
                
                <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'staff'): ?>
                    <!-- Class Summary Report -->
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Present</th>
                                <th>Absent</th>
                                <th>Late</th>
                                <th>Total Days</th>
                                <th>Attendance Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($attendanceReports as $report): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($report['first_name'] . ' ' . $report['last_name'] . ' (' . $report['matricle_number'] . ')'); ?></td>
                                    <td><?php echo $report['present_days']; ?></td>
                                    <td><?php echo $report['absent_days']; ?></td>
                                    <td><?php echo $report['late_days']; ?></td>
                                    <td><?php echo $report['total_days']; ?></td>
                                    <td>
                                        <?php
                                        $attendanceRate = $report['total_days'] > 0 
                                            ? ($report['present_days'] / $report['total_days']) * 100 
                                            : 0;
                                        echo number_format($attendanceRate, 1) . '%';
                                        ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <div class="report-actions">
                        <button class="btn btn-secondary" onclick="window.print()">
                            <i class="fas fa-print"></i> Print Report
                        </button>
                        <button class="btn btn-secondary" onclick="exportToCSV()">
                            <i class="fas fa-download"></i> Export to CSV
                        </button>
                    </div>
                    
                <?php else: ?>
                    <!-- Individual Student Report -->
                    <div class="student-summary">
                        <h3>Attendance Summary</h3>
                        <?php
                        $presentCount = 0;
                        $absentCount = 0;
                        $lateCount = 0;
                        
                        foreach ($attendanceReports as $record) {
                            if ($record['status'] === 'present') $presentCount++;
                            if ($record['status'] === 'absent') $absentCount++;
                            if ($record['status'] === 'late') $lateCount++;
                        }
                        
                        $totalRecords = count($attendanceReports);
                        $attendanceRate = $totalRecords > 0 ? ($presentCount / $totalRecords) * 100 : 0;
                        ?>
                        
                        <div class="stats-grid">
                            <div class="stat-card">
                                <h3>Present</h3>
                                <div class="stat-value"><?php echo $presentCount; ?></div>
                            </div>
                            <div class="stat-card">
                                <h3>Absent</h3>
                                <div class="stat-value"><?php echo $absentCount; ?></div>
                            </div>
                            <div class="stat-card">
                                <h3>Late</h3>
                                <div class="stat-value"><?php echo $lateCount; ?></div>
                            </div>
                            <div class="stat-card">
                                <h3>Attendance Rate</h3>
                                <div class="stat-value"><?php echo number_format($attendanceRate, 1); ?>%</div>
                            </div>
                        </div>
                    </div>
                    
                    <h3>Detailed Records</h3>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Status</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($attendanceReports as $record): ?>
                                <tr>
                                    <td><?php echo date('M j, Y', strtotime($record['date'])); ?></td>
                                    <td>
                                        <span class="status-badge <?php echo $record['status']; ?>">
                                            <?php echo ucfirst($record['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($record['remarks']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <style>
        .report-actions {
            margin-top: 20px;
            display: flex;
            gap: 10px;
        }
        
        .student-summary {
            margin-bottom: 20px;
        }
        
        @media print {
            .sidebar, .header, .report-actions {
                display: none;
            }
            
            .main-content {
                margin-left: 0;
                margin-top: 0;
            }
        }
    </style>
    
    <script>
        function exportToCSV() {
            // This would be implemented to export the report data to CSV
            alert('CSV export functionality would be implemented here');
        }
    </script>
</body>
</html>