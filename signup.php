<?php
session_start();
require_once 'config/database.php';

// Check if database connection is successful
if (!$pdo) {
    $error = 'Database connection failed. Please try again later.';
}

// Initialize variables
$first_name = $last_name = $email = $username = $role = '';
$error = '';
$success = '';

// Check if this is the first user in the system
try {
    $stmt = $pdo->query("SELECT COUNT(*) as user_count FROM users");
    $result = $stmt->fetch();
    $is_first_user = ($result['user_count'] == 0);
} catch (PDOException $e) {
    $is_first_user = false;
    error_log("Error checking user count: " . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = filter_var(trim($_POST['first_name']), FILTER_SANITIZE_STRING);
    $last_name = filter_var(trim($_POST['last_name']), FILTER_SANITIZE_STRING);
    $email = filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL);
    $username = filter_var(trim($_POST['username']), FILTER_SANITIZE_STRING);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $role = filter_var($_POST['role'], FILTER_SANITIZE_STRING);
    
    // Validate inputs
    if (empty($first_name) || empty($last_name) || empty($email) || empty($username) || empty($password)) {
        $error = 'All fields are required';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email format';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long';
    } else {
        try {
            // Check if username or email already exists
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
            $stmt->execute([$username, $email]);
            
            if ($stmt->rowCount() > 0) {
                $error = 'Username or email already exists';
            } else {
                // Hash password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                // If this is the first user, make them an admin and auto-approve
                if ($is_first_user) {
                    $role = 'admin';
                    $is_approved = 1;
                    $success = "Congratulations! You are the first user and have been granted Administrator privileges.";
                } else {
                    $is_approved = 0;
                    $success = "Registration successful! Your account is pending approval by an administrator.";
                }
                
                // Insert user into database
                $stmt = $pdo->prepare("
                    INSERT INTO users (first_name, last_name, email, username, password, role, is_active, is_approved) 
                    VALUES (?, ?, ?, ?, ?, ?, TRUE, ?)
                ");
                
                if ($stmt->execute([$first_name, $last_name, $email, $username, $hashed_password, $role, $is_approved])) {
                    // If first user, automatically log them in
                    if ($is_first_user) {
                        $user_id = $pdo->lastInsertId();
                        
                        $_SESSION['user_id'] = $user_id;
                        $_SESSION['username'] = $username;
                        $_SESSION['role'] = $role;
                        $_SESSION['first_name'] = $first_name;
                        $_SESSION['last_name'] = $last_name;
                        
                        header('Location: admin.php');
                        exit();
                    }
                    
                    // Reset form fields
                    $first_name = $last_name = $email = $username = $role = '';
                } else {
                    $error = "Registration failed. Please try again.";
                }
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School System - Sign Up</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: #1a1a2e;
            color: #fff;
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }
        
        /* Background image container */
        .background-container {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            transition: background-image 1s ease-in-out;
            background-size: cover;
            background-position: center;
        }
        
        .background-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            z-index: 0;
        }
        
        .signup-container {
            max-width: 500px;
            margin: 50px auto;
            padding: 30px;
            background-color: rgba(255, 255, 255, 0.1); /* Transparent background */
            backdrop-filter: blur(10px); /* Glass effect */
            border-radius: 16px;
            box-shadow: 0 4px 30px rgba(0, 0, 0, 0.3);
            position: relative;
            z-index: 1;
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .logo {
            font-size: 24px;
            font-weight: bold;
            color: #fff;
            margin-bottom: 30px;
            text-align: center;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
        }
        
        .first-user-notice {
            background-color: rgba(227, 242, 253, 0.2);
            color: #e3f2fd;
            border-left: 4px solid #2196F3;
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 4px;
            backdrop-filter: blur(5px);
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #fff;
        }
        
        .input-group {
            position: relative;
        }
        
        .input-group i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: rgba(255, 255, 255, 0.7);
        }
        
        .input-group input,
        .input-group select {
            width: 100%;
            padding: 12px 15px 12px 45px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            border-radius: 8px;
            font-size: 16px;
            background-color: rgba(255, 255, 255, 0.1);
            color: #fff;
            backdrop-filter: blur(5px);
        }
        
        .input-group input:focus,
        .input-group select:focus {
            outline: none;
            border-color: rgba(255, 255, 255, 0.7);
            background-color: rgba(255, 255, 255, 0.15);
        }
        
        .input-group input::placeholder {
            color: rgba(255, 255, 255, 0.6);
        }
        
        .signup-form button {
            width: 100%;
            padding: 12px;
            background-color: rgba(0, 90, 156, 0.7);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s;
            backdrop-filter: blur(5px);
        }
        
        .signup-form button:hover {
            background-color: rgba(0, 69, 128, 0.8);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
        }
        
        .login-link {
            text-align: center;
            margin-top: 20px;
            color: rgba(255, 255, 255, 0.8);
        }
        
        .login-link a {
            color: rgba(255, 255, 255, 0.9);
            text-decoration: none;
            font-weight: 500;
        }
        
        .login-link a:hover {
            text-decoration: underline;
        }
        
        .error-message {
            background-color: rgba(244, 67, 54, 0.2);
            color: #ffcdd2;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #f44336;
            backdrop-filter: blur(5px);
        }
        
        .success-message {
            background-color: rgba(232, 245, 233, 0.2);
            color: #c8e6c9;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #4caf50;
            backdrop-filter: blur(5px);
        }
        
        .password-strength {
            margin-top: 5px;
            font-size: 12px;
            color: rgba(255, 255, 255, 0.7);
        }
        
        .password-strength.weak { color: #f44336; }
        .password-strength.medium { color: #ff9800; }
        .password-strength.strong { color: #4caf50; }
        
        /* Animation for the form */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .signup-container {
            animation: fadeIn 0.8s ease-out;
        }
        
        .help-text {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.7);
            margin-top: 5px;
        }
        
        /* Style for select dropdown options */
        .input-group select option {
            background-color: #2a2a4e;
            color: #fff;
        }
    </style>
</head>
<body>
    <!-- Background container -->
    <div id="background-container" class="background-container">
        <div class="background-overlay"></div>
    </div>
    
    <div class="signup-container">
        <div class="logo">CREATE YOUR ACCOUNT</div>
        
        <?php if ($is_first_user): ?>
            <div class="first-user-notice">
                <h3><i class="fas fa-crown"></i> First User Privileges</h3>
                <p>You are the first user to register! You will be granted Administrator privileges automatically.</p>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($success) && !$is_first_user): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <form class="signup-form" method="POST" onsubmit="return validateForm()">
            <div class="form-group">
                <label for="first_name">First Name</label>
                <div class="input-group">
                    <i class="fas fa-user"></i>
                    <input type="text" id="first_name" name="first_name" value="<?php echo htmlspecialchars($first_name); ?>" required>
                </div>
            </div>
            
            <div class="form-group">
                <label for="last_name">Last Name</label>
                <div class="input-group">
                    <i class="fas fa-user"></i>
                    <input type="text" id="last_name" name="last_name" value="<?php echo htmlspecialchars($last_name); ?>" required>
                </div>
            </div>
            
            <div class="form-group">
                <label for="email">Email</label>
                <div class="input-group">
                    <i class="fas fa-envelope"></i>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
                </div>
            </div>
            
            <div class="form-group">
                <label for="username">Username</label>
                <div class="input-group">
                    <i class="fas fa-at"></i>
                    <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($username); ?>" required>
                </div>
            </div>
            
            <div class="form-group">
                <label for="password">Password</label>
                <div class="input-group">
                    <i class="fas fa-lock"></i>
                    <input type="password" id="password" name="password" required onkeyup="checkPasswordStrength(this.value)">
                </div>
                <div id="password-strength" class="password-strength"></div>
            </div>
            
            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <div class="input-group">
                    <i class="fas fa-lock"></i>
                    <input type="password" id="confirm_password" name="confirm_password" required>
                </div>
            </div>
            
            <div class="form-group">
                <label for="role">I am a:</label>
                <div class="input-group">
                    <i class="fas fa-user-tag"></i>
                    <select id="role" name="role" required <?php echo $is_first_user ? 'disabled' : ''; ?>>
                        <option value="">-- Select Role --</option>
                        <option value="student" <?php echo $role === 'student' ? 'selected' : ''; ?>>Student</option>
                        <option value="staff" <?php echo $role === 'staff' ? 'selected' : ''; ?>>Staff</option>
                        <option value="parent" <?php echo $role === 'parent' ? 'selected' : ''; ?>>Parent</option>
                        
                    </select>
                </div>
                <?php if ($is_first_user): ?>
                    <input type="hidden" name="role" value="admin">
                    <p class="help-text">First user automatically becomes an Administrator</p>
                <?php endif; ?>
            </div>
            
            <button type="submit">SIGN UP</button>
        </form>
        
        <div class="login-link">
            Already have an account? <a href="index.php">Login here</a>
        </div>
    </div>

    <script>
        // Background images array - school/education themed
        const backgroundImages = [
            'https://images.unsplash.com/photo-1523050854058-8df90110c9f1?ixlib=rb-1.2.1&auto=format&fit=crop&w=1950&q=80',
            'https://images.unsplash.com/photo-1560785496-3c9d27877182?ixlib=rb-1.2.1&auto=format&fit=crop&w=1947&q=80',
            'https://images.unsplash.com/photo-1517245386807-bb43f82c33c4?ixlib=rb-1.2.1&auto=format&fit=crop&w=1950&q=80',
            'https://images.unsplash.com/photo-1571260899304-425eee4c7efc?ixlib=rb-1.2.1&auto=format&fit=crop&w=1950&q=80',
            'https://images.unsplash.com/photo-1591123120675-6f7f1aae0e5b?ixlib=rb-1.2.1&auto=format&fit=crop&w=1949&q=80'
        ];
        
        let currentImageIndex = 0;
        
        function changeBackground() {
            const backgroundContainer = document.getElementById('background-container');
            currentImageIndex = (currentImageIndex + 1) % backgroundImages.length;
            
            // Preload next image
            const nextImage = new Image();
            nextImage.src = backgroundImages[currentImageIndex];
            
            // Change background after image is loaded
            nextImage.onload = function() {
                backgroundContainer.style.backgroundImage = `url(${backgroundImages[currentImageIndex]})`;
            };
        }
        
        function checkPasswordStrength(password) {
            const strengthMeter = document.getElementById('password-strength');
            
            if (password.length === 0) {
                strengthMeter.textContent = '';
                strengthMeter.className = 'password-strength';
                return;
            }
            
            let strength = 0;
            
            // Check length
            if (password.length >= 8) strength++;
            
            // Check for uppercase
            if (/[A-Z]/.test(password)) strength++;
            
            // Check for lowercase
            if (/[a-z]/.test(password)) strength++;
            
            // Check for numbers
            if (/[0-9]/.test(password)) strength++;
            
            // Check for special characters
            if (/[^A-Za-z0-9]/.test(password)) strength++;
            
            let strengthText = '';
            let strengthClass = '';
            
            switch (strength) {
                case 0:
                case 1:
                case 2:
                    strengthText = 'Weak';
                    strengthClass = 'weak';
                    break;
                case 3:
                case 4:
                    strengthText = 'Medium';
                    strengthClass = 'medium';
                    break;
                case 5:
                    strengthText = 'Strong';
                    strengthClass = 'strong';
                    break;
            }
            
            strengthMeter.textContent = 'Strength: ' + strengthText;
            strengthMeter.className = 'password-strength ' + strengthClass;
        }
        
        function validateForm() {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (password !== confirmPassword) {
                alert('Passwords do not match');
                return false;
            }
            
            return true;
        }
        
        // Initialize background and start rotation
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('background-container').style.backgroundImage = `url(${backgroundImages[0]})`;
            setInterval(changeBackground, 5000);
        });
    </script>
</body>
</html>