<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Check if user has permission to send notifications
if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff') {
    header('Location: ' . ($_SESSION['role'] === 'student' ? 'student.php' : 'parent.php'));
    exit();
}

// Initialize variables
$success = '';
$error = '';
$users = [];

// Get all users for the recipient dropdown
try {
    $stmt = $pdo->prepare("SELECT id, first_name, last_name, role FROM users WHERE id != ? ORDER BY role, first_name, last_name");
    $stmt->execute([$_SESSION['user_id']]);
    $users = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching users: " . $e->getMessage());
    $error = "Error loading user list. Please try again.";
}

// Handle send notification action
if (isset($_POST['send_notification'])) {
    $recipient_ids = $_POST['recipient_ids'] ?? [];
    $title = trim($_POST['title']);
    $message = trim($_POST['message']);
    
    // Validate inputs
    if (empty($recipient_ids)) {
        $error = "Please select at least one recipient.";
    } elseif (empty($title)) {
        $error = "Please enter a title for the notification.";
    } elseif (empty($message)) {
        $error = "Please enter a message for the notification.";
    } else {
        try {
            $count = 0;
            // Updated query to match your database structure
            $stmt = $pdo->prepare("INSERT INTO notifications (recipient_id, sender_id, user_id, title, message, type, is_read, created_at) VALUES (?, ?, ?, ?, ?, 'message', FALSE, NOW())");
            
            foreach ($recipient_ids as $recipient_id) {
                $stmt->execute([$recipient_id, $_SESSION['user_id'], $_SESSION['user_id'], $title, $message]);
                if ($stmt->rowCount() > 0) {
                    $count++;
                }
            }
            
            if ($count > 0) {
                $success = "Notification sent successfully to $count recipient(s)!";
                
                // Clear form fields
                $title = '';
                $message = '';
                $recipient_ids = [];
            } else {
                $error = "Failed to send notification. Please try again.";
            }
        } catch (PDOException $e) {
            error_log("Error sending notification: " . $e->getMessage());
            $error = "Error sending notification: " . $e->getMessage();
        }
    }
}

// Get unread notifications count for badge
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE recipient_id = ? AND is_read = FALSE");
    $stmt->execute([$_SESSION['user_id']]);
    $unreadCount = $stmt->fetchColumn();
} catch (PDOException $e) {
    error_log("Error fetching unread count: " . $e->getMessage());
    $unreadCount = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Send Notification</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f4f4f4;
            color: #333;
        }
        
        .header {
            background-color: #2c3e50;
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            height: 12%;
            box-sizing: border-box;
        }
        
        .logo {
            font-size: 24px;
            font-weight: bold;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .user-info img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            border: 2px solid white;
        }
        
        .logout-btn {
            background: #e74c3c;
            border: none;
            color: white;
            padding: 8px 15px;
            border-radius: 4px;
            cursor: pointer;
        }
        
        .logout-btn:hover {
            background: #c0392b;
        }
        
        .container {
            display: flex;
            min-height: 88vh;
        }
        
        .sidebar {
            width: 250px;
            background: #34495e;
            color: white;
            padding-top: 20px;
        }
        
        .sidebar-menu {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .sidebar-menu li {
            margin-bottom: 5px;
        }
        
        .sidebar-menu a {
            display: block;
            color: #ecf0f1;
            padding: 15px 20px;
            text-decoration: none;
            transition: background 0.3s;
        }
        
        .sidebar-menu a:hover {
            background: #2c3e50;
        }
        
        .sidebar-menu a.active {
            background: #3498db;
        }
        
        .sidebar-menu i {
            width: 25px;
            text-align: center;
            margin-right: 10px;
        }
        
        .main-content {
            flex: 1;
            padding: 30px;
            background: #f4f4f4;
        }
        
        .card {
            background: white;
            border-radius: 5px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            padding: 25px;
            margin-bottom: 25px;
        }
        
        h1 {
            color: #2c3e50;
            margin-top: 0;
            margin-bottom: 25px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-control {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            box-sizing: border-box;
        }
        
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }
        
        small {
            color: #666;
            font-style: italic;
        }
        
        .btn-primary {
            background: #3498db;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
        }
        
        .btn-primary:hover {
            background: #2980b9;
        }
        
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 12px;
            border-radius: 4px;
            margin-bottom: 20px;
            border-left: 4px solid #28a745;
        }
        
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 12px;
            border-radius: 4px;
            margin-bottom: 20px;
            border-left: 4px solid #dc3545;
        }
        
        .notification-badge {
            background-color: #f44336;
            color: white;
            border-radius: 50%;
            padding: 3px 8px;
            font-size: 12px;
            margin-right: 10px;
        }
        
        .debug-info {
            background-color: #f8f8f8;
            border-left: 4px solid #3498db;
            padding: 12px;
            margin-bottom: 20px;
            font-family: monospace;
            font-size: 14px;
            color: #2c3e50;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="logo">SEND NOTIFICATION</div>
        <div class="user-info">
            <?php if ($unreadCount > 0): ?>
                <span class="notification-badge"><?php echo $unreadCount; ?></span>
            <?php endif; ?>
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="container">
        <div class="sidebar">
            <ul class="sidebar-menu">
                <li><a href="<?php echo $_SESSION['role'] === 'admin' ? 'admin.php' : ($_SESSION['role'] === 'staff' ? 'staff.php' : ($_SESSION['role'] === 'student' ? 'student.php' : 'parent.php')); ?>">
                    <i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
                <li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
                <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'staff'): ?>
                <li class="active"><a href="send-notification.php"><i class="fas fa-paper-plane"></i> Send Notification</a></li>
                <?php endif; ?>
            </ul>
        </div>
        
        <div class="main-content">
            <h1>Send Notification</h1>
            
            <?php if (!empty($success)): ?>
                <div class="success-message"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if (!empty($error)): ?>
                <div class="error-message"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <?php if (isset($e)): ?>
                <div class="debug-info">
                    <strong>Debug Information:</strong><br>
                    <?php echo htmlspecialchars($e->getMessage()); ?>
                </div>
            <?php endif; ?>
            
            <div class="card">
                <form method="POST">
                    <div class="form-group">
                        <label for="recipient_ids">Select Recipients</label>
                        <select id="recipient_ids" name="recipient_ids[]" class="form-control" multiple required size="10">
                            <?php foreach ($users as $user): ?>
                                <option value="<?php echo $user['id']; ?>" <?php echo (isset($recipient_ids) && in_array($user['id'], $recipient_ids)) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name'] . ' (' . ucfirst($user['role']) . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small>Hold Ctrl/Cmd to select multiple recipients</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="title">Notification Title</label>
                        <input type="text" id="title" name="title" class="form-control" required value="<?php echo isset($title) ? htmlspecialchars($title) : 'System Maintenance Notice'; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="message">Message</label>
                        <textarea id="message" name="message" class="form-control" rows="5" required><?php echo isset($message) ? htmlspecialchars($message) : 'The system will be down for maintenance on Saturday from 10 PM to 2 AM. Please save your work beforehand.'; ?></textarea>
                    </div>
                    
                    <button type="submit" name="send_notification" class="btn-primary">
                        <i class="fas fa-paper-plane"></i> Send Notification
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Simple script to show/hide debug info based on URL parameter
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const debug = urlParams.get('debug');
            
            const debugInfo = document.querySelector('.debug-info');
            
            if (debug === '1' && debugInfo) {
                debugInfo.style.display = 'block';
            } else if (debugInfo) {
                debugInfo.style.display = 'none';
            }
            
            // Auto-hide messages after 5 seconds
            setTimeout(function() {
                const messages = document.querySelectorAll('.success-message, .error-message');
                messages.forEach(function(message) {
                    message.style.opacity = '0';
                    message.style.transition = 'opacity 0.5s';
                    setTimeout(function() {
                        message.remove();
                    }, 500);
                });
            }, 5000);
        });
    </script>
</body>
</html><?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Check if user has permission to send notifications
if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff') {
    header('Location: ' . ($_SESSION['role'] === 'student' ? 'student.php' : 'parent.php'));
    exit();
}

// Initialize variables
$success = '';
$error = '';
$users = [];

// Get all users for the recipient dropdown
try {
    $stmt = $pdo->prepare("SELECT id, first_name, last_name, role FROM users WHERE id != ? ORDER BY role, first_name, last_name");
    $stmt->execute([$_SESSION['user_id']]);
    $users = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching users: " . $e->getMessage());
    $error = "Error loading user list. Please try again.";
}

// Handle send notification action
if (isset($_POST['send_notification'])) {
    $recipient_ids = $_POST['recipient_ids'] ?? [];
    $title = trim($_POST['title']);
    $message = trim($_POST['message']);
    
    // Validate inputs
    if (empty($recipient_ids)) {
        $error = "Please select at least one recipient.";
    } elseif (empty($title)) {
        $error = "Please enter a title for the notification.";
    } elseif (empty($message)) {
        $error = "Please enter a message for the notification.";
    } else {
        try {
            $count = 0;
            // Updated query to match your database structure
            $stmt = $pdo->prepare("INSERT INTO notifications (recipient_id, sender_id, user_id, title, message, type, is_read, created_at) VALUES (?, ?, ?, ?, ?, 'message', FALSE, NOW())");
            
            foreach ($recipient_ids as $recipient_id) {
                $stmt->execute([$recipient_id, $_SESSION['user_id'], $_SESSION['user_id'], $title, $message]);
                if ($stmt->rowCount() > 0) {
                    $count++;
                }
            }
            
            if ($count > 0) {
                $success = "Notification sent successfully to $count recipient(s)!";
                
                // Clear form fields
                $title = '';
                $message = '';
                $recipient_ids = [];
            } else {
                $error = "Failed to send notification. Please try again.";
            }
        } catch (PDOException $e) {
            error_log("Error sending notification: " . $e->getMessage());
            $error = "Error sending notification: " . $e->getMessage();
        }
    }
}

// Get unread notifications count for badge
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE recipient_id = ? AND is_read = FALSE");
    $stmt->execute([$_SESSION['user_id']]);
    $unreadCount = $stmt->fetchColumn();
} catch (PDOException $e) {
    error_log("Error fetching unread count: " . $e->getMessage());
    $unreadCount = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Send Notification</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f4f4f4;
            color: #333;
        }
        
        .header {
            background-color: #2c3e50;
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            height: 12%;
            box-sizing: border-box;
        }
        
        .logo {
            font-size: 24px;
            font-weight: bold;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .user-info img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            border: 2px solid white;
        }
        
        .logout-btn {
            background: #e74c3c;
            border: none;
            color: white;
            padding: 8px 15px;
            border-radius: 4px;
            cursor: pointer;
        }
        
        .logout-btn:hover {
            background: #c0392b;
        }
        
        .container {
            display: flex;
            min-height: 88vh;
        }
        
        .sidebar {
            width: 250px;
            background: #34495e;
            color: white;
            padding-top: 20px;
        }
        
        .sidebar-menu {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .sidebar-menu li {
            margin-bottom: 5px;
        }
        
        .sidebar-menu a {
            display: block;
            color: #ecf0f1;
            padding: 15px 20px;
            text-decoration: none;
            transition: background 0.3s;
        }
        
        .sidebar-menu a:hover {
            background: #2c3e50;
        }
        
        .sidebar-menu a.active {
            background: #3498db;
        }
        
        .sidebar-menu i {
            width: 25px;
            text-align: center;
            margin-right: 10px;
        }
        
        .main-content {
            flex: 1;
            padding: 30px;
            background: #f4f4f4;
        }
        
        .card {
            background: white;
            border-radius: 5px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            padding: 25px;
            margin-bottom: 25px;
        }
        
        h1 {
            color: #2c3e50;
            margin-top: 0;
            margin-bottom: 25px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-control {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            box-sizing: border-box;
        }
        
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }
        
        small {
            color: #666;
            font-style: italic;
        }
        
        .btn-primary {
            background: #3498db;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
        }
        
        .btn-primary:hover {
            background: #2980b9;
        }
        
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 12px;
            border-radius: 4px;
            margin-bottom: 20px;
            border-left: 4px solid #28a745;
        }
        
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 12px;
            border-radius: 4px;
            margin-bottom: 20px;
            border-left: 4px solid #dc3545;
        }
        
        .notification-badge {
            background-color: #f44336;
            color: white;
            border-radius: 50%;
            padding: 3px 8px;
            font-size: 12px;
            margin-right: 10px;
        }
        
        .debug-info {
            background-color: #f8f8f8;
            border-left: 4px solid #3498db;
            padding: 12px;
            margin-bottom: 20px;
            font-family: monospace;
            font-size: 14px;
            color: #2c3e50;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="logo">SEND NOTIFICATION</div>
        <div class="user-info">
            <?php if ($unreadCount > 0): ?>
                <span class="notification-badge"><?php echo $unreadCount; ?></span>
            <?php endif; ?>
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="container">
        <div class="sidebar">
            <ul class="sidebar-menu">
                <li><a href="<?php echo $_SESSION['role'] === 'admin' ? 'admin-dashboard.php' : ($_SESSION['role'] === 'staff' ? 'staff.php' : ($_SESSION['role'] === 'student' ? 'student.php' : 'parent.php')); ?>">
                    <i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
                <li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
                <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'staff'): ?>
                <li class="active"><a href="send-notification.php"><i class="fas fa-paper-plane"></i> Send Notification</a></li>
                <?php endif; ?>
            </ul>
        </div>
        
        <div class="main-content">
            <h1>Send Notification</h1>
            
            <?php if (!empty($success)): ?>
                <div class="success-message"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if (!empty($error)): ?>
                <div class="error-message"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <?php if (isset($e)): ?>
                <div class="debug-info">
                    <strong>Debug Information:</strong><br>
                    <?php echo htmlspecialchars($e->getMessage()); ?>
                </div>
            <?php endif; ?>
            
            <div class="card">
                <form method="POST">
                    <div class="form-group">
                        <label for="recipient_ids">Select Recipients</label>
                        <select id="recipient_ids" name="recipient_ids[]" class="form-control" multiple required size="10">
                            <?php foreach ($users as $user): ?>
                                <option value="<?php echo $user['id']; ?>" <?php echo (isset($recipient_ids) && in_array($user['id'], $recipient_ids)) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name'] . ' (' . ucfirst($user['role']) . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small>Hold Ctrl/Cmd to select multiple recipients</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="title">Notification Title</label>
                        <input type="text" id="title" name="title" class="form-control" required value="<?php echo isset($title) ? htmlspecialchars($title) : 'System Maintenance Notice'; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="message">Message</label>
                        <textarea id="message" name="message" class="form-control" rows="5" required><?php echo isset($message) ? htmlspecialchars($message) : 'The system will be down for maintenance on Saturday from 10 PM to 2 AM. Please save your work beforehand.'; ?></textarea>
                    </div>
                    
                    <button type="submit" name="send_notification" class="btn-primary">
                        <i class="fas fa-paper-plane"></i> Send Notification
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Simple script to show/hide debug info based on URL parameter
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const debug = urlParams.get('debug');
            
            const debugInfo = document.querySelector('.debug-info');
            
            if (debug === '1' && debugInfo) {
                debugInfo.style.display = 'block';
            } else if (debugInfo) {
                debugInfo.style.display = 'none';
            }
            
            // Auto-hide messages after 5 seconds
            setTimeout(function() {
                const messages = document.querySelectorAll('.success-message, .error-message');
                messages.forEach(function(message) {
                    message.style.opacity = '0';
                    message.style.transition = 'opacity 0.5s';
                    setTimeout(function() {
                        message.remove();
                    }, 500);
                });
            }, 5000);
        });
    </script>
</body>
</html>