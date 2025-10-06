<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is staff
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'staff') {
    header('Location: index.php');
    exit();
}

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
} catch (PDOException $e) {
    error_log("Error fetching staff info: " . $e->getMessage());
    $staff = [];
}

// Check if staff is approved
if (!$staff || !$staff['is_approved']) {
    header('Location: staff.php');
    exit();
}

// Get assigned classes
try {
    $stmt = $pdo->prepare("
        SELECT c.*, COUNT(cs.student_id) as student_count
        FROM classes c 
        LEFT JOIN class_students cs ON c.id = cs.class_id
        WHERE c.teacher_id = ?
        GROUP BY c.id
        ORDER BY c.grade_level, c.name
    ");
    $stmt->execute([$staff['id']]);
    $classes = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching classes: " . $e->getMessage());
    $classes = [];
}

// Initialize variables
$selectedClass = null;
$selectedSubject = null;
$reportData = [];
$classSubjects = [];
$reportType = 'performance'; // Default report type

// Handle AJAX request for subjects
if (isset($_GET['action']) && $_GET['action'] === 'get_subjects' && isset($_GET['class_id'])) {
    $classId = $_GET['class_id'];
    
    // Verify the class belongs to the teacher
    try {
        $stmt = $pdo->prepare("SELECT id FROM classes WHERE id = ? AND teacher_id = ?");
        $stmt->execute([$classId, $staff['id']]);
        $class = $stmt->fetch();
        
        if ($class) {
            // Get subjects for this class
            $stmt = $pdo->prepare("
                SELECT DISTINCT sub.*
                FROM subjects sub
                JOIN class_subjects cs ON sub.id = cs.subject_id
                WHERE cs.class_id = ?
                ORDER BY sub.name
            ");
            $stmt->execute([$classId]);
            $subjects = $stmt->fetchAll();
            
            header('Content-Type: application/json');
            echo json_encode($subjects);
            exit();
        }
    } catch (PDOException $e) {
        error_log("Error fetching subjects: " . $e->getMessage());
        header('Content-Type: application/json');
        echo json_encode([]);
        exit();
    }
}

// Process report filters
if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['class_id'])) {
    $classId = isset($_POST['class_id']) ? $_POST['class_id'] : (isset($_GET['class_id']) ? $_GET['class_id'] : null);
    $subjectId = isset($_POST['subject_id']) ? $_POST['subject_id'] : null;
    $reportType = isset($_POST['report_type']) ? $_POST['report_type'] : 'performance';
    
    if ($classId) {
        // Get class details
        try {
            $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ? AND teacher_id = ?");
            $stmt->execute([$classId, $staff['id']]);
            $selectedClass = $stmt->fetch();
        } catch (PDOException $e) {
            error_log("Error fetching class details: " . $e->getMessage());
        }
        
        if ($selectedClass) {
            // Get subjects for this class
            try {
                $stmt = $pdo->prepare("
                    SELECT DISTINCT sub.*
                    FROM subjects sub
                    JOIN class_subjects cs ON sub.id = cs.subject_id
                    WHERE cs.class_id = ?
                    ORDER BY sub.name
                ");
                $stmt->execute([$classId]);
                $classSubjects = $stmt->fetchAll();
            } catch (PDOException $e) {
                error_log("Error fetching class subjects: " . $e->getMessage());
            }
            
            // Get report data based on report type
            try {
                if ($reportType === 'performance' && $subjectId) {
                    $selectedSubject = $subjectId;
                    
                    // Get performance report for selected subject
                    $stmt = $pdo->prepare("
                        SELECT s.id, s.matricle_number, u.first_name, u.last_name, 
                               COALESCE(AVG(m.marks_obtained), 0) as avg_marks,
                               COUNT(m.id) as assessment_count
                        FROM students s
                        JOIN users u ON s.user_id = u.id
                        JOIN class_students cs ON s.id = cs.student_id
                        LEFT JOIN marks m ON s.id = m.student_id AND m.subject_id = ? AND m.class_id = ?
                        WHERE cs.class_id = ?
                        GROUP BY s.id
                        ORDER BY u.last_name, u.first_name
                    ");
                    $stmt->execute([$subjectId, $classId, $classId]);
                    $reportData = $stmt->fetchAll();
                } elseif ($reportType === 'attendance') {
                    // Get attendance summary
                    $stmt = $pdo->prepare("
                        SELECT s.id, s.matricle_number, u.first_name, u.last_name,
                               COUNT(a.id) as total_days,
                               SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as days_present,
                               ROUND((SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) / NULLIF(COUNT(a.id), 0)) * 100, 2) as attendance_rate
                        FROM students s
                        JOIN users u ON s.user_id = u.id
                        JOIN class_students cs ON s.id = cs.student_id
                        LEFT JOIN attendance a ON s.id = a.student_id AND a.class_id = ?
                        WHERE cs.class_id = ?
                        GROUP BY s.id
                        ORDER BY u.last_name, u.first_name
                    ");
                    $stmt->execute([$classId, $classId]);
                    $reportData = $stmt->fetchAll();
                } elseif ($reportType === 'overall') {
                    // Get overall performance across all subjects
                    $stmt = $pdo->prepare("
                        SELECT s.id, s.matricle_number, u.first_name, u.last_name,
                               COALESCE(AVG(m.marks_obtained), 0) as avg_marks,
                               COUNT(DISTINCT m.subject_id) as subjects_count
                        FROM students s
                        JOIN users u ON s.user_id = u.id
                        JOIN class_students cs ON s.id = cs.student_id
                        LEFT JOIN marks m ON s.id = m.student_id AND m.class_id = ?
                        WHERE cs.class_id = ?
                        GROUP BY s.id
                        ORDER BY avg_marks DESC
                    ");
                    $stmt->execute([$classId, $classId]);
                    $reportData = $stmt->fetchAll();
                }
            } catch (PDOException $e) {
                error_log("Error generating report: " . $e->getMessage());
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Staff Dashboard</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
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
            <li><a href="staff.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="marks.php"><i class="fas fa-edit"></i> Enter Marks</a></li>
            <li><a href="my-classes.php"><i class="fas fa-user-graduate"></i> My Classes</a></li>
            <li><a href="attendance.php"><i class="fas fa-clipboard-check"></i> Attendance</a></li>
            <li class="active"><i class="fas fa-chart-bar"></i> Reports</li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Performance Reports</h1>
        
        <div class="card">
            <h2>Generate Report</h2>
            <form method="POST" action="reports.php" id="report-form">
                <div class="form-row">
                    <div class="form-group">
                        <label for="class_id">Class:</label>
                        <select name="class_id" id="class_id" required onchange="loadSubjects(this.value)">
                            <option value="">-- Select a Class --</option>
                            <?php foreach ($classes as $class): ?>
                                <option value="<?php echo $class['id']; ?>" 
                                    <?php if ($selectedClass && $selectedClass['id'] == $class['id']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($class['name'] . ' - Grade ' . $class['grade_level'] . ' ' . $class['section']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="report_type">Report Type:</label>
                        <select name="report_type" id="report_type" onchange="toggleSubjectField()">
                            <option value="performance" <?php if ($reportType === 'performance') echo 'selected'; ?>>Subject Performance</option>
                            <option value="attendance" <?php if ($reportType === 'attendance') echo 'selected'; ?>>Attendance Summary</option>
                            <option value="overall" <?php if ($reportType === 'overall') echo 'selected'; ?>>Overall Performance</option>
                        </select>
                    </div>
                    
                    <div class="form-group" id="subject-field" style="<?php if ($reportType !== 'performance') echo 'display: none;'; ?>">
                        <label for="subject_id">Subject:</label>
                        <select name="subject_id" id="subject_id" <?php if ($reportType === 'performance') echo 'required'; ?>>
                            <option value="">-- Select a Subject --</option>
                            <?php foreach ($classSubjects as $subject): ?>
                                <option value="<?php echo $subject['id']; ?>" 
                                    <?php if (isset($selectedSubject) && $selectedSubject == $subject['id']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($subject['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">Generate Report</button>
            </form>
        </div>
        
        <?php if ($selectedClass && !empty($reportData)): ?>
            <div class="card">
                <h2>
                    Report: 
                    <?php 
                    if ($reportType === 'performance') {
                        $subjectName = '';
                        foreach ($classSubjects as $subject) {
                            if ($subject['id'] == $selectedSubject) {
                                $subjectName = $subject['name'];
                                break;
                            }
                        }
                        echo "Subject Performance - " . htmlspecialchars($subjectName);
                    } elseif ($reportType === 'attendance') {
                        echo "Attendance Summary";
                    } elseif ($reportType === 'overall') {
                        echo "Overall Performance";
                    }
                    ?>
                </h2>
                <p>Class: <?php echo htmlspecialchars($selectedClass['name'] . ' - Grade ' . $selectedClass['grade_level'] . ' ' . $selectedClass['section']); ?></p>
                
                <div class="report-actions">
                    <button onclick="window.print()" class="btn btn-secondary"><i class="fas fa-print"></i> Print Report</button>
                    <button onclick="exportToCSV()" class="btn btn-secondary"><i class="fas fa-download"></i> Export to CSV</button>
                </div>
                
                <div class="chart-container" style="position: relative; height:300px; margin-bottom: 20px;">
                    <canvas id="reportChart"></canvas>
                </div>
                
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Student ID</th>
                            <th>Name</th>
                            <?php if ($reportType === 'performance'): ?>
                                <th>Average Marks</th>
                                <th>Assessments Count</th>
                            <?php elseif ($reportType === 'attendance'): ?>
                                <th>Days Present</th>
                                <th>Total Days</th>
                                <th>Attendance Rate</th>
                            <?php elseif ($reportType === 'overall'): ?>
                                <th>Average Marks</th>
                                <th>Subjects Count</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reportData as $data): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($data['matricle_number']); ?></td>
                                <td><?php echo htmlspecialchars($data['first_name'] . ' ' . $data['last_name']); ?></td>
                                <?php if ($reportType === 'performance'): ?>
                                    <td><?php echo round($data['avg_marks'], 2); ?></td>
                                    <td><?php echo $data['assessment_count']; ?></td>
                                <?php elseif ($reportType === 'attendance'): ?>
                                    <td><?php echo $data['days_present']; ?></td>
                                    <td><?php echo $data['total_days']; ?></td>
                                    <td><?php echo $data['attendance_rate'] ?? '0.00'; ?>%</td>
                                <?php elseif ($reportType === 'overall'): ?>
                                    <td><?php echo round($data['avg_marks'], 2); ?></td>
                                    <td><?php echo $data['subjects_count']; ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <script>
                // Initialize chart based on report type
                document.addEventListener('DOMContentLoaded', function() {
                    const ctx = document.getElementById('reportChart').getContext('2d');
                    const reportType = '<?php echo $reportType; ?>';
                    
                    <?php if ($reportType === 'performance'): ?>
                        const labels = <?php echo json_encode(array_map(function($item) { 
                            return $item['first_name'] . ' ' . $item['last_name']; 
                        }, $reportData)); ?>;
                        const data = <?php echo json_encode(array_map(function($item) { 
                            return round($item['avg_marks'], 2); 
                        }, $reportData)); ?>;
                        
                        new Chart(ctx, {
                            type: 'bar',
                            data: {
                                labels: labels,
                                datasets: [{
                                    label: 'Average Marks',
                                    data: data,
                                    backgroundColor: 'rgba(54, 162, 235, 0.5)',
                                    borderColor: 'rgba(54, 162, 235, 1)',
                                    borderWidth: 1
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                scales: {
                                    y: {
                                        beginAtZero: true,
                                        title: {
                                            display: true,
                                            text: 'Average Marks'
                                        }
                                    },
                                    x: {
                                        title: {
                                            display: true,
                                            text: 'Students'
                                        }
                                    }
                                }
                            }
                        });
                 <?php elseif ($reportType === 'attendance'): ?>
    const labels = <?php echo json_encode(array_map(function($item) { 
        return $item['first_name'] . ' ' . $item['last_name']; 
    }, $reportData)); ?>;
    const data = <?php echo json_encode(array_map(function($item) { 
        return floatval($item['attendance_rate'] ?? 0); 
    }, $reportData)); ?>;
                        
                        new Chart(ctx, {
                            type: 'line',
                            data: {
                                labels: labels,
                                datasets: [{
                                    label: 'Attendance Rate (%)',
                                    data: data,
                                    fill: false,
                                    borderColor: 'rgba(75, 192, 192, 1)',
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
                                            text: 'Students'
                                        }
                                    }
                                }
                            }
                        });
                    <?php elseif ($reportType === 'overall'): ?>
                        const labels = <?php echo json_encode(array_map(function($item) { 
                            return $item['first_name'] . ' ' . $item['last_name']; 
                        }, $reportData)); ?>;
                        const data = <?php echo json_encode(array_map(function($item) { 
                            return round($item['avg_marks'], 2); 
                        }, $reportData)); ?>;
                        
                        new Chart(ctx, {
                            type: 'bar',
                            data: {
                                labels: labels,
                                datasets: [{
                                    label: 'Overall Average Marks',
                                    data: data,
                                    backgroundColor: 'rgba(153, 102, 255, 0.5)',
                                    borderColor: 'rgba(153, 102, 255, 1)',
                                    borderWidth: 1
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                scales: {
                                    y: {
                                        beginAtZero: true,
                                        title: {
                                            display: true,
                                            text: 'Average Marks'
                                        }
                                    },
                                    x: {
                                        title: {
                                            display: true,
                                            text: 'Students'
                                        }
                                    }
                                }
                            }
                        });
                    <?php endif; ?>
                });
            </script>
        <?php elseif ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
            <div class="card">
                <h2>No Data Available</h2>
                <p>There is no data available for the selected report criteria.</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function loadSubjects(classId) {
            if (!classId) {
                $('#subject_id').html('<option value="">-- Select a Subject --</option>');
                return;
            }
            
            $.ajax({
                url: 'reports.php?action=get_subjects&class_id=' + classId,
                type: 'GET',
                dataType: 'json',
                success: function(subjects) {
                    const subjectSelect = $('#subject_id');
                    subjectSelect.html('<option value="">-- Select a Subject --</option>');
                    
                    if (subjects.length > 0) {
                        subjects.forEach(function(subject) {
                            subjectSelect.append(new Option(subject.name, subject.id));
                        });
                    } else {
                        subjectSelect.append(new Option('No subjects available', ''));
                    }
                },
                error: function() {
                    alert('Error loading subjects. Please try again.');
                }
            });
        }
        
        function toggleSubjectField() {
            const reportType = document.getElementById('report_type').value;
            const subjectField = document.getElementById('subject-field');
            const subjectSelect = document.getElementById('subject_id');
            
            if (reportType === 'performance') {
                subjectField.style.display = 'block';
                subjectSelect.setAttribute('required', 'required');
            } else {
                subjectField.style.display = 'none';
                subjectSelect.removeAttribute('required');
            }
        }
        
        function exportToCSV() {
            const table = document.querySelector('.data-table');
            if (!table) {
                alert('No data available to export.');
                return;
            }
            
            const rows = table.querySelectorAll('tr');
            let csvContent = "data:text/csv;charset=utf-8,";
            
            rows.forEach(function(row) {
                const rowData = [];
                const cols = row.querySelectorAll('th, td');
                
                cols.forEach(function(col) {
                    rowData.push('"' + col.textContent.replace(/"/g, '""') + '"');
                });
                
                csvContent += rowData.join(",") + "\r\n";
            });
            
            const encodedUri = encodeURI(csvContent);
            const link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", "report_<?php echo $reportType; ?>_<?php echo date('Y-m-d'); ?>.csv");
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
        
        // Load subjects when page loads if a class is already selected
        $(document).ready(function() {
            const selectedClassId = $('#class_id').val();
            if (selectedClassId) {
                loadSubjects(selectedClassId);
            }
            
            // Initialize subject field visibility
            toggleSubjectField();
        });
    </script>
</body>
</html>