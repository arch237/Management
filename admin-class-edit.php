<?php
session_start();
require_once 'config/database.php';
require_once 'config/jwt_helper.php';

// Check if user is logged in via session or JWT token
if (!isset($_SESSION['user_id'])) {
    // Check for JWT token in cookie
    if (isset($_COOKIE['auth_token'])) {
        $payload = JWT_Helper::validateToken($_COOKIE['auth_token']);
        if ($payload) {
            // Token is valid, set session variables
            $_SESSION['user_id'] = $payload['user_id'];
            $_SESSION['username'] = $payload['username'];
            $_SESSION['role'] = $payload['role'];
            $_SESSION['first_name'] = $payload['first_name'];
            $_SESSION['last_name'] = $payload['last_name'];
            
            // Refresh user data from database
            try {
                $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch();
                
                if ($user) {
                    $_SESSION['profile_image'] = $user['profile_image'];
                }
            } catch (PDOException $e) {
                // Log error but continue
                error_log("Error refreshing user data: " . $e->getMessage());
            }
        } else {
            // Invalid token, redirect to login
            header('Location: index.php');
            exit();
        }
    } else {
        // No session or token, redirect to login
        header('Location: index.php');
        exit();
    }
}

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: index.php');
    exit();
}

// Initialize messages
$success = '';
$error = '';

// Check if class ID is provided
if (!isset($_GET['id'])) {
    header('Location: admin-classes-subjects.php');
    exit();
}

$classId = filter_var($_GET['id'], FILTER_VALIDATE_INT);

if (!$classId) {
    header('Location: admin-classes-subjects.php');
    exit();
}

// Fetch class details
try {
    $stmt = $pdo->prepare("
        SELECT c.*, u.first_name, u.last_name 
        FROM classes c 
        LEFT JOIN staff s ON c.teacher_id = s.id 
        LEFT JOIN users u ON s.user_id = u.id 
        WHERE c.id = ?
    ");
    $stmt->execute([$classId]);
    $class = $stmt->fetch();
    
    if (!$class) {
        header('Location: admin-classes-subjects.php');
        exit();
    }
} catch (PDOException $e) {
    $error = "Error fetching class: " . $e->getMessage();
}

// Get all teachers for dropdown - FIXED: Use staff.id instead of users.id
try {
    $teachers = $pdo->query("
        SELECT s.id as staff_id, u.first_name, u.last_name, s.staff_id as staff_code, s.department
FROM users u
JOIN staff s ON u.id = s.user_id
        WHERE u.role = 'staff' AND u.is_approved = TRUE 
        ORDER BY u.first_name, u.last_name
    ")->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching teachers: " . $e->getMessage();
    $teachers = [];
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $className = filter_var($_POST['class_name'], FILTER_SANITIZE_STRING);
    $gradeLevel = filter_var($_POST['grade_level'], FILTER_VALIDATE_INT);
    $section = filter_var($_POST['section'], FILTER_SANITIZE_STRING);
    $room = filter_var($_POST['room'], FILTER_SANITIZE_STRING);
    $academicYear = filter_var($_POST['academic_year'], FILTER_SANITIZE_STRING);
    $teacherId = !empty($_POST['teacher_id']) ? filter_var($_POST['teacher_id'], FILTER_VALIDATE_INT) : null;
    
    // Validate inputs
    if (empty($className) || empty($gradeLevel) || empty($section)) {
        $error = "Please fill all required fields with valid values.";
    } else {
        try {
            // Check if class name already exists (excluding current class)
            $stmt = $pdo->prepare("SELECT id FROM classes WHERE name = ? AND grade_level = ? AND section = ? AND id != ?");
            $stmt->execute([$className, $gradeLevel, $section, $classId]);
            $existingClass = $stmt->fetch();
            
            if ($existingClass) {
                $error = "A class with this name, grade level, and section already exists.";
            } else {
                // Update class - FIXED: Use staff.id for teacher_id
                $stmt = $pdo->prepare("UPDATE classes SET name = ?, grade_level = ?, section = ?, room = ?, academic_year = ?, teacher_id = ? WHERE id = ?");
                if ($stmt->execute([$className, $gradeLevel, $section, $room, $academicYear, $teacherId, $classId])) {
                    $success = "Class updated successfully.";
                    // Refresh class data
                    $stmt = $pdo->prepare("
                        SELECT c.*, u.first_name, u.last_name 
                        FROM classes c 
                        LEFT JOIN staff s ON c.teacher_id = s.id 
                        LEFT JOIN users u ON s.user_id = u.id 
                        WHERE c.id = ?
                    ");
                    $stmt->execute([$classId]);
                    $class = $stmt->fetch();
                } else {
                    $error = "Failed to update class.";
                }
            }
        } catch (PDOException $e) {
            $error = "Error updating class: " . $e->getMessage();
        }
    }
}

// Get student count for this class
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM class_students WHERE class_id = ?");
    $stmt->execute([$classId]);
    $studentCount = $stmt->fetchColumn();
} catch (PDOException $e) {
    $studentCount = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Class - Admin</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">USER MANAGEMENT</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="admin-dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="admin-users.php"><i class="fas fa-users"></i> User Management</a></li>
            <li class="active"><a href="admin-classes-subjects.php"><i class="fas fa-book"></i> Classes & Subjects</a></li>
            <li><a href="staff0management.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
<li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
<?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'staff'): ?>
<li><a href="send-notification.php"><i class="fas fa-paper-plane"></i> Send Notification</a></li>
<?php endif; ?>
            <li><a href="key-constraint.html"><i class="fas fa-key"></i> Key Fix</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Edit Class</h1>
        
        <div class="breadcrumb">
            <a href="admin-dashboard.php">Dashboard</a> > 
            <a href="admin-classes-subjects.php">Classes & Subjects</a> > 
            Edit Class
        </div>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <form method="POST" class="form">
                <div class="form-group">
                    <label for="class_name">Class Name *</label>
                    <input type="text" id="class_name" name="class_name" 
                           value="<?php echo htmlspecialchars($class['name']); ?>" required>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="grade_level">Grade Level *</label>
                        <select id="grade_level" name="grade_level" required>
                            <option value="">-- Select Grade Level --</option>
                            <?php for ($i = 1; $i <= 12; $i++): ?>
                                <option value="<?php echo $i; ?>" <?php echo $class['grade_level'] == $i ? 'selected' : ''; ?>>
                                    Grade <?php echo $i; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="section">Section *</label>
                        <input type="text" id="section" name="section" 
                               value="<?php echo htmlspecialchars($class['section']); ?>" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="room">Room Number</label>
                        <input type="text" id="room" name="room" 
                               value="<?php echo htmlspecialchars($class['room'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="academic_year">Academic Year</label>
                        <input type="text" id="academic_year" name="academic_year" 
                               value="<?php echo htmlspecialchars($class['academic_year'] ?? ''); ?>" placeholder="e.g., 2023-2024">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="teacher_id">Class Teacher</label>
                    <select id="teacher_id" name="teacher_id">
                        <option value="">-- No Teacher Assigned --</option>
                        <?php foreach ($teachers as $teacher): ?>
                            <!-- FIXED: Use staff.id instead of users.id -->
                            <option value="<?php echo $teacher['staff_id']; ?>" 
                                <?php echo $class['teacher_id'] == $teacher['staff_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name'] . ' (' . $teacher['staff_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-buttons">
                    <button type="submit" class="btn btn-primary">Update Class</button>
                    <a href="admin-classes-subjects.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
        
        <div class="card">
            <h3>Class Statistics</h3>
            <?php
            try {
                // Get number of subjects assigned to this class
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM teacher_subjects WHERE class_id = ?");
                $stmt->execute([$classId]);
                $subjectCount = $stmt->fetchColumn();
            } catch (PDOException $e) {
                $subjectCount = 0;
            }
            ?>
            <p><strong>Students enrolled:</strong> <?php echo $studentCount; ?></p>
            <p><strong>Subjects taught:</strong> <?php echo $subjectCount; ?></p>
            
            <?php if ($studentCount > 0): ?>
                <div class="info-message">
                    <i class="fas fa-info-circle"></i>
                    This class currently has <?php echo $studentCount; ?> student(s) enrolled.
                </div>
            <?php endif; ?>
            
            <?php if ($class['teacher_id']): ?>
                <div class="info-message">
                    <i class="fas fa-info-circle"></i>
                    This class is currently assigned to 
                    <?php echo htmlspecialchars($class['first_name'] . ' ' . $class['last_name']); ?>.
                </div>
            <?php else: ?>
                <div class="warning-message">
                    <i class="fas fa-exclamation-triangle"></i>
                    This class does not have a teacher assigned yet.
                </div>
            <?php endif; ?>
        </div>
        
        <?php if ($studentCount > 0): ?>
        <div class="card">
            <h3>Enrolled Students</h3>
            <?php
            try {
                $stmt = $pdo->prepare("
                    SELECT u.id, u.first_name, u.last_name, u.email, s.student_id 
                    FROM users u 
                    JOIN students s ON u.id = s.user_id 
                    JOIN class_students cs ON s.id = cs.student_id 
                    WHERE cs.class_id = ? 
                    ORDER BY u.first_name, u.last_name
                ");
                $stmt->execute([$classId]);
                $students = $stmt->fetchAll();
            } catch (PDOException $e) {
                $students = [];
            }
            ?>
            
            <?php if (!empty($students)): ?>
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
                        <?php foreach ($students as $student): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($student['student_id']); ?></td>
                                <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                                <td><?php echo htmlspecialchars($student['email']); ?></td>
                                <td>
                                    <a href="student-profile.php?id=<?php echo $student['id']; ?>" class="btn btn-secondary">View Profile</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No students enrolled in this class.</p>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Add confirmation before leaving if form has changes
            const form = document.querySelector('form');
            let formChanged = false;
            
            const inputs = form.querySelectorAll('input, textarea, select');
            inputs.forEach(input => {
                input.addEventListener('change', () => {
                    formChanged = true;
                });
            });
            
            form.addEventListener('submit', () => {
                formChanged = false;
            });
            
            window.addEventListener('beforeunload', (e) => {
                if (formChanged) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });
        });
    </script>
</body>
</html>