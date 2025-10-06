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

// Check if user is logged in and is staff
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'staff') {
    header('Location: index.php');
    exit();
}

// Get staff ID
try {
    $stmt = $pdo->prepare("SELECT id FROM staff WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $staff = $stmt->fetch();
    
    if (!$staff) {
        header('Location: index.php');
        exit();
    }
    
    $staffId = $staff['id'];
} catch (PDOException $e) {
    header('Location: index.php');
    exit();
}

// Initialize messages
$success = '';
$error = '';

// Handle subject assignment
if (isset($_POST['assign_subject'])) {
    $subjectId = filter_var($_POST['subject_id'], FILTER_VALIDATE_INT);
    $classId = filter_var($_POST['class_id'], FILTER_VALIDATE_INT);
    
    if ($subjectId && $classId) {
        try {
            // Check if this subject is already assigned to this class
            $stmt = $pdo->prepare("SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ? AND class_id = ?");
            $stmt->execute([$staffId, $subjectId, $classId]);
            $existingAssignment = $stmt->fetch();
            
            if ($existingAssignment) {
                $error = "This subject is already assigned to this class.";
            } else {
                // Assign subject to teacher
                $stmt = $pdo->prepare("INSERT INTO teacher_subjects (teacher_id, subject_id, class_id) VALUES (?, ?, ?)");
                if ($stmt->execute([$staffId, $subjectId, $classId])) {
                    $success = "Subject assigned successfully";
                } else {
                    $error = "Failed to assign subject";
                }
            }
        } catch (PDOException $e) {
            $error = "Error assigning subject: " . $e->getMessage();
        }
    } else {
        $error = "Please select both a subject and a class";
    }
}

// Handle subject removal
if (isset($_GET['remove_subject'])) {
    $assignmentId = filter_var($_GET['remove_subject'], FILTER_VALIDATE_INT);
    if ($assignmentId) {
        try {
            $stmt = $pdo->prepare("DELETE FROM teacher_subjects WHERE id = ? AND teacher_id = ?");
            if ($stmt->execute([$assignmentId, $staffId])) {
                $success = "Subject removed successfully";
                // Refresh page to update list
                header("Location: teacher-subjects.php?success=" . urlencode($success));
                exit();
            } else {
                $error = "Failed to remove subject";
            }
        } catch (PDOException $e) {
            $error = "Error removing subject: " . $e->getMessage();
        }
    } else {
        $error = "Invalid assignment ID";
    }
}

// Get all subjects assigned to this teacher
try {
    $stmt = $pdo->prepare("
        SELECT ts.id, s.subject_code, s.name as subject_name, c.name as class_name, c.grade_level, c.section 
        FROM teacher_subjects ts 
        JOIN subjects s ON ts.subject_id = s.id 
        JOIN classes c ON ts.class_id = c.id 
        WHERE ts.teacher_id = ? 
        ORDER BY c.grade_level, c.name, s.name
    ");
    $stmt->execute([$staffId]);
    $assignedSubjects = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching assigned subjects: " . $e->getMessage();
    $assignedSubjects = [];
}

// Get all available subjects
try {
    $subjects = $pdo->query("SELECT * FROM subjects ORDER BY name")->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching subjects: " . $e->getMessage();
    $subjects = [];
}

// Get all available classes
try {
    $classes = $pdo->query("SELECT * FROM classes ORDER BY grade_level, name")->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching classes: " . $e->getMessage();
    $classes = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Subjects - Teacher</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">MY SUBJECTS</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="teacher-dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li class="active"><a href="teacher-subjects.php"><i class="fas fa-book"></i> My Subjects</a></li>
            <li><a href="teacher-students.php"><i class="fas fa-user-graduate"></i> My Students</a></li>
            <li><a href="teacher-grades.php"><i class="fas fa-clipboard-list"></i> Grade Management</a></li>
            <li><a href="teacher-attendance.php"><i class="fas fa-calendar-check"></i> Attendance</a></li>
            <li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>My Subjects</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <h2>Assign New Subject</h2>
            
            <form method="POST" class="form-row">
                <div class="form-group">
                    <label for="subject_id">Subject <span class="required">*</span></label>
                    <select name="subject_id" id="subject_id" required>
                        <option value="">-- Select Subject --</option>
                        <?php foreach ($subjects as $subject): ?>
                            <option value="<?php echo $subject['id']; ?>">
                                <?php echo htmlspecialchars($subject['subject_code'] . ' - ' . $subject['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="class_id">Class <span class="required">*</span></label>
                    <select name="class_id" id="class_id" required>
                        <option value="">-- Select Class --</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>">
                                <?php echo htmlspecialchars($class['name'] . ' - Grade ' . $class['grade_level'] . ' ' . $class['section']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group" style="align-self: flex-end;">
                    <button type="submit" name="assign_subject" class="btn btn-primary">Assign Subject</button>
                </div>
            </form>
        </div>
        
        <div class="card">
            <h2>My Assigned Subjects</h2>
            
            <?php if (!empty($assignedSubjects)): ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Subject Code</th>
                            <th>Subject Name</th>
                            <th>Class</th>
                            <th>Grade Level</th>
                            <th>Section</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($assignedSubjects as $assignment): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($assignment['subject_code']); ?></td>
                                <td><?php echo htmlspecialchars($assignment['subject_name']); ?></td>
                                <td><?php echo htmlspecialchars($assignment['class_name']); ?></td>
                                <td><?php echo htmlspecialchars($assignment['grade_level']); ?></td>
                                <td><?php echo htmlspecialchars($assignment['section']); ?></td>
                                <td>
                                    <a href="teacher-subject-detail.php?id=<?php echo $assignment['id']; ?>" class="btn btn-secondary">View Details</a>
                                    <a href="teacher-subjects.php?remove_subject=<?php echo $assignment['id']; ?>" class="btn btn-danger" onclick="return confirm('Are you sure you want to remove this subject assignment?')">Remove</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>You haven't been assigned any subjects yet.</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>