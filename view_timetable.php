<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Check if user has permission to view timetable
$allowedRoles = ['admin', 'staff', 'student', 'parent'];
if (!in_array($_SESSION['role'], $allowedRoles)) {
    header('Location: unauthorized.php');
    exit();
}

// Initialize variables
$timetableData = [];
$userRole = $_SESSION['role'];
$userId = $_SESSION['user_id'];
$error = '';
$classFilter = '';

// Handle class filter (for staff/admin who can view multiple classes)
if (isset($_GET['class_id']) && ($userRole === 'admin' || $userRole === 'staff')) {
    $classFilter = filter_var($_GET['class_id'], FILTER_VALIDATE_INT);
}

// Fetch timetable data based on user role
try {
    if ($userRole === 'admin' || $userRole === 'staff') {
        // Admin and staff can view all timetables or filtered by class
        if ($classFilter) {
            $stmt = $pdo->prepare("
                SELECT t.*, c.name as class_name, s.name as subject_name, 
                       u.first_name as teacher_first_name, u.last_name as teacher_last_name
                FROM timetable t
                JOIN classes c ON t.class_id = c.id
                JOIN subjects s ON t.subject_id = s.id
                JOIN staff st ON t.teacher_id = st.id
                JOIN users u ON st.user_id = u.id
                WHERE t.class_id = ?
                ORDER BY 
                    FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
                    t.start_time
            ");
            $stmt->execute([$classFilter]);
            $timetableData = $stmt->fetchAll();
        } else {
            $timetableData = $pdo->query("
                SELECT t.*, c.name as class_name, s.name as subject_name, 
                       u.first_name as teacher_first_name, u.last_name as teacher_last_name
                FROM timetable t
                JOIN classes c ON t.class_id = c.id
                JOIN subjects s ON t.subject_id = s.id
                JOIN staff st ON t.teacher_id = st.id
                JOIN users u ON st.user_id = u.id
                ORDER BY 
                    FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
                    t.start_time
            ")->fetchAll();
        }
    } elseif ($userRole === 'student') {
        // Students see their class timetable
        $stmt = $pdo->prepare("
            SELECT t.*, c.name as class_name, s.name as subject_name, 
                   u.first_name as teacher_first_name, u.last_name as teacher_last_name
            FROM timetable t
            JOIN classes c ON t.class_id = c.id
            JOIN subjects s ON t.subject_id = s.id
            JOIN staff st ON t.teacher_id = st.id
            JOIN users u ON st.user_id = u.id
            JOIN class_students cs ON c.id = cs.class_id
            JOIN students stu ON cs.student_id = stu.id
            WHERE stu.user_id = ? AND cs.is_current = TRUE
            ORDER BY 
                FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
                t.start_time
        ");
        $stmt->execute([$userId]);
        $timetableData = $stmt->fetchAll();
    } elseif ($userRole === 'parent') {
        // Parents see their children's timetables
        $stmt = $pdo->prepare("
            SELECT t.*, c.name as class_name, s.name as subject_name, 
                   u.first_name as teacher_first_name, u.last_name as teacher_last_name,
                   stu.first_name as student_first_name, stu.last_name as student_last_name
            FROM timetable t
            JOIN classes c ON t.class_id = c.id
            JOIN subjects s ON t.subject_id = s.id
            JOIN staff st ON t.teacher_id = st.id
            JOIN users u ON st.user_id = u.id
            JOIN class_students cs ON c.id = cs.class_id
            JOIN students std ON cs.student_id = std.id
            JOIN users stu ON std.user_id = stu.id
            JOIN parent_student ps ON std.id = ps.student_id
            JOIN parents p ON ps.parent_id = p.id
            WHERE p.user_id = ? AND cs.is_current = TRUE
            ORDER BY 
                FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
                t.start_time
        ");
        $stmt->execute([$userId]);
        $timetableData = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    $error = "Error fetching timetable: " . $e->getMessage();
    error_log("Timetable Error: " . $e->getMessage());
}

// Get classes for filter dropdown (admin/staff only)
$availableClasses = [];
if ($userRole === 'admin' || $userRole === 'staff') {
    try {
        $availableClasses = $pdo->query("
            SELECT c.* 
            FROM classes c 
            ORDER BY c.grade_level, c.name
        ")->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching classes: " . $e->getMessage());
    }
}

// Days of the week
$daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

// Define time slots for the timetable grid (8 AM to 4 PM, one-hour slots)
$timeSlots = [
    '08:00:00' => '08:00 AM',
    '09:00:00' => '09:00 AM',
    '10:00:00' => '10:00 AM',
    '11:00:00' => '11:00 AM',
    '12:00:00' => '12:00 PM',
    '13:00:00' => '01:00 PM',
    '14:00:00' => '02:00 PM',
    '15:00:00' => '03:00 PM',
    '16:00:00' => '04:00 PM'
];

// Organize timetable by class for parent view
$timetableByClass = [];
if ($userRole === 'parent') {
    foreach ($timetableData as $entry) {
        $classKey = $entry['class_name'];
        if (!isset($timetableByClass[$classKey])) {
            $timetableByClass[$classKey] = [];
        }
        $timetableByClass[$classKey][] = $entry;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Timetable</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .timetable {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }
        
        .timetable th, .timetable td {
            border: 1px solid #ddd;
            padding: 10px;
            text-align: center;
            vertical-align: top;
        }
        
        .timetable th {
            background-color: #f2f2f2;
            font-weight: bold;
        }
        
        .timetable tr:nth-child(even) {
            background-color: #f9f9f9;
        }
        
        .time-cell {
            font-weight: bold;
            background-color: #eaeaea;
            width: 120px;
        }
        
        .timetable-entry {
            background-color: #4CAF50;
            color: white;
            border-radius: 4px;
            padding: 8px;
            margin: 2px 0;
            text-align: left;
            font-size: 0.9em;
        }
        
        .timetable-controls {
            display: flex;
            justify-content: space-between;
            margin-bottom: 20px;
            align-items: center;
        }
        
        .class-filter {
            margin-bottom: 20px;
        }
        
        .day-header {
            background-color: #3f51b5;
            color: white;
            min-width: 150px;
        }
        
        .no-class {
            background-color: #f5f5f5;
            color: #999;
            font-style: italic;
            padding: 10px;
            font-size: 0.9em;
        }
        
        .timetable-entry small {
            display: block;
            font-size: 0.8em;
            opacity: 0.9;
            margin-top: 3px;
        }
        
        .time-slot-header {
            background-color: #e3f2fd;
            font-weight: bold;
        }
        
        .class-section {
            margin-bottom: 40px;
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 20px;
        }
        
        .class-section h3 {
            margin-top: 0;
            color: #3f51b5;
            border-bottom: 2px solid #3f51b5;
            padding-bottom: 10px;
        }
        
        .simple-timetable {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .day-section {
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 15px;
            background-color: #f9f9f9;
        }
        
        .day-section h4 {
            margin-top: 0;
            color: #3f51b5;
            border-bottom: 2px solid #3f51b5;
            padding-bottom: 5px;
        }
        
        .timetable-entry-simple {
            background-color: #4CAF50;
            color: white;
            border-radius: 4px;
            padding: 10px;
            margin: 5px 0;
            display: flex;
            flex-direction: column;
            gap: 3px;
        }
        
        .timetable-entry-simple strong {
            font-size: 1.1em;
        }
        
        .timetable-entry-simple span {
            font-size: 0.9em;
            opacity: 0.9;
        }
        
        @media print {
            .sidebar, .header, .timetable-controls, .class-filter, .btn {
                display: none !important;
            }
            
            .main-content {
                margin: 0 !important;
                padding: 0 !important;
            }
            
            .timetable {
                width: 100% !important;
                font-size: 12px !important;
            }
            
            .timetable th, .timetable td {
                padding: 5px !important;
            }
        }
    </style>
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">VIEW TIMETABLE</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <?php if ($userRole === 'admin'): ?>
                <li><a href="admin.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="admin-users.php"><i class="fas fa-users"></i> User Management</a></li>
                <li><a href="admin-classes-subjects.php"><i class="fas fa-book"></i> Classes & Subjects</a></li>
                <li><a href="staff.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
                <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
                <li><a href="timetable.php"><i class="fas fa-calendar-alt"></i> Manage Timetable</a></li>
                <li class="active"><a href="view_timetable.php"><i class="fas fa-eye"></i> View Timetable</a></li>
                <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <?php elseif ($userRole === 'staff'): ?>
                <li><a href="staff.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="marks.php"><i class="fas fa-edit"></i> Enter Marks</a></li>
                <li><a href="my-classes.php"><i class="fas fa-user-graduate"></i> My Classes</a></li>
                <li><a href="attendance.php"><i class="fas fa-clipboard-check"></i> Attendance</a></li>
                <li class="active"><a href="view_timetable.php"><i class="fas fa-calendar-alt"></i> View Timetable</a></li>
                <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
            <?php elseif ($userRole === 'student'): ?>
                <li><a href="student.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="my-grades.php"><i class="fas fa-file-alt"></i> My Grades</a></li>
                <li class="active"><a href="view_timetable.php"><i class="fas fa-calendar-alt"></i> My Timetable</a></li>
                <li><a href="my-attendance.php"><i class="fas fa-calendar-alt"></i> Attendance</a></li>
                <li><a href="my-subjects.php"><i class="fas fa-book"></i> Subjects</a></li>
            <?php elseif ($userRole === 'parent'): ?>
                <li><a href="parent.php"><i class="fas fa-home"></i> Dashboard</a></li>
                <li><a href="my-performance.php"><i class="fas fa-chart-line"></i> Performance</a></li>
                <li class="active"><a href="view_timetable.php"><i class="fas fa-calendar-alt"></i> Children's Timetable</a></li>
                <li><a href="view_report_cards.php"><i class="fas fa-file-alt"></i> Report Cards</a></li>
                <li><a href="school-calendar.php"><i class="fas fa-calendar-alt"></i> School Calendar</a></li>
            <?php endif; ?>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>
            <?php 
            if ($userRole === 'parent') {
                echo "Children's Timetable";
            } elseif ($userRole === 'student') {
                echo "My Class Timetable";
            } else {
                echo "School Timetable";
            }
            ?>
        </h1>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <div class="timetable-controls">
                <div class="view-options">
                    <button class="btn btn-primary" onclick="printTimetable()">
                        <i class="fas fa-print"></i> Print Timetable
                    </button>
                </div>
                
                <?php if (($userRole === 'admin' || $userRole === 'staff') && !empty($availableClasses)): ?>
                <div class="class-filter">
                    <form method="GET" class="form-inline">
                        <label for="class_id">Filter by Class:</label>
                        <select name="class_id" id="class_id" onchange="this.form.submit()">
                            <option value="">-- All Classes --</option>
                            <?php foreach ($availableClasses as $class): ?>
                                <option value="<?php echo $class['id']; ?>" 
                                    <?php if ($classFilter == $class['id']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($class['name'] . ' - Grade ' . $class['grade_level'] . ' ' . $class['section']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>
                <?php endif; ?>
            </div>
            
            <?php if (empty($timetableData)): ?>
                <div class="no-records">
                    <p>No timetable entries found.</p>
                    <?php if ($userRole === 'student'): ?>
                        <p>Your class may not have a timetable assigned yet. Please contact your teacher or administrator.</p>
                    <?php elseif ($userRole === 'parent'): ?>
                        <p>Your children's classes may not have timetables assigned yet.</p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                
                <?php if ($userRole === 'parent'): ?>
                    <!-- Parent view: Show timetable by child/class -->
                    <?php foreach ($timetableByClass as $className => $classTimetable): ?>
                        <div class="class-section">
                            <h3><?php echo htmlspecialchars($className); ?> Timetable</h3>
                            <div class="table-responsive">
                                <table class="timetable">
                                    <thead>
                                        <tr>
                                            <th class="time-slot-header">Time</th>
                                            <?php foreach ($daysOfWeek as $day): ?>
                                                <th class="day-header"><?php echo $day; ?></th>
                                            <?php endforeach; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $timeSlotKeys = array_keys($timeSlots);
                                        
                                        for ($i = 0; $i < count($timeSlotKeys) - 1; $i++):
                                            $currentTime = $timeSlotKeys[$i];
                                            $nextTime = $timeSlotKeys[$i + 1];
                                        ?>
                                            <tr>
                                                <td class="time-cell">
                                                    <?php echo $timeSlots[$currentTime] . ' - ' . $timeSlots[$nextTime]; ?>
                                                </td>
                                                
                                                <?php foreach ($daysOfWeek as $day): ?>
                                                    <td>
                                                        <?php
                                                        $hasClass = false;
                                                        
                                                        // Look for classes that occur during this time slot
                                                        foreach ($classTimetable as $entry):
                                                            if ($entry['day_of_week'] === $day) {
                                                                $entryStart = $entry['start_time'];
                                                                $entryEnd = $entry['end_time'];
                                                                
                                                                // Check if this entry overlaps with the current time slot
                                                                if ($entryStart < $nextTime && $entryEnd > $currentTime) {
                                                                    $hasClass = true;
                                                        ?>
                                                                    <div class="timetable-entry">
                                                                        <strong><?php echo htmlspecialchars($entry['subject_name']); ?></strong>
                                                                        <small>
                                                                            <?php echo htmlspecialchars($entry['teacher_first_name'] . ' ' . $entry['teacher_last_name']); ?>
                                                                            <?php if (!empty($entry['room'])): ?>
                                                                                • Room: <?php echo htmlspecialchars($entry['room']); ?>
                                                                            <?php endif; ?>
                                                                        </small>
                                                                    </div>
                                                        <?php
                                                                }
                                                            }
                                                        endforeach;
                                                        
                                                        if (!$hasClass): ?>
                                                            <div class="no-class">No Class</div>
                                                        <?php endif;
                                                        ?>
                                                    </td>
                                                <?php endforeach; ?>
                                            </tr>
                                        <?php endfor; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    
                <?php else: ?>
                    <!-- Standard grid view for admin, staff, and students -->
                    <div class="table-responsive">
                        <table class="timetable">
                            <thead>
                                <tr>
                                    <th class="time-slot-header">Time</th>
                                    <?php foreach ($daysOfWeek as $day): ?>
                                        <th class="day-header"><?php echo $day; ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $timeSlotKeys = array_keys($timeSlots);
                                
                                for ($i = 0; $i < count($timeSlotKeys) - 1; $i++):
                                    $currentTime = $timeSlotKeys[$i];
                                    $nextTime = $timeSlotKeys[$i + 1];
                                ?>
                                    <tr>
                                        <td class="time-cell">
                                            <?php echo $timeSlots[$currentTime] . ' - ' . $timeSlots[$nextTime]; ?>
                                        </td>
                                        
                                        <?php foreach ($daysOfWeek as $day): ?>
                                            <td>
                                                <?php
                                                $hasClass = false;
                                                
                                                // Look for classes that occur during this time slot
                                                foreach ($timetableData as $entry):
                                                    if ($entry['day_of_week'] === $day) {
                                                        $entryStart = $entry['start_time'];
                                                        $entryEnd = $entry['end_time'];
                                                        
                                                        // Check if this entry overlaps with the current time slot
                                                        if ($entryStart < $nextTime && $entryEnd > $currentTime) {
                                                            $hasClass = true;
                                                ?>
                                                            <div class="timetable-entry">
                                                                <strong><?php echo htmlspecialchars($entry['subject_name']); ?></strong>
                                                                <small>
                                                                    <?php 
                                                                    if ($userRole === 'admin' || $userRole === 'staff') {
                                                                        echo htmlspecialchars($entry['class_name']) . ' • ';
                                                                    }
                                                                    echo htmlspecialchars($entry['teacher_first_name'] . ' ' . $entry['teacher_last_name']); 
                                                                    ?>
                                                                    <?php if (!empty($entry['room'])): ?>
                                                                        • Room: <?php echo htmlspecialchars($entry['room']); ?>
                                                                    <?php endif; ?>
                                                                </small>
                                                            </div>
                                                <?php
                                                        }
                                                    }
                                                endforeach;
                                                
                                                if (!$hasClass): ?>
                                                    <div class="no-class">No Class</div>
                                                <?php endif;
                                                ?>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endfor; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                
                <!-- Alternative simple list view -->
                <div class="card" style="margin-top: 30px;">
                    <h3>Detailed Timetable View</h3>
                    <div class="simple-timetable">
                        <?php 
                        $groupedEntries = [];
                        foreach ($timetableData as $entry) {
                            $day = $entry['day_of_week'];
                            if (!isset($groupedEntries[$day])) {
                                $groupedEntries[$day] = [];
                            }
                            $groupedEntries[$day][] = $entry;
                        }
                        
                        foreach ($daysOfWeek as $day): 
                            if (isset($groupedEntries[$day])):
                        ?>
                            <div class="day-section">
                                <h4><?php echo $day; ?></h4>
                                <?php 
                                // Sort by start time
                                usort($groupedEntries[$day], function($a, $b) {
                                    return strcmp($a['start_time'], $b['start_time']);
                                });
                                
                                foreach ($groupedEntries[$day] as $entry): ?>
                                    <div class="timetable-entry-simple">
                                        <strong><?php echo htmlspecialchars($entry['subject_name']); ?></strong>
                                        <span><?php echo date('g:i A', strtotime($entry['start_time'])) . ' - ' . date('g:i A', strtotime($entry['end_time'])); ?></span>
                                        <span>Teacher: <?php echo htmlspecialchars($entry['teacher_first_name'] . ' ' . $entry['teacher_last_name']); ?></span>
                                        <?php if ($userRole === 'admin' || $userRole === 'staff'): ?>
                                            <span>Class: <?php echo htmlspecialchars($entry['class_name']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($entry['room'])): ?>
                                            <span>Room: <?php echo htmlspecialchars($entry['room']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php 
                            endif;
                        endforeach; 
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        function printTimetable() {
            window.print();
        }
        
        // Auto-refresh page every 5 minutes to get updated timetable
        setTimeout(function() {
            location.reload();
        }, 300000); // 5 minutes
    </script>
</body>
</html>