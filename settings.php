<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: index.php');
    exit();
}

// Initialize variables
$success = '';
$error = '';
$settings = [];

// Get current settings
try {
    $settings = $pdo->query("SELECT * FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    // If settings table doesn't exist, initialize with default values
    $settings = [
        'school_name' => 'Archimedes School',
        'school_motto' => 'Excellence Through Knowledge',
        'school_address' => '',
        'school_phone' => '',
        'school_email' => '',
        'academic_year' => '2023-2024',
        'current_term' => '2nd Term 2023'
    ];
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $school_name = filter_var(trim($_POST['school_name']), FILTER_SANITIZE_STRING);
    $school_motto = filter_var(trim($_POST['school_motto']), FILTER_SANITIZE_STRING);
    $school_address = filter_var(trim($_POST['school_address']), FILTER_SANITIZE_STRING);
    $school_phone = filter_var(trim($_POST['school_phone']), FILTER_SANITIZE_STRING);
    $school_email = filter_var(trim($_POST['school_email']), FILTER_SANITIZE_EMAIL);
    $academic_year = filter_var(trim($_POST['academic_year']), FILTER_SANITIZE_STRING);
    $current_term = filter_var(trim($_POST['current_term']), FILTER_SANITIZE_STRING);
    
    // Validate email
    if (!empty($school_email) && !filter_var($school_email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format";
    }
    
    if (empty($error)) {
        try {
            // Check if settings table exists
            $tableExists = $pdo->query("SHOW TABLES LIKE 'settings'")->rowCount() > 0;
            
            if (!$tableExists) {
                // Create settings table
                $pdo->exec("
                    CREATE TABLE settings (
                        name VARCHAR(100) PRIMARY KEY,
                        value TEXT NOT NULL
                    )
                ");
            }
            
            // Save settings
            $settingsToSave = [
                'school_name' => $school_name,
                'school_motto' => $school_motto,
                'school_address' => $school_address,
                'school_phone' => $school_phone,
                'school_email' => $school_email,
                'academic_year' => $academic_year,
                'current_term' => $current_term
            ];
            
            $stmt = $pdo->prepare("
                INSERT INTO settings (name, value) 
                VALUES (:name, :value)
                ON DUPLICATE KEY UPDATE value = :value
            ");
            
            foreach ($settingsToSave as $name => $value) {
                $stmt->execute([':name' => $name, ':value' => $value]);
            }
            
            $success = "Settings saved successfully";
            $settings = $settingsToSave;
            
        } catch (PDOException $e) {
            $error = "Error saving settings: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">SYSTEM SETTINGS</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="admin.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="admin.php"><i class="fas fa-users"></i> User Management</a></li>
            <li><a href="staff.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
            <li class="active"><a href="settings.php"><i class="fas fa-cog"></i> System Settings</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>System Settings</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <h2>School Information</h2>
            <form method="POST">
                <div class="form-group">
                    <label for="school_name">School Name</label>
                    <input type="text" id="school_name" name="school_name" class="form-control" 
                           value="<?php echo htmlspecialchars($settings['school_name'] ?? ''); ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="school_motto">School Motto</label>
                    <input type="text" id="school_motto" name="school_motto" class="form-control" 
                           value="<?php echo htmlspecialchars($settings['school_motto'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label for="school_address">School Address</label>
                    <textarea id="school_address" name="school_address" class="form-control" rows="3"><?php echo htmlspecialchars($settings['school_address'] ?? ''); ?></textarea>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="school_phone">School Phone</label>
                        <input type="text" id="school_phone" name="school_phone" class="form-control" 
                               value="<?php echo htmlspecialchars($settings['school_phone'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="school_email">School Email</label>
                        <input type="email" id="school_email" name="school_email" class="form-control" 
                               value="<?php echo htmlspecialchars($settings['school_email'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="academic_year">Academic Year</label>
                        <input type="text" id="academic_year" name="academic_year" class="form-control" 
                               value="<?php echo htmlspecialchars($settings['academic_year'] ?? ''); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="current_term">Current Term</label>
                        <select id="current_term" name="current_term" class="form-control" required>
                            <option value="1st Term 2025" <?php echo (isset($settings['current_term']) && $settings['current_term'] === '1st Term 2025') ? 'selected' : ''; ?>>1st Term 2025</option>
                            <option value="2nd Term 2025" <?php echo (isset($settings['current_term']) && $settings['current_term'] === '2nd Term 2025') ? 'selected' : ''; ?>>2nd Term 2025</option>
                            <option value="3rd Term 2025" <?php echo (isset($settings['current_term']) && $settings['current_term'] === '3rd Term 2025') ? 'selected' : ''; ?>>3rd Term 2025</option>
                        </select>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">Save Settings</button>
            </form>
        </div>
        
        <div class="card">
            <h2>System Maintenance</h2>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Database Backup</label>
                    <p>Create a backup of the database</p>
                    <button class="btn btn-secondary" onclick="alert('Backup functionality would be implemented here')">
                        <i class="fas fa-download"></i> Backup Database
                    </button>
                </div>
                
                <div class="form-group">
                    <label>System Logs</label>
                    <p>View system logs and error reports</p>
                    <button class="btn btn-secondary" onclick="alert('Log viewer would be implemented here')">
                        <i class="fas fa-clipboard-list"></i> View Logs
                    </button>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Cache Management</label>
                    <p>Clear system cache</p>
                    <button class="btn btn-secondary" onclick="alert('Cache clearance would be implemented here')">
                        <i class="fas fa-broom"></i> Clear Cache
                    </button>
                </div>
                
                <div class="form-group">
                    <label>System Information</label>
                    <p>PHP Version: <?php echo phpversion(); ?></p>
                    <p>Database: MySQL</p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>