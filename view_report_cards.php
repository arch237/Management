<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is either parent or student
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'parent' && $_SESSION['role'] !== 'student')) {
    header('Location: index.php');
    exit();
}

// Initialize variables
$terms = ['1st Term', '2nd Term', '3rd Term'];
$studentReports = [];
$selectedStudent = null;
$class = [];
$classAverage = 0;

// Get current term
$currentTerm = '1st Term'; // Default to first term

// For PARENT: Get their children
if ($_SESSION['role'] === 'parent') {
    try {
        $stmt = $pdo->prepare("
            SELECT s.id, s.user_id, s.matricle_number, u.first_name, u.last_name,
                   c.id as class_id, c.name as class_name, c.grade_level, c.section
            FROM students s 
            JOIN users u ON s.user_id = u.id 
            JOIN class_students cs ON s.id = cs.student_id 
            JOIN classes c ON cs.class_id = c.id 
            WHERE s.parent_id = ? AND cs.is_current = TRUE
            ORDER BY u.first_name, u.last_name
        ");
        $stmt->execute([$_SESSION['user_id']]);
        $children = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching children: " . $e->getMessage());
        $children = [];
    }

    // Get selected child or default to first child
    if (isset($_GET['child_id'])) {
        $childId = filter_var($_GET['child_id'], FILTER_VALIDATE_INT);
        if ($childId) {
            foreach ($children as $child) {
                if ($child['id'] == $childId) {
                    $selectedStudent = $child;
                    break;
                }
            }
        }
    } elseif (!empty($children)) {
        $selectedStudent = $children[0];
    }
}

// For STUDENT: Get their own information
if ($_SESSION['role'] === 'student') {
    try {
        $stmt = $pdo->prepare("
            SELECT s.id, s.user_id, s.matricle_number, u.first_name, u.last_name,
                   c.id as class_id, c.name as class_name, c.grade_level, c.section
            FROM students s 
            JOIN users u ON s.user_id = u.id 
            JOIN class_students cs ON s.id = cs.student_id 
            JOIN classes c ON cs.class_id = c.id 
            WHERE s.user_id = ? AND cs.is_current = TRUE
        ");
        $stmt->execute([$_SESSION['user_id']]);
        $selectedStudent = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching student info: " . $e->getMessage());
    }
}

// Handle term selection
$selectedTerm = isset($_GET['term']) ? filter_var($_GET['term'], FILTER_SANITIZE_STRING) : $currentTerm;
if (!in_array($selectedTerm, $terms)) {
    $selectedTerm = $currentTerm;
}

// Generate report card if a student is selected
if ($selectedStudent) {
    // Get class information
    try {
        $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
        $stmt->execute([$selectedStudent['class_id']]);
        $class = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching class info: " . $e->getMessage());
    }

    // Get marks for the selected student and term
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
        $stmt->execute([$selectedStudent['id'], $selectedTerm, $selectedStudent['class_id']]);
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

        $studentReports = [
            'student' => $selectedStudent,
            'marks' => $marks,
            'average' => $average,
            'total_subjects' => $subjectCount,
            'total_marks' => $totalMarks
        ];

        // Calculate class average and rank
        try {
            // Get all students in the same class
            $stmt = $pdo->prepare("
                SELECT s.id
                FROM students s 
                JOIN class_students cs ON s.id = cs.student_id 
                WHERE cs.class_id = ? AND cs.is_current = TRUE
            ");
            $stmt->execute([$selectedStudent['class_id']]);
            $classStudents = $stmt->fetchAll();

            $classAverages = [];
            foreach ($classStudents as $classStudent) {
                $stmt = $pdo->prepare("
                    SELECT m.marks_obtained, m.max_marks
                    FROM marks m
                    WHERE m.student_id = ? AND m.term = ? AND m.class_id = ?
                ");
                $stmt->execute([$classStudent['id'], $selectedTerm, $selectedStudent['class_id']]);
                $studentMarks = $stmt->fetchAll();

                $studentTotalMarks = 0;
                $studentTotalMaxMarks = 0;
                $studentSubjectCount = 0;

                foreach ($studentMarks as $mark) {
                    $studentTotalMarks += $mark['marks_obtained'];
                    $studentTotalMaxMarks += $mark['max_marks'];
                    $studentSubjectCount++;
                }

                if ($studentSubjectCount > 0) {
                    $studentAverage = ($studentTotalMarks / $studentTotalMaxMarks) * 100;
                    $classAverages[] = $studentAverage;
                }
            }

            // Calculate class average
            if (!empty($classAverages)) {
                $classAverage = array_sum($classAverages) / count($classAverages);
                
                // Calculate rank
                sort($classAverages);
                $rank = array_search($average, $classAverages) + 1;
                $studentReports['rank'] = $rank;
                $studentReports['total_students'] = count($classAverages);
            }

        } catch (PDOException $e) {
            error_log("Error calculating class average: " . $e->getMessage());
        }

    } catch (PDOException $e) {
        error_log("Error fetching marks: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Report Cards</title>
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
        .selection-form {
            background-color: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .form-row {
            display: flex;
            gap: 15px;
            align-items: flex-end;
        }
        .form-group {
            flex: 1;
        }
        .no-marks-message {
            text-align: center;
            padding: 40px;
            color: #666;
        }
        @media print {
            .no-print {
                display: none;
            }
            .report-card {
                box-shadow: none;
                border: 1px solid #ddd;
            }
            .selection-form {
                display: none;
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
            <?php if ($_SESSION['role'] === 'parent'): ?>
                <li><a href="parent.php"><i class="fas fa-home"></i> Dashboard</a></li>
                <li><a href="my-performance.php"><i class="fas fa-chart-line"></i> Performance</a></li>
                <li class="active"><a href="view_report_cards.php"><i class="fas fa-file-alt"></i> Report Cards</a></li>
                <li><a href="school-calendar.php"><i class="fas fa-calendar-alt"></i> School Calendar</a></li>
                <li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
                <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
            <?php else: ?>
                <li><a href="student.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="my-grades.php"><i class="fas fa-file-alt"></i> My Grades</a></li>
                <li class="active"><a href="view_report_cards.php"><i class="fas fa-file-alt"></i> Report Cards</a></li>
                <li><a href="my-attendance.php"><i class="fas fa-calendar-alt"></i> Attendance</a></li>
                <li><a href="my-performance.php"><i class="fas fa-chart-line"></i> Performance</a></li>
                <li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
                <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
            <?php endif; ?>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Report Cards</h1>
        
        <div class="selection-form no-print">
            <?php if ($_SESSION['role'] === 'parent' && !empty($children)): ?>
                <form method="GET" class="form-row">
                    <div class="form-group">
                        <label for="child_id">Select Child:</label>
                        <select name="child_id" id="child_id" class="form-control" onchange="this.form.submit()">
                            <?php foreach ($children as $child): ?>
                                <option value="<?php echo $child['id']; ?>" 
                                    <?php if ($selectedStudent && $selectedStudent['id'] == $child['id']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($child['first_name'] . ' ' . $child['last_name'] . ' - ' . $child['class_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="term">Select Term:</label>
                        <select name="term" id="term" class="form-control" onchange="this.form.submit()">
                            <?php foreach ($terms as $term): ?>
                                <option value="<?php echo $term; ?>" 
                                    <?php if ($selectedTerm == $term) echo 'selected'; ?>>
                                    <?php echo $term; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            <?php elseif ($_SESSION['role'] === 'student'): ?>
                <form method="GET" class="form-row">
                    <div class="form-group">
                        <label for="term">Select Term:</label>
                        <select name="term" id="term" class="form-control" onchange="this.form.submit()">
                            <?php foreach ($terms as $term): ?>
                                <option value="<?php echo $term; ?>" 
                                    <?php if ($selectedTerm == $term) echo 'selected'; ?>>
                                    <?php echo $term; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            <?php endif; ?>
        </div>

        <?php if (!$selectedStudent): ?>
            <div class="card">
                <h2>No Student Found</h2>
                <p>
                    <?php if ($_SESSION['role'] === 'parent'): ?>
                        You don't have any children registered in the system. Please contact the school administration.
                    <?php else: ?>
                        Your student record is not properly set up. Please contact the school administration.
                    <?php endif; ?>
                </p>
            </div>
        <?php elseif (empty($studentReports['marks'])): ?>
            <div class="card">
                <h2>No Report Card Available</h2>
                <p>No marks have been entered for <?php echo htmlspecialchars($selectedStudent['first_name']); ?> for the <?php echo $selectedTerm; ?> term.</p>
                <p>Report cards will be available once teachers have entered the marks.</p>
            </div>
        <?php else: ?>
            <div class="no-print">
                <div class="card">
                    <h3>Report Card Summary - <?php echo htmlspecialchars($selectedStudent['first_name'] . ' ' . $selectedStudent['last_name']); ?></h3>
                    <p><strong>Class:</strong> <?php echo htmlspecialchars($class['name'] ?? 'N/A'); ?></p>
                    <p><strong>Term:</strong> <?php echo $selectedTerm; ?> 2023</p>
                    <p><strong>Subjects:</strong> <?php echo $studentReports['total_subjects']; ?></p>
                    <p><strong>Overall Average:</strong> <?php echo number_format($studentReports['average'], 1); ?>%</p>
                </div>
            </div>
            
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
                        <div><span class="info-label">Name:</span> <?php echo htmlspecialchars($studentReports['student']['first_name'] . ' ' . $studentReports['student']['last_name']); ?></div>
                        <div><span class="info-label">Class:</span> <?php echo htmlspecialchars($class['name'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="info-block">
                        <div><span class="info-label">Matricle No.:</span> <?php echo htmlspecialchars($studentReports['student']['matricle_number']); ?></div>
                        <div><span class="info-label">Term:</span> <?php echo $selectedTerm; ?> 2023</div>
                    </div>
                    <div class="info-block">
                        <div><span class="info-label">Total Marks:</span> <?php echo $studentReports['total_marks']; ?></div>
                        <div><span class="info-label">Rank:</span> <?php echo $studentReports['rank'] ?? 'N/A'; ?>/<?php echo $studentReports['total_students'] ?? 'N/A'; ?></div>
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
                        <?php foreach ($studentReports['marks'] as $mark): ?>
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
                        <div class="summary-value"><?php echo number_format($studentReports['average'], 1); ?>%</div>
                        <div>
                            <?php
                            if ($studentReports['average'] >= 90) echo 'Grade: A+';
                            elseif ($studentReports['average'] >= 80) echo 'Grade: A';
                            elseif ($studentReports['average'] >= 70) echo 'Grade: B+';
                            elseif ($studentReports['average'] >= 60) echo 'Grade: B';
                            elseif ($studentReports['average'] >= 50) echo 'Grade: C';
                            else echo 'Grade: F';
                            ?>
                        </div>
                    </div>
                    <div class="summary-card">
                        <div>Class Rank</div>
                        <div class="summary-value"><?php echo $studentReports['rank'] ?? 'N/A'; ?></div>
                        <div>Out of <?php echo $studentReports['total_students'] ?? 'N/A'; ?> students</div>
                    </div>
                    <div class="summary-card">
                        <div>Class Average</div>
                        <div class="summary-value"><?php echo number_format($classAverage, 1); ?>%</div>
                        <div>
                            Difference: <?php echo number_format($studentReports['average'] - $classAverage, 1); ?>%
                        </div>
                    </div>
                </div>
                
                <div class="action-buttons no-print">
                    <button class="btn btn-secondary" onclick="window.print()"><i class="fas fa-print"></i> Print Report</button>
                    <button class="btn btn-primary" onclick="downloadPDF()"><i class="fas fa-download"></i> Download PDF</button>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function downloadPDF() {
            alert('PDF download functionality would be implemented here. This would typically generate a PDF version of the report card.');
            // In a real implementation, this would call a server-side script to generate a PDF
            // window.open('generate_pdf.php?student_id=<?php echo $selectedStudent['id']; ?>&term=<?php echo urlencode($selectedTerm); ?>', '_blank');
        }
    </script>
</body>
</html>