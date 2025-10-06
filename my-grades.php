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
$allMarks = [];
$subjects = [];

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

// Get all marks with filtering options
$filterSubject = isset($_GET['subject']) ? $_GET['subject'] : '';
$filterTerm = isset($_GET['term']) ? $_GET['term'] : '';

try {
    $query = "
        SELECT m.*, s.name as subject_name, s.subject_code, 
               t.first_name as teacher_first_name, t.last_name as teacher_last_name,
               c.name as class_name, m.term
        FROM marks m
        JOIN subjects s ON m.subject_id = s.id
        JOIN staff st ON m.teacher_id = st.id
        JOIN users t ON st.user_id = t.id
        JOIN classes c ON m.class_id = c.id
        WHERE m.student_id = ?
    ";
    
    $params = [$student['id']];
    
    if (!empty($filterSubject)) {
        $query .= " AND m.subject_id = ?";
        $params[] = $filterSubject;
    }
    
    if (!empty($filterTerm)) {
        $query .= " AND m.term = ?";
        $params[] = $filterTerm;
    }
    
    $query .= " ORDER BY m.term DESC, s.name, m.created_at DESC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $allMarks = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching marks: " . $e->getMessage());
}

// Get all subjects for filter dropdown
try {
    $stmt = $pdo->prepare("
        SELECT DISTINCT s.id, s.name, s.subject_code
        FROM subjects s
        JOIN marks m ON s.id = m.subject_id
        WHERE m.student_id = ?
        ORDER BY s.name
    ");
    $stmt->execute([$student['id']]);
    $subjects = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching subjects: " . $e->getMessage());
}

// Calculate subject averages
$subjectAverages = [];
foreach ($allMarks as $mark) {
    $subjectId = $mark['subject_id'];
    $percentage = ($mark['marks_obtained'] / $mark['max_marks']) * 100;
    
    if (!isset($subjectAverages[$subjectId])) {
        $subjectAverages[$subjectId] = [
            'name' => $mark['subject_name'],
            'code' => $mark['subject_code'],
            'total_marks' => 0,
            'count' => 0,
            'average' => 0
        ];
    }
    
    $subjectAverages[$subjectId]['total_marks'] += $percentage;
    $subjectAverages[$subjectId]['count']++;
    $subjectAverages[$subjectId]['average'] = $subjectAverages[$subjectId]['total_marks'] / $subjectAverages[$subjectId]['count'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Grades - Student Dashboard</title>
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
            <li><a href="student.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li class="active"><i class="fas fa-file-alt"></i> My Grades</li>
            <li><a href="my-attendance.php"><i class="fas fa-calendar-alt"></i> Attendance</a></li>
            <li><a href="my-subjects.php"><i class="fas fa-book"></i> Subjects</a></li>
            <li><a href="my-performance.php"><i class="fas fa-chart-line"></i> Performance</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>My Grades</h1>
        
        <div class="card">
            <h2>Grade Summary</h2>
            
            <?php if (!empty($subjectAverages)): ?>
                <div class="dashboard-cards">
                    <?php foreach ($subjectAverages as $subject): ?>
                        <div class="dashboard-card">
                            <h3><?php echo htmlspecialchars($subject['name']); ?></h3>
                            <div class="value"><?php echo number_format($subject['average'], 1); ?>%</div>
                            <div>Average Grade</div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p>No grade data available yet.</p>
            <?php endif; ?>
        </div>
        
        <div class="card">
            <h2>Filter Grades</h2>
            <form method="GET" class="form-row">
                <div class="form-group">
                    <label for="subject">Subject:</label>
                    <select name="subject" id="subject">
                        <option value="">All Subjects</option>
                        <?php foreach ($subjects as $subject): ?>
                            <option value="<?php echo $subject['id']; ?>" <?php echo $filterSubject == $subject['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($subject['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="term">Term:</label>
                    <select name="term" id="term">
                        <option value="">All Terms</option>
                        <option value="1" <?php echo $filterTerm == '1' ? 'selected' : ''; ?>>Term 1</option>
                        <option value="2" <?php echo $filterTerm == '2' ? 'selected' : ''; ?>>Term 2</option>
                        <option value="3" <?php echo $filterTerm == '3' ? 'selected' : ''; ?>>Term 3</option>
                    </select>
                </div>
                
                <div class="form-group" style="align-self: flex-end;">
                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                    <a href="my-grades.php" class="btn btn-secondary">Clear Filters</a>
                </div>
            </form>
        </div>
        
        <div class="card">
            <h2>All Grades</h2>
            
            <?php if (!empty($allMarks)): ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Assessment</th>
                            <th>Marks</th>
                            <th>Percentage</th>
                            <th>Grade</th>
                            <th>Term</th>
                            <th>Date</th>
                            <th>Teacher</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allMarks as $mark): ?>
                            <?php
                            $percentage = ($mark['marks_obtained'] / $mark['max_marks']) * 100;
                            $grade = '';
                            if ($percentage >= 90) $grade = 'A+';
                            elseif ($percentage >= 80) $grade = 'A';
                            elseif ($percentage >= 70) $grade = 'B+';
                            elseif ($percentage >= 60) $grade = 'B';
                            elseif ($percentage >= 50) $grade = 'C';
                            else $grade = 'F';
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($mark['subject_name']); ?></td>
                                <td><?php echo htmlspecialchars($mark['assessment_type'] ?? 'Exam'); ?></td>
                                <td><?php echo $mark['marks_obtained'] . '/' . $mark['max_marks']; ?></td>
                                <td><?php echo number_format($percentage, 1); ?>%</td>
                                <td>
                                    <span class="grade-badge grade-<?php echo strtolower($grade); ?>">
                                        <?php echo $grade; ?>
                                    </span>
                                </td>
                                <td>Term <?php echo $mark['term']; ?></td>
                                <td><?php echo date('M j, Y', strtotime($mark['created_at'])); ?></td>
                                <td><?php echo htmlspecialchars($mark['teacher_first_name'] . ' ' . $mark['teacher_last_name']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No grades recorded yet.</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>