<?php
session_start();
require_once 'config/database.php';

// Check if database connection is successful
if (!$pdo) {
    $error = 'Database connection failed. Please try again later.';
}

// Check if this is a fresh installation (no users in database)
try {
    $stmt = $pdo->query("SELECT COUNT(*) as user_count FROM users");
    $result = $stmt->fetch();
    $is_fresh_installation = ($result['user_count'] == 0);
} catch (PDOException $e) {
    $is_fresh_installation = false;
    error_log("Error checking user count: " . $e->getMessage());
}

// Redirect to signup if fresh installation
if ($is_fresh_installation && basename($_SERVER['PHP_SELF']) !== 'signup.php') {
    header('Location: signup.php');
    exit();
}

// Login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = filter_var(trim($_POST['username']), FILTER_SANITIZE_STRING);
    $password = $_POST['password'];
    
    try {
        // Check if user exists and is active
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND is_active = TRUE");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            // Check if user is approved
            if (!$user['is_approved']) {
                $error = "Your account is pending approval by an administrator.";
            } else {
                // Login successful
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['first_name'] = $user['first_name'];
                $_SESSION['last_name'] = $user['last_name'];
                $_SESSION['profile_image'] = $user['profile_image'];
                
                // Redirect based on role
                switch ($_SESSION['role']) {
                    case 'admin':
                        header('Location: admin-dashboard.php');
                        break;
                    case 'staff':
                        header('Location: staff.php');
                        break;
                    case 'student':
                        header('Location: student.php');
                        break;
                    case 'parent':
                        header('Location: parent.php');
                        break;
                    default:
                        header('Location: index.php');
                }
                exit();
            }
        } else {
            $error = "Invalid username or password";
        }
    } catch (PDOException $e) {
        error_log("Login error: " . $e->getMessage());
        $error = "Login failed. Please try again.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School System - Login</title>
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
        
        .login-container {
            max-width: 450px;
            margin: 50px auto;
            padding: 30px;
            background-color: rgba(255, 255, 255, 0.1); /* Transparent background */
            backdrop-filter: blur(10px); /* Glass effect */
            border-radius: 16px;
            box-shadow: 0 4px 30px rgba(0, 0, 0, 0.3);
            text-align: center;
            position: relative;
            z-index: 1;
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .logo {
            font-size: 28px;
            font-weight: bold;
            color: #fff;
            margin-bottom: 30px;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
        }
        
        .input-group {
            position: relative;
            margin-bottom: 20px;
        }
        
        .input-group i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: rgba(255, 255, 255, 0.7);
        }
        
        .input-group input {
            width: 100%;
            padding: 12px 15px 12px 45px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            border-radius: 8px;
            font-size: 16px;
            background-color: rgba(255, 255, 255, 0.1);
            color: #fff;
            backdrop-filter: blur(5px);
        }
        
        .input-group input:focus {
            outline: none;
            border-color: rgba(255, 255, 255, 0.7);
            background-color: rgba(255, 255, 255, 0.15);
        }
        
        .input-group input::placeholder {
            color: rgba(255, 255, 255, 0.6);
        }
        
        .login-form button {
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
        
        .login-form button:hover {
            background-color: rgba(0, 69, 128, 0.8);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
        }
        
        .footer {
            margin-top: 30px;
            color: rgba(255, 255, 255, 0.7);
            font-size: 14px;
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
        
        .signup-link {
            text-align: center;
            margin-top: 20px;
        }
        
        .signup-link a {
            color: rgba(255, 255, 255, 0.9);
            text-decoration: none;
            font-weight: 500;
        }
        
        .signup-link a:hover {
            text-decoration: underline;
        }
        
        .remember-me {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
            color: rgba(255, 255, 255, 0.8);
        }
        
        .remember-me input {
            margin-right: 8px;
        }
        
        /* Animation for the form */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .login-container {
            animation: fadeIn 0.8s ease-out;
        }
    </style>
</head>
<body>
    <!-- Background container -->
    <div id="background-container" class="background-container">
        <div class="background-overlay"></div>
    </div>
    
    <div class="login-container">
        <div class="logo">SCHOOL MANAGEMENT SYSTEM</div>
        
        <?php if (isset($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <form class="login-form" method="POST">
            <div class="input-group">
                <i class="fas fa-user"></i>
                <input type="text" name="username" placeholder="Username" required value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
            </div>
            
            <div class="input-group">
                <i class="fas fa-lock"></i>
                <input type="password" name="password" placeholder="Password" required>
            </div>
            
            <div class="remember-me">
                <input type="checkbox" id="remember_me" name="remember_me">
                <label for="remember_me">Remember me</label>
            </div>
            
            <button type="submit">LOGIN</button>
        </form>
        
        <div class="signup-link">
            Don't have an account? <a href="signup.php">Sign up here</a>
        </div>
        
        <div class="footer">
            © 2025 School System | All rights reserved to Archimedes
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
        
        // Initialize background and start rotation
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('background-container').style.backgroundImage = `url(${backgroundImages[0]})`;
            setInterval(changeBackground, 5000);
        });
    </script>
</body>
</html>