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
$performanceData = [];
$subjectPerformance = [];
$termPerformance = [];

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

// Get performance data
try {
    $stmt = $pdo->prepare("
        SELECT m.*, s.name as subject_name, s.subject_code, m.term,
               (m.marks_obtained / m.max_marks * 100) as percentage
        FROM marks m
        JOIN subjects s ON m.subject_id = s.id
        WHERE m.student_id = ?
        ORDER BY m.term, s.name
    ");
    $stmt->execute([$student['id']]);
    $performanceData = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching performance data: " . $e->getMessage());
}

// Process data for charts
foreach ($performanceData as $data) {
    $subjectId = $data['subject_id'];
    $term = $data['term'];
    
    // Subject performance
    if (!isset($subjectPerformance[$subjectId])) {
        $subjectPerformance[$subjectId] = [
            'name' => $data['subject_name'],
            'code' => $data['subject_code'],
            'total' => 0,
            'count' => 0,
            'average' => 0
        ];
    }
    
    $subjectPerformance[$subjectId]['total'] += $data['percentage'];
    $subjectPerformance[$subjectId]['count']++;
    $subjectPerformance[$subjectId]['average'] = $subjectPerformance[$subjectId]['total'] / $subjectPerformance[$subjectId]['count'];
    
    // Term performance
    if (!isset($termPerformance[$term])) {
        $termPerformance[$term] = [
            'total' => 0,
            'count' => 0,
            'average' => 0
        ];
    }
    
    $termPerformance[$term]['total'] += $data['percentage'];
    $termPerformance[$term]['count']++;
    $termPerformance[$term]['average'] = $termPerformance[$term]['total'] / $termPerformance[$term]['count'];
}

// Get class average for comparison
$classAverages = [];
if ($currentClass) {
    try {
        $stmt = $pdo->prepare("
            SELECT m.subject_id, s.name as subject_name,
                   AVG(m.marks_obtained / m.max_marks * 100) as class_average
            FROM marks m
            JOIN subjects s ON m.subject_id = s.id
            JOIN class_students cs ON m.student_id = cs.student_id
            WHERE cs.class_id = ? AND cs.is_current = TRUE
            GROUP BY m.subject_id, s.name
        ");
        $stmt->execute([$currentClass['id']]);
        $classAverages = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching class averages: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Performance - Student Dashboard</title>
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
            <li><a href="my-attendance.php"><i class="fas fa-calendar-alt"></i> Attendance</a></li>
            <li><a href="my-subjects.php"><i class="fas fa-book"></i> Subjects</a></li>
            <li class="active"><i class="fas fa-chart-line"></i> Performance</li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>My Performance</h1>
        
        <div class="card">
            <h2>Overall Performance Summary</h2>
            
            <div class="dashboard-cards">
                <div class="dashboard-card">
                    <h3>Overall Average</h3>
                    <div class="value">
                        <?php
                        $overallAverage = 0;
                        $totalSubjects = count($subjectPerformance);
                        if ($totalSubjects > 0) {
                            foreach ($subjectPerformance as $subject) {
                                $overallAverage += $subject['average'];
                            }
                            $overallAverage = $overallAverage / $totalSubjects;
                            echo number_format($overallAverage, 1) . '%';
                        } else {
                            echo 'N/A';
                        }
                        ?>
                    </div>
                    <div>Across all subjects</div>
                </div>
                
                <div class="dashboard-card">
                    <h3>Subjects</h3>
                    <div class="value"><?php echo count($subjectPerformance); ?></div>
                    <div>With grades recorded</div>
                </div>
                
                <div class="dashboard-card">
                    <h3>Best Subject</h3>
                    <div class="value">
                        <?php
                        $bestSubject = '';
                        $bestScore = 0;
                        foreach ($subjectPerformance as $subject) {
                            if ($subject['average'] > $bestScore) {
                                $bestScore = $subject['average'];
                                $bestSubject = $subject['name'];
                            }
                        }
                        echo $bestSubject ? htmlspecialchars($bestSubject) : 'N/A';
                        ?>
                    </div>
                    <div><?php echo $bestSubject ? number_format($bestScore, 1) . '%' : ''; ?></div>
                </div>
                
                <div class="dashboard-card">
                    <h3>Class Rank</h3>
                    <div class="value">N/A</div>
                    <div>Position in class</div>
                </div>
            </div>
        </div>
        
        <div class="card">
            <h2>Subject Performance Comparison</h2>
            <div class="chart-container" style="position: relative; height:400px;">
                <canvas id="subjectChart"></canvas>
            </div>
        </div>
        
        <div class="card">
            <h2>Term-wise Performance</h2>
            <div class="chart-container" style="position: relative; height:300px;">
                <canvas id="termChart"></canvas>
            </div>
        </div>
        
        <div class="card">
            <h2>Detailed Subject Performance</h2>
            
            <?php if (!empty($subjectPerformance)): ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Your Average</th>
                            <th>Class Average</th>
                            <th>Difference</th>
                            <th>Performance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subjectPerformance as $subject): ?>
                            <?php
                            $classAvg = 0;
                            foreach ($classAverages as $avg) {
                                if ($avg['subject_name'] == $subject['name']) {
                                    $classAvg = $avg['class_average'];
                                    break;
                                }
                            }
                            $difference = $subject['average'] - $classAvg;
                            $performance = '';
                            $performanceClass = '';
                            
                            if ($difference > 10) {
                                $performance = 'Excellent';
                                $performanceClass = 'excellent';
                            } elseif ($difference > 5) {
                                $performance = 'Very Good';
                                $performanceClass = 'very-good';
                            } elseif ($difference > 0) {
                                $performance = 'Good';
                                $performanceClass = 'good';
                            } elseif ($difference > -5) {
                                $performance = 'Average';
                                $performanceClass = 'average';
                            } elseif ($difference > -10) {
                                $performance = 'Below Average';
                                $performanceClass = 'below-average';
                            } else {
                                $performance = 'Needs Improvement';
                                $performanceClass = 'needs-improvement';
                            }
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($subject['name']); ?></td>
                                <td><?php echo number_format($subject['average'], 1); ?>%</td>
                                <td><?php echo number_format($classAvg, 1); ?>%</td>
                                <td>
                                    <span class="<?php echo $difference >= 0 ? 'positive' : 'negative'; ?>">
                                        <?php echo $difference >= 0 ? '+' : ''; ?><?php echo number_format($difference, 1); ?>%
                                    </span>
                                </td>
                                <td>
                                    <span class="performance-badge <?php echo $performanceClass; ?>">
                                        <?php echo $performance; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No performance data available yet.</p>
            <?php endif; ?>
        </div>
        
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                // Subject Performance Chart
                const subjectCtx = document.getElementById('subjectChart').getContext('2d');
                const subjectLabels = <?php echo json_encode(array_map(function($item) { 
                    return $item['name']; 
                }, $subjectPerformance)); ?>;
                
                const studentData = <?php echo json_encode(array_map(function($item) { 
                    return $item['average']; 
                }, $subjectPerformance)); ?>;
                
                const classData = <?php echo json_encode(array_map(function($subject) use ($classAverages) {
                    foreach ($classAverages as $avg) {
                        if ($avg['subject_name'] == $subject['name']) {
                            return $avg['class_average'];
                        }
                    }
                    return 0;
                }, $subjectPerformance)); ?>;
                
                new Chart(subjectCtx, {
                    type: 'bar',
                    data: {
                        labels: subjectLabels,
                        datasets: [
                            {
                                label: 'Your Average',
                                data: studentData,
                                backgroundColor: 'rgba(54, 162, 235, 0.7)',
                                borderColor: 'rgba(54, 162, 235, 1)',
                                borderWidth: 1
                            },
                            {
                                label: 'Class Average',
                                data: classData,
                                backgroundColor: 'rgba(255, 99, 132, 0.7)',
                                borderColor: 'rgba(255, 99, 132, 1)',
                                borderWidth: 1
                            }
                        ]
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
                                    text: 'Average Score (%)'
                                }
                            },
                            x: {
                                title: {
                                    display: true,
                                    text: 'Subjects'
                                }
                            }
                        }
                    }
                });
                
                // Term Performance Chart
                const termCtx = document.getElementById('termChart').getContext('2d');
                const termLabels = <?php echo json_encode(array_keys($termPerformance)); ?>;
                const termData = <?php echo json_encode(array_map(function($item) { 
                    return $item['average']; 
                }, $termPerformance)); ?>;
                
                new Chart(termCtx, {
                    type: 'line',
                    data: {
                        labels: termLabels.map(term => 'Term ' + term),
                        datasets: [{
                            label: 'Term Average',
                            data: termData,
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
                                    text: 'Average Score (%)'
                                }
                            },
                            x: {
                                title: {
                                    display: true,
                                    text: 'Term'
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