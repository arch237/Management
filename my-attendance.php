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
$attendanceDetails = [];
$attendanceSummary = [];
$monthlyStats = [];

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
} catch (PDOException $e) {
    error_log("Error fetching student info: " . $e->getMessage());
}

// Check if student is approved
if (!$student || !$student['is_approved']) {
    header('Location: student.php');
    exit();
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

// Set date filters
$filterMonth = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
$startDate = date('Y-m-01', strtotime($filterMonth));
$endDate = date('Y-m-t', strtotime($filterMonth));

// Get attendance details
try {
    $stmt = $pdo->prepare("
        SELECT a.*, s.name as subject_name, 
               t.first_name as teacher_first_name, t.last_name as teacher_last_name
        FROM attendance a
        LEFT JOIN subjects s ON a.subject_id = s.id
        JOIN staff st ON a.teacher_id = st.id
        JOIN users t ON st.user_id = t.id
        WHERE a.student_id = ? AND a.date BETWEEN ? AND ?
        ORDER BY a.date DESC, a.time_period
    ");
    $stmt->execute([$student['id'], $startDate, $endDate]);
    $attendanceDetails = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching attendance details: " . $e->getMessage());
}

// Get attendance summary for the selected month
try {
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_days,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_days,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late_days,
            SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused_days
        FROM attendance 
        WHERE student_id = ? AND date BETWEEN ? AND ?
    ");
    $stmt->execute([$student['id'], $startDate, $endDate]);
    $attendanceSummary = $stmt->fetch();
} catch (PDOException $e) {
    error_log("Error fetching attendance summary: " . $e->getMessage());
}

// Get monthly statistics for the chart
try {
    $stmt = $pdo->prepare("
        SELECT 
            DATE_FORMAT(date, '%Y-%m') as month,
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_days
        FROM attendance 
        WHERE student_id = ? AND date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(date, '%Y-%m')
        ORDER BY month
    ");
    $stmt->execute([$student['id']]);
    $monthlyStats = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching monthly stats: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Attendance - Student Dashboard</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
            <li><a href="student.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="my-grades.php"><i class="fas fa-file-alt"></i> My Grades</a></li>
            <li class="active"><i class="fas fa-calendar-alt"></i> Attendance</li>
            <li><a href="my-subjects.php"><i class="fas fa-book"></i> Subjects</a></li>
            <li><a href="my-performance.php"><i class="fas fa-chart-line"></i> Performance</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>My Attendance</h1>
        
        <div class="card">
            <h2>Attendance Summary for <?php echo date('F Y', strtotime($filterMonth)); ?></h2>
            
            <div class="dashboard-cards">
                <div class="dashboard-card">
                    <h3>Total Days</h3>
                    <div class="value"><?php echo $attendanceSummary['total_days'] ?? 0; ?></div>
                    <div>Days Recorded</div>
                </div>
                
                <div class="dashboard-card">
                    <h3>Present</h3>
                    <div class="value"><?php echo $attendanceSummary['present_days'] ?? 0; ?></div>
                    <div>Days Present</div>
                </div>
                
                <div class="dashboard-card">
                    <h3>Absent</h3>
                    <div class="value"><?php echo $attendanceSummary['absent_days'] ?? 0; ?></div>
                    <div>Days Absent</div>
                </div>
                
                <div class="dashboard-card">
                    <h3>Attendance Rate</h3>
                    <div class="value">
                        <?php 
                        if ($attendanceSummary && $attendanceSummary['total_days'] > 0) {
                            $attendanceRate = ($attendanceSummary['present_days'] / $attendanceSummary['total_days']) * 100;
                            echo number_format($attendanceRate, 1) . '%';
                        } else {
                            echo 'N/A';
                        }
                        ?>
                    </div>
                    <div>Overall Percentage</div>
                </div>
            </div>
        </div>
        
        <div class="card">
            <h2>Filter Attendance</h2>
            <form method="GET" class="form-row">
                <div class="form-group">
                    <label for="month">Select Month:</label>
                    <input type="month" name="month" id="month" value="<?php echo $filterMonth; ?>" max="<?php echo date('Y-m'); ?>">
                </div>
                
                <div class="form-group" style="align-self: flex-end;">
                    <button type="submit" class="btn btn-primary">Apply Filter</button>
                    <a href="my-attendance.php" class="btn btn-secondary">Current Month</a>
                </div>
            </form>
        </div>
        
        <div class="card">
            <h2>Attendance History</h2>
            
            <?php if (!empty($attendanceDetails)): ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Day</th>
                            <th>Time Period</th>
                            <th>Subject</th>
                            <th>Status</th>
                            <th>Teacher</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attendanceDetails as $record): ?>
                            <tr>
                                <td><?php echo date('M j, Y', strtotime($record['date'])); ?></td>
                                <td><?php echo date('D', strtotime($record['date'])); ?></td>
                                <td><?php echo htmlspecialchars($record['time_period'] ?? 'Full Day'); ?></td>
                                <td><?php echo htmlspecialchars($record['subject_name'] ?? 'All Subjects'); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $record['status']; ?>">
                                        <?php echo ucfirst($record['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($record['teacher_first_name'] . ' ' . $record['teacher_last_name']); ?></td>
                                <td><?php echo htmlspecialchars($record['notes'] ?? 'No notes'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No attendance records found for <?php echo date('F Y', strtotime($filterMonth)); ?>.</p>
            <?php endif; ?>
        </div>
        
        <div class="card">
            <h2>Attendance Trend (Last 6 Months)</h2>
            <div class="chart-container" style="position: relative; height:300px;">
                <canvas id="attendanceChart"></canvas>
            </div>
        </div>
        
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const ctx = document.getElementById('attendanceChart').getContext('2d');
                const months = <?php echo json_encode(array_map(function($item) { 
                    return date('M Y', strtotime($item['month'] . '-01')); 
                }, $monthlyStats)); ?>;
                
                const attendanceRates = <?php echo json_encode(array_map(function($item) { 
                    return $item['total_days'] > 0 ? ($item['present_days'] / $item['total_days']) * 100 : 0; 
                }, $monthlyStats)); ?>;
                
                new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: months,
                        datasets: [{
                            label: 'Attendance Rate (%)',
                            data: attendanceRates,
                            fill: false,
                            borderColor: 'rgb(75, 192, 192)',
                            tension: 0.1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                max: 100,
                                title: {
                                    display: true,
                                    text: 'Attendance Rate (%)'
                                }
                            },
                            x: {
                                title: {
                                    display: true,
                                    text: 'Month'
                                }
                            }
                        }
                    }
                });
            });
        </script>
    </div>
</body>
</html>