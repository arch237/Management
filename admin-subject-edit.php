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

// Check if subject ID is provided
if (!isset($_GET['id'])) {
    header('Location: admin-classes-subjects.php');
    exit();
}

$subjectId = filter_var($_GET['id'], FILTER_VALIDATE_INT);

if (!$subjectId) {
    header('Location: admin-classes-subjects.php');
    exit();
}

// Fetch subject details
try {
    $stmt = $pdo->prepare("SELECT * FROM subjects WHERE id = ?");
    $stmt->execute([$subjectId]);
    $subject = $stmt->fetch();
    
    if (!$subject) {
        header('Location: admin-classes-subjects.php');
        exit();
    }
} catch (PDOException $e) {
    $error = "Error fetching subject: " . $e->getMessage();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subjectCode = filter_var($_POST['subject_code'], FILTER_SANITIZE_STRING);
    $subjectName = filter_var($_POST['subject_name'], FILTER_SANITIZE_STRING);
    $description = filter_var($_POST['description'], FILTER_SANITIZE_STRING);
    
    // Validate inputs
    if (empty($subjectCode) || empty($subjectName)) {
        $error = "Please fill all required fields.";
    } else {
        try {
            // Check if subject code or name already exists (excluding current subject)
            $stmt = $pdo->prepare("SELECT id FROM subjects WHERE (subject_code = ? OR name = ?) AND id != ?");
            $stmt->execute([$subjectCode, $subjectName, $subjectId]);
            $existingSubject = $stmt->fetch();
            
            if ($existingSubject) {
                $error = "A subject with this code or name already exists.";
            } else {
                // Update subject
                $stmt = $pdo->prepare("UPDATE subjects SET subject_code = ?, name = ?, description = ? WHERE id = ?");
                if ($stmt->execute([$subjectCode, $subjectName, $description, $subjectId])) {
                    $success = "Subject updated successfully.";
                    // Refresh subject data
                    $stmt = $pdo->prepare("SELECT * FROM subjects WHERE id = ?");
                    $stmt->execute([$subjectId]);
                    $subject = $stmt->fetch();
                } else {
                    $error = "Failed to update subject.";
                }
            }
        } catch (PDOException $e) {
            $error = "Error updating subject: " . $e->getMessage();
        }
    }
}

// Get assignment count for this subject
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM teacher_subjects WHERE subject_id = ?");
    $stmt->execute([$subjectId]);
    $assignmentCount = $stmt->fetchColumn();
} catch (PDOException $e) {
    $assignmentCount = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Subject - Admin</title>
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
            <li><a href="staff-management.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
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
        <h1>Edit Subject</h1>
        
        <div class="breadcrumb">
            <a href="admin-dashboard.php">Dashboard</a> > 
            <a href="admin-classes-subjects.php">Classes & Subjects</a> > 
            Edit Subject
        </div>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <form method="POST" class="form">
                <div class="form-row">
                    <div class="form-group">
                        <label for="subject_code">Subject Code *</label>
                        <input type="text" id="subject_code" name="subject_code" 
                               value="<?php echo htmlspecialchars($subject['subject_code']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="subject_name">Subject Name *</label>
                        <input type="text" id="subject_name" name="subject_name" 
                               value="<?php echo htmlspecialchars($subject['name']); ?>" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" rows="4"><?php echo htmlspecialchars($subject['description']); ?></textarea>
                </div>
                
                <div class="form-buttons">
                    <button type="submit" class="btn btn-primary">Update Subject</button>
                    <a href="admin-classes-subjects.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
        
        <div class="card">
            <h3>Subject Statistics</h3>
            <?php
            try {
                // Get teachers assigned to this subject
                $stmt = $pdo->prepare("
                    SELECT COUNT(*) 
                    FROM teacher_subjects 
                    WHERE subject_id = ?
                ");
                $stmt->execute([$subjectId]);
                $teacherCount = $stmt->fetchColumn();
            } catch (PDOException $e) {
                $teacherCount = 0;
            }
            ?>
            <p><strong>Teachers assigned:</strong> <?php echo $teacherCount; ?></p>
            
            <?php if ($teacherCount > 0): ?>
                <div class="info-message">
                    <i class="fas fa-info-circle"></i>
                    This subject is currently assigned to <?php echo $teacherCount; ?> teacher(s).
                </div>
            <?php else: ?>
                <div class="warning-message">
                    <i class="fas fa-exclamation-triangle"></i>
                    This subject is not assigned to any teacher yet.
                </div>
            <?php endif; ?>
        </div>
        
        <?php if ($teacherCount > 0): ?>
        <div class="card">
            <h3>Teachers Assigned to This Subject</h3>
            <?php
            try {
                $stmt = $pdo->prepare("
                    SELECT u.id, u.first_name, u.last_name, u.email, s.staff_id, c.name as class_name 
                    FROM users u 
                    JOIN staff s ON u.id = s.user_id 
                    JOIN teacher_subjects ts ON s.id = ts.teacher_id 
                    JOIN classes c ON ts.class_id = c.id 
                    WHERE ts.subject_id = ? 
                    ORDER BY u.first_name, u.last_name
                ");
                $stmt->execute([$subjectId]);
                $teachers = $stmt->fetchAll();
            } catch (PDOException $e) {
                $teachers = [];
            }
            ?>
            
            <?php if (!empty($teachers)): ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Staff ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Class</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($teachers as $teacher): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($teacher['staff_id']); ?></td>
                                <td><?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name']); ?></td>
                                <td><?php echo htmlspecialchars($teacher['email']); ?></td>
                                <td><?php echo htmlspecialchars($teacher['class_name']); ?></td>
                                <td>
                                    <a href="staff-profile.php?id=<?php echo $teacher['id']; ?>" class="btn btn-secondary">View Profile</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No teachers assigned to this subject.</p>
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