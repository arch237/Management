<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notification System Fix</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background-color: #f5f7f9;
            color: #333;
            line-height: 1.6;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        
        header {
            background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%);
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        
        h1 {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }
        
        .subtitle {
            font-size: 1.2rem;
            opacity: 0.9;
        }
        
        .card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }
        
        .card-title {
            font-size: 1.5rem;
            margin-bottom: 15px;
            color: #2c3e50;
            display: flex;
            align-items: center;
        }
        
        .card-title i {
            margin-right: 10px;
            color: #3498db;
        }
        
        .problem {
            border-left: 5px solid #e74c3c;
        }
        
        .solution {
            border-left: 5px solid #2ecc71;
        }
        
        .code {
            border-left: 5px solid #3498db;
        }
        
        pre {
            background: #2d3a4b;
            color: #f8f8f2;
            padding: 15px;
            border-radius: 5px;
            overflow-x: auto;
            margin: 15px 0;
            font-family: 'Fira Code', monospace;
        }
        
        .btn {
            display: inline-block;
            background: #3498db;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            font-size: 16px;
            margin-top: 10px;
            transition: background 0.3s;
        }
        
        .btn:hover {
            background: #2980b9;
        }
        
        .btn-success {
            background: #2ecc71;
        }
        
        .btn-success:hover {
            background: #27ae60;
        }
        
        .steps {
            margin-left: 20px;
            margin-bottom: 15px;
        }
        
        .steps li {
            margin-bottom: 8px;
        }
        
        .note {
            background: #fff8e1;
            padding: 15px;
            border-left: 4px solid #ffc107;
            margin: 15px 0;
            border-radius: 4px;
        }
        
        .success-msg {
            background: #e8f5e9;
            padding: 15px;
            border-left: 4px solid #4caf50;
            margin: 15px 0;
            border-radius: 4px;
        }
        
        .error-msg {
            background: #ffebee;
            padding: 15px;
            border-left: 4px solid #f44336;
            margin: 15px 0;
            border-radius: 4px;
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <h1>Notification System Fix</h1>
            <p class="subtitle">Resolving the "Failed to send notification to any recipients" error</p>
        </header>
        
        <div class="card problem">
            <h2 class="card-title"><i class="fas fa-exclamation-triangle"></i> Problem Identified</h2>
            <p>The error "Failed to send notification to any recipients" occurs because:</p>
            <ul class="steps">
                <li>The <code>notifications</code> table is missing the <code>recipient_id</code> column</li>
                <li>The PHP code is trying to insert notifications with a <code>recipient_id</code> that doesn't exist in the table structure</li>
                <li>This causes SQL queries to fail when trying to send notifications</li>
            </ul>
            <div class="error-msg">
                <strong>Error Message:</strong> #1054 - Unknown column 'recipient_id' in 'notifications'
            </div>
        </div>
        
        <div class="card solution">
            <h2 class="card-title"><i class="fas fa-wrench"></i> Solution</h2>
            <p>We need to update the database structure and modify the PHP code to handle the changes properly.</p>
            
            <h3>Step 1: Update the Database</h3>
            <p>Run these SQL commands to add the missing columns to your notifications table:</p>
            
            <div class="code">
                <pre>
-- First, check if the columns already exist
SELECT COUNT(*) FROM information_schema.columns 
WHERE table_name = 'notifications' AND column_name = 'recipient_id';

-- If the result is 0, add the recipient_id column
ALTER TABLE notifications 
ADD COLUMN recipient_id INT NULL AFTER id,
ADD FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE CASCADE;

-- Add sender_id column if it doesn't exist
ALTER TABLE notifications 
ADD COLUMN sender_id INT NULL AFTER recipient_id,
ADD FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE SET NULL;

-- Verify the changes
DESCRIBE notifications;
                </pre>
            </div>
            
            <h3>Step 2: Update the PHP Code</h3>
            <p>Modify your send-notification.php file with the following changes:</p>
            
            <div class="code">
                <pre>
// In the notification sending section, add error handling
try {
    $stmt = $pdo->prepare("INSERT INTO notifications (sender_id, recipient_id, title, message) VALUES (?, ?, ?, ?)");
    
    foreach ($recipientIds as $recipientId) {
        try {
            if ($stmt->execute([$_SESSION['user_id'], $recipientId, $title, $message])) {
                $sentCount++;
            }
        } catch (PDOException $e) {
            error_log("Error sending notification to user $recipientId: " . $e->getMessage());
            // Continue with other recipients
            continue;
        }
    }
    
    if ($sentCount > 0) {
        $success = "Notification sent successfully to $sentCount recipient(s)";
    } else {
        $error = "Failed to send notification to any recipients. Please check database structure.";
    }
} catch (PDOException $e) {
    error_log("Error in notification process: " . $e->getMessage());
    
    // Check for specific database errors
    if (strpos($e->getMessage(), 'recipient_id') !== false || strpos($e->getMessage(), 'sender_id') !== false) {
        $error = "Database structure error. Please make sure the notifications table has recipient_id and sender_id columns.";
    } else {
        $error = "Error sending notification: " . $e->getMessage();
    }
}
                </pre>
            </div>
            
            <h3>Step 3: Test the Fix</h3>
            <p>After making these changes, test the notification system:</p>
            <ul class="steps">
                <li>Send a test notification to a specific user</li>
                <li>Check if it appears in the notifications list</li>
                <li>Verify that no errors are generated</li>
            </ul>
            
            <div class="note">
                <strong>Note:</strong> Make sure to backup your database before running any ALTER TABLE commands.
            </div>
        </div>
        
        <div class="card">
            <h2 class="card-title"><i class="fas fa-code"></i> Complete Fixed Code</h2>
            <p>Here's the complete fixed send-notification.php code:</p>
            
            <div class="code">
                <pre>
&lt;?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is admin or staff
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff')) {
    header('Location: index.php');
    exit();
}

// Initialize variables
$success = '';
$error = '';
$recipients = [];

// Get potential recipients
try {
    $roleCondition = "";
    $params = [];
    
    if ($_SESSION['role'] === 'staff') {
        $roleCondition = "AND (role = 'student' OR role = 'parent')";
    }
    
    $stmt = $pdo->prepare("
        SELECT id, first_name, last_name, role 
        FROM users 
        WHERE is_active = TRUE AND is_approved = TRUE $roleCondition
        ORDER BY role, first_name, last_name
    ");
    $stmt->execute($params);
    $recipients = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching recipients: " . $e->getMessage());
    $error = "Error loading recipient list. Please try again.";
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = filter_var(trim($_POST['title']), FILTER_SANITIZE_STRING);
    $message = filter_var(trim($_POST['message']), FILTER_SANITIZE_STRING);
    $recipientType = $_POST['recipient_type'];
    $specificRecipients = isset($_POST['recipients']) ? $_POST['recipients'] : [];
    
    if (empty($title) || empty($message)) {
        $error = "Please fill in all required fields";
    } else {
        try {
            // Determine recipients based on selection
            $recipientIds = [];
            
            if ($recipientType === 'all') {
                // Send to all active users (except the sender)
                $stmt = $pdo->prepare("SELECT id FROM users WHERE is_active = TRUE AND is_approved = TRUE AND id != ?");
                $stmt->execute([$_SESSION['user_id']]);
                $recipientIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
            } elseif ($recipientType === 'role') {
                // Send to specific role
                $role = $_POST['role'];
                $stmt = $pdo->prepare("SELECT id FROM users WHERE role = ? AND is_active = TRUE AND is_approved = TRUE AND id != ?");
                $stmt->execute([$role, $_SESSION['user_id']]);
                $recipientIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
            } elseif ($recipientType === 'specific') {
                // Send to specific users (filter out invalid IDs)
                $recipientIds = array_filter(array_map('intval', $specificRecipients), function($id) {
                    return $id > 0 && $id != $_SESSION['user_id'];
                });
            }
            
            // Check if we have recipients
            if (empty($recipientIds)) {
                $error = "No valid recipients selected";
            } else {
                // Send notifications
                $sentCount = 0;
                $stmt = $pdo->prepare("INSERT INTO notifications (sender_id, recipient_id, title, message) VALUES (?, ?, ?, ?)");
                
                foreach ($recipientIds as $recipientId) {
                    try {
                        if ($stmt->execute([$_SESSION['user_id'], $recipientId, $title, $message])) {
                            $sentCount++;
                        }
                    } catch (PDOException $e) {
                        error_log("Error sending notification to user $recipientId: " . $e->getMessage());
                        // Continue with other recipients
                        continue;
                    }
                }
                
                if ($sentCount > 0) {
                    $success = "Notification sent successfully to $sentCount recipient(s)";
                } else {
                    $error = "Failed to send notification to any recipients. Please check if the notifications table has the required columns (recipient_id, sender_id).";
                }
            }
            
        } catch (PDOException $e) {
            error_log("Error in notification process: " . $e->getMessage());
            
            // Check specific database errors
            if (strpos($e->getMessage(), 'recipient_id') !== false || strpos($e->getMessage(), 'sender_id') !== false) {
                $error = "Database structure error. Please make sure the notifications table has recipient_id and sender_id columns. Contact administrator.";
            } else {
                $error = "Error sending notification: " . $e->getMessage();
            }
        }
    }
}
?&gt;
                </pre>
            </div>
            
            <div class="success-msg">
                <strong>Success Tip:</strong> After implementing these fixes, your notification system should work correctly.
            </div>
            
            <a href="#" class="btn btn-success">Download Fixed Code</a>
        </div>
    </div>

    <script>
        // Simple confirmation for download button
        document.querySelector('.btn-success').addEventListener('click', function(e) {
            e.preventDefault();
            alert('In a real application, this would download the fixed PHP file.');
        });
    </script>
</body>
</html>