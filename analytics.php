<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: index.php');
    exit();
}

// Initialize variables with default values
$totalStudents = 0;
$totalStaff = 0;
$averageGrade = 0;
$attendanceRate = 0;
$performanceTrend = [];
$subjectDistribution = [];
$gradeDistribution = [];
$topStudents = [];
$attendanceAnalysis = [];

// Get analytics data with error handling
try {
    $totalStudents = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
} catch (PDOException $e) {
    error_log("Error fetching total students: " . $e->getMessage());
}

try {
    $totalStaff = $pdo->query("SELECT COUNT(*) FROM staff")->fetchColumn();
} catch (PDOException $e) {
    error_log("Error fetching total staff: " . $e->getMessage());
}

// Get average grade
try {
    $stmt = $pdo->query("
        SELECT AVG((marks_obtained / max_marks) * 100) as average 
        FROM marks 
        WHERE term = '2nd Term 2023'
    ");
    $averageGrade = $stmt->fetchColumn() ?: 0;
} catch (PDOException $e) {
    error_log("Error fetching average grade: " . $e->getMessage());
}

// Get attendance rate
try {
    $stmt = $pdo->query("
        SELECT 
            (SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) / COUNT(*)) * 100 as attendance_rate
        FROM attendance 
        WHERE date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    $attendanceRate = $stmt->fetchColumn() ?: 0;
} catch (PDOException $e) {
    error_log("Error fetching attendance rate: " . $e->getMessage());
}

// Get performance trend data
try {
    $stmt = $pdo->query("
        SELECT 
            DATE_FORMAT(created_at, '%b') as month,
            AVG((marks_obtained / max_marks) * 100) as average_performance
        FROM marks 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(created_at, '%Y-%m')
        ORDER BY MIN(created_at)
    ");
    $performanceTrend = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching performance trend: " . $e->getMessage());
}

// Get subject distribution
try {
    $stmt = $pdo->query("
        SELECT 
            s.name as subject,
            COUNT(m.id) as mark_count
        FROM marks m
        JOIN subjects s ON m.subject_id = s.id
        WHERE m.term = '2nd Term 2023'
        GROUP BY s.id
        ORDER BY mark_count DESC
    ");
    $subjectDistribution = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching subject distribution: " . $e->getMessage());
}

// Get grade distribution
try {
    $stmt = $pdo->query("
        SELECT 
            CASE 
                WHEN (marks_obtained / max_marks) * 100 >= 90 THEN 'A+'
                WHEN (marks_obtained / max_marks) * 100 >= 80 THEN 'A'
                WHEN (marks_obtained / max_marks) * 100 >= 70 THEN 'B+'
                WHEN (marks_obtained / max_marks) * 100 >= 60 THEN 'B'
                WHEN (marks_obtained / max_marks) * 100 >= 50 THEN 'C'
                ELSE 'F'
            END as grade,
            COUNT(*) as count
        FROM marks 
        WHERE term = '2nd Term 2023'
        GROUP BY grade
        ORDER BY 
            CASE grade
                WHEN 'A+' THEN 1
                WHEN 'A' THEN 2
                WHEN 'B+' THEN 3
                WHEN 'B' THEN 4
                WHEN 'C' THEN 5
                ELSE 6
            END
    ");
    $gradeDistribution = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching grade distribution: " . $e->getMessage());
}

// Get top performing students
try {
    $stmt = $pdo->query("
        SELECT 
            u.first_name, 
            u.last_name, 
            s.matricle_number,
            c.name as class_name,
            AVG((m.marks_obtained / m.max_marks) * 100) as average_performance
        FROM marks m
        JOIN students s ON m.student_id = s.id
        JOIN users u ON s.user_id = u.id
        JOIN classes c ON m.class_id = c.id
        WHERE m.term = '2nd Term 2023'
        GROUP BY m.student_id
        ORDER BY average_performance DESC
        LIMIT 5
    ");
    $topStudents = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching top students: " . $e->getMessage());
}

// Get attendance analysis
try {
    $stmt = $pdo->query("
        SELECT 
            c.name as class_name,
            (SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) / COUNT(*)) * 100 as attendance_rate,
            COUNT(CASE WHEN a.status = 'absent' THEN 1 END) as absences,
            CASE 
                WHEN (SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) / COUNT(*)) * 100 > 95 THEN 'Excellent'
                WHEN (SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) / COUNT(*)) * 100 > 90 THEN 'Good'
                WHEN (SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) / COUNT(*)) * 100 > 85 THEN 'Average'
                ELSE 'Poor'
            END as trend
        FROM attendance a
        JOIN students s ON a.student_id = s.id
        JOIN classes c ON a.class_id = c.id
        WHERE a.date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY c.id
        ORDER BY attendance_rate DESC
    ");
    $attendanceAnalysis = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching attendance analysis: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics Dashboard</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <!-- Chart.js CDN -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <div class="header">
        <div class="logo">ANALYTICS DASHBOARD</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="admin-dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="staff-management.php"><i class="fas fa-users"></i> Staff Management</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
            <li class="active"><a href="analytics.php"><i class="fas fa-chart-bar"></i> Analytics</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
<li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
<?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'staff'): ?>
<li><a href="send-notification.php"><i class="fas fa-paper-plane"></i> Send Notification</a></li>
<?php endif; ?>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Analytics Dashboard</h1>
        
        <div class="dashboard-cards">
            <div class="dashboard-card">
                <h3><i class="fas fa-users"></i> Total Students</h3>
                <div class="value"><?php echo $totalStudents; ?></div>
                <div class="positive-change">
                    <i class="fas fa-arrow-up"></i> 5.2% from last term
                </div>
            </div>
            
            <div class="dashboard-card">
                <h3><i class="fas fa-chalkboard-teacher"></i> Teaching Staff</h3>
                <div class="value"><?php echo $totalStaff; ?></div>
                <div class="positive-change">
                    <i class="fas fa-arrow-up"></i> 2 new hires
                </div>
            </div>
            
            <div class="dashboard-card">
                <h3><i class="fas fa-graduation-cap"></i> Average Grade</h3>
                <div class="value"><?php echo number_format($averageGrade, 1); ?>%</div>
                <div class="neutral-change">
                    <i class="fas fa-minus"></i> No change
                </div>
            </div>
            
            <div class="dashboard-card">
                <h3><i class="fas fa-percentage"></i> Attendance Rate</h3>
                <div class="value"><?php echo number_format($attendanceRate, 1); ?>%</div>
                <div class="negative-change">
                    <i class="fas fa-arrow-down"></i> 1.2% from last month
                </div>
            </div>
        </div>
        
        <div class="card">
            <h2><i class="fas fa-chart-line"></i> Performance Trend</h2>
            <canvas id="performanceChart" height="100"></canvas>
        </div>
        
        <div class="dashboard-cards">
            <div class="dashboard-card">
                <h2><i class="fas fa-chart-pie"></i> Subject Distribution</h2>
                <canvas id="subjectChart"></canvas>
            </div>
            
            <div class="dashboard-card">
                <h2><i class="fas fa-chart-bar"></i> Grade Distribution</h2>
                <canvas id="gradeChart"></canvas>
            </div>
        </div>
        
        <div class="card">
            <h2><i class="fas fa-table"></i> Top Performing Students</h2>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Student</th>
                        <th>Class</th>
                        <th>Average</th>
                        <th>Improvement</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $rank = 1; ?>
                    <?php foreach ($topStudents as $student): ?>
                        <tr>
                            <td><?php echo $rank++; ?></td>
                            <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($student['class_name']); ?></td>
                            <td><?php echo number_format($student['average_performance'], 1); ?>%</td>
                            <td class="positive-change">+3.2%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <div class="card">
            <h2><i class="fas fa-table"></i> Attendance Analysis</h2>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Class</th>
                        <th>Attendance Rate</th>
                        <th>Trend</th>
                        <th>Absences</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attendanceAnalysis as $analysis): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($analysis['class_name']); ?></td>
                            <td><?php echo number_format($analysis['attendance_rate'], 1); ?>%</td>
                            <td>
                                <span class="status-badge 
                                    <?php 
                                    if ($analysis['trend'] === 'Excellent') echo 'active';
                                    elseif ($analysis['trend'] === 'Good') echo 'active';
                                    elseif ($analysis['trend'] === 'Average') echo 'warning';
                                    else echo 'inactive';
                                    ?>
                                ">
                                    <?php echo $analysis['trend']; ?>
                                </span>
                            </td>
                            <td><?php echo $analysis['absences']; ?></td>
                            <td>
                                <button class="btn btn-secondary">View</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        // Performance Trend Chart
        const performanceCtx = document.getElementById('performanceChart').getContext('2d');
        const performanceChart = new Chart(performanceCtx, {
            type: 'line',
            data: {
                labels: [<?php echo '"' . implode('","', array_column($performanceTrend, 'month')) . '"'; ?>],
                datasets: [{
                    label: 'Average Performance (%)',
                    data: [<?php echo implode(',', array_column($performanceTrend, 'average_performance')); ?>],
                    borderColor: '#005A9C',
                    backgroundColor: 'rgba(0, 90, 156, 0.1)',
                    tension: 0.3,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'top',
                    }
                },
                scales: {
                    y: {
                        beginAtZero: false,
                        min: 70,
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
        
        // Subject Distribution Chart
        const subjectCtx = document.getElementById('subjectChart').getContext('2d');
        const subjectChart = new Chart(subjectCtx, {
            type: 'doughnut',
            data: {
                labels: [<?php echo '"' . implode('","', array_column($subjectDistribution, 'subject')) . '"'; ?>],
                datasets: [{
                    data: [<?php echo implode(',', array_column($subjectDistribution, 'mark_count')); ?>],
                    backgroundColor: [
                        '#FFA500', '#005A9C', '#4CAF50', '#9C27B0', '#607D8B',
                        '#F44336', '#FFC107', '#00BCD4', '#795548', '#9E9E9E'
                    ]
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'right',
                    }
                }
            }
        });
        
        // Grade Distribution Chart
        const gradeCtx = document.getElementById('gradeChart').getContext('2d');
        const gradeChart = new Chart(gradeCtx, {
            type: 'bar',
            data: {
                labels: [<?php echo '"' . implode('","', array_column($gradeDistribution, 'grade')) . '"'; ?>],
                datasets: [{
                    label: 'Number of Students',
                    data: [<?php echo implode(',', array_column($gradeDistribution, 'count')); ?>],
                    backgroundColor: [
                        '#4CAF50', '#8BC34A', '#CDDC39', '#FFC107', '#FF9800', '#F44336'
                    ]
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Number of Students'
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>