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
$terms = ['1st Term', '2nd Term', '3rd Term'];
$studentReports = [];
$class = [];

// Get available classes
try {
    $classes = $pdo->query("SELECT * FROM classes ORDER BY grade_level, section")->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching classes: " . $e->getMessage());
}

// Handle report generation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_reports'])) {
    $class_id = filter_var($_POST['class_id'], FILTER_VALIDATE_INT);
    $term = filter_var($_POST['term'], FILTER_SANITIZE_STRING);
    
    if (!$class_id || !$term) {
        $error = "Invalid input data";
    } else {
        // Get class information
        try {
            $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
            $stmt->execute([$class_id]);
            $class = $stmt->fetch();
        } catch (PDOException $e) {
            error_log("Error fetching class info: " . $e->getMessage());
        }
        
        // Get students in the selected class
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
            error_log("Error fetching students: " . $e->getMessage());
            $students = [];
        }
        
        // Get marks for each student and calculate averages
        $studentReports = [];
        $classAverages = [];
        
        foreach ($students as $student) {
            try {
                $stmt = $pdo->prepare("
                    SELECT m.*, sub.name as subject_name, t.first_name as teacher_first_name, t.last_name as teacher_last_name
                    FROM marks m
                    JOIN subjects sub ON m.subject_id = sub.id
                    JOIN staff st ON m.teacher_id = st.id
                    JOIN users t ON st.user_id = t.id
                    WHERE m.student_id = ? AND m.term = ? AND m.class_id = ?
                    ORDER BY sub.name
                ");
                $stmt->execute([$student['id'], $term, $class_id]);
                $marks = $stmt->fetchAll();
                
                // Calculate averages
                $totalMarks = 0;
                $totalMaxMarks = 0;
                $subjectCount = 0;
                
                foreach ($marks as $mark) {
                    $totalMarks += $mark['marks_obtained'];
                    $totalMaxMarks += $mark['max_marks'];
                    $subjectCount++;
                }
                
                $average = $subjectCount > 0 ? ($totalMarks / $totalMaxMarks) * 100 : 0;
                
                $studentReports[] = [
                    'student' => $student,
                    'marks' => $marks,
                    'average' => $average,
                    'total_subjects' => $subjectCount,
                    'total_marks' => $totalMarks
                ];
                
                // Store for ranking calculation
                $classAverages[] = $average;
                
            } catch (PDOException $e) {
                error_log("Error fetching marks for student {$student['id']}: " . $e->getMessage());
            }
        }
        
        // Calculate ranks based on average marks
        if (!empty($studentReports)) {
            // Sort students by average in descending order
            usort($studentReports, function($a, $b) {
                return $b['average'] <=> $a['average'];
            });
            
            // Assign ranks (handle ties)
            $rank = 1;
            $previousAverage = null;
            $sameRankCount = 1;
            
            foreach ($studentReports as $index => &$report) {
                if ($previousAverage !== null && $report['average'] == $previousAverage) {
                    // Same rank for tied averages
                    $report['rank'] = $rank - 1;
                    $sameRankCount++;
                } else {
                    $report['rank'] = $rank;
                    $rank += $sameRankCount;
                    $sameRankCount = 1;
                }
                $previousAverage = $report['average'];
            }
            
            // Calculate class average
            $classAverage = array_sum($classAverages) / count($classAverages);
        }
    }
}

// AUTO-GENERATE REPORT CARDS FOR CURRENT TERM (if no specific request)
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && empty($studentReports)) {
    // Get current term (you can modify this logic based on your term system)
    $currentTerm = '1st Term'; // Default to first term
    
    // Get all classes
    try {
        $allClasses = $pdo->query("SELECT * FROM classes ORDER BY grade_level, section")->fetchAll();
        
        foreach ($allClasses as $classItem) {
            // Get students in this class
            $stmt = $pdo->prepare("
                SELECT s.*, u.first_name, u.last_name 
                FROM students s 
                JOIN users u ON s.user_id = u.id 
                JOIN class_students cs ON s.id = cs.student_id 
                WHERE cs.class_id = ? AND cs.is_current = TRUE
                ORDER BY u.first_name, u.last_name
            ");
            $stmt->execute([$classItem['id']]);
            $students = $stmt->fetchAll();
            
            if (!empty($students)) {
                $classAverages = [];
                $classStudentReports = [];
                
                foreach ($students as $student) {
                    try {
                        $stmt = $pdo->prepare("
                            SELECT m.*, sub.name as subject_name, t.first_name as teacher_first_name, t.last_name as teacher_last_name
                            FROM marks m
                            JOIN subjects sub ON m.subject_id = sub.id
                            JOIN staff st ON m.teacher_id = st.id
                            JOIN users t ON st.user_id = t.id
                            WHERE m.student_id = ? AND m.term = ? AND m.class_id = ?
                            ORDER BY sub.name
                        ");
                        $stmt->execute([$student['id'], $currentTerm, $classItem['id']]);
                        $marks = $stmt->fetchAll();
                        
                        if (!empty($marks)) { // Only include students with marks
                            // Calculate averages
                            $totalMarks = 0;
                            $totalMaxMarks = 0;
                            $subjectCount = 0;
                            
                            foreach ($marks as $mark) {
                                $totalMarks += $mark['marks_obtained'];
                                $totalMaxMarks += $mark['max_marks'];
                                $subjectCount++;
                            }
                            
                            $average = $subjectCount > 0 ? ($totalMarks / $totalMaxMarks) * 100 : 0;
                            
                            $classStudentReports[] = [
                                'student' => $student,
                                'marks' => $marks,
                                'average' => $average,
                                'total_subjects' => $subjectCount,
                                'total_marks' => $totalMarks
                            ];
                            
                            $classAverages[] = $average;
                        }
                    } catch (PDOException $e) {
                        error_log("Error fetching marks for student {$student['id']}: " . $e->getMessage());
                    }
                }
                
                // Calculate ranks for this class
                if (!empty($classStudentReports)) {
                    usort($classStudentReports, function($a, $b) {
                        return $b['average'] <=> $a['average'];
                    });
                    
                    $rank = 1;
                    $previousAverage = null;
                    $sameRankCount = 1;
                    
                    foreach ($classStudentReports as $index => &$report) {
                        if ($previousAverage !== null && $report['average'] == $previousAverage) {
                            $report['rank'] = $rank - 1;
                            $sameRankCount++;
                        } else {
                            $report['rank'] = $rank;
                            $rank += $sameRankCount;
                            $sameRankCount = 1;
                        }
                        $previousAverage = $report['average'];
                    }
                    
                    // Store for display (you can modify this to show a specific class)
                    if (empty($studentReports)) {
                        $studentReports = $classStudentReports;
                        $class = $classItem;
                        $classAverage = array_sum($classAverages) / count($classAverages);
                    }
                }
            }
        }
    } catch (PDOException $e) {
        error_log("Error in auto-generation: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report Cards</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .report-card {
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 30px;
            margin-bottom: 30px;
            page-break-inside: avoid;
        }
        .report-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid var(--primary-blue);
            border-top: 2px solid var(--primary-blue);
            padding: 20px 0;
            margin-bottom: 20px;
        }
        .school-info {
            text-align: center;
            flex: 1;
        }
        .school-name {
            color: var(--primary-blue);
            font-size: 24px;
            font-weight: bold;
            margin: 0;
        }
        .school-motto {
            color: var(--primary-orange);
            font-style: italic;
        }
        .school-logo {
            width: 100px;
            height: 100px;
        }
        .student-info {
            display: flex;
            justify-content: space-between;
            margin-bottom: 20px;
        }
        .info-block {
            flex: 1;
        }
        .info-label {
            font-weight: bold;
            color: var(--primary-blue);
        }
        .grades-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        .grades-table th {
            background-color: var(--primary-blue);
            color: white;
            padding: 10px;
            text-align: left;
        }
        .grades-table td {
            padding: 10px;
            border-bottom: 1px solid #eee;
        }
        .grades-table tr:nth-child(even) {
            background-color: #f9f9f9;
        }
        .subject-grade {
            font-weight: bold;
            color: var(--primary-orange);
        }
        .summary-section {
            display: flex;
            justify-content: space-between;
            margin-top: 30px;
        }
        .summary-card {
            flex: 1;
            background-color: #f5f5f5;
            padding: 15px;
            border-radius: 5px;
            margin: 0 10px;
            text-align: center;
        }
        .summary-card:first-child {
            margin-left: 0;
        }
        .summary-card:last-child {
            margin-right: 0;
        }
        .summary-value {
            font-size: 24px;
            font-weight: bold;
            color: var(--primary-blue);
            margin: 10px 0;
        }
        .action-buttons {
            display: flex;
            justify-content: flex-end;
            margin-top: 20px;
        }
        .auto-generation-notice {
            background-color: #e7f3ff;
            border-left: 4px solid var(--primary-blue);
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 4px;
        }
        @media print {
            .no-print {
                display: none;
            }
            .report-card {
                box-shadow: none;
                border: 1px solid #ddd;
            }
        }
    </style>
</head>
<body>
    <div class="header" style="height: 12%;">
        <div class="logo">REPORT CARDS</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="admin-dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="staff.php"><i class="fas fa-users"></i> Staff Management</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li class="active"><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Report Card Generation</h1>
        
        <?php if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !empty($studentReports)): ?>
            <div class="auto-generation-notice">
                <i class="fas fa-info-circle"></i> 
                <strong>Auto-generated Report Cards:</strong> Displaying report cards for <?php echo htmlspecialchars($class['name'] ?? 'selected class'); ?> based on available marks.
            </div>
        <?php endif; ?>
        
        <div class="card no-print">
            <h2>Generate Report Cards</h2>
            <form method="POST">
                <div class="form-group">
                    <label for="class_id">Class</label>
                    <select id="class_id" name="class_id" class="form-control" required>
                        <option value="">Select Class</option>
                        <?php foreach ($classes as $classOption): ?>
                            <option value="<?php echo $classOption['id']; ?>" 
                                <?php if (isset($_POST['class_id']) && $_POST['class_id'] == $classOption['id']) echo 'selected'; ?>
                                <?php if (isset($class['id']) && $class['id'] == $classOption['id']) echo 'selected'; ?>>
                                <?php echo htmlspecialchars($classOption['name'] . ' - ' . $classOption['grade_level'] . $classOption['section']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="term">Term</label>
                    <select id="term" name="term" class="form-control" required>
                        <?php foreach ($terms as $termOption): ?>
                            <option value="<?php echo $termOption; ?>" 
                                <?php if (isset($_POST['term']) && $_POST['term'] == $termOption) echo 'selected'; ?>
                                <?php if (!isset($_POST['term']) && $termOption == '1st Term') echo 'selected'; ?>>
                                <?php echo $termOption; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <button type="submit" name="generate_reports" class="btn btn-primary">Generate Report Cards</button>
            </form>
        </div>
        
        <?php if (!empty($studentReports)): ?>
            <div class="no-print">
                <div class="card">
                    <h3>Class Summary - <?php echo htmlspecialchars($class['name'] ?? 'Selected Class'); ?></h3>
                    <p>Total Students with Marks: <?php echo count($studentReports); ?></p>
                    <p>Class Average: <?php echo isset($classAverage) ? number_format($classAverage, 1) . '%' : 'N/A'; ?></p>
                </div>
            </div>
            
            <?php foreach ($studentReports as $report): ?>
                <div class="report-card">
                    <div class="report-header">
                        <div class="school-info">
                            <h2 class="school-name">ARCHIMEDES SCHOOL</h2>
                            <div class="school-motto">"Excellence Through Knowledge"</div>
                        </div>
                        <div>
                            <img src="images/school-logo.png" alt="School Logo" class="school-logo">
                        </div>
                    </div>
                    
                    <div class="student-info">
                        <div class="info-block">
                            <div><span class="info-label">Name:</span> <?php echo htmlspecialchars($report['student']['first_name'] . ' ' . $report['student']['last_name']); ?></div>
                            <div><span class="info-label">Class:</span> <?php echo htmlspecialchars($class['name'] ?? 'N/A'); ?></div>
                        </div>
                        <div class="info-block">
                            <div><span class="info-label">Matricle No.:</span> <?php echo htmlspecialchars($report['student']['matricle_number']); ?></div>
                            <div><span class="info-label">Term:</span> <?php echo htmlspecialchars($_POST['term'] ?? $currentTerm); ?> 2023</div>
                        </div>
                        <div class="info-block">
                            <div><span class="info-label">Total Marks:</span> <?php echo $report['total_marks']; ?></div>
                            <div><span class="info-label">Rank:</span> <?php echo $report['rank'] ?? 'N/A'; ?>/<?php echo count($studentReports); ?></div>
                        </div>
                    </div>
                    
                    <table class="grades-table">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Teacher</th>
                                <th>Marks Obtained</th>
                                <th>Percentage</th>
                                <th>Grade</th>
                                <th>Comments</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($report['marks'] as $mark): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($mark['subject_name']); ?></td>
                                    <td><?php echo htmlspecialchars($mark['teacher_first_name'] . ' ' . $mark['teacher_last_name']); ?></td>
                                    <td><?php echo $mark['marks_obtained'] . '/' . $mark['max_marks']; ?></td>
                                    <td><?php echo number_format(($mark['marks_obtained'] / $mark['max_marks']) * 100, 1); ?>%</td>
                                    <td class="subject-grade">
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
                                    <td><?php echo !empty($mark['comments']) ? htmlspecialchars($mark['comments']) : 'No comments'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <div class="summary-section">
                        <div class="summary-card">
                            <div>Term Average</div>
                            <div class="summary-value"><?php echo number_format($report['average'], 1); ?>%</div>
                            <div>
                                <?php
                                if ($report['average'] >= 90) echo 'Grade: A+';
                                elseif ($report['average'] >= 80) echo 'Grade: A';
                                elseif ($report['average'] >= 70) echo 'Grade: B+';
                                elseif ($report['average'] >= 60) echo 'Grade: B';
                                elseif ($report['average'] >= 50) echo 'Grade: C';
                                else echo 'Grade: F';
                                ?>
                            </div>
                        </div>
                        <div class="summary-card">
                            <div>Class Rank</div>
                            <div class="summary-value"><?php echo $report['rank'] ?? 'N/A'; ?></div>
                            <div>Out of <?php echo count($studentReports); ?> students</div>
                        </div>
                        <div class="summary-card">
                            <div>Class Average</div>
                            <div class="summary-value"><?php echo isset($classAverage) ? number_format($classAverage, 1) : 'N/A'; ?>%</div>
                            <div>
                                <?php if (isset($classAverage)): ?>
                                    Difference: <?php echo number_format($report['average'] - $classAverage, 1); ?>%
                                <?php else: ?>
                                    N/A
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="action-buttons no-print">
                        <button class="btn btn-secondary" onclick="window.print()"><i class="fas fa-print"></i> Print Report</button>
                        <button class="btn btn-primary"><i class="fas fa-download"></i> Download PDF</button>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php elseif (isset($studentReports) && empty($studentReports)): ?>
            <div class="card">
                <h2>No Report Cards Generated</h2>
                <p>No students found in the selected class or no marks entered for the selected term.</p>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>