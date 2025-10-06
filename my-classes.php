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

// Get assigned classes with student counts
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

// Handle class selection
$selectedClass = null;
$classStudents = [];
$classSubjects = [];

if (isset($_GET['class_id']) && !empty($_GET['class_id'])) {
    $classId = $_GET['class_id'];
    
    // Get class details
    try {
        $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ? AND teacher_id = ?");
        $stmt->execute([$classId, $staff['id']]);
        $selectedClass = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching class details: " . $e->getMessage());
    }
    
    if ($selectedClass) {
        // Get students in this class
        try {
            $stmt = $pdo->prepare("
                SELECT s.*, u.first_name, u.last_name, u.email
                FROM students s
                JOIN users u ON s.user_id = u.id
                JOIN class_students cs ON s.id = cs.student_id
                WHERE cs.class_id = ?
                ORDER BY u.last_name, u.first_name
            ");
            $stmt->execute([$classId]);
            $classStudents = $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("Error fetching class students: " . $e->getMessage());
        }
        
        // Get subjects taught in this class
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
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Classes - Staff Dashboard</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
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
            <li class="active"><i class="fas fa-user-graduate"></i> My Classes</li>
            <li><a href="attendance.php"><i class="fas fa-clipboard-check"></i> Attendance</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>My Classes</h1>
        
        <div class="card">
            <h2>Select a Class</h2>
            <form method="GET" action="classes.php">
                <div class="form-group">
                    <label for="class_id">Choose Class:</label>
                    <select name="class_id" id="class_id" onchange="this.form.submit()">
                        <option value="">-- Select a Class --</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>" 
                                <?php if (isset($selectedClass) && $selectedClass['id'] == $class['id']) echo 'selected'; ?>>
                                <?php echo htmlspecialchars($class['name'] . ' - Grade ' . $class['grade_level'] . ' ' . $class['section']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
        
        <?php if ($selectedClass): ?>
            <div class="card">
                <h2>Class Details: <?php echo htmlspecialchars($selectedClass['name'] . ' - Grade ' . $selectedClass['grade_level'] . ' ' . $selectedClass['section']); ?></h2>
                
                <div class="class-info-grid">
                    <div class="info-item">
                        <h3>Class Information</h3>
                        <p><strong>Class Name:</strong> <?php echo htmlspecialchars($selectedClass['name']); ?></p>
                        <p><strong>Grade Level:</strong> <?php echo htmlspecialchars($selectedClass['grade_level']); ?></p>
                        <p><strong>Section:</strong> <?php echo htmlspecialchars($selectedClass['section']); ?></p>
                        <p><strong>Room:</strong> <?php echo htmlspecialchars($selectedClass['room'] ?? 'Not specified'); ?></p>
                        <p><strong>Academic Year:</strong> <?php echo htmlspecialchars($selectedClass['academic_year'] ?? 'Not specified'); ?></p>
                    </div>
                    
                    <div class="info-item">
                        <h3>Statistics</h3>
                        <p><strong>Number of Students:</strong> <?php echo $selectedClass['student_count']; ?></p>
                        <p><strong>Number of Subjects:</strong> <?php echo count($classSubjects); ?></p>
                    </div>
                </div>
            </div>
            
            <div class="card">
                <h2>Students in this Class</h2>
                <?php if (!empty($classStudents)): ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Student ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($classStudents as $student): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($student['matricle_number']); ?></td>
                                    <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                                    <td><?php echo htmlspecialchars($student['email']); ?></td>
                                    <td>
                                        <a href="student-progress.php?student_id=<?php echo $student['id']; ?>" class="btn btn-secondary">View Progress</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p>No students enrolled in this class yet.</p>
                <?php endif; ?>
            </div>
            
            <div class="card">
                <h2>Subjects Taught</h2>
                <?php if (!empty($classSubjects)): ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Subject Code</th>
                                <th>Subject Name</th>
                                <th>Description</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($classSubjects as $subject): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($subject['subject_code']); ?></td>
                                    <td><?php echo htmlspecialchars($subject['name']); ?></td>
                                    <td><?php echo htmlspecialchars($subject['description'] ?? 'No description'); ?></td>
                                    <td>
                                        <a href="marks.php?class_id=<?php echo $selectedClass['id']; ?>&subject_id=<?php echo $subject['id']; ?>" class="btn btn-primary">Enter Marks</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p>No subjects assigned to this class yet.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>