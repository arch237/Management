<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Initialize variables
$notifications = [];
$unreadCount = 0;
$success = '';
$error = '';

// Handle mark as read action
if (isset($_GET['mark_as_read'])) {
    try {
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = TRUE WHERE id = ? AND recipient_id = ?");
        $stmt->execute([$_GET['mark_as_read'], $_SESSION['user_id']]);
        $success = "Notification marked as read.";
    } catch (PDOException $e) {
        error_log("Error marking notification as read: " . $e->getMessage());
        $error = "Error updating notification.";
    }
}

// Handle delete action
if (isset($_GET['delete'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM notifications WHERE id = ? AND recipient_id = ?");
        $stmt->execute([$_GET['delete'], $_SESSION['user_id']]);
        $success = "Notification deleted.";
    } catch (PDOException $e) {
        error_log("Error deleting notification: " . $e->getMessage());
        $error = "Error deleting notification.";
    }
}

// Handle mark all as read action
if (isset($_POST['mark_all_read'])) {
    try {
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = TRUE WHERE recipient_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $success = "All notifications marked as read.";
    } catch (PDOException $e) {
        error_log("Error marking all notifications as read: " . $e->getMessage());
        $error = "Error updating notifications.";
    }
}

// Handle delete all read action
if (isset($_POST['delete_all_read'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM notifications WHERE recipient_id = ? AND is_read = TRUE");
        $stmt->execute([$_SESSION['user_id']]);
        $success = "All read notifications deleted.";
    } catch (PDOException $e) {
        error_log("Error deleting read notifications: " . $e->getMessage());
        $error = "Error deleting notifications.";
    }
}

// Get notifications for the current user
try {
    $stmt = $pdo->prepare("
        SELECT n.*, u.first_name, u.last_name, u.profile_image
        FROM notifications n 
        LEFT JOIN users u ON n.sender_id = u.id 
        WHERE n.recipient_id = ? 
        ORDER BY n.created_at DESC
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $notifications = $stmt->fetchAll();
    
    // Count unread notifications
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE recipient_id = ? AND is_read = FALSE");
    $stmt->execute([$_SESSION['user_id']]);
    $unreadCount = $stmt->fetchColumn();
} catch (PDOException $e) {
    error_log("Error fetching notifications: " . $e->getMessage());
    $error = "Error loading notifications. Please try again.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications</title>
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
        
        .notification-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .notification-actions {
            display: flex;
            gap: 10px;
        }
        
        .btn {
            background: #3498db;
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-size: 14px;
        }
        
        .btn:hover {
            background: #2980b9;
        }
        
        .btn-secondary {
            background: #6c757d;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
        }
        
        .btn-danger {
            background: #e74c3c;
        }
        
        .btn-danger:hover {
            background: #c0392b;
        }
        
        .notifications-list {
            border: 1px solid #eee;
            border-radius: 8px;
            overflow: hidden;
        }
        
        .notification-item {
            display: flex;
            align-items: flex-start;
            padding: 15px;
            border-bottom: 1px solid #eee;
            gap: 15px;
        }
        
        .notification-item:last-child {
            border-bottom: none;
        }
        
        .notification-item.unread {
            background-color: #e3f2fd;
            border-left: 4px solid #2196F3;
        }
        
        .notification-item.read {
            background-color: #fafafa;
        }
        
        .notification-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            flex-shrink: 0;
        }
        
        .notification-avatar.system {
            background-color: #3f51b5;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
        }
        
        .notification-content {
            flex: 1;
        }
        
        .notification-content h3 {
            margin: 0 0 5px 0;
            color: #333;
        }
        
        .notification-content p {
            margin: 0 0 10px 0;
            color: #666;
        }
        
        .notification-meta {
            display: flex;
            gap: 15px;
            font-size: 12px;
            color: #999;
        }
        
        .notification-actions {
            display: flex;
            gap: 10px;
            flex-shrink: 0;
        }
        
        .btn-sm {
            padding: 5px 10px;
            font-size: 12px;
        }
        
        .no-notifications {
            text-align: center;
            padding: 40px;
            color: #999;
        }
        
        .no-notifications i {
            font-size: 48px;
            margin-bottom: 15px;
        }
        
        @media (max-width: 768px) {
            .notification-item {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .notification-actions {
                margin-top: 10px;
                width: 100%;
                justify-content: flex-end;
            }
            
            .notification-header {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="logo">NOTIFICATIONS</div>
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
                <li class="active"><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
                <li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
                <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'staff'): ?>
                <li><a href="send-notification.php"><i class="fas fa-paper-plane"></i> Send Notification</a></li>
                <?php endif; ?>
            </ul>
        </div>
        
        <div class="main-content">
            <h1>Notifications</h1>
            
            <?php if (!empty($success)): ?>
                <div class="success-message"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if (!empty($error)): ?>
                <div class="error-message"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="card">
                <div class="notification-header">
                    <h2>Your Notifications</h2>
                    <div class="notification-actions">
                        <form method="POST" style="display: inline;">
                            <button type="submit" name="mark_all_read" class="btn btn-secondary">
                                <i class="fas fa-check-double"></i> Mark All as Read
                            </button>
                        </form>
                        <form method="POST" style="display: inline;">
                            <button type="submit" name="delete_all_read" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete all read notifications?')">
                                <i class="fas fa-trash"></i> Delete Read
                            </button>
                        </form>
                    </div>
                </div>
                
                <?php if (!empty($notifications)): ?>
                    <div class="notifications-list">
                        <?php foreach ($notifications as $notification): ?>
                            <div class="notification-item <?php echo $notification['is_read'] ? 'read' : 'unread'; ?>">
                                <?php if ($notification['sender_id'] && $notification['profile_image']): ?>
                                    <img src="uploads/<?php echo $notification['profile_image']; ?>" alt="<?php echo htmlspecialchars($notification['first_name']); ?>" class="notification-avatar">
                                <?php else: ?>
                                    <div class="notification-avatar system">
                                        <i class="fas fa-cog"></i>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="notification-content">
                                    <h3><?php echo htmlspecialchars($notification['title']); ?></h3>
                                    <p><?php echo htmlspecialchars($notification['message']); ?></p>
                                    <div class="notification-meta">
                                        <span class="notification-sender">
                                            <?php if ($notification['sender_id']): ?>
                                                From: <?php echo htmlspecialchars($notification['first_name'] . ' ' . $notification['last_name']); ?>
                                            <?php else: ?>
                                                System Notification
                                            <?php endif; ?>
                                        </span>
                                        <span class="notification-time">
                                            <?php echo date('M j, Y g:i A', strtotime($notification['created_at'])); ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="notification-actions">
                                    <?php if (!$notification['is_read']): ?>
                                        <a href="notifications.php?mark_as_read=<?php echo $notification['id']; ?>" class="btn btn-sm">
                                            <i class="fas fa-check"></i> Mark as Read
                                        </a>
                                    <?php endif; ?>
                                    <a href="notifications.php?delete=<?php echo $notification['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to delete this notification?')">
                                        <i class="fas fa-trash"></i> Delete
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="no-notifications">
                        <i class="fas fa-bell-slash"></i>
                        <p>You don't have any notifications yet.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Auto-refresh notifications every 60 seconds
        setInterval(function() {
            window.location.reload();
        }, 60000);
        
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
    </script>
</body>
</html>