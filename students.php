<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: index.php');
    exit();
}

// Initialize variables
$students = [];
$classes = [];
$search = '';
$classFilter = '';
$statusFilter = '';

// Handle search and filters
if (isset($_GET['search'])) {
    $search = filter_var($_GET['search'], FILTER_SANITIZE_STRING);
}
if (isset($_GET['class'])) {
    $classFilter = filter_var($_GET['class'], FILTER_VALIDATE_INT);
}
if (isset($_GET['status'])) {
    $statusFilter = filter_var($_GET['status'], FILTER_SANITIZE_STRING);
}

// Build query - FIXED: Join with class_students and classes tables
$query = "
    SELECT s.*, u.first_name, u.last_name, u.email, u.is_active, 
           c.name as class_name, c.grade_level, c.section,
           p.first_name as parent_first_name, p.last_name as parent_last_name
    FROM students s 
    JOIN users u ON s.user_id = u.id 
    LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.is_current = TRUE
    LEFT JOIN classes c ON cs.class_id = c.id
    LEFT JOIN users p ON s.parent_id = p.id
    WHERE 1=1
";

$params = [];

if (!empty($search)) {
    $query .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR s.matricle_number LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($classFilter)) {
    $query .= " AND c.id = ?";
    $params[] = $classFilter;
}

if (!empty($statusFilter)) {
    if ($statusFilter === 'active') {
        $query .= " AND u.is_active = TRUE";
    } elseif ($statusFilter === 'inactive') {
        $query .= " AND u.is_active = FALSE";
    }
}

$query .= " ORDER BY u.first_name, u.last_name";

// Get students
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $students = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching students: " . $e->getMessage());
}

// Get all classes for filter - FIXED: Get from classes table with IDs
try {
    $classes = $pdo->query("SELECT id, name, grade_level, section FROM classes ORDER BY name")->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching classes: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Records</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height: 12%;">
        <div class="logo">STUDENT RECORDS</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="admin.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="staff.php"><i class="fas fa-users"></i> Staff Management</a></li>
            <li class="active"><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="view_report_cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> System Settings</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Student Records</h1>
        
        <div class="card">
            <div class="search-bar">
                <form method="GET" class="search-form">
                    <input type="text" name="search" placeholder="Search by name or matricle number..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit"><i class="fas fa-search"></i></button>
                </form>
            </div>
            
            <div class="filters">
                <select name="class" onchange="this.form.submit()">
                    <option value="">All Classes</option>
                    <?php foreach ($classes as $class): ?>
                        <option value="<?php echo htmlspecialchars($class['id']); ?>" <?php if ($classFilter == $class['id']) echo 'selected'; ?>>
                            <?php echo htmlspecialchars($class['name'] . ' (' . $class['grade_level'] . $class['section'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <select name="status" onchange="this.form.submit()">
                    <option value="">All Students</option>
                    <option value="active" <?php if ($statusFilter === 'active') echo 'selected'; ?>>Active Students</option>
                    <option value="inactive" <?php if ($statusFilter === 'inactive') echo 'selected'; ?>>Inactive Students</option>
                </select>
                
                <a href="student-form.php" class="btn btn-primary"><i class="fas fa-plus"></i> Add New Student</a>
            </div>
        </div>
        
        <div class="card">
            <h2>Student List</h2>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Matricle No.</th>
                        <th>Student Name</th>
                        <th>Class</th>
                        <th>Parent</th>
                        <th>Contact</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $student): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($student['matricle_number']); ?></td>
                            <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                            <td>
                                <?php if ($student['class_name']): ?>
                                    <?php echo htmlspecialchars($student['class_name'] . ' (' . $student['grade_level'] . $student['section'] . ')'); ?>
                                <?php else: ?>
                                    Not assigned
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($student['parent_first_name']): ?>
                                    <?php echo htmlspecialchars($student['parent_first_name'] . ' ' . $student['parent_last_name']); ?>
                                <?php else: ?>
                                    Not assigned
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($student['email']); ?></td>
                            <td>
                                <span class="status-badge <?php echo $student['is_active'] ? 'active' : 'inactive'; ?>">
                                    <?php echo $student['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </td>
                            <td>
                                <a href="student-details.php?id=<?php echo $student['id']; ?>" class="btn btn-secondary">
                                    <i class="fas fa-eye"></i> View
                                </a>
                                <a href="student-form.php?id=<?php echo $student['id']; ?>" class="btn btn-secondary">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <?php if (empty($students)): ?>
                <div class="no-records">
                    <p>No students found matching your criteria.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>