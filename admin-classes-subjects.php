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

// Handle class creation
if (isset($_POST['add_class'])) {
    $className = filter_var($_POST['class_name'], FILTER_SANITIZE_STRING);
    $gradeLevel = filter_var($_POST['grade_level'], FILTER_SANITIZE_STRING);
    $section = filter_var($_POST['section'], FILTER_SANITIZE_STRING);
    $room = filter_var($_POST['room'], FILTER_SANITIZE_STRING);
    $academicYear = filter_var($_POST['academic_year'], FILTER_SANITIZE_STRING);
    
    if ($className && $gradeLevel && $section) {
        try {
            // Check if class already exists
            $stmt = $pdo->prepare("SELECT id FROM classes WHERE name = ? AND grade_level = ? AND section = ?");
            $stmt->execute([$className, $gradeLevel, $section]);
            $existingClass = $stmt->fetch();
            
            if ($existingClass) {
                $error = "A class with the same name, grade level, and section already exists.";
            } else {
                $stmt = $pdo->prepare("INSERT INTO classes (name, grade_level, section, room, academic_year) VALUES (?, ?, ?, ?, ?)");
                if ($stmt->execute([$className, $gradeLevel, $section, $room, $academicYear])) {
                    $success = "Class created successfully";
                } else {
                    $error = "Failed to create class";
                }
            }
        } catch (PDOException $e) {
            $error = "Error creating class: " . $e->getMessage();
        }
    } else {
        $error = "Please fill in all required fields";
    }
}

// Handle subject creation
if (isset($_POST['add_subject'])) {
    $subjectCode = filter_var($_POST['subject_code'], FILTER_SANITIZE_STRING);
    $subjectName = filter_var($_POST['subject_name'], FILTER_SANITIZE_STRING);
    $description = filter_var($_POST['description'], FILTER_SANITIZE_STRING);
    
    if ($subjectCode && $subjectName) {
        try {
            // Check if subject already exists
            $stmt = $pdo->prepare("SELECT id FROM subjects WHERE subject_code = ? OR name = ?");
            $stmt->execute([$subjectCode, $subjectName]);
            $existingSubject = $stmt->fetch();
            
            if ($existingSubject) {
                $error = "A subject with the same code or name already exists.";
            } else {
                $stmt = $pdo->prepare("INSERT INTO subjects (subject_code, name, description) VALUES (?, ?, ?)");
                if ($stmt->execute([$subjectCode, $subjectName, $description])) {
                    $success = "Subject created successfully";
                } else {
                    $error = "Failed to create subject";
                }
            }
        } catch (PDOException $e) {
            $error = "Error creating subject: " . $e->getMessage();
        }
    } else {
        $error = "Please fill in all required fields";
    }
}

// Handle class deletion
if (isset($_GET['remove_class'])) {
    $classId = filter_var($_GET['remove_class'], FILTER_VALIDATE_INT);
    if ($classId) {
        try {
            // Check if class has students
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM class_students WHERE class_id = ?");
            $stmt->execute([$classId]);
            $studentCount = $stmt->fetchColumn();
            
            if ($studentCount > 0) {
                $error = "Cannot delete class with enrolled students. Please reassign students first.";
            } else {
                // Delete class
                $stmt = $pdo->prepare("DELETE FROM classes WHERE id = ?");
                if ($stmt->execute([$classId])) {
                    $success = "Class deleted successfully";
                    // Refresh page to update list
                    header("Location: admin-classes-subjects.php?success=" . urlencode($success));
                    exit();
                } else {
                    $error = "Failed to delete class";
                }
            }
        } catch (PDOException $e) {
            $error = "Error deleting class: " . $e->getMessage();
        }
    } else {
        $error = "Invalid class ID";
    }
}

// Handle subject deletion
if (isset($_GET['remove_subject_item'])) {
    $subjectId = filter_var($_GET['remove_subject_item'], FILTER_VALIDATE_INT);
    if ($subjectId) {
        try {
            // Check if subject is assigned to any teacher
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM teacher_subjects WHERE subject_id = ?");
            $stmt->execute([$subjectId]);
            $assignmentCount = $stmt->fetchColumn();
            
            if ($assignmentCount > 0) {
                $error = "Cannot delete subject that is assigned to teachers. Please remove assignments first.";
            } else {
                // Delete subject
                $stmt = $pdo->prepare("DELETE FROM subjects WHERE id = ?");
                if ($stmt->execute([$subjectId])) {
                    $success = "Subject deleted successfully";
                    // Refresh page to update list
                    header("Location: admin-classes-subjects.php?success=" . urlencode($success));
                    exit();
                } else {
                    $error = "Failed to delete subject";
                }
            }
        } catch (PDOException $e) {
            $error = "Error deleting subject: " . $e->getMessage();
        }
    } else {
        $error = "Invalid subject ID";
    }
}

// Get all classes
try {
    $classes = $pdo->query("
        SELECT c.*, u.first_name, u.last_name 
        FROM classes c 
        LEFT JOIN staff s ON c.teacher_id = s.id 
        LEFT JOIN users u ON s.user_id = u.id 
        ORDER BY c.grade_level, c.name
    ")->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching classes: " . $e->getMessage();
    $classes = [];
}

// Get all subjects
try {
    $subjects = $pdo->query("SELECT * FROM subjects ORDER BY name")->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching subjects: " . $e->getMessage();
    $subjects = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Classes & Subjects Management - Admin</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">CLASSES & SUBJECTS MANAGEMENT</div>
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
            <li><a href="staff-management.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Classes & Subjects Management</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <h2>Add New Class</h2>
            
            <form method="POST" class="form-row">
                <div class="form-group">
                    <label for="class_name">Class Name <span class="required">*</span></label>
                    <input type="text" name="class_name" id="class_name" required>
                </div>
                
                <div class="form-group">
                    <label for="grade_level">Grade Level <span class="required">*</span></label>
                    <select name="grade_level" id="grade_level" required>
                        <option value="">-- Select Grade Level --</option>
                        <option value="1">Grade 1</option>
                        <option value="2">Grade 2</option>
                        <option value="3">Grade 3</option>
                        <option value="4">Grade 4</option>
                        <option value="5">Grade 5</option>
                        <option value="6">Grade 6</option>
                        <option value="7">Grade 7</option>
                        <option value="8">Grade 8</option>
                        <option value="9">Grade 9</option>
                        <option value="10">Grade 10</option>
                        <option value="11">Grade 11</option>
                        <option value="12">Grade 12</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="section">Section <span class="required">*</span></label>
                    <input type="text" name="section" id="section" required>
                </div>
                
                <div class="form-group">
                    <label for="room">Room Number</label>
                    <input type="text" name="room" id="room">
                </div>
                
                <div class="form-group">
                    <label for="academic_year">Academic Year</label>
                    <input type="text" name="academic_year" id="academic_year" placeholder="e.g., 2023-2024">
                </div>
                
                <div class="form-group" style="align-self: flex-end;">
                    <button type="submit" name="add_class" class="btn btn-primary">Add Class</button>
                </div>
            </form>
        </div>
        
        <div class="card">
            <h2>Add New Subject</h2>
            
            <form method="POST" class="form-row">
                <div class="form-group">
                    <label for="subject_code">Subject Code <span class="required">*</span></label>
                    <input type="text" name="subject_code" id="subject_code" required>
                </div>
                
                <div class="form-group">
                    <label for="subject_name">Subject Name <span class="required">*</span></label>
                    <input type="text" name="subject_name" id="subject_name" required>
                </div>
                
                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea name="description" id="description" rows="3"></textarea>
                </div>
                
                <div class="form-group" style="align-self: flex-end;">
                    <button type="submit" name="add_subject" class="btn btn-primary">Add Subject</button>
                </div>
            </form>
        </div>
        
        <div class="card">
            <h2>All Classes</h2>
            
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Class Name</th>
                        <th>Grade Level</th>
                        <th>Section</th>
                        <th>Room</th>
                        <th>Academic Year</th>
                        <th>Assigned Teacher</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($classes as $class): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($class['name']); ?></td>
                            <td><?php echo htmlspecialchars($class['grade_level']); ?></td>
                            <td><?php echo htmlspecialchars($class['section']); ?></td>
                            <td><?php echo htmlspecialchars($class['room'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($class['academic_year'] ?? 'N/A'); ?></td>
                            <td>
                                <?php if ($class['teacher_id']): ?>
                                    <?php echo htmlspecialchars($class['first_name'] . ' ' . $class['last_name']); ?>
                                <?php else: ?>
                                    <span class="status-badge">Not Assigned</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="admin-class-edit.php?id=<?php echo $class['id']; ?>" class="btn btn-secondary">Edit</a>
                                <a href="admin-classes-subjects.php?remove_class=<?php echo $class['id']; ?>" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete this class? This action cannot be undone.')">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    
                    <?php if (empty($classes)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center;">No classes found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <div class="card">
            <h2>All Subjects</h2>
            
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
                    <?php foreach ($subjects as $subject): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($subject['subject_code']); ?></td>
                            <td><?php echo htmlspecialchars($subject['name']); ?></td>
                            <td><?php echo htmlspecialchars($subject['description'] ?? 'No description'); ?></td>
                            <td>
                                <a href="admin-subject-edit.php?id=<?php echo $subject['id']; ?>" class="btn btn-secondary">Edit</a>
                                <a href="admin-classes-subjects.php?remove_subject_item=<?php echo $subject['id']; ?>" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete this subject? This action cannot be undone.')">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    
                    <?php if (empty($subjects)): ?>
                        <tr>
                            <td colspan="4" style="text-align: center;">No subjects found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>