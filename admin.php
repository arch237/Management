<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: index.php');
    exit();
}

// Initialize messages
$success = '';
$error = '';

// Handle user approval - AUTO APPROVE ALL USERS
if (isset($_GET['approve'])) {
    $userId = filter_var($_GET['approve'], FILTER_VALIDATE_INT);
    if ($userId) {
        try {
            // First get user role
            $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $userRole = $stmt->fetchColumn();
            
            // Update approval status
            $stmt = $pdo->prepare("UPDATE users SET is_approved = TRUE WHERE id = ?");
            $stmt->execute([$userId]);
            
            // If user is staff, create staff record if it doesn't exist
            if ($userRole === 'staff') {
                $stmt = $pdo->prepare("SELECT id FROM staff WHERE user_id = ?");
                $stmt->execute([$userId]);
                $staffExists = $stmt->fetch();
                
                if (!$staffExists) {
                    $staff_id = 'STF' . str_pad($userId, 4, '0', STR_PAD_LEFT);
                    $stmt = $pdo->prepare("
                        INSERT INTO staff (user_id, staff_id, department, position, hire_date, is_approved) 
                        VALUES (?, ?, 'General', 'Teacher', CURDATE(), 1)
                    ");
                    $stmt->execute([$userId, $staff_id]);
                }
            }
            
            $success = "User approved successfully";
        } catch (PDOException $e) {
            $error = "Error approving user: " . $e->getMessage();
        }
    } else {
        $error = "Invalid user ID";
    }
}

// Handle user rejection
if (isset($_GET['reject'])) {
    $userId = filter_var($_GET['reject'], FILTER_VALIDATE_INT);
    if ($userId) {
        try {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND is_approved = FALSE");
            $stmt->execute([$userId]);
            $success = "User rejected successfully";
        } catch (PDOException $e) {
            $error = "Error rejecting user: " . $e->getMessage();
        }
    } else {
        $error = "Invalid user ID";
    }
}

// Handle role change
if (isset($_POST['change_role'])) {
    $userId = filter_var($_POST['user_id'], FILTER_VALIDATE_INT);
    $newRole = filter_var($_POST['new_role'], FILTER_SANITIZE_STRING);
    
    if ($userId && in_array($newRole, ['student', 'staff', 'parent', 'admin'])) {
        try {
            $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ?");
            if ($stmt->execute([$newRole, $userId])) {
                $success = "User role updated successfully";
            } else {
                $error = "Failed to update user role";
            }
        } catch (PDOException $e) {
            $error = "Error updating role: " . $e->getMessage();
        }
    } else {
        $error = "Invalid user ID or role";
    }
}

// AUTO APPROVE ALL PENDING USERS
if (isset($_GET['approve_all'])) {
    try {
        // First get all pending users and their roles
        $pendingUsers = $pdo->query("SELECT id, role FROM users WHERE is_approved = FALSE")->fetchAll();
        
        // Update approval status for all
        $stmt = $pdo->prepare("UPDATE users SET is_approved = TRUE WHERE is_approved = FALSE");
        $stmt->execute();
        
        // Create staff records for approved staff users
        foreach ($pendingUsers as $user) {
            if ($user['role'] === 'staff') {
                $stmt = $pdo->prepare("SELECT id FROM staff WHERE user_id = ?");
                $stmt->execute([$user['id']]);
                $staffExists = $stmt->fetch();
                
                if (!$staffExists) {
                    $staff_id = 'STF' . str_pad($user['id'], 4, '0', STR_PAD_LEFT);
                    $stmt = $pdo->prepare("
                        INSERT INTO staff (user_id, staff_id, department, position, hire_date, is_approved) 
                        VALUES (?, ?, 'General', 'Teacher', CURDATE(), 1)
                    ");
                    $stmt->execute([$user['id'], $staff_id]);
                }
            }
        }
        
        $success = "All pending users approved successfully";
    } catch (PDOException $e) {
        $error = "Error approving all users: " . $e->getMessage();
    }
}

// Handle class assignment to teacher
if (isset($_POST['assign_class'])) {
    $teacherId = filter_var($_POST['teacher_id'], FILTER_VALIDATE_INT);
    $classId = filter_var($_POST['class_id'], FILTER_VALIDATE_INT);
    
    if ($teacherId && $classId) {
        try {
            // Verify teacher exists in staff table
            $stmt = $pdo->prepare("SELECT id FROM staff WHERE id = ?");
            $stmt->execute([$teacherId]);
            $teacherExists = $stmt->fetch();
            
            if (!$teacherExists) {
                $error = "Selected teacher does not exist in staff records.";
            } else {
                // Check if this class is already assigned to a teacher
                $stmt = $pdo->prepare("SELECT teacher_id FROM classes WHERE id = ?");
                $stmt->execute([$classId]);
                $currentTeacher = $stmt->fetchColumn();
                
                if ($currentTeacher && $currentTeacher != $teacherId) {
                    $error = "This class is already assigned to another teacher.";
                } else {
                    $stmt = $pdo->prepare("UPDATE classes SET teacher_id = ? WHERE id = ?");
                    if ($stmt->execute([$teacherId, $classId])) {
                        $success = "Class assigned to teacher successfully";
                    } else {
                        $error = "Failed to assign class to teacher";
                    }
                }
            }
        } catch (PDOException $e) {
            $error = "Error assigning class: " . $e->getMessage();
            error_log("Class assignment error: " . $e->getMessage());
        }
    } else {
        $error = "Invalid teacher or class selection";
    }
}

// Handle subject assignment to teacher
if (isset($_POST['assign_subject'])) {
    $teacherId = filter_var($_POST['teacher_id_subject'], FILTER_VALIDATE_INT);
    $subjectId = filter_var($_POST['subject_id'], FILTER_VALIDATE_INT);
    $classId = filter_var($_POST['class_id_subject'], FILTER_VALIDATE_INT);
    
    if ($teacherId && $subjectId && $classId) {
        try {
            // Check if this subject is already assigned to this teacher for this class
            $stmt = $pdo->prepare("SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ? AND class_id = ?");
            $stmt->execute([$teacherId, $subjectId, $classId]);
            $existingAssignment = $stmt->fetch();
            
            if ($existingAssignment) {
                $error = "This subject is already assigned to this teacher for the selected class.";
            } else {
                $stmt = $pdo->prepare("INSERT INTO teacher_subjects (teacher_id, subject_id, class_id) VALUES (?, ?, ?)");
                if ($stmt->execute([$teacherId, $subjectId, $classId])) {
                    $success = "Subject assigned to teacher successfully";
                } else {
                    $error = "Failed to assign subject to teacher";
                }
            }
        } catch (PDOException $e) {
            $error = "Error assigning subject: " . $e->getMessage();
        }
    } else {
        $error = "Invalid teacher, subject, or class selection";
    }
}

// Handle removal of subject assignment
if (isset($_GET['remove_subject'])) {
    $assignmentId = filter_var($_GET['remove_subject'], FILTER_VALIDATE_INT);
    
    if ($assignmentId) {
        try {
            $stmt = $pdo->prepare("DELETE FROM teacher_subjects WHERE id = ?");
            if ($stmt->execute([$assignmentId])) {
                $success = "Subject assignment removed successfully";
            } else {
                $error = "Failed to remove subject assignment";
            }
        } catch (PDOException $e) {
            $error = "Error removing subject assignment: " . $e->getMessage();
        }
    } else {
        $error = "Invalid assignment ID";
    }
}

// Handle class removal
if (isset($_GET['remove_class'])) {
    $classId = filter_var($_GET['remove_class'], FILTER_VALIDATE_INT);
    
    if ($classId) {
        try {
            // Check if class has students assigned
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM class_students WHERE class_id = ?");
            $stmt->execute([$classId]);
            $studentCount = $stmt->fetchColumn();
            
            if ($studentCount > 0) {
                $error = "Cannot delete class with assigned students. Please reassign students first.";
            } else {
                $stmt = $pdo->prepare("DELETE FROM classes WHERE id = ?");
                if ($stmt->execute([$classId])) {
                    $success = "Class deleted successfully";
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

// Handle subject removal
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
                $stmt = $pdo->prepare("DELETE FROM subjects WHERE id = ?");
                if ($stmt->execute([$subjectId])) {
                    $success = "Subject deleted successfully";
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

// Get pending users
try {
    $pendingUsers = $pdo->query("SELECT * FROM users WHERE is_approved = FALSE ORDER BY created_at DESC")->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching pending users: " . $e->getMessage();
    $pendingUsers = [];
}

// Get all users
try {
    $allUsers = $pdo->query("SELECT * FROM users WHERE is_approved = TRUE ORDER BY first_name, last_name")->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching users: " . $e->getMessage();
    $allUsers = [];
}

// Get all staff members (teachers) - FIXED: Use staff.id instead of user.id
try {
    $teachers = $pdo->query("
        SELECT s.id as staff_id, u.first_name, u.last_name, s.staff_id as staff_number, s.department 
        FROM users u 
        JOIN staff s ON u.id = s.user_id 
        WHERE u.role = 'staff' AND u.is_approved = TRUE 
        ORDER BY u.first_name, u.last_name
    ")->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching teachers: " . $e->getMessage();
    $teachers = [];
}

// Get all classes
try {
    $classes = $pdo->query("
        SELECT c.* 
        FROM classes c 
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

// Get teacher subject assignments
try {
    $teacherAssignments = $pdo->query("
        SELECT ts.*, u.first_name, u.last_name, s.name as subject_name, c.name as class_name 
        FROM teacher_subjects ts 
        JOIN staff st ON ts.teacher_id = st.id 
        JOIN users u ON st.user_id = u.id 
        JOIN subjects s ON ts.subject_id = s.id 
        JOIN classes c ON ts.class_id = c.id 
        ORDER BY u.last_name, u.first_name, c.name, s.name
    ")->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching teacher assignments: " . $e->getMessage();
    $teacherAssignments = [];
}

// Debug information - remove after testing
error_log("Teachers count: " . count($teachers));
foreach ($teachers as $teacher) {
    error_log("Teacher: " . $teacher['first_name'] . " " . $teacher['last_name'] . " - Staff ID: " . $teacher['staff_id']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Admin</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">USER MANAGEMENT</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? '20250924_1757_Oxblood Suit Transformation_remix_01k5yad8z0ergtaphb5s7p3t1v.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="admin-dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li class="active"><a href="admin.php"><i class="fas fa-users"></i> User Management</a></li>
            <li><a href="admin-classes-subjects.php"><i class="fas fa-book"></i> Classes & Subjects</a></li>
            <li><a href="staff-management.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
           <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
<li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
<?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'staff'): ?>
<li><a href="send-notification.php"><i class="fas fa-paper-plane"></i> Send Notification</a></li>
<?php endif; ?>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>User Management</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <h2>Pending Approvals</h2>
            
            <?php if (empty($pendingUsers)): ?>
                <p>No pending user approvals.</p>
            <?php else: ?>
                <div class="action-buttons">
                    <a href="admin.php?approve_all=true" class="btn btn-primary" onclick="return confirm('Are you sure you want to approve ALL pending users?')">
                        <i class="fas fa-check-circle"></i> Approve All Pending Users
                    </a>
                </div>
                
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Username</th>
                            <th>Requested Role</th>
                            <th>Registration Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingUsers as $user): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></td>
                                <td><?php echo htmlspecialchars($user['email']); ?></td>
                                <td><?php echo htmlspecialchars($user['username']); ?></td>
                                <td>
                                    <span class="status-badge"><?php echo ucfirst($user['role']); ?></span>
                                </td>
                                <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                                <td>
                                    <a href="admin.php?approve=<?php echo $user['id']; ?>" class="btn btn-primary">Approve</a>
                                    <a href="admin.php?reject=<?php echo $user['id']; ?>" class="btn btn-secondary" onclick="return confirm('Are you sure you want to reject this user?')">Reject</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        
        <div class="card">
            <h2>All Users</h2>
            
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($allUsers as $user): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                            <td><?php echo htmlspecialchars($user['username']); ?></td>
                            <td>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                    <select name="new_role" onchange="this.form.submit()">
                                        <option value="student" <?php echo $user['role'] === 'student' ? 'selected' : ''; ?>>Student</option>
                                        <option value="staff" <?php echo $user['role'] === 'staff' ? 'selected' : ''; ?>>Staff</option>
                                        <option value="parent" <?php echo $user['role'] === 'parent' ? 'selected' : ''; ?>>Parent</option>
                                        <option value="admin" <?php echo $user['role'] === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                    </select>
                                    <input type="hidden" name="change_role" value="1">
                                </form>
                            </td>
                            <td>
                                <span class="status-badge active">Approved</span>
                            </td>
                            <td>
                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                    <a href="admin-user-edit.php?id=<?php echo $user['id']; ?>" class="btn btn-secondary">Edit</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Class Assignment Section -->
        <div class="card">
            <h2>Assign Classes to Teachers</h2>
            
            <form method="POST" class="form-row">
                <div class="form-group">
                    <label for="teacher_id">Select Teacher:</label>
                    <select name="teacher_id" id="teacher_id" required>
                        <option value="">-- Select Teacher --</option>
                        <?php foreach ($teachers as $teacher): ?>
                            <option value="<?php echo $teacher['staff_id']; ?>">
                                <?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name'] . ' (' . $teacher['staff_number'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="class_id">Select Class:</label>
                    <select name="class_id" id="class_id" required>
                        <option value="">-- Select Class --</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>">
                                <?php 
                                echo htmlspecialchars($class['name'] . ' - Grade ' . $class['grade_level'] . ' ' . $class['section']);
                                if ($class['teacher_id']) {
                                    // Get teacher name
                                    try {
                                        $stmt = $pdo->prepare("
                                            SELECT u.first_name, u.last_name 
                                            FROM staff s 
                                            JOIN users u ON s.user_id = u.id 
                                            WHERE s.id = ?
                                        ");
                                        $stmt->execute([$class['teacher_id']]);
                                        $currentTeacher = $stmt->fetch();
                                        if ($currentTeacher) {
                                            echo ' (Current: ' . htmlspecialchars($currentTeacher['first_name'] . ' ' . $currentTeacher['last_name']) . ')';
                                        }
                                    } catch (PDOException $e) {
                                        // Silently fail
                                    }
                                }
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group" style="align-self: flex-end;">
                    <button type="submit" name="assign_class" class="btn btn-primary">Assign Class</button>
                </div>
            </form>
            
            <h3>Current Class Assignments</h3>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Class</th>
                        <th>Grade Level</th>
                        <th>Section</th>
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
                            <td>
                                <?php if ($class['teacher_id']): ?>
                                    <?php 
                                    // Get teacher name from staff table
                                    try {
                                        $stmt = $pdo->prepare("
                                            SELECT u.first_name, u.last_name 
                                            FROM staff s 
                                            JOIN users u ON s.user_id = u.id 
                                            WHERE s.id = ?
                                        ");
                                        $stmt->execute([$class['teacher_id']]);
                                        $teacher = $stmt->fetch();
                                        echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name']);
                                    } catch (PDOException $e) {
                                        echo "Unknown Teacher";
                                    }
                                    ?>
                                <?php else: ?>
                                    <span class="status-badge">Not Assigned</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="admin-class-edit.php?id=<?php echo $class['id']; ?>" class="btn btn-secondary">Edit</a>
                                <a href="admin.php?remove_class=<?php echo $class['id']; ?>" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete this class? This action cannot be undone.')">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Subject Assignment Section -->
        <div class="card">
            <h2>Assign Subjects to Teachers</h2>
            
            <form method="POST" class="form-row">
                <div class="form-group">
                    <label for="teacher_id_subject">Select Teacher:</label>
                    <select name="teacher_id_subject" id="teacher_id_subject" required>
                        <option value="">-- Select Teacher --</option>
                        <?php foreach ($teachers as $teacher): ?>
                            <option value="<?php echo $teacher['staff_id']; ?>">
                                <?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name'] . ' (' . $teacher['staff_number'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="class_id_subject">Select Class:</label>
                    <select name="class_id_subject" id="class_id_subject" required>
                        <option value="">-- Select Class --</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>">
                                <?php echo htmlspecialchars($class['name'] . ' - Grade ' . $class['grade_level'] . ' ' . $class['section']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="subject_id">Select Subject:</label>
                    <select name="subject_id" id="subject_id" required>
                        <option value="">-- Select Subject --</option>
                        <?php foreach ($subjects as $subject): ?>
                            <option value="<?php echo $subject['id']; ?>">
                                <?php echo htmlspecialchars($subject['name'] . ' (' . $subject['subject_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group" style="align-self: flex-end;">
                    <button type="submit" name="assign_subject" class="btn btn-primary">Assign Subject</button>
                </div>
            </form>
            
            <h3>Current Subject Assignments</h3>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Teacher</th>
                        <th>Class</th>
                        <th>Subject</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($teacherAssignments as $assignment): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($assignment['first_name'] . ' ' . $assignment['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($assignment['class_name']); ?></td>
                            <td><?php echo htmlspecialchars($assignment['subject_name']); ?></td>
                            <td>
                                <a href="admin.php?remove_subject=<?php echo $assignment['id']; ?>" class="btn btn-secondary" onclick="return confirm('Are you sure you want to remove this subject assignment?')">Remove</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    
                    <?php if (empty($teacherAssignments)): ?>
                        <tr>
                            <td colspan="4" style="text-align: center;">No subject assignments found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
            
            <h3>All Subjects</h3>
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
                                <a href="admin.php?remove_subject_item=<?php echo $subject['id']; ?>" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete this subject? This action cannot be undone.')">Delete</a>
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
    
    <script>
        // Simple JavaScript to enhance the UI
        document.addEventListener('DOMContentLoaded', function() {
            // Add confirmation for all delete actions
            const deleteButtons = document.querySelectorAll('a[onclick*="confirm"]');
            deleteButtons.forEach(button => {
                button.addEventListener('click', function(e) {
                    if (!confirm(this.getAttribute('data-confirm') || 'Are you sure?')) {
                        e.preventDefault();
                    }
                });
            });
        });
    </script>
</body>
</html>