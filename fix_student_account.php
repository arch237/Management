<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Check if user is student
if ($_SESSION['role'] !== 'student') {
    header('Location: ' . ($_SESSION['role'] === 'admin' ? 'admin.php' : ($_SESSION['role'] === 'staff' ? 'staff.php' : 'parent.php')));
    exit();
}

$success = '';
$error = '';

// Get user information
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
} catch (PDOException $e) {
    $error = "Error fetching user information: " . $e->getMessage();
}

// Get student information
try {
    $stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $student = $stmt->fetch();
} catch (PDOException $e) {
    $error = "Error fetching student information: " . $e->getMessage();
}

// Fix student account
if (isset($_POST['fix_student_account'])) {
    try {
        // Check if student record exists
        if (!$student) {
            // Create student record
            $matricle_number = 'STU' . date('Y') . str_pad($_SESSION['user_id'], 4, '0', STR_PAD_LEFT);
            $stmt = $pdo->prepare("
                INSERT INTO students (user_id, matricle_number, class) 
                VALUES (?, ?, 'Not assigned')
            ");
            $stmt->execute([$_SESSION['user_id'], $matricle_number]);
            $success = "Student record created successfully!";
        } else {
            $success = "Student record already exists.";
        }
        
        // Refresh student data
        $stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $student = $stmt->fetch();
        
    } catch (PDOException $e) {
        $error = "Error fixing student account: " . $e->getMessage();
    }
}

// Check approval status
if (isset($_POST['check_approval'])) {
    try {
        $stmt = $pdo->prepare("SELECT is_approved FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $approval_status = $stmt->fetch();
        
        if ($approval_status['is_approved']) {
            $success = "Your account is approved!";
        } else {
            $error = "Your account is still pending approval.";
        }
    } catch (PDOException $e) {
        $error = "Error checking approval status: " . $e->getMessage();
    }
}

// Check class assignment
if (isset($_POST['check_class'])) {
    try {
        $stmt = $pdo->prepare("
            SELECT c.name 
            FROM class_students cs 
            JOIN classes c ON cs.class_id = c.id 
            WHERE cs.student_id = ? AND cs.is_current = TRUE
        ");
        $stmt->execute([$student['id']]);
        $class = $stmt->fetch();
        
        if ($class) {
            $success = "You are assigned to class: " . $class['name'];
        } else {
            $error = "You are not assigned to any class yet.";
        }
    } catch (PDOException $e) {
        $error = "Error checking class assignment: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fix Student Account</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">FIX STUDENT ACCOUNT</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="student.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="my-grades.php"><i class="fas fa-file-alt"></i> My Grades</a></li>
            <li><a href="my-attendance.php"><i class="fas fa-calendar-alt"></i> Attendance</a></li>
            <li><a href="my-subjects.php"><i class="fas fa-book"></i> Subjects</a></li>
            <li class="active"><a href="fix_student_account.php"><i class="fas fa-tools"></i> Fix Account</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Fix Student Account Issues</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <h2>Account Information</h2>
            
            <div class="info-grid">
                <div class="info-item">
                    <strong>Username:</strong> <?php echo htmlspecialchars($user['username']); ?>
                </div>
                <div class="info-item">
                    <strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?>
                </div>
                <div class="info-item">
                    <strong>Status:</strong> 
                    <span class="status-badge <?php echo $user['is_approved'] ? 'active' : 'inactive'; ?>">
                        <?php echo $user['is_approved'] ? 'Approved' : 'Pending Approval'; ?>
                    </span>
                </div>
                <div class="info-item">
                    <strong>Student Record:</strong> 
                    <?php echo $student ? 'Exists' : 'Missing'; ?>
                </div>
                <?php if ($student): ?>
                <div class="info-item">
                    <strong>Matricle Number:</strong> <?php echo htmlspecialchars($student['matricle_number']); ?>
                </div>
                <div class="info-item">
                    <strong>Class:</strong> <?php echo htmlspecialchars($student['class']); ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="card">
            <h2>Fix Account Issues</h2>
            
            <div class="action-buttons">
                <form method="POST" style="display: inline-block;">
                    <button type="submit" name="fix_student_account" class="btn btn-primary">
                        <i class="fas fa-plus-circle"></i> Create Student Record
                    </button>
                    <p class="help-text">Creates a student record if missing</p>
                </form>
                
                <form method="POST" style="display: inline-block;">
                    <button type="submit" name="check_approval" class="btn btn-secondary">
                        <i class="fas fa-check-circle"></i> Check Approval Status
                    </button>
                    <p class="help-text">Verifies if your account is approved</p>
                </form>
                
                <?php if ($student): ?>
                <form method="POST" style="display: inline-block;">
                    <button type="submit" name="check_class" class="btn btn-secondary">
                        <i class="fas fa-school"></i> Check Class Assignment
                    </button>
                    <p class="help-text">Checks your current class assignment</p>
                </form>
                <?php endif; ?>
                
                <a href="student.php" class="btn btn-success">
                    <i class="fas fa-arrow-right"></i> Go to Dashboard
                </a>
            </div>
        </div>
        
        <div class="card">
            <h2>Common Issues & Solutions</h2>
            
            <div class="issues-list">
                <div class="issue-item">
                    <h3><i class="fas fa-exclamation-triangle"></i> No Student Record</h3>
                    <p><strong>Symptoms:</strong> Can't access student features, missing matricle number</p>
                    <p><strong>Solution:</strong> Use the "Create Student Record" button above</p>
                </div>
                
                <div class="issue-item">
                    <h3><i class="fas fa-exclamation-triangle"></i> Account Not Approved</h3>
                    <p><strong>Symptoms:</strong> Limited access to features, pending approval message</p>
                    <p><strong>Solution:</strong> Contact administrator for approval</p>
                </div>
                
                <div class="issue-item">
                    <h3><i class="fas fa-exclamation-triangle"></i> No Class Assigned</h3>
                    <p><strong>Symptoms:</strong> No classes showing, "Not assigned" message</p>
                    <p><strong>Solution:</strong> Contact administrator to assign to a class</p>
                </div>
                
                <div class="issue-item">
                    <h3><i class="fas fa-exclamation-triangle"></i> No Grades Visible</h3>
                    <p><strong>Symptoms:</strong> Empty grades page, no marks shown</p>
                    <p><strong>Solution:</strong> Teachers may not have entered grades yet</p>
                </div>
            </div>
        </div>
        
        <div class="card">
            <h2>Contact Support</h2>
            <p>If you're still experiencing issues after using the fix tools, please contact:</p>
            
            <div class="contact-info">
                <p><strong>Class Teacher:</strong> Your assigned class teacher</p>
                <p><strong>School Office:</strong> Main office during school hours</p>
                <p><strong>Email:</strong> support@school.edu</p>
                <p><strong>Phone:</strong> (123) 456-7890 ext. 2</p>
            </div>
        </div>
    </div>

    <style>
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .info-item {
            padding: 15px;
            background-color: #f5f5f5;
            border-radius: 5px;
        }
        
        .action-buttons {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            text-align: center;
        }
        
        .action-buttons form, .action-buttons a {
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        
        .help-text {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
            text-align: center;
        }
        
        .issues-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .issue-item {
            padding: 15px;
            border-left: 4px solid #FFC107;
            background-color: #fff8e1;
            border-radius: 4px;
        }
        
        .issue-item h3 {
            margin: 0 0 10px 0;
            color: #f57c00;
        }
        
        .contact-info {
            padding: 15px;
            background-color: #e3f2fd;
            border-radius: 5px;
        }
        
        @media (max-width: 768px) {
            .action-buttons {
                grid-template-columns: 1fr;
            }
        }
    </style>
</body>
</html>