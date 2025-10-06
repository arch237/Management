<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Initialize variables
$conversations = [];
$selectedConversation = null;
$messages = [];
$recipients = [];
$error = '';
$success = '';

// Get all conversations for the current user
try {
    $stmt = $pdo->prepare("
        SELECT DISTINCT 
            CASE 
                WHEN m.sender_id = ? THEN m.receiver_id 
                ELSE m.sender_id 
            END as other_user_id,
            u.first_name, 
            u.last_name,
            u.profile_image,
            u.role,
            MAX(m.created_at) as last_message_time,
            (SELECT COUNT(*) FROM messages WHERE (sender_id = ? AND receiver_id = other_user_id AND is_read = FALSE) OR (sender_id = other_user_id AND receiver_id = ? AND is_read = FALSE)) as unread_count
        FROM messages m
        JOIN users u ON CASE WHEN m.sender_id = ? THEN m.receiver_id ELSE m.sender_id END = u.id
        WHERE m.sender_id = ? OR m.receiver_id = ?
        GROUP BY other_user_id, u.first_name, u.last_name, u.profile_image, u.role
        ORDER BY last_message_time DESC
    ");
    $stmt->execute([$_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id']]);
    $conversations = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching conversations: " . $e->getMessage());
    $error = "Error loading conversations: " . $e->getMessage();
}

// Get potential recipients based on user role
try {
    $roleCondition = "";
    $params = [$_SESSION['user_id']];
    
    // Allow all users to message each other (except themselves)
    $roleCondition = "AND role IN ('student', 'parent', 'staff', 'admin')";
    
    $stmt = $pdo->prepare("
        SELECT id, first_name, last_name, role, profile_image 
        FROM users 
        WHERE id != ? AND is_active = TRUE AND is_approved = TRUE 
        $roleCondition
        ORDER BY first_name, last_name
    ");
    $stmt->execute($params);
    $recipients = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching recipients: " . $e->getMessage());
    $error = "Error loading recipients. Please try again.";
}

// Get messages for selected conversation
if (isset($_GET['conversation'])) {
    $otherUserId = filter_var($_GET['conversation'], FILTER_VALIDATE_INT);
    if ($otherUserId) {
        try {
            // Mark received messages as read
            $stmt = $pdo->prepare("
                UPDATE messages 
                SET is_read = TRUE 
                WHERE sender_id = ? AND receiver_id = ? AND is_read = FALSE
            ");
            $stmt->execute([$otherUserId, $_SESSION['user_id']]);
            
            // Get messages
            $stmt = $pdo->prepare("
                SELECT m.*, 
                       sender.first_name as sender_first_name, 
                       sender.last_name as sender_last_name,
                       sender.profile_image as sender_image,
                       receiver.first_name as receiver_first_name,
                       receiver.last_name as receiver_last_name
                FROM messages m
                JOIN users sender ON m.sender_id = sender.id
                JOIN users receiver ON m.receiver_id = receiver.id
                WHERE (m.sender_id = ? AND m.receiver_id = ?) 
                   OR (m.sender_id = ? AND m.receiver_id = ?)
                ORDER BY m.created_at ASC
            ");
            $stmt->execute([$_SESSION['user_id'], $otherUserId, $otherUserId, $_SESSION['user_id']]);
            $messages = $stmt->fetchAll();
            
            // Get conversation partner info
            $stmt = $pdo->prepare("SELECT id, first_name, last_name, role, profile_image FROM users WHERE id = ?");
            $stmt->execute([$otherUserId]);
            $selectedConversation = $stmt->fetch();
        } catch (PDOException $e) {
            error_log("Error fetching messages: " . $e->getMessage());
            $error = "Error loading messages. Please try again.";
        }
    }
}

// Send new message
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    $receiverId = filter_var($_POST['receiver_id'], FILTER_VALIDATE_INT);
    $messageText = trim($_POST['message']);
    
    if ($receiverId && !empty($messageText)) {
        try {
            // Insert message
            $stmt = $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, message, subject) VALUES (?, ?, ?, ?)");
            $subject = "Message from " . $_SESSION['first_name'] . " " . $_SESSION['last_name'];
            $stmt->execute([$_SESSION['user_id'], $receiverId, $messageText, $subject]);
            
            // Create notification for receiver
            $senderName = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];
            $notificationTitle = "New Message from $senderName";
            $notificationMessage = substr($messageText, 0, 100) . (strlen($messageText) > 100 ? '...' : '');
            
            $stmt = $pdo->prepare("
                INSERT INTO notifications (recipient_id, sender_id, title, message, type) 
                VALUES (?, ?, ?, ?, 'message')
            ");
            $stmt->execute([$receiverId, $_SESSION['user_id'], $notificationTitle, $notificationMessage]);
            
            $success = "Message sent successfully!";
            
            // Redirect to the conversation
            header("Location: messages.php?conversation=$receiverId&success=" . urlencode($success));
            exit();
        } catch (PDOException $e) {
            error_log("Error sending message: " . $e->getMessage());
            $error = "Error sending message: " . $e->getMessage();
        }
    } else {
        $error = "Please enter a message and select a receiver.";
    }
}

// Start new conversation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_conversation'])) {
    $receiverId = filter_var($_POST['new_receiver_id'], FILTER_VALIDATE_INT);
    $messageText = trim($_POST['new_message']);
    
    // Validate recipient
    $validRecipient = false;
    foreach ($recipients as $recipient) {
        if ($recipient['id'] == $receiverId) {
            $validRecipient = true;
            break;
        }
    }
    
    if ($receiverId && !empty($messageText) && $validRecipient) {
        try {
            // Insert message
            $stmt = $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, message, subject) VALUES (?, ?, ?, ?)");
            $subject = "Message from " . $_SESSION['first_name'] . " " . $_SESSION['last_name'];
            $stmt->execute([$_SESSION['user_id'], $receiverId, $messageText, $subject]);
            
            // Check if the insert was successful
            if ($stmt->rowCount() > 0) {
                // Create notification for receiver
                $senderName = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];
                $notificationTitle = "New Message from $senderName";
                $notificationMessage = substr($messageText, 0, 100) . (strlen($messageText) > 100 ? '...' : '');
                
                // Check your notifications table structure and adjust accordingly
                // Option 1: If your notifications table uses user_id instead of recipient_id
                $stmt = $pdo->prepare("
                    INSERT INTO notifications (user_id, sender_id, title, message, type) 
                    VALUES (?, ?, ?, ?, 'message')
                ");
                $stmt->execute([$receiverId, $_SESSION['user_id'], $notificationTitle, $notificationMessage]);
                
                // Option 2: If your notifications table doesn't have a sender_id column
                // $stmt = $pdo->prepare("
                //     INSERT INTO notifications (user_id, title, message, type) 
                //     VALUES (?, ?, ?, 'message')
                // ");
                // $stmt->execute([$receiverId, $notificationTitle, $notificationMessage]);
                
                $success = "Conversation started successfully!";
                
                // Redirect to the conversation
                header("Location: messages.php?conversation=$receiverId&success=" . urlencode($success));
                exit();
            } else {
                $error = "Failed to start conversation. Please try again.";
            }
        } catch (PDOException $e) {
            error_log("Error starting conversation: " . $e->getMessage());
            $error = "Error starting conversation: " . $e->getMessage();
        }
    } else {
        if (!$validRecipient) {
            $error = "Invalid recipient selected.";
        } else {
            $error = "Please enter a message and select a valid receiver.";
        }
    }
}

// Display success/error messages from redirect
if (isset($_GET['success'])) {
    $success = urldecode($_GET['success']);
}
if (isset($_GET['error'])) {
    $error = urldecode($_GET['error']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages</title>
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
        
        .messages-container {
            display: flex;
            height: calc(100vh - 200px);
            border: 1px solid #eee;
            border-radius: 8px;
            overflow: hidden;
        }
        
        .conversations-list {
            width: 300px;
            border-right: 1px solid #eee;
            display: flex;
            flex-direction: column;
        }
        
        .conversations-header {
            padding: 15px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .conversations {
            flex: 1;
            overflow-y: auto;
        }
        
        .conversation-item {
            display: flex;
            align-items: center;
            padding: 15px;
            border-bottom: 1px solid #eee;
            text-decoration: none;
            color: inherit;
            transition: background-color 0.3s;
        }
        
        .conversation-item:hover {
            background-color: #f5f5f5;
        }
        
        .conversation-item.active {
            background-color: #e3f2fd;
            border-right: 3px solid #2196F3;
        }
        
        .conversation-item img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            margin-right: 15px;
            object-fit: cover;
        }
        
        .conversation-info {
            flex: 1;
        }
        
        .conversation-info h3 {
            margin: 0 0 5px 0;
            font-size: 14px;
        }
        
        .conversation-role {
            font-size: 12px;
            color: #666;
            margin: 0 0 5px 0;
        }
        
        .conversation-time {
            font-size: 11px;
            color: #999;
        }
        
        .unread-badge {
            background-color: #f44336;
            color: white;
            border-radius: 50%;
            padding: 3px 8px;
            font-size: 12px;
        }
        
        .messages-view {
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        
        .messages-header {
            padding: 15px;
            border-bottom: 1px solid #eee;
            display: flex;
            align-items: center;
        }
        
        .recipient-info {
            display: flex;
            align-items: center;
        }
        
        .recipient-info img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            margin-right: 15px;
            object-fit: cover;
        }
        
        .recipient-role {
            font-size: 12px;
            color: #999;
        }
        
        .messages-list {
            flex: 1;
            padding: 15px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .message {
            display: flex;
            max-width: 70%;
        }
        
        .message.sent {
            align-self: flex-end;
        }
        
        .message.received {
            align-self: flex-start;
        }
        
        .message-content {
            padding: 10px 15px;
            border-radius: 18px;
            position: relative;
        }
        
        .message.sent .message-content {
            background-color: #dcf8c6;
            border-bottom-right-radius: 4px;
        }
        
        .message.received .message-content {
            background-color: #ffffff;
            border: 1px solid #eee;
            border-bottom-left-radius: 4px;
        }
        
        .message-time {
            font-size: 11px;
            color: #999;
            display: block;
            margin-top: 5px;
            text-align: right;
        }
        
        .message-input {
            padding: 15px;
            border-top: 1px solid #eee;
        }
        
        .input-group {
            display: flex;
            gap: 10px;
        }
        
        .input-group input {
            flex: 1;
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 20px;
            outline: none;
        }
        
        .no-conversations, .no-conversation-selected {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            flex: 1;
            color: #999;
            text-align: center;
        }
        
        .no-conversations i, .no-conversation-selected i {
            font-size: 48px;
            margin-bottom: 15px;
        }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: #fff;
            margin: 10% auto;
            padding: 20px;
            border-radius: 8px;
            width: 500px;
            max-width: 90%;
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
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
        
        .btn-primary {
            background: #3498db;
        }
        
        .form-group {
            margin-bottom: 15px;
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
        
        @media (max-width: 768px) {
            .messages-container {
                flex-direction: column;
                height: auto;
            }
            
            .conversations-list {
                width: 100%;
                height: 300px;
                border-right: none;
                border-bottom: 1px solid #eee;
            }
            
            .message {
                max-width: 85%;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="logo">MESSAGES</div>
        <div class="user-info">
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
                <li class="active"><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
            </ul>
        </div>
        
        <div class="main-content">
            <h1>Messages</h1>
            
            <?php if (!empty($success)): ?>
                <div class="success-message"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if (!empty($error)): ?>
                <div class="error-message"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="messages-container">
                <div class="conversations-list">
                    <div class="conversations-header">
                        <h2>Conversations</h2>
                        <button class="btn btn-primary" onclick="document.getElementById('newConversationModal').style.display='block'">
                            <i class="fas fa-plus"></i> New Message
                        </button>
                    </div>
                    
                    <?php if (!empty($conversations)): ?>
                        <div class="conversations">
                            <?php foreach ($conversations as $conversation): ?>
                                <a href="messages.php?conversation=<?php echo $conversation['other_user_id']; ?>" 
                                   class="conversation-item <?php echo $selectedConversation && $selectedConversation['id'] == $conversation['other_user_id'] ? 'active' : ''; ?>">
                                    <img src="uploads/<?php echo $conversation['profile_image'] ?? 'default.png'; ?>" alt="<?php echo htmlspecialchars($conversation['first_name']); ?>">
                                    <div class="conversation-info">
                                        <h3><?php echo htmlspecialchars($conversation['first_name'] . ' ' . $conversation['last_name']); ?></h3>
                                        <p class="conversation-role"><?php echo ucfirst($conversation['role']); ?></p>
                                        <p class="conversation-time"><?php echo date('M j, g:i A', strtotime($conversation['last_message_time'])); ?></p>
                                    </div>
                                    <?php if ($conversation['unread_count'] > 0): ?>
                                        <span class="unread-badge"><?php echo $conversation['unread_count']; ?></span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="no-conversations">
                            <i class="fas fa-comments"></i>
                            <p>No conversations yet. Start a new conversation!</p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="messages-view">
                    <?php if ($selectedConversation): ?>
                        <div class="messages-header">
                            <div class="recipient-info">
                                <img src="uploads/<?php echo $selectedConversation['profile_image'] ?? 'default.png'; ?>" alt="<?php echo htmlspecialchars($selectedConversation['first_name']); ?>">
                                <div>
                                    <h2><?php echo htmlspecialchars($selectedConversation['first_name'] . ' ' . $selectedConversation['last_name']); ?></h2>
                                    <span class="recipient-role"><?php echo ucfirst($selectedConversation['role']); ?></span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="messages-list" id="messagesList">
                            <?php foreach ($messages as $message): ?>
                                <div class="message <?php echo $message['sender_id'] == $_SESSION['user_id'] ? 'sent' : 'received'; ?>">
                                    <div class="message-content">
                                        <p><?php echo nl2br(htmlspecialchars($message['message'])); ?></p>
                                        <span class="message-time"><?php echo date('g:i A', strtotime($message['created_at'])); ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <div class="message-input">
                            <form method="POST">
                                <input type="hidden" name="receiver_id" value="<?php echo $selectedConversation['id']; ?>">
                                <div class="input-group">
                                    <input type="text" name="message" placeholder="Type your message..." required>
                                    <button type="submit" name="send_message" class="btn btn-primary">
                                        <i class="fas fa-paper-plane"></i> Send
                                    </button>
                                </div>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="no-conversation-selected">
                            <i class="fas fa-comment-slash"></i>
                            <h2>Select a conversation</h2>
                            <p>Choose a conversation from the list or start a new one.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- New Conversation Modal -->
    <div id="newConversationModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="document.getElementById('newConversationModal').style.display='none'">&times;</span>
            <h2>Start New Conversation</h2>
            <form method="POST">
                <div class="form-group">
                    <label for="new_receiver_id">Select Receiver</label>
                    <select id="new_receiver_id" name="new_receiver_id" class="form-control" required>
                        <option value="">Choose a receiver...</option>
                        <?php foreach ($recipients as $receiver): ?>
                            <option value="<?php echo $receiver['id']; ?>">
                                <?php echo htmlspecialchars($receiver['first_name'] . ' ' . $receiver['last_name'] . ' (' . ucfirst($receiver['role']) . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="new_message">Message</label>
                    <textarea id="new_message" name="new_message" class="form-control" rows="4" placeholder="Type your message..." required></textarea>
                </div>
                <button type="submit" name="start_conversation" class="btn btn-primary">Send Message</button>
            </form>
        </div>
    </div>

    <script>
        // Scroll to bottom of messages
        function scrollToBottom() {
            const messagesList = document.getElementById('messagesList');
            if (messagesList) {
                messagesList.scrollTop = messagesList.scrollHeight;
            }
        }
        
        // Scroll to bottom when page loads
        window.addEventListener('load', scrollToBottom);
        
        // Close modal when clicking outside
        window.addEventListener('click', function(event) {
            const modal = document.getElementById('newConversationModal');
            if (event.target == modal) {
                modal.style.display = 'none';
            }
        });
        
        // Auto-refresh messages every 30 seconds
        setInterval(function() {
            if (window.location.search.includes('conversation=')) {
                window.location.reload();
            }
        }, 30000);
    </script>
</body>
</html>