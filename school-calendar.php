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

// Event types - Moved to top to ensure it's always defined
$eventTypes = [
    'holiday' => 'Holiday',
    'exam' => 'Exam',
    'event' => 'School Event',
    'meeting' => 'Meeting',
    'deadline' => 'Deadline',
    'other' => 'Other'
];

// Handle form submissions (admin only)
if (($userRole === 'admin' || $userRole === 'staff') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Add new event
    if (isset($_POST['add_event'])) {
        $title = filter_var($_POST['title'], FILTER_SANITIZE_STRING);
        $description = filter_var($_POST['description'], FILTER_SANITIZE_STRING);
        $startDate = $_POST['start_date'];
        $endDate = !empty($_POST['end_date']) ? $_POST['end_date'] : $startDate;
        $eventType = filter_var($_POST['event_type'], FILTER_SANITIZE_STRING);
        $affectedGrade = !empty($_POST['affected_grade']) ? filter_var($_POST['affected_grade'], FILTER_VALIDATE_INT) : null;
        $affectedClass = !empty($_POST['affected_class']) ? filter_var($_POST['affected_class'], FILTER_VALIDATE_INT) : null;
        
        if (empty($title) || empty($startDate)) {
            $error = "Title and start date are required.";
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO calendar_events (title, description, start_date, end_date, event_type, affected_grade, affected_class, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                
                if ($stmt->execute([$title, $description, $startDate, $endDate, $eventType, $affectedGrade, $affectedClass, $userId])) {
                    $success = "Event added successfully.";
                } else {
                    $error = "Failed to add event.";
                }
            } catch (PDOException $e) {
                $error = "Error adding event: " . $e->getMessage();
            }
        }
    }
    
    // Update event
    if (isset($_POST['update_event'])) {
        $eventId = filter_var($_POST['event_id'], FILTER_VALIDATE_INT);
        $title = filter_var($_POST['title'], FILTER_SANITIZE_STRING);
        $description = filter_var($_POST['description'], FILTER_SANITIZE_STRING);
        $startDate = $_POST['start_date'];
        $endDate = !empty($_POST['end_date']) ? $_POST['end_date'] : $startDate;
        $eventType = filter_var($_POST['event_type'], FILTER_SANITIZE_STRING);
        $affectedGrade = !empty($_POST['affected_grade']) ? filter_var($_POST['affected_grade'], FILTER_VALIDATE_INT) : null;
        $affectedClass = !empty($_POST['affected_class']) ? filter_var($_POST['affected_class'], FILTER_VALIDATE_INT) : null;
        
        if ($eventId && !empty($title) && !empty($startDate)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE calendar_events 
                    SET title = ?, description = ?, start_date = ?, end_date = ?, event_type = ?, affected_grade = ?, affected_class = ?
                    WHERE id = ?
                ");
                
                if ($stmt->execute([$title, $description, $startDate, $endDate, $eventType, $affectedGrade, $affectedClass, $eventId])) {
                    $success = "Event updated successfully.";
                } else {
                    $error = "Failed to update event.";
                }
            } catch (PDOException $e) {
                $error = "Error updating event: " . $e->getMessage();
            }
        } else {
            $error = "Invalid event data.";
        }
    }
}

// Handle event deletion (admin only)
if (($userRole === 'admin' || $userRole === 'staff') && isset($_GET['delete_event'])) {
    $eventId = filter_var($_GET['delete_event'], FILTER_VALIDATE_INT);
    
    if ($eventId) {
        try {
            $stmt = $pdo->prepare("DELETE FROM calendar_events WHERE id = ?");
            if ($stmt->execute([$eventId])) {
                $success = "Event deleted successfully.";
            } else {
                $error = "Failed to delete event.";
            }
        } catch (PDOException $e) {
            $error = "Error deleting event: " . $e->getMessage();
        }
    }
}

// Get current month and year
$currentMonth = isset($_GET['month']) ? filter_var($_GET['month'], FILTER_VALIDATE_INT) : date('n');
$currentYear = isset($_GET['year']) ? filter_var($_GET['year'], FILTER_VALIDATE_INT) : date('Y');

// Validate month and year
if ($currentMonth < 1 || $currentMonth > 12) $currentMonth = date('n');
if ($currentYear < 2020 || $currentYear > 2030) $currentYear = date('Y');

// Calculate previous and next months
$prevMonth = $currentMonth - 1;
$prevYear = $currentYear;
if ($prevMonth < 1) {
    $prevMonth = 12;
    $prevYear--;
}

$nextMonth = $currentMonth + 1;
$nextYear = $currentYear;
if ($nextMonth > 12) {
    $nextMonth = 1;
    $nextYear++;
}

// Get first day of the month
$firstDayOfMonth = mktime(0, 0, 0, $currentMonth, 1, $currentYear);
$daysInMonth = date('t', $firstDayOfMonth);
$firstDayOfWeek = date('w', $firstDayOfMonth); // 0 = Sunday, 1 = Monday, etc.

// Adjust for Monday as first day of week
if ($firstDayOfWeek == 0) {
    $firstDayOfWeek = 6; // Sunday becomes 6 (if Monday is 0)
} else {
    $firstDayOfWeek--; // Monday becomes 0, Tuesday becomes 1, etc.
}

// Fetch events for the current month
try {
    $firstDay = date('Y-m-01', $firstDayOfMonth);
    $lastDay = date('Y-m-t', $firstDayOfMonth);
    
    // Base query
    $query = "
        SELECT ce.*, u.first_name, u.last_name, c.name as class_name
        FROM calendar_events ce
        LEFT JOIN users u ON ce.created_by = u.id
        LEFT JOIN classes c ON ce.affected_class = c.id
        WHERE (
            (ce.start_date BETWEEN ? AND ?) OR 
            (ce.end_date BETWEEN ? AND ?) OR 
            (ce.start_date <= ? AND ce.end_date >= ?)
        )
    ";
    
    // For students and parents, only show events for their grade/class
    if ($userRole === 'student') {
        // Get student's class and grade
        $stmt = $pdo->prepare("
            SELECT c.grade_level, c.id as class_id 
            FROM class_students cs 
            JOIN students s ON cs.student_id = s.id 
            JOIN classes c ON cs.class_id = c.id 
            WHERE s.user_id = ?
        ");
        $stmt->execute([$userId]);
        $studentInfo = $stmt->fetch();
        
        if ($studentInfo) {
            $query .= " AND (ce.affected_grade IS NULL OR ce.affected_grade = ? OR ce.affected_class = ?)";
            $params = [$firstDay, $lastDay, $firstDay, $lastDay, $firstDay, $lastDay, $studentInfo['grade_level'], $studentInfo['class_id']];
        } else {
            $query .= " AND ce.affected_grade IS NULL";
            $params = [$firstDay, $lastDay, $firstDay, $lastDay, $firstDay, $lastDay];
        }
    } elseif ($userRole === 'parent') {
        // FIXED: Simplified query for parents that doesn't reference non-existent parents table
        $query .= " AND (ce.affected_grade IS NULL OR ce.affected_grade IN (
            SELECT c.grade_level 
            FROM class_students cs 
            JOIN students s ON cs.student_id = s.id 
            JOIN classes c ON cs.class_id = c.id 
            WHERE s.parent_id = ?
        ) OR ce.affected_class IN (
            SELECT c.id 
            FROM class_students cs 
            JOIN students s ON cs.student_id = s.id 
            JOIN classes c ON cs.class_id = c.id 
            WHERE s.parent_id = ?
        ))";
        $params = [$firstDay, $lastDay, $firstDay, $lastDay, $firstDay, $lastDay, $userId, $userId];
    } else {
        $params = [$firstDay, $lastDay, $firstDay, $lastDay, $firstDay, $lastDay];
    }
    
    $query .= " ORDER BY ce.start_date, ce.title";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $events = $stmt->fetchAll();
    
    // Organize events by day for easy display
    $eventsByDay = [];
    foreach ($events as $event) {
        $start = new DateTime($event['start_date']);
        $end = new DateTime($event['end_date']);
        $interval = DateInterval::createFromDateString('1 day');
        $period = new DatePeriod($start, $interval, $end->modify('+1 day'));
        
        foreach ($period as $day) {
            $dayStr = $day->format('Y-m-d');
            $eventsByDay[$dayStr][] = $event;
        }
    }
} catch (PDOException $e) {
    $error = "Error fetching events: " . $e->getMessage();
    $events = [];
    $eventsByDay = [];
}

// Get available classes for dropdown (admin/staff only)
$availableClasses = [];
if ($userRole === 'admin' || $userRole === 'staff') {
    try {
        $availableClasses = $pdo->query("
            SELECT id, name, grade_level, section 
            FROM classes 
            ORDER BY grade_level, name
        ")->fetchAll();
    } catch (PDOException $e) {
        $error = "Error fetching classes: " . $e->getMessage();
    }
}

// Get event for editing if requested
$editEvent = null;
if (($userRole === 'admin' || $userRole === 'staff') && isset($_GET['edit_event'])) {
    $eventId = filter_var($_GET['edit_event'], FILTER_VALIDATE_INT);
    if ($eventId) {
        try {
            $stmt = $pdo->prepare("
                SELECT ce.*, u.first_name, u.last_name 
                FROM calendar_events ce
                LEFT JOIN users u ON ce.created_by = u.id
                WHERE ce.id = ?
            ");
            $stmt->execute([$eventId]);
            $editEvent = $stmt->fetch();
        } catch (PDOException $e) {
            $error = "Error fetching event: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Calendar</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .calendar-container {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }
        
        .calendar {
            flex: 2;
            min-width: 300px;
        }
        
        .calendar-sidebar {
            flex: 1;
            min-width: 250px;
        }
        
        .calendar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .calendar-nav {
            display: flex;
            gap: 10px;
        }
        
        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 1px;
            background-color: #ddd;
            border: 1px solid #ddd;
        }
        
        .calendar-day-header {
            background-color: #3f51b5;
            color: white;
            text-align: center;
            padding: 10px;
            font-weight: bold;
        }
        
        .calendar-day {
            background-color: white;
            min-height: 100px;
            padding: 5px;
            position: relative;
        }
        
        .calendar-day.other-month {
            background-color: #f9f9f9;
            color: #999;
        }
        
        .calendar-day.today {
            background-color: #e3f2fd;
        }
        
        .day-number {
            font-weight: bold;
            margin-bottom: 5px;
        }
        
        .event-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .event-item {
            font-size: 12px;
            padding: 2px 4px;
            margin-bottom: 2px;
            border-radius: 3px;
            cursor: pointer;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .event-type-holiday { background-color: #ffcdd2; color: #c62828; }
        .event-type-exam { background-color: #c8e6c9; color: #388e3c; }
        .event-type-event { background-color: #bbdefb; color: #1976d2; }
        .event-type-meeting { background-color: #e1bee7; color: #7b1fa2; }
        .event-type-deadline { background-color: #ffecb3; color: #ffa000; }
        .event-type-other { background-color: #d7ccc8; color: #5d4037; }
        
        .event-dot {
            display: inline-block;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            margin-right: 4px;
        }
        
        .event-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        
        .event-modal-content {
            background-color: white;
            padding: 20px;
            border-radius: 5px;
            width: 90%;
            max-width: 500px;
            max-height: 80vh;
            overflow-y: auto;
        }
        
        .event-filters {
            margin-bottom: 20px;
        }
        
        .filter-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            margin-bottom: 10px;
        }
        
        .filter-btn {
            padding: 5px 10px;
            border: 1px solid #ddd;
            background-color: #f5f5f5;
            border-radius: 3px;
            cursor: pointer;
        }
        
        .filter-btn.active {
            background-color: #3f51b5;
            color: white;
            border-color: #3f51b5;
        }
        
        @media (max-width: 768px) {
            .calendar-container {
                flex-direction: column;
            }
        }
        
        .debug-info {
            background-color: #f8f9fa;
            border-left: 4px solid #dc3545;
            padding: 10px;
            margin: 10px 0;
            font-family: monospace;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">SCHOOL CALENDAR</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="admin-dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="admin.php"><i class="fas fa-users"></i> User Management</a></li>
            <li><a href="admin-classes-subjects.php"><i class="fas fa-book"></i> Classes & Subjects</a></li>
            <li><a href="staff.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="timetable.php"><i class="fas fa-calendar-alt"></i> Timetable</a></li>
            <li class="active"><a href="school-calendar.php"><i class="fas fa-calendar-day"></i> School Calendar</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
            <li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>School Calendar</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="calendar-container">
            <div class="calendar">
                <div class="calendar-header">
                    <h2><?php echo date('F Y', $firstDayOfMonth); ?></h2>
                    <div class="calendar-nav">
                        <a href="school-calendar.php?month=<?php echo $prevMonth; ?>&year=<?php echo $prevYear; ?>" class="btn btn-secondary">
                            <i class="fas fa-chevron-left"></i> Prev
                        </a>
                        <a href="school-calendar.php?month=<?php echo date('n'); ?>&year=<?php echo date('Y'); ?>" class="btn btn-secondary">
                            Today
                        </a>
                        <a href="school-calendar.php?month=<?php echo $nextMonth; ?>&year=<?php echo $nextYear; ?>" class="btn btn-secondary">
                            Next <i class="fas fa-chevron-right"></i>
                        </a>
                    </div>
                </div>
                
                <div class="calendar-grid">
                    <!-- Day headers -->
                    <div class="calendar-day-header">Monday</div>
                    <div class="calendar-day-header">Tuesday</div>
                    <div class="calendar-day-header">Wednesday</div>
                    <div class="calendar-day-header">Thursday</div>
                    <div class="calendar-day-header">Friday</div>
                    <div class="calendar-day-header">Saturday</div>
                    <div class="calendar-day-header">Sunday</div>
                    
                    <!-- Empty days before the first day of the month -->
                    <?php for ($i = 0; $i < $firstDayOfWeek; $i++): ?>
                        <div class="calendar-day other-month"></div>
                    <?php endfor; ?>
                    
                    <!-- Days of the month -->
                    <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                        <?php
                        $currentDate = sprintf('%04d-%02d-%02d', $currentYear, $currentMonth, $day);
                        $isToday = ($currentDate == date('Y-m-d'));
                        $dayEvents = $eventsByDay[$currentDate] ?? [];
                        ?>
                        <div class="calendar-day <?php echo $isToday ? 'today' : ''; ?>">
                            <div class="day-number"><?php echo $day; ?></div>
                            <ul class="event-list">
                                <?php foreach ($dayEvents as $event): ?>
                                    <li class="event-item event-type-<?php echo $event['event_type']; ?>" 
                                        onclick="showEventDetails(<?php echo htmlspecialchars(json_encode($event), ENT_QUOTES, 'UTF-8'); ?>)">
                                        <span class="event-dot"></span>
                                        <?php echo htmlspecialchars($event['title']); ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endfor; ?>
                    
                    <!-- Empty days after the last day of the month -->
                    <?php
                    $totalCells = $firstDayOfWeek + $daysInMonth;
                    $remainingCells = 42 - $totalCells; // 6 rows x 7 days
                    if ($remainingCells > 0) {
                        for ($i = 0; $i < $remainingCells; $i++) {
                            echo '<div class="calendar-day other-month"></div>';
                        }
                    }
                    ?>
                </div>
            </div>
            
            <div class="calendar-sidebar">
                <?php if ($userRole === 'admin' || $userRole === 'staff'): ?>
                <div class="card">
                    <h3><?php echo $editEvent ? 'Edit Event' : 'Add New Event'; ?></h3>
                    <form method="POST" class="form">
                        <?php if ($editEvent): ?>
                            <input type="hidden" name="event_id" value="<?php echo $editEvent['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-group">
                            <label for="title">Event Title *</label>
                            <input type="text" id="title" name="title" 
                                   value="<?php echo $editEvent ? htmlspecialchars($editEvent['title']) : ''; ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="description">Description</label>
                            <textarea id="description" name="description" rows="3"><?php 
                                echo $editEvent ? htmlspecialchars($editEvent['description']) : ''; 
                            ?></textarea>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="start_date">Start Date *</label>
                                <input type="date" id="start_date" name="start_date" 
                                       value="<?php echo $editEvent ? $editEvent['start_date'] : ''; ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="end_date">End Date</label>
                                <input type="date" id="end_date" name="end_date" 
                                       value="<?php echo $editEvent ? $editEvent['end_date'] : ''; ?>">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="event_type">Event Type *</label>
                                <select id="event_type" name="event_type" required>
                                    <option value="">-- Select Type --</option>
                                    <?php foreach ($eventTypes as $value => $label): ?>
                                        <option value="<?php echo $value; ?>" 
                                            <?php echo ($editEvent && $editEvent['event_type'] === $value) ? 'selected' : ''; ?>>
                                            <?php echo $label; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="affected_grade">Affected Grade</label>
                                <select id="affected_grade" name="affected_grade">
                                    <option value="">-- All Grades --</option>
                                    <?php for ($i = 1; $i <= 12; $i++): ?>
                                        <option value="<?php echo $i; ?>" 
                                            <?php echo ($editEvent && $editEvent['affected_grade'] == $i) ? 'selected' : ''; ?>>
                                            Grade <?php echo $i; ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="affected_class">Affected Class</label>
                            <select id="affected_class" name="affected_class">
                                <option value="">-- All Classes --</option>
                                <?php foreach ($availableClasses as $class): ?>
                                    <option value="<?php echo $class['id']; ?>" 
                                        <?php echo ($editEvent && $editEvent['affected_class'] == $class['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($class['name'] . ' - Grade ' . $class['grade_level']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-buttons">
                            <button type="submit" name="<?php echo $editEvent ? 'update_event' : 'add_event'; ?>" class="btn btn-primary">
                                <?php echo $editEvent ? 'Update Event' : 'Add Event'; ?>
                            </button>
                            
                            <?php if ($editEvent): ?>
                                <a href="school-calendar.php?month=<?php echo $currentMonth; ?>&year=<?php echo $currentYear; ?>" class="btn btn-secondary">
                                    Cancel
                                </a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
                
                <div class="card">
                    <h3>Upcoming Events</h3>
                    <?php
                    try {
                        $today = date('Y-m-d');
                        $upcomingQuery = "
                            SELECT title, start_date, event_type 
                            FROM calendar_events 
                            WHERE start_date >= ? 
                            ORDER BY start_date 
                            LIMIT 5
                        ";
                        $stmt = $pdo->prepare($upcomingQuery);
                        $stmt->execute([$today]);
                        $upcomingEvents = $stmt->fetchAll();
                    } catch (PDOException $e) {
                        $upcomingEvents = [];
                    }
                    ?>
                    
                    <?php if (!empty($upcomingEvents)): ?>
                        <ul class="event-list">
                            <?php foreach ($upcomingEvents as $event): ?>
                                <li class="event-item event-type-<?php echo $event['event_type']; ?>">
                                    <span class="event-dot"></span>
                                    <strong><?php echo date('M j', strtotime($event['start_date'])); ?>:</strong>
                                    <?php echo htmlspecialchars($event['title']); ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p>No upcoming events.</p>
                    <?php endif; ?>
                </div>
                
                <div class="card">
                    <h3>Event Legend</h3>
                    <ul class="event-list">
                        <?php foreach ($eventTypes as $value => $label): ?>
                            <li class="event-item event-type-<?php echo $value; ?>">
                                <span class="event-dot"></span>
                                <?php echo $label; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Event Details Modal -->
    <div id="eventModal" class="event-modal">
        <div class="event-modal-content">
            <h3 id="modalEventTitle"></h3>
            <p><strong>Date:</strong> <span id="modalEventDate"></span></p>
            <p><strong>Type:</strong> <span id="modalEventType"></span></p>
            <p id="modalEventDescription"></p>
            <p id="modalEventAudience"></p>
            <p><em>Created by: <span id="modalEventCreator"></span></em></p>
            
            <?php if ($userRole === 'admin' || $userRole === 'staff'): ?>
            <div class="form-buttons">
                <a href="#" id="modalEditLink" class="btn btn-secondary">Edit</a>
                <a href="#" id="modalDeleteLink" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete this event?')">Delete</a>
            </div>
            <?php endif; ?>
            
            <button onclick="closeEventModal()" class="btn btn-secondary">Close</button>
        </div>
    </div>
    
    <script>
        function showEventDetails(event) {
            const modal = document.getElementById('eventModal');
            const startDate = new Date(event.start_date);
            const endDate = new Date(event.end_date);
            
            // Format date range
            let dateText = startDate.toLocaleDateString();
            if (event.end_date && event.end_date !== event.start_date) {
                dateText += ' to ' + endDate.toLocaleDateString();
            }
            
            // Set modal content
            document.getElementById('modalEventTitle').textContent = event.title;
            document.getElementById('modalEventDate').textContent = dateText;
            document.getElementById('modalEventType').textContent = 
                document.querySelector(`#event_type option[value="${event.event_type}"]`).textContent;
            document.getElementById('modalEventDescription').textContent = event.description || 'No description provided.';
            document.getElementById('modalEventCreator').textContent = 
                (event.first_name && event.last_name) ? `${event.first_name} ${event.last_name}` : 'Unknown';
            
            // Set audience information
            let audienceText = 'Audience: All';
            if (event.affected_grade && event.affected_class && event.class_name) {
                audienceText = `Audience: Grade ${event.affected_grade}, ${event.class_name}`;
            } else if (event.affected_grade) {
                audienceText = `Audience: Grade ${event.affected_grade}`;
            } else if (event.affected_class && event.class_name) {
                audienceText = `Audience: ${event.class_name}`;
            }
            document.getElementById('modalEventAudience').textContent = audienceText;
            
            // Set edit and delete links for admin/staff
            <?php if ($userRole === 'admin' || $userRole === 'staff'): ?>
            document.getElementById('modalEditLink').href = 
                `school-calendar.php?month=<?php echo $currentMonth; ?>&year=<?php echo $currentYear; ?>&edit_event=${event.id}`;
            document.getElementById('modalDeleteLink').href = 
                `school-calendar.php?month=<?php echo $currentMonth; ?>&year=<?php echo $currentYear; ?>&delete_event=${event.id}`;
            <?php endif; ?>
            
            // Show modal
            modal.style.display = 'flex';
        }
        
        function closeEventModal() {
            document.getElementById('eventModal').style.display = 'none';
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('eventModal');
            if (event.target === modal) {
                closeEventModal();
            }
        };
        
        // Set end date to start date if empty
        document.addEventListener('DOMContentLoaded', function() {
            const startDateInput = document.getElementById('start_date');
            const endDateInput = document.getElementById('end_date');
            
            if (startDateInput && endDateInput) {
                startDateInput.addEventListener('change', function() {
                    if (!endDateInput.value) {
                        endDateInput.value = this.value;
                    }
                });
            }
            
            // Set today's date as default for new events
            if (startDateInput && !startDateInput.value && !<?php echo $editEvent ? 'true' : 'false'; ?>) {
                startDateInput.value = new Date().toISOString().split('T')[0];
            }
        });
    </script>
</body>
</html>