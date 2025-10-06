<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is parent
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'parent') {
    header('Location: index.php');
    exit();
}

// Initialize variables
$parent = [];
$children = [];
$selectedChild = null;
$recentMarks = [];
$attendance = [];

// Get parent information
try {
    $stmt = $pdo->prepare("
        SELECT u.first_name, u.last_name, u.email, u.is_approved 
        FROM users u 
        WHERE u.id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $parent = $stmt->fetch();
} catch (PDOException $e) {
    error_log("Error fetching parent info: " . $e->getMessage());
}

// Check if parent is approved
if (!$parent['is_approved']) {
    $error = "Your parent account is pending approval by an administrator.";
}

// Get children
try {
    $stmt = $pdo->prepare("
        SELECT s.id, s.user_id, s.matricle_number, s.date_of_birth, 
               u.first_name, u.last_name, u.email, 
               c.id as class_id, c.name as class_name, c.grade_level, c.section
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        JOIN class_students cs ON s.id = cs.student_id 
        JOIN classes c ON cs.class_id = c.id 
        WHERE s.parent_id = ? AND cs.is_current = TRUE
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $children = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching children: " . $e->getMessage());
}

// Get selected child or default to first child
if (isset($_GET['child_id'])) {
    $childId = filter_var($_GET['child_id'], FILTER_VALIDATE_INT);
    if ($childId) {
        foreach ($children as $child) {
            if ($child['id'] == $childId) {
                $selectedChild = $child;
                break;
            }
        }
    }
} elseif (!empty($children)) {
    $selectedChild = $children[0];
}

// Get child's performance if a child is selected
if ($selectedChild) {
    // Get recent marks
    try {
        $stmt = $pdo->prepare("
            SELECT m.*, s.name as subject_name, t.first_name as teacher_first_name, t.last_name as teacher_last_name
            FROM marks m
            JOIN subjects s ON m.subject_id = s.id
            JOIN staff st ON m.teacher_id = st.id
            JOIN users t ON st.user_id = t.id
            WHERE m.student_id = ?
            ORDER BY m.created_at DESC
            LIMIT 5
        ");
        $stmt->execute([$selectedChild['id']]);
        $recentMarks = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching recent marks: " . $e->getMessage());
    }

    // Get attendance summary
    try {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_days,
                SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_days,
                SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_days,
                SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late_days
            FROM attendance 
            WHERE student_id = ? AND date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ");
        $stmt->execute([$selectedChild['id']]);
        $attendance = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching attendance: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Parent Portal</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height: 12%;">
        <div class="logo">PARENT INTERFACE</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li class="active"><i class="fas fa-home"></i> Dashboard</li>
            <li><a href="my-performance.php"><i class="fas fa-chart-line"></i> Performance</a></li>
            <li><a href="view_report_cards.php"><i class="fas fa-file-alt"></i> Report Cards</a></li>
            <li><a href="school-calendar.php"><i class="fas fa-calendar-alt"></i> School Calendar</a></li>
            <li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
        <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Welcome, <?php echo $_SESSION['first_name']; ?></h1>
        
        <?php if (isset($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($parent && $parent['is_approved']): ?>
            <?php if (!empty($children)): ?>
                <div class="form-group">
                    <label for="child-select">Select Child:</label>
                    <select id="child-select" class="form-control" onchange="location.href='parent.php?child_id=' + this.value">
                        <?php foreach ($children as $child): ?>
                            <option value="<?php echo $child['id']; ?>" 
                                <?php if ($selectedChild && $selectedChild['id'] == $child['id']) echo 'selected'; ?>>
                                <?php echo htmlspecialchars($child['first_name'] . ' ' . $child['last_name'] . ' (' . $child['class_name'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <?php if ($selectedChild): ?>
                    <div class="dashboard-cards">
                        <div class="dashboard-card">
                            <h3>Current Class</h3>
                            <div class="value"><?php echo htmlspecialchars($selectedChild['class_name']); ?></div>
                            <div><?php echo htmlspecialchars($selectedChild['grade_level'] . $selectedChild['section']); ?></div>
                        </div>
                        
                        <div class="dashboard-card">
                            <h3>Attendance</h3>
                            <div class="value">
                                <?php 
                                if ($attendance && $attendance['total_days'] > 0) {
                                    $attendanceRate = ($attendance['present_days'] / $attendance['total_days']) * 100;
                                    echo number_format($attendanceRate, 1) . '%';
                                } else {
                                    echo 'N/A';
                                }
                                ?>
                            </div>
                            <div>Last 30 days</div>
                        </div>
                        
                        <div class="dashboard-card">
                            <h3>Average Marks</h3>
                            <div class="value">
                                <?php
                                try {
                                    $stmt = $pdo->prepare("
                                        SELECT AVG((marks_obtained / max_marks) * 100) as average 
                                        FROM marks 
                                        WHERE student_id = ? AND term = '2nd Term 2023'
                                    ");
                                    $stmt->execute([$selectedChild['id']]);
                                    $average = $stmt->fetchColumn();
                                    echo $average ? number_format($average, 1) . '%' : 'N/A';
                                } catch (PDOException $e) {
                                    echo 'N/A';
                                    error_log("Error calculating average: " . $e->getMessage());
                                }
                                ?>
                            </div>
                            <div>Current term</div>
                        </div>
                    </div>
                    
                    <div class="card">
                        <h2>Recent Performance - <?php echo htmlspecialchars($selectedChild['first_name']); ?></h2>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Subject</th>
                                    <th>Marks</th>
                                    <th>Grade</th>
                                    <th>Teacher</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentMarks as $mark): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($mark['subject_name']); ?></td>
                                        <td><?php echo $mark['marks_obtained'] . '/' . $mark['max_marks']; ?></td>
                                        <td>
                                            <?php
                                            $percentage = ($mark['marks_obtained'] / $mark['max_marks']) * 100;
                                            if ($percentage >= 90) echo 'A+';
                                            elseif ($percentage >= 80) echo 'A';
                                            elseif ($percentage >= 70) echo 'B+';
                                            elseif ($percentage >= 60) echo 'B';
                                            elseif ($percentage >= 50) echo 'C';
                                            else echo 'F';
                                            ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($mark['teacher_first_name'] . ' ' . $mark['teacher_last_name']); ?></td>
                                        <td><?php echo date('M j, Y', strtotime($mark['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="card">
                        <h2>Attendance Summary - <?php echo htmlspecialchars($selectedChild['first_name']); ?> (Last 30 Days)</h2>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Total Days</th>
                                    <th>Present</th>
                                    <th>Absent</th>
                                    <th>Late</th>
                                    <th>Attendance Rate</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><?php echo $attendance['total_days'] ?? 0; ?></td>
                                    <td><?php echo $attendance['present_days'] ?? 0; ?></td>
                                    <td><?php echo $attendance['absent_days'] ?? 0; ?></td>
                                    <td><?php echo $attendance['late_days'] ?? 0; ?></td>
                                    <td>
                                        <?php 
                                        if ($attendance && $attendance['total_days'] > 0) {
                                            $attendanceRate = ($attendance['present_days'] / $attendance['total_days']) * 100;
                                            echo number_format($attendanceRate, 1) . '%';
                                        } else {
                                            echo 'N/A';
                                        }
                                        ?>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="card">
                    <h2>No Children Found</h2>
                    <p>You don't have any children registered in the system. Please contact the school administration.</p>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="card">
                <h2>Account Pending Approval</h2>
                <p>Your parent account is being reviewed by the administration. You will have access to all features once your account is approved.</p>
                <p>In the meantime, you can:</p>
                <ul>
                    <li>Update your profile information</li>
                    <li>Explore the parent portal</li>
                    <li>Contact administrators if you have questions</li>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>