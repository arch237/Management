<?php
// Database fix script - Run this once to ensure admin account is properly set up
require_once 'config/database.php';

echo "<h2>Database Account Fix Script</h2>";

try {
    // Check if admin account exists
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = 'admin'");
    $stmt->execute();
    $admin = $stmt->fetch();
    
    if ($admin) {
        echo "<p>Admin account found:</p>";
        echo "<pre>";
        print_r($admin);
        echo "</pre>";
        
        // Fix admin account if needed
        $updateNeeded = false;
        
        if (!$admin['is_approved']) {
            echo "<p>Admin account not approved - fixing...</p>";
            $updateNeeded = true;
        }
        
        if (!$admin['is_active']) {
            echo "<p>Admin account not active - fixing...</p>";
            $updateNeeded = true;
        }
        
        if ($admin['role'] !== 'admin') {
            echo "<p>Admin account has wrong role ({$admin['role']}) - fixing...</p>";
            $updateNeeded = true;
        }
        
        if ($updateNeeded) {
            $stmt = $pdo->prepare("
                UPDATE users 
                SET role = 'admin', is_approved = TRUE, is_active = TRUE 
                WHERE username = 'admin'
            ");
            if ($stmt->execute()) {
                echo "<p style='color: green;'>Admin account fixed successfully!</p>";
            }
        } else {
            echo "<p style='color: green;'>Admin account is already properly configured.</p>";
        }
        
    } else {
        echo "<p>Admin account not found. Creating now...</p>";
        
        // Create admin account
        $hashed_password = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("
            INSERT INTO users (username, password, email, first_name, last_name, role, is_active, is_approved) 
            VALUES ('admin', ?, 'admin@school.edu', 'System', 'Administrator', 'admin', TRUE, TRUE)
        ");
        
        if ($stmt->execute([$hashed_password])) {
            echo "<p style='color: green;'>Admin account created successfully!</p>";
            echo "<p>Username: admin</p>";
            echo "<p>Password: admin123</p>";
        }
    }
    
    // List all users for debugging
    echo "<h3>All Users in Database:</h3>";
    $stmt = $pdo->query("SELECT id, username, email, role, is_active, is_approved FROM users");
    $users = $stmt->fetchAll();
    
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Username</th><th>Email</th><th>Role</th><th>Active</th><th>Approved</th></tr>";
    foreach ($users as $user) {
        echo "<tr>";
        echo "<td>{$user['id']}</td>";
        echo "<td>{$user['username']}</td>";
        echo "<td>{$user['email']}</td>";
        echo "<td>{$user['role']}</td>";
        echo "<td>" . ($user['is_active'] ? 'Yes' : 'No') . "</td>";
        echo "<td>" . ($user['is_approved'] ? 'Yes' : 'No') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
} catch (PDOException $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}

echo "<p><a href='index.php'>Return to Login</a></p>";
?>