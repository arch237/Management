<?php
// Emergency password reset script
require_once 'config/database.php';

echo "<h2>Password Reset Tool</h2>";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'];
    $new_password = $_POST['new_password'];
    
    try {
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE username = ?");
        
        if ($stmt->execute([$hashed_password, $username])) {
            if ($stmt->rowCount() > 0) {
                echo "<p style='color: green;'>Password reset successfully for user: $username</p>";
                echo "<p>New password: $new_password</p>";
            } else {
                echo "<p style='color: red;'>User not found: $username</p>";
            }
        }
    } catch (PDOException $e) {
        echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
    }
}
?>

<form method="POST">
    <div>
        <label>Username:</label>
        <input type="text" name="username" required>
    </div>
    <div>
        <label>New Password:</label>
        <input type="password" name="new_password" required>
    </div>
    <button type="submit">Reset Password</button>
</form>

<p><a href="index.php">Return to Login</a></p>