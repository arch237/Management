<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Check if user is staff or admin
if ($_SESSION['role'] !== 'staff' && $_SESSION['role'] !== 'admin') {
    header('Location: ' . ($_SESSION['role'] === 'student' ? 'student.php' : 'parent.php'));
    exit();
}

// Initialize variables
$classes = [];
$attendanceData = [];
$selectedClass = null;
$selectedDate = date('Y-m-d');
$success = '';
$error = '';
$currentTeacherId = null;

// Get current teacher ID if staff
if ($_SESSION['role'] === 'staff') {
    try {
        $stmt = $pdo->prepare("SELECT id FROM staff WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $staff = $stmt->fetch();
        $currentTeacherId = $staff ? $staff['id'] : null;
    } catch (PDOException $e) {
        error_log("Error fetching staff ID: " . $e->getMessage());
    }
}

// Get classes taught by the current staff member or all classes for admin
try {
    if ($_SESSION['role'] === 'admin') {
        $stmt = $pdo->query("SELECT * FROM classes ORDER BY grade_level, section");
        $classes = $stmt->fetchAll();
    } else {
        if ($currentTeacherId) {
            $stmt = $pdo->prepare("SELECT * FROM classes WHERE teacher_id = ? ORDER BY grade_level, section");
            $stmt->execute([$currentTeacherId]);
            $classes = $stmt->fetchAll();
        }
    }
} catch (PDOException $e) {
    error_log("Error fetching classes: " . $e->getMessage());
}

// Handle date and class selection
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['class_id'])) {
        $selectedClass = filter_var($_GET['class_id'], FILTER_VALIDATE_INT);
    }
    
    if (isset($_GET['date'])) {
        $selectedDate = $_GET['date'];
    }
}

// Get teacher_id for selected class
$classTeacherId = null;
if ($selectedClass) {
    try {
        $stmt = $pdo->prepare("SELECT teacher_id FROM classes WHERE id = ?");
        $stmt->execute([$selectedClass]);
        $classInfo = $stmt->fetch();
        $classTeacherId = $classInfo ? $classInfo['teacher_id'] : null;
    } catch (PDOException $e) {
        error_log("Error fetching class teacher: " . $e->getMessage());
    }
    
    // Get students for selected class
    try {
        $stmt = $pdo->prepare("
            SELECT s.id, s.matricle_number, u.first_name, u.last_name 
            FROM students s 
            JOIN users u ON s.user_id = u.id 
            JOIN class_students cs ON s.id = cs.student_id 
            WHERE cs.class_id = ? AND cs.is_current = TRUE 
            ORDER BY u.first_name, u.last_name
        ");
        $stmt->execute([$selectedClass]);
        $students = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching students: " . $e->getMessage());
    }
    
    // Get attendance data for selected date and class
    try {
        $stmt = $pdo->prepare("
            SELECT student_id, status, remarks 
            FROM attendance 
            WHERE class_id = ? AND date = ?
        ");
        $stmt->execute([$selectedClass, $selectedDate]);
        $attendanceData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $e) {
        error_log("Error fetching attendance data: " . $e->getMessage());
    }
}

// Handle attendance submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_attendance'])) {
    $classId = filter_var($_POST['class_id'], FILTER_VALIDATE_INT);
    $date = $_POST['date'];
    $attendanceRecords = $_POST['attendance'];
    
    if (!$classId || !$date) {
        $error = "Invalid input data";
    } else {
        // Determine teacher_id for the attendance record
        $teacherId = null;
        if ($_SESSION['role'] === 'admin') {
            // For admin, use the class's assigned teacher
            try {
                $stmt = $pdo->prepare("SELECT teacher_id FROM classes WHERE id = ?");
                $stmt->execute([$classId]);
                $classInfo = $stmt->fetch();
                $teacherId = $classInfo ? $classInfo['teacher_id'] : null;
            } catch (PDOException $e) {
                error_log("Error fetching class teacher: " . $e->getMessage());
            }
        } else {
            // For staff, use their own ID
            $teacherId = $currentTeacherId;
        }
        
        if (!$teacherId) {
            $error = "Cannot determine teacher for this class";
        } else {
            try {
                $pdo->beginTransaction();
                
                // Delete existing attendance for this date and class
                $stmt = $pdo->prepare("DELETE FROM attendance WHERE class_id = ? AND date = ?");
                $stmt->execute([$classId, $date]);
                
                // Insert new attendance records
                $stmt = $pdo->prepare("
                    INSERT INTO attendance (student_id, class_id, date, status, remarks, teacher_id) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                
                $successCount = 0;
                foreach ($attendanceRecords as $studentId => $record) {
                    $status = filter_var($record['status'], FILTER_SANITIZE_STRING);
                    $remarks = filter_var($record['remarks'], FILTER_SANITIZE_STRING);
                    
                    if ($stmt->execute([$studentId, $classId, $date, $status, $remarks, $teacherId])) {
                        $successCount++;
                    }
                }
                
                $pdo->commit();
                $success = "Attendance recorded successfully for $successCount students";
                
                // Refresh the page to show updated data
                header("Location: attendance.php?class_id=$classId&date=$date");
                exit();
                
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "Error saving attendance: " . $e->getMessage();
            }
        }
    }
}

// Get attendance statistics
$attendanceStats = [];
if ($selectedClass) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                date,
                COUNT(*) as total_students,
                SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_count,
                SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_count,
                SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late_count
            FROM attendance 
            WHERE class_id = ? AND date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            GROUP BY date 
            ORDER BY date DESC
        ");
        $stmt->execute([$selectedClass]);
        $attendanceStats = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching attendance statistics: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Management</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">ATTENDANCE MANAGEMENT</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="<?php echo $_SESSION['role'] === 'admin' ? 'admin.php' : 'staff.php'; ?>">
                <i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="marks.php"><i class="fas fa-edit"></i> Enter Marks</a></li>
            <li class="active"><a href="attendance.php"><i class="fas fa-clipboard-check"></i> Attendance</a></li>
            <li><a href="my-classes.php"><i class="fas fa-user-graduate"></i> My Classes</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Attendance Management</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <h2>Select Class and Date</h2>
            <form method="GET" class="filter-form">
                <div class="form-row">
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
                    
                    <div class="form-group">
                        <label for="date">Date</label>
                        <input type="date" id="date" name="date" class="form-control" 
                               value="<?php echo $selectedDate; ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>&nbsp;</label>
                        <button type="submit" class="btn btn-primary">Load Attendance</button>
                    </div>
                </div>
            </form>
        </div>
        
        <?php if ($selectedClass && !empty($students)): ?>
            <div class="card">
                <h2>Take Attendance for <?php echo date('F j, Y', strtotime($selectedDate)); ?></h2>
                
                <form method="POST">
                    <input type="hidden" name="class_id" value="<?php echo $selectedClass; ?>">
                    <input type="hidden" name="date" value="<?php echo $selectedDate; ?>">
                    
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Matricle Number</th>
                                <th>Student Name</th>
                                <th>Status</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $student): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($student['matricle_number']); ?></td>
                                    <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                                    <td>
                                        <select name="attendance[<?php echo $student['id']; ?>][status]" class="form-control" required>
                                            <option value="present" <?php echo (isset($attendanceData[$student['id']]) && $attendanceData[$student['id']]['status'] === 'present') ? 'selected' : ''; ?>>Present</option>
                                            <option value="absent" <?php echo (isset($attendanceData[$student['id']]) && $attendanceData[$student['id']]['status'] === 'absent') ? 'selected' : ''; ?>>Absent</option>
                                            <option value="late" <?php echo (isset($attendanceData[$student['id']]) && $attendanceData[$student['id']]['status'] === 'late') ? 'selected' : ''; ?>>Late</option>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="attendance[<?php echo $student['id']; ?>][remarks]" 
                                               class="form-control" placeholder="Optional remarks"
                                               value="<?php echo isset($attendanceData[$student['id']]) ? htmlspecialchars($attendanceData[$student['id']]['remarks']) : ''; ?>">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <div class="form-actions">
                        <button type="submit" name="submit_attendance" class="btn btn-primary">
                            <i class="fas fa-save"></i> Save Attendance
                        </button>
                    </div>
                </form>
            </div>
            
            <div class="card">
                <h2>Attendance Statistics (Last 30 Days)</h2>
                
                <?php if (!empty($attendanceStats)): ?>
                    <div class="stats-grid">
                        <div class="stat-card">
                            <h3>Average Attendance</h3>
                            <div class="stat-value">
                                <?php
                                $totalDays = count($attendanceStats);
                                $totalStudents = 0;
                                $totalPresent = 0;
                                
                                foreach ($attendanceStats as $stat) {
                                    $totalStudents += $stat['total_students'];
                                    $totalPresent += $stat['present_count'];
                                }
                                
                                $averageAttendance = $totalStudents > 0 ? ($totalPresent / $totalStudents) * 100 : 0;
                                echo number_format($averageAttendance, 1) . '%';
                                ?>
                            </div>
                        </div>
                        
                        <div class="stat-card">
                            <h3>Total Records</h3>
                            <div class="stat-value"><?php echo $totalDays; ?></div>
                            <div class="stat-label">days recorded</div>
                        </div>
                    </div>
                    
                    <h3>Daily Attendance</h3>
                    <div class="attendance-chart-container">
                        <canvas id="attendanceChart" height="100"></canvas>
                    </div>
                    
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Present</th>
                                <th>Absent</th>
                                <th>Late</th>
                                <th>Attendance Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($attendanceStats as $stat): ?>
                                <tr>
                                    <td><?php echo date('M j, Y', strtotime($stat['date'])); ?></td>
                                    <td><?php echo $stat['present_count']; ?></td>
                                    <td><?php echo $stat['absent_count']; ?></td>
                                    <td><?php echo $stat['late_count']; ?></td>
                                    <td>
                                        <?php
                                        $attendanceRate = $stat['total_students'] > 0 
                                            ? ($stat['present_count'] / $stat['total_students']) * 100 
                                            : 0;
                                        echo number_format($attendanceRate, 1) . '%';
                                        ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p>No attendance records found for the last 30 days.</p>
                <?php endif; ?>
            </div>
        <?php elseif ($selectedClass): ?>
            <div class="card">
                <h2>No Students Found</h2>
                <p>There are no students enrolled in the selected class.</p>
            </div>
        <?php else: ?>
            <div class="card">
                <h2>Welcome to Attendance Management</h2>
                <p>Please select a class and date to view or record attendance.</p>
                
                <?php if (empty($classes)): ?>
                    <div class="warning-message">
                        <i class="fas fa-exclamation-triangle"></i>
                        <p>No classes assigned to your account. Please contact the administrator.</p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Chart.js CDN -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <style>
        .filter-form {
            margin-bottom: 20px;
        }
        
        .form-actions {
            margin-top: 20px;
            text-align: center;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .stat-card {
            background-color: #f5f5f5;
            padding: 15px;
            border-radius: 8px;
            text-align: center;
        }
        
        .stat-card h3 {
            margin: 0 0 10px 0;
            font-size: 14px;
            color: #666;
        }
        
        .stat-value {
            font-size: 24px;
            font-weight: bold;
            color: var(--primary-blue);
        }
        
        .stat-label {
            font-size: 12px;
            color: #999;
        }
        
        .attendance-chart-container {
            margin: 20px 0;
            height: 300px;
        }
        
        .warning-message {
            background-color: #fff8e1;
            color: #f57c00;
            padding: 15px;
            border-radius: 4px;
            border-left: 4px solid #FFC107;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .warning-message i {
            font-size: 24px;
        }
        
        @media (max-width: 768px) {
            .filter-form .form-row {
                flex-direction: column;
            }
            
            .data-table {
                font-size: 14px;
            }
            
            .data-table th,
            .data-table td {
                padding: 8px;
            }
        }
    </style>
    
    <?php if (!empty($attendanceStats)): ?>
    <script>
        // Attendance Chart
        document.addEventListener('DOMContentLoaded', function() {
            const ctx = document.getElementById('attendanceChart').getContext('2d');
            const attendanceChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: [
                        <?php 
                        $labels = [];
                        foreach ($attendanceStats as $stat) {
                            $labels[] = "'" . date('M j', strtotime($stat['date'])) . "'";
                        }
                        echo implode(', ', array_reverse($labels));
                        ?>
                    ],
                    datasets: [{
                        label: 'Attendance Rate (%)',
                        data: [
                            <?php
                            $rates = [];
                            foreach ($attendanceStats as $stat) {
                                $rate = $stat['total_students'] > 0 
                                    ? ($stat['present_count'] / $stat['total_students']) * 100 
                                    : 0;
                                $rates[] = number_format($rate, 1);
                            }
                            echo implode(', ', array_reverse($rates));
                            ?>
                        ],
                        borderColor: '#005A9C',
                        backgroundColor: 'rgba(0, 90, 156, 0.1)',
                        tension: 0.3,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 100,
                            ticks: {
                                callback: function(value) {
                                    return value + '%';
                                }
                            }
                        }
                    }
                }
            });
        });
    </script>
    <?php endif; ?>
</body>
</html>