<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Initialize messages
$success = '';
$error = '';

// Get user role and ID
$userId = $_SESSION['user_id'];
$userRole = $_SESSION['role'];

// Determine what timetable data to show based on user role
$timetableData = [];
$availableClasses = [];
$availableTeachers = [];
$availableSubjects = [];

// Get available classes, teachers, and subjects for admin/staff
if ($userRole === 'admin' || $userRole === 'staff') {
    try {
        // Get classes
        $availableClasses = $pdo->query("
            SELECT c.*, u.first_name, u.last_name 
            FROM classes c 
            LEFT JOIN staff s ON c.teacher_id = s.id 
            LEFT JOIN users u ON s.user_id = u.id 
            ORDER BY c.grade_level, c.name
        ")->fetchAll();
        
        // Get teachers - FIXED: Select staff.id instead of users.id
        $availableTeachers = $pdo->query("
            SELECT s.id as staff_id, u.id as user_id, u.first_name, u.last_name, s.staff_id as staff_code, s.department 
            FROM users u 
            JOIN staff s ON u.id = s.user_id 
            WHERE u.role = 'staff' AND u.is_approved = TRUE 
            ORDER BY u.first_name, u.last_name
        ")->fetchAll();
        
        // Get subjects
        $availableSubjects = $pdo->query("
            SELECT * FROM subjects ORDER BY name
        ")->fetchAll();
    } catch (PDOException $e) {
        $error = "Error fetching data: " . $e->getMessage();
    }
}

// Handle timetable creation/update (admin/staff only)
if (($userRole === 'admin' || $userRole === 'staff') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_timetable_entry'])) {
        $classId = filter_var($_POST['class_id'], FILTER_VALIDATE_INT);
        $subjectId = filter_var($_POST['subject_id'], FILTER_VALIDATE_INT);
        $teacherId = filter_var($_POST['teacher_id'], FILTER_VALIDATE_INT); // This should be staff.id
        $dayOfWeek = filter_var($_POST['day_of_week'], FILTER_SANITIZE_STRING);
        $startTime = $_POST['start_time'];
        $endTime = $_POST['end_time'];
        $room = filter_var($_POST['room'], FILTER_SANITIZE_STRING);
        
        // Debug: Check the received values
        error_log("Timetable Entry Attempt: class_id=$classId, subject_id=$subjectId, teacher_id=$teacherId, day=$dayOfWeek, start=$startTime, end=$endTime");
        
        if ($classId && $subjectId && $teacherId && $dayOfWeek && $startTime && $endTime) {
            try {
                // Check for time conflicts
                $stmt = $pdo->prepare("
                    SELECT id FROM timetable 
                    WHERE class_id = ? AND day_of_week = ? 
                    AND (
                        (start_time <= ? AND end_time > ?) OR 
                        (start_time < ? AND end_time >= ?) OR
                        (start_time >= ? AND end_time <= ?)
                    )
                ");
                $stmt->execute([$classId, $dayOfWeek, $startTime, $startTime, $endTime, $endTime, $startTime, $endTime]);
                
                if ($stmt->fetch()) {
                    $error = "Time conflict: Another class is scheduled at this time.";
                } else {
                    // Check if teacher is available
                    $stmt = $pdo->prepare("
                        SELECT id FROM timetable 
                        WHERE teacher_id = ? AND day_of_week = ? 
                        AND (
                            (start_time <= ? AND end_time > ?) OR 
                            (start_time < ? AND end_time >= ?) OR
                            (start_time >= ? AND end_time <= ?)
                        )
                    ");
                    $stmt->execute([$teacherId, $dayOfWeek, $startTime, $startTime, $endTime, $endTime, $startTime, $endTime]);
                    
                    if ($stmt->fetch()) {
                        $error = "Teacher is not available at this time.";
                    } else {
                        // Insert new timetable entry
                        $stmt = $pdo->prepare("
                            INSERT INTO timetable (class_id, subject_id, teacher_id, day_of_week, start_time, end_time, room)
                            VALUES (?, ?, ?, ?, ?, ?, ?)
                        ");
                        
                        if ($stmt->execute([$classId, $subjectId, $teacherId, $dayOfWeek, $startTime, $endTime, $room])) {
                            $success = "Timetable entry added successfully.";
                            // Refresh the page to show the new entry
                            header("Location: timetable.php?success=Timetable+entry+added+successfully");
                            exit();
                        } else {
                            $error = "Failed to add timetable entry.";
                        }
                    }
                }
            } catch (PDOException $e) {
                $error = "Error adding timetable entry: " . $e->getMessage();
                error_log("PDO Error: " . $e->getMessage());
            }
        } else {
            $error = "Please fill all required fields.";
            // Debug which fields are missing
            $missing = [];
            if (!$classId) $missing[] = "Class";
            if (!$subjectId) $missing[] = "Subject";
            if (!$teacherId) $missing[] = "Teacher";
            if (!$dayOfWeek) $missing[] = "Day of Week";
            if (!$startTime) $missing[] = "Start Time";
            if (!$endTime) $missing[] = "End Time";
            error_log("Missing fields: " . implode(", ", $missing));
        }
    }
}

// Handle deletion of timetable entry
if (isset($_GET['delete_entry'])) {
    $entryId = filter_var($_GET['delete_entry'], FILTER_VALIDATE_INT);
    
    if ($entryId && $userRole === 'admin') {
        try {
            $stmt = $pdo->prepare("DELETE FROM timetable WHERE id = ?");
            if ($stmt->execute([$entryId])) {
                $success = "Timetable entry deleted successfully.";
                header("Location: timetable.php?success=Timetable+entry+deleted+successfully");
                exit();
            } else {
                $error = "Failed to delete timetable entry.";
            }
        } catch (PDOException $e) {
            $error = "Error deleting timetable entry: " . $e->getMessage();
        }
    }
}

// Fetch timetable data based on user role
try {
    if ($userRole === 'admin' || $userRole === 'staff') {
        // Admin and staff can view all timetables - FIXED: Use correct table aliases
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
    } elseif ($userRole === 'student') {
        // Students see their class timetable
        $stmt = $pdo->prepare("
            SELECT t.*, c.name as class_name, s.name as subject_name, 
                   u.first_name, u.last_name
            FROM timetable t
            JOIN classes c ON t.class_id = c.id
            JOIN subjects s ON t.subject_id = s.id
            JOIN staff st ON t.teacher_id = st.id
            JOIN users u ON st.user_id = u.id
            JOIN class_students cs ON c.id = cs.class_id
            JOIN students stu ON cs.student_id = stu.id
            WHERE stu.user_id = ?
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
                   u.first_name, u.last_name, stu.first_name as student_first_name, stu.last_name as student_last_name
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
            WHERE p.user_id = ?
            ORDER BY 
                FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
                t.start_time
        ");
        $stmt->execute([$userId]);
        $timetableData = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    $error = "Error fetching timetable: " . $e->getMessage();
}

// Check for success message from redirect
if (isset($_GET['success'])) {
    $success = urldecode($_GET['success']);
}

// Days of the week for dropdown
$daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

// Organize timetable data by day and time for easier display
$organizedTimetable = [];
foreach ($timetableData as $entry) {
    $day = $entry['day_of_week'];
    $startTime = $entry['start_time'];
    
    if (!isset($organizedTimetable[$day])) {
        $organizedTimetable[$day] = [];
    }
    
    $organizedTimetable[$day][$startTime] = $entry;
}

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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Timetable Management</title>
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
        }
        
        .timetable-controls {
            display: flex;
            justify-content: space-between;
            margin-bottom: 20px;
        }
        
        .view-options {
            display: flex;
            gap: 10px;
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
        }
        
        .break-slot {
            background-color: #ffeb3b;
            font-weight: bold;
        }
        
        .lunch-slot {
            background-color: #ff9800;
            font-weight: bold;
            color: white;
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
    </style>
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">TIMETABLE MANAGEMENT</div>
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
            <li><a href="staff.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li class="active"><a href="timetable.php"><i class="fas fa-calendar-alt"></i> Timetable</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
            <li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Timetable Management</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($userRole === 'admin' || $userRole === 'staff'): ?>
        <div class="card">
            <h2>Add New Timetable Entry</h2>
            <form method="POST" class="form">
                <div class="form-row">
                    <div class="form-group">
                        <label for="class_id">Class *</label>
                        <select name="class_id" id="class_id" required>
                            <option value="">-- Select Class --</option>
                            <?php foreach ($availableClasses as $class): ?>
                                <option value="<?php echo $class['id']; ?>">
                                    <?php echo htmlspecialchars($class['name'] . ' - Grade ' . $class['grade_level'] . ' ' . $class['section']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="subject_id">Subject *</label>
                        <select name="subject_id" id="subject_id" required>
                            <option value="">-- Select Subject --</option>
                            <?php foreach ($availableSubjects as $subject): ?>
                                <option value="<?php echo $subject['id']; ?>">
                                    <?php echo htmlspecialchars($subject['name'] . ' (' . $subject['subject_code'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="teacher_id">Teacher *</label>
                        <select name="teacher_id" id="teacher_id" required>
                            <option value="">-- Select Teacher --</option>
                            <?php foreach ($availableTeachers as $teacher): ?>
                                <!-- FIXED: Use staff_id instead of user id -->
                                <option value="<?php echo $teacher['staff_id']; ?>">
                                    <?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name'] . ' (' . $teacher['staff_code'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="day_of_week">Day of Week *</label>
                        <select name="day_of_week" id="day_of_week" required>
                            <option value="">-- Select Day --</option>
                            <?php foreach ($daysOfWeek as $day): ?>
                                <option value="<?php echo $day; ?>"><?php echo $day; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="start_time">Start Time *</label>
                        <select name="start_time" id="start_time" required>
                            <option value="">-- Select Start Time --</option>
                            <option value="08:00:00">08:00 AM</option>
                            <option value="09:00:00">09:00 AM</option>
                            <option value="10:00:00">10:00 AM</option>
                            <option value="11:00:00">11:00 AM</option>
                            <option value="12:00:00">12:00 PM</option>
                            <option value="13:00:00">01:00 PM</option>
                            <option value="14:00:00">02:00 PM</option>
                            <option value="15:00:00">03:00 PM</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="end_time">End Time *</label>
                        <select name="end_time" id="end_time" required>
                            <option value="">-- Select End Time --</option>
                            <option value="09:00:00">09:00 AM</option>
                            <option value="10:00:00">10:00 AM</option>
                            <option value="11:00:00">11:00 AM</option>
                            <option value="12:00:00">12:00 PM</option>
                            <option value="13:00:00">01:00 PM</option>
                            <option value="14:00:00">02:00 PM</option>
                            <option value="15:00:00">03:00 PM</option>
                            <option value="16:00:00">04:00 PM</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="room">Room</label>
                        <input type="text" name="room" id="room" placeholder="Room number">
                    </div>
                </div>
                
                <div class="form-buttons">
                    <button type="submit" name="add_timetable_entry" class="btn btn-primary">Add Entry</button>
                </div>
            </form>
        </div>
        <?php endif; ?>
        
        <div class="card">
            <h2>Class Timetable</h2>
            
            <?php if (empty($timetableData)): ?>
                <p>No timetable entries found.</p>
            <?php else: ?>
                <div class="timetable-controls">
                    <div class="view-options">
                        <button class="btn btn-primary" onclick="printTimetable()">
                            <i class="fas fa-print"></i> Print Timetable
                        </button>
                    </div>
                </div>
                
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
                                                                <?php echo htmlspecialchars($entry['teacher_first_name'] . ' ' . $entry['teacher_last_name']); ?>
                                                                <?php if (!empty($entry['room'])): ?>
                                                                    • Room: <?php echo htmlspecialchars($entry['room']); ?>
                                                                <?php endif; ?>
                                                                <br><?php echo date('g:i A', strtotime($entryStart)) . ' - ' . date('g:i A', strtotime($entryEnd)); ?>
                                                            </small>
                                                            <?php if ($userRole === 'admin'): ?>
                                                                <br>
                                                                <a href="timetable.php?delete_entry=<?php echo $entry['id']; ?>" 
                                                                   class="btn btn-sm btn-danger" 
                                                                   onclick="return confirm('Are you sure you want to delete this timetable entry?')">
                                                                    <i class="fas fa-trash"></i> Delete
                                                                </a>
                                                            <?php endif; ?>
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
                
                <!-- Alternative simple list view -->
                <div class="card" style="margin-top: 30px;">
                    <h3>All Timetable Entries</h3>
                    <div class="simple-timetable">
                        <?php foreach ($daysOfWeek as $day): ?>
                            <div class="day-section">
                                <h4><?php echo $day; ?></h4>
                                <?php
                                $dayEntries = array_filter($timetableData, function($entry) use ($day) {
                                    return $entry['day_of_week'] === $day;
                                });
                                
                                if (empty($dayEntries)): ?>
                                    <p>No classes scheduled</p>
                                <?php else: ?>
                                    <?php 
                                    // Sort by start time
                                    usort($dayEntries, function($a, $b) {
                                        return strcmp($a['start_time'], $b['start_time']);
                                    });
                                    
                                    foreach ($dayEntries as $entry): ?>
                                        <div class="timetable-entry-simple">
                                            <strong><?php echo htmlspecialchars($entry['subject_name']); ?></strong>
                                            <span><?php echo date('g:i A', strtotime($entry['start_time'])) . ' - ' . date('g:i A', strtotime($entry['end_time'])); ?></span>
                                            <span>Teacher: <?php echo htmlspecialchars($entry['teacher_first_name'] . ' ' . $entry['teacher_last_name']); ?></span>
                                            <?php if (!empty($entry['room'])): ?>
                                                <span>Room: <?php echo htmlspecialchars($entry['room']); ?></span>
                                            <?php endif; ?>
                                            <?php if ($userRole === 'admin'): ?>
                                                <a href="timetable.php?delete_entry=<?php echo $entry['id']; ?>" 
                                                   class="btn btn-sm btn-danger" 
                                                   onclick="return confirm('Are you sure you want to delete this timetable entry?')">
                                                    <i class="fas fa-trash"></i> Delete
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        function printTimetable() {
            window.print();
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            // Time validation
            const startTimeInput = document.getElementById('start_time');
            const endTimeInput = document.getElementById('end_time');
            
            if (startTimeInput && endTimeInput) {
                startTimeInput.addEventListener('change', function() {
                    if (endTimeInput.value && this.value >= endTimeInput.value) {
                        alert('Start time must be before end time.');
                        this.value = '';
                    }
                });
                
                endTimeInput.addEventListener('change', function() {
                    if (startTimeInput.value && this.value <= startTimeInput.value) {
                        alert('End time must be after start time.');
                        this.value = '';
                    }
                });
            }
        });
    </script>
    
    <style>
        .simple-timetable {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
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
            .sidebar, .header, .card:first-child, .timetable-controls {
                display: none !important;
            }
            
            .main-content {
                margin: 0 !important;
                padding: 0 !important;
            }
            
            .timetable {
                width: 100% !important;
            }
        }
    </style>
</body>
</html>