<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is staff
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'staff') {
    header('Location: index.php');
    exit();
}

// Get staff information
$stmt = $pdo->prepare("SELECT * FROM staff WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$staff = $stmt->fetch();

// Get assigned classes
$stmt = $pdo->prepare("SELECT * FROM classes WHERE teacher_id = ?");
$stmt->execute([$staff['id']]);
$classes = $stmt->fetchAll();

// Initialize variables
$success = '';
$error = '';
$students = [];
$subjects = [];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_marks'])) {
    $class_id = filter_var($_POST['class_id'], FILTER_VALIDATE_INT);
    $subject_id = filter_var($_POST['subject_id'], FILTER_VALIDATE_INT);
    $term = filter_var($_POST['term'], FILTER_SANITIZE_STRING);
    $exam_type = filter_var($_POST['exam_type'], FILTER_SANITIZE_STRING);
    $max_marks = filter_var($_POST['max_marks'], FILTER_VALIDATE_FLOAT);
    
    if (!$class_id || !$subject_id || !$term || !$exam_type || !$max_marks) {
        $error = "Invalid input data";
    } else {
        // Get students in the selected class
        $stmt = $pdo->prepare("
            SELECT s.id, u.first_name, u.last_name, s.matricle_number 
            FROM students s 
            JOIN users u ON s.user_id = u.id 
            JOIN class_students cs ON s.id = cs.student_id 
            WHERE cs.class_id = ?
        ");
        $stmt->execute([$class_id]);
        $students = $stmt->fetchAll();
        
        // Process marks for each student
        foreach ($students as $student) {
            $student_id = $student['id'];
            $marks_obtained = filter_var($_POST['marks'][$student_id], FILTER_VALIDATE_FLOAT);
            $comments = filter_var($_POST['comments'][$student_id], FILTER_SANITIZE_STRING);
            
            if ($marks_obtained !== false && $marks_obtained >= 0) {
                // Check if marks already exist for this student
                $stmt = $pdo->prepare("
                    SELECT id FROM marks 
                    WHERE student_id = ? AND subject_id = ? AND class_id = ? AND term = ? AND exam_type = ?
                ");
                $stmt->execute([$student_id, $subject_id, $class_id, $term, $exam_type]);
                $existingMark = $stmt->fetch();
                
                try {
                    if ($existingMark) {
                        // Update existing marks
                        $stmt = $pdo->prepare("
                            UPDATE marks 
                            SET marks_obtained = ?, max_marks = ?, comments = ?, updated_at = NOW() 
                            WHERE id = ?
                        ");
                        $stmt->execute([$marks_obtained, $max_marks, $comments, $existingMark['id']]);
                    } else {
                        // Insert new marks
                        $stmt = $pdo->prepare("
                            INSERT INTO marks (student_id, subject_id, class_id, teacher_id, term, exam_type, marks_obtained, max_marks, comments) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $student_id, $subject_id, $class_id, $staff['id'], $term, $exam_type, 
                            $marks_obtained, $max_marks, $comments
                        ]);
                    }
                } catch (PDOException $e) {
                    $error = "Error saving marks: " . $e->getMessage();
                    break;
                }
            }
        }
        
        if (empty($error)) {
            $success = "Marks submitted successfully!";
        }
    }
}

// Get subjects
try {
    $stmt = $pdo->query("SELECT * FROM subjects ORDER BY name");
    $subjects = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching subjects: " . $e->getMessage();
}

// Get students when class is selected
if (isset($_GET['class_id'])) {
    $class_id = filter_var($_GET['class_id'], FILTER_VALIDATE_INT);
    if ($class_id) {
        try {
            $stmt = $pdo->prepare("
                SELECT s.id, u.first_name, u.last_name, s.matricle_number 
                FROM students s 
                JOIN users u ON s.user_id = u.id 
                JOIN class_students cs ON s.id = cs.student_id 
                WHERE cs.class_id = ?
                ORDER BY u.first_name, u.last_name
            ");
            $stmt->execute([$class_id]);
            $students = $stmt->fetchAll();
        } catch (PDOException $e) {
            $error = "Error fetching students: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Marks Management</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header">
        <div class="logo">MARKS MANAGEMENT</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="staff.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="attendance.php"><i class="fas fa-calendar-check"></i> Attendance</a></li>
            <li class="active"><a href="marks.php"><i class="fas fa-graduation-cap"></i> Marks</a></li>
            <li><a href="timetable.php"><i class="fas fa-calendar-alt"></i> Timetable</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Marks Management</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <h2>Enter Marks</h2>
            
            <form method="GET" action="marks.php">
                <div class="form-row">
                    <div class="form-group">
                        <label for="class_id">Select Class:</label>
                        <select name="class_id" id="class_id" required onchange="this.form.submit()">
                            <option value="">-- Select Class --</option>
                            <?php foreach ($classes as $class): ?>
                                <option value="<?php echo $class['id']; ?>" <?php echo (isset($_GET['class_id']) && $_GET['class_id'] == $class['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($class['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </form>
            
            <?php if (isset($_GET['class_id']) && !empty($students)): ?>
                <form method="POST" action="marks.php">
                    <input type="hidden" name="class_id" value="<?php echo $_GET['class_id']; ?>">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="subject_id">Subject:</label>
                            <select name="subject_id" id="subject_id" required>
                                <option value="">-- Select Subject --</option>
                                <?php foreach ($subjects as $subject): ?>
                                    <option value="<?php echo $subject['id']; ?>"><?php echo htmlspecialchars($subject['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="term">Term:</label>
                            <select name="term" id="term" required>
                                <option value="">-- Select Term --</option>
                                <option value="1st Term 2023">1st Term 2023</option>
                                <option value="2nd Term 2023">2nd Term 2023</option>
                                <option value="3rd Term 2023">3rd Term 2023</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="exam_type">Exam Type:</label>
                            <select name="exam_type" id="exam_type" required>
                                <option value="">-- Select Exam Type --</option>
                                <option value="Quiz">Quiz</option>
                                <option value="Midterm">Midterm</option>
                                <option value="Final">Final</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="max_marks">Maximum Marks:</label>
                            <input type="number" name="max_marks" id="max_marks" step="0.01" min="0" required>
                        </div>
                    </div>
                    
                    <h3>Student Marks</h3>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Matricle Number</th>
                                <th>Student Name</th>
                                <th>Marks Obtained</th>
                                <th>Comments</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $student): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($student['matricle_number']); ?></td>
                                    <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                                    <td>
                                        <input type="number" name="marks[<?php echo $student['id']; ?>]" step="0.01" min="0" required>
                                    </td>
                                    <td>
                                        <input type="text" name="comments[<?php echo $student['id']; ?>]" maxlength="255">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <button type="submit" name="submit_marks" class="btn btn-primary">Submit Marks</button>
                </form>
            <?php elseif (isset($_GET['class_id'])): ?>
                <p>No students found in this class.</p>
            <?php else: ?>
                <p>Please select a class to view and enter marks.</p>
            <?php endif; ?>
        </div>
        
        <?php if (isset($_GET['class_id'])): ?>
            <div class="card">
                <h2>Recent Marks</h2>
                
                <?php
                try {
                    $stmt = $pdo->prepare("
                        SELECT m.*, s.name as subject_name, u.first_name, u.last_name, st.matricle_number
                        FROM marks m
                        JOIN subjects s ON m.subject_id = s.id
                        JOIN students st ON m.student_id = st.id
                        JOIN users u ON st.user_id = u.id
                        WHERE m.class_id = ?
                        ORDER BY m.created_at DESC
                        LIMIT 10
                    ");
                    $stmt->execute([$_GET['class_id']]);
                    $recentMarks = $stmt->fetchAll();
                } catch (PDOException $e) {
                    $error = "Error fetching recent marks: " . $e->getMessage();
                    $recentMarks = [];
                }
                ?>
                
                <?php if (!empty($recentMarks)): ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Subject</th>
                                <th>Term</th>
                                <th>Exam Type</th>
                                <th>Marks</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentMarks as $mark): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($mark['first_name'] . ' ' . $mark['last_name']); ?></td>
                                    <td><?php echo htmlspecialchars($mark['subject_name']); ?></td>
                                    <td><?php echo htmlspecialchars($mark['term']); ?></td>
                                    <td><?php echo htmlspecialchars($mark['exam_type']); ?></td>
                                    <td><?php echo $mark['marks_obtained'] . '/' . $mark['max_marks']; ?></td>
                                    <td><?php echo date('M j, Y', strtotime($mark['created_at'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p>No marks recorded for this class yet.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>