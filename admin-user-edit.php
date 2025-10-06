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

// Check if user is admin
if ($_SESSION['role'] !== 'admin') {
    header('Location: index.php');
    exit();
}

// Initialize variables
$user = [];
$error = '';
$success = '';

// Get user ID from query parameter
$user_id = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;

if (!$user_id) {
    header('Location: admin-users.php');
    exit();
}

// Get user information
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user) {
        header('Location: admin-users.php');
        exit();
    }
} catch (PDOException $e) {
    $error = "Error fetching user information: " . $e->getMessage();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = filter_var(trim($_POST['first_name']), FILTER_SANITIZE_STRING);
    $last_name = filter_var(trim($_POST['last_name']), FILTER_SANITIZE_STRING);
    $email = filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL);
    $username = filter_var(trim($_POST['username']), FILTER_SANITIZE_STRING);
    $role = filter_var($_POST['role'], FILTER_SANITIZE_STRING);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $is_approved = isset($_POST['is_approved']) ? 1 : 0;
    
    // Validate email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format";
    }
    
    // Validate role
    if (!in_array($role, ['student', 'staff', 'parent', 'admin'])) {
        $error = "Invalid role selected";
    }
    
    if (empty($error)) {
        try {
            // Check if username or email already exists (excluding current user)
            $stmt = $pdo->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ?");
            $stmt->execute([$username, $email, $user_id]);
            
            if ($stmt->rowCount() > 0) {
                $error = "Username or email already exists";
            } else {
                // Update user
                $stmt = $pdo->prepare("
                    UPDATE users 
                    SET first_name = ?, last_name = ?, email = ?, username = ?, role = ?, is_active = ?, is_approved = ?
                    WHERE id = ?
                ");
                
                if ($stmt->execute([$first_name, $last_name, $email, $username, $role, $is_active, $is_approved, $user_id])) {
                    $success = "User updated successfully";
                    
                    // Refresh user data
                    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                    $stmt->execute([$user_id]);
                    $user = $stmt->fetch();
                } else {
                    $error = "Failed to update user";
                }
            }
        } catch (PDOException $e) {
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
    <title>Edit User - Admin</title>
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
            <li><a href="admin-classes-subjects.php"><i class="fas fa-book"></i> Classes & Subjects</a></li>
            <li><a href="staff-management.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Edit User: <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <form method="POST">
                <div class="form-row">
                    <div class="form-group">
                        <label for="first_name">First Name</label>
                        <input type="text" id="first_name" name="first_name" class="form-control" 
                               value="<?php echo htmlspecialchars($user['first_name']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="last_name">Last Name</label>
                        <input type="text" id="last_name" name="last_name" class="form-control" 
                               value="<?php echo htmlspecialchars($user['last_name']); ?>" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" class="form-control" 
                               value="<?php echo htmlspecialchars($user['email']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" class="form-control" 
                               value="<?php echo htmlspecialchars($user['username']); ?>" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="role">Role</label>
                        <select id="role" name="role" class="form-control" required>
                            <option value="student" <?php echo $user['role'] === 'student' ? 'selected' : ''; ?>>Student</option>
                            <option value="staff" <?php echo $user['role'] === 'staff' ? 'selected' : ''; ?>>Staff</option>
                            <option value="parent" <?php echo $user['role'] === 'parent' ? 'selected' : ''; ?>>Parent</option>
                            <option value="admin" <?php echo $user['role'] === 'admin' ? 'selected' : ''; ?>>Admin</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="is_active">Status</label>
                        <div>
                            <input type="checkbox" id="is_active" name="is_active" value="1" 
                                <?php echo $user['is_active'] ? 'checked' : ''; ?>>
                            <label for="is_active">Active</label>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="is_approved">Approval</label>
                        <div>
                            <input type="checkbox" id="is_approved" name="is_approved" value="1" 
                                <?php echo $user['is_approved'] ? 'checked' : ''; ?>>
                            <label for="is_approved">Approved</label>
                        </div>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">Update User</button>
                <a href="admin-users.php" class="btn btn-secondary">Cancel</a>
            </form>
        </div>
        
        <?php if ($user['role'] === 'student'): ?>
            <div class="card">
                <h2>Student Information</h2>
                <?php
                try {
                    $stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
                    $stmt->execute([$user_id]);
                    $student = $stmt->fetch();
                    
                    if ($student): ?>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Matricle Number</label>
                                <p><?php echo htmlspecialchars($student['matricle_number']); ?></p>
                            </div>
                            
                            <div class="form-group">
                                <label>Class</label>
                                <p><?php echo htmlspecialchars($student['class']); ?></p>
                            </div>
                            
                            <div class="form-group">
                                <label>Date of Birth</label>
                                <p><?php echo !empty($student['date_of_birth']) ? date('M j, Y', strtotime($student['date_of_birth'])) : 'Not set'; ?></p>
                            </div>
                        </div>
                        
                        <a href="student-form.php?id=<?php echo $student['id']; ?>" class="btn btn-secondary">Edit Student Details</a>
                    <?php else: ?>
                        <p>No student record found. <a href="student-form.php?user_id=<?php echo $user_id; ?>">Create student record</a></p>
                    <?php endif;
                } catch (PDOException $e) {
                    echo "<p>Error loading student information: " . $e->getMessage() . "</p>";
                }
                ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>