<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: index.php');
    exit();
}

// Initialize variables
$student = [];
$users = [];
$classes = [];
$error = '';
$success = '';

// Get student ID from query parameter
$student_id = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;
$user_id = isset($_GET['user_id']) ? filter_var($_GET['user_id'], FILTER_VALIDATE_INT) : null;

// Get all users for dropdown
try {
    $users = $pdo->query("SELECT id, first_name, last_name FROM users WHERE role = 'student' ORDER BY first_name, last_name")->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching users: " . $e->getMessage();
}

// Get all classes for dropdown
try {
    $classes = $pdo->query("SELECT id, name, grade_level, section FROM classes ORDER BY name")->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching classes: " . $e->getMessage();
}

// If editing existing student, get student data
if ($student_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT s.*, cs.class_id 
            FROM students s 
            LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.is_current = TRUE
            WHERE s.id = ?
        ");
        $stmt->execute([$student_id]);
        $student = $stmt->fetch();
        
        if (!$student) {
            header('Location: students.php');
            exit();
        }
        
        $user_id = $student['user_id'];
    } catch (PDOException $e) {
        $error = "Error fetching student information: " . $e->getMessage();
    }
}

// Get user information if user_id is set
$user = [];
if ($user_id) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
    } catch (PDOException $e) {
        $error = "Error fetching user information: " . $e->getMessage();
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = filter_var($_POST['user_id'], FILTER_VALIDATE_INT);
    $matricle_number = filter_var(trim($_POST['matricle_number']), FILTER_SANITIZE_STRING);
    $class_id = filter_var($_POST['class_id'], FILTER_VALIDATE_INT);
    $date_of_birth = $_POST['date_of_birth'];
    $parent_id = filter_var($_POST['parent_id'], FILTER_VALIDATE_INT) ?: null;
    
    if (!$user_id || !$matricle_number || !$class_id) {
        $error = "Please fill in all required fields";
    } else {
        try {
            $pdo->beginTransaction();
            
            if ($student_id) {
                // Update existing student
                $stmt = $pdo->prepare("
                    UPDATE students 
                    SET user_id = ?, matricle_number = ?, date_of_birth = ?, parent_id = ?
                    WHERE id = ?
                ");
                
                $stmt->execute([$user_id, $matricle_number, $date_of_birth, $parent_id, $student_id]);
                
                // Update class assignment
                $stmt = $pdo->prepare("
                    UPDATE class_students 
                    SET class_id = ?, is_current = TRUE 
                    WHERE student_id = ? AND is_current = TRUE
                ");
                $stmt->execute([$class_id, $student_id]);
                
                if ($stmt->rowCount() === 0) {
                    // Insert new class assignment if none exists
                    $stmt = $pdo->prepare("
                        INSERT INTO class_students (student_id, class_id, is_current)
                        VALUES (?, ?, TRUE)
                    ");
                    $stmt->execute([$student_id, $class_id]);
                }
                
                $success = "Student updated successfully";
            } else {
                // Check if student already exists for this user
                $stmt = $pdo->prepare("SELECT id FROM students WHERE user_id = ?");
                $stmt->execute([$user_id]);
                
                if ($stmt->rowCount() > 0) {
                    $error = "This user already has a student record";
                } else {
                    // Create new student
                    $stmt = $pdo->prepare("
                        INSERT INTO students (user_id, matricle_number, date_of_birth, parent_id)
                        VALUES (?, ?, ?, ?)
                    ");
                    
                    $stmt->execute([$user_id, $matricle_number, $date_of_birth, $parent_id]);
                    $student_id = $pdo->lastInsertId();
                    
                    // Add to class
                    $stmt = $pdo->prepare("
                        INSERT INTO class_students (student_id, class_id, is_current)
                        VALUES (?, ?, TRUE)
                    ");
                    $stmt->execute([$student_id, $class_id]);
                    
                    $success = "Student created successfully";
                }
            }
            
            $pdo->commit();
            
            // Refresh student data
            if ($student_id) {
                $stmt = $pdo->prepare("
                    SELECT s.*, cs.class_id 
                    FROM students s 
                    LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.is_current = TRUE
                    WHERE s.id = ?
                ");
                $stmt->execute([$student_id]);
                $student = $stmt->fetch();
                $user_id = $student['user_id'];
                
                $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $user = $stmt->fetch();
            }
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $student_id ? 'Edit' : 'Add'; ?> Student</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">STUDENT MANAGEMENT</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="admin.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="admin-users.php"><i class="fas fa-users"></i> User Management</a></li>
            <li><a href="staff.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
            <li class="active"><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1><?php echo $student_id ? 'Edit' : 'Add'; ?> Student</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <form method="POST">
                <div class="form-group">
                    <label for="user_id">User Account</label>
                    <select id="user_id" name="user_id" class="form-control" required <?php echo $student_id ? 'disabled' : ''; ?>>
                        <option value="">Select User</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?php echo $u['id']; ?>" 
                                <?php echo $user_id == $u['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($u['first_name'] . ' ' . $u['last_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($student_id): ?>
                        <input type="hidden" name="user_id" value="<?php echo $user_id; ?>">
                    <?php endif; ?>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="matricle_number">Matricle Number</label>
                        <input type="text" id="matricle_number" name="matricle_number" class="form-control" 
                               value="<?php echo $student ? htmlspecialchars($student['matricle_number']) : ''; ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="class_id">Class</label>
                        <select id="class_id" name="class_id" class="form-control" required>
                            <option value="">Select Class</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?php echo $c['id']; ?>" 
                                    <?php echo ($student && $student['class_id'] == $c['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['name'] . ' (' . $c['grade_level'] . $c['section'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="date_of_birth">Date of Birth</label>
                        <input type="date" id="date_of_birth" name="date_of_birth" class="form-control" 
                               value="<?php echo $student && $student['date_of_birth'] ? $student['date_of_birth'] : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="parent_id">Parent</label>
                        <?php
                        try {
                            $parents = $pdo->query("
                                SELECT u.id, u.first_name, u.last_name 
                                FROM users u 
                                WHERE u.role = 'parent' AND u.is_approved = 1 
                                ORDER BY u.first_name, u.last_name
                            ")->fetchAll();
                        } catch (PDOException $e) {
                            $parents = [];
                        }
                        ?>
                        <select id="parent_id" name="parent_id" class="form-control">
                            <option value="">Select Parent</option>
                            <?php foreach ($parents as $parent): ?>
                                <option value="<?php echo $parent['id']; ?>" 
                                    <?php echo ($student && $student['parent_id'] == $parent['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($parent['first_name'] . ' ' . $parent['last_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary"><?php echo $student_id ? 'Update' : 'Create'; ?> Student</button>
                <a href="students.php" class="btn btn-secondary">Cancel</a>
            </form>
        </div>
        
        <?php if ($student_id && !empty($user)): ?>
            <div class="card">
                <h2>User Information</h2>
                <div class="form-row">
                    <div class="form-group">
                        <label>Name</label>
                        <p><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></p>
                    </div>
                    
                    <div class="form-group">
                        <label>Email</label>
                        <p><?php echo htmlspecialchars($user['email']); ?></p>
                    </div>
                    
                    <div class="form-group">
                        <label>Username</label>
                        <p><?php echo htmlspecialchars($user['username']); ?></p>
                    </div>
                    
                    <div class="form-group">
                        <label>Status</label>
                        <p>
                            <span class="status-badge <?php echo $user['is_active'] ? 'active' : 'inactive'; ?>">
                                <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
                            </span>
                        </p>
                    </div>
                </div>
                
                <a href="admin-user-edit.php?id=<?php echo $user_id; ?>" class="btn btn-secondary">Edit User Account</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>