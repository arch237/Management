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
$payments = [];
$students = [];

// Handle payment actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_payment'])) {
        $student_id = filter_var($_POST['student_id'], FILTER_VALIDATE_INT);
        $description = filter_var($_POST['description'], FILTER_SANITIZE_STRING);
        $amount = filter_var($_POST['amount'], FILTER_VALIDATE_FLOAT);
        $due_date = $_POST['due_date'];
        
        if (!$student_id || !$description || !$amount || !$due_date) {
            $error = "Invalid input data";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO payments (student_id, description, amount, due_date) VALUES (?, ?, ?, ?)");
                $stmt->execute([$student_id, $description, $amount, $due_date]);
                $success = "Payment record added successfully";
            } catch (PDOException $e) {
                $error = "Error adding payment: " . $e->getMessage();
            }
        }
    } elseif (isset($_POST['update_payment'])) {
        $payment_id = filter_var($_POST['payment_id'], FILTER_VALIDATE_INT);
        $status = filter_var($_POST['status'], FILTER_SANITIZE_STRING);
        $payment_method = filter_var($_POST['payment_method'], FILTER_SANITIZE_STRING);
        $transaction_id = filter_var($_POST['transaction_id'], FILTER_SANITIZE_STRING);
        
        if (!$payment_id || !$status) {
            $error = "Invalid input data";
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE payments SET status = ?, payment_method = ?, transaction_id = ?, payment_date = NOW() WHERE id = ?");
                $stmt->execute([$status, $payment_method, $transaction_id, $payment_id]);
                $success = "Payment updated successfully";
            } catch (PDOException $e) {
                $error = "Error updating payment: " . $e->getMessage();
            }
        }
    }
}

// Get all payments
try {
    $stmt = $pdo->query("
        SELECT p.*, s.matricle_number, u.first_name, u.last_name 
        FROM payments p 
        JOIN students s ON p.student_id = s.id 
        JOIN users u ON s.user_id = u.id 
        ORDER BY p.created_at DESC
    ");
    $payments = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching payments: " . $e->getMessage();
}

// Get all students for dropdown
try {
    $students = $pdo->query("
        SELECT s.id, u.first_name, u.last_name, s.matricle_number 
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        ORDER BY u.first_name
    ")->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching students: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Management</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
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
            width: 50%;
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }
        
        .close:hover {
            color: #000;
        }
    </style>
</head>
<body>
    <div class="header" style="height: 12%;">
        <div class="logo">PAYMENT MANAGEMENT</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="admin-dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="staff-management.php"><i class="fas fa-users"></i> Staff Management</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li class="active"><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> System Settings</a></li>
            <li><a href="analytics.php"><i class="fas fa-chart-bar"></i> Analytics</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Payment Management</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card">
            <h2>Add New Payment Record</h2>
            <form method="POST">
                <div class="form-group">
                    <label for="student_id">Student</label>
                    <select id="student_id" name="student_id" class="form-control" required>
                        <option value="">Select Student</option>
                        <?php foreach ($students as $student): ?>
                            <option value="<?php echo $student['id']; ?>">
                                <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name'] . ' (' . $student['matricle_number'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="description">Description</label>
                    <input type="text" id="description" name="description" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="amount">Amount</label>
                    <input type="number" id="amount" name="amount" class="form-control" step="0.01" min="0" required>
                </div>
                
                <div class="form-group">
                    <label for="due_date">Due Date</label>
                    <input type="date" id="due_date" name="due_date" class="form-control" required>
                </div>
                
                <button type="submit" name="add_payment" class="btn btn-primary">Add Payment Record</button>
            </form>
        </div>
        
        <div class="card">
            <h2>Payment Records</h2>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Description</th>
                        <th>Amount</th>
                        <th>Due Date</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name'] . ' (' . $payment['matricle_number'] . ')'); ?></td>
                            <td><?php echo htmlspecialchars($payment['description']); ?></td>
                            <td>XAF<?php echo number_format($payment['amount'], 2); ?></td>
                            <td><?php echo date('M j, Y', strtotime($payment['due_date'])); ?></td>
                            <td>
                                <span class="status-badge <?php echo $payment['status']; ?>">
                                    <?php echo ucfirst($payment['status']); ?>
                                </span>
                            </td>
                            <td>
                                <button class="btn btn-secondary" onclick="editPayment(<?php echo $payment['id']; ?>, '<?php echo $payment['status']; ?>')">Edit</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Edit Payment Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <h2>Edit Payment</h2>
            <form id="editForm" method="POST">
                <input type="hidden" id="payment_id" name="payment_id">
                
                <div class="form-group">
                    <label for="edit_status">Status</label>
                    <select id="edit_status" name="status" class="form-control" required>
                        <option value="pending">Pending</option>
                        <option value="paid">Paid</option>
                        <option value="overdue">Overdue</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="payment_method">Payment Method</label>
                    <input type="text" id="payment_method" name="payment_method" class="form-control">
                </div>
                
                <div class="form-group">
                    <label for="transaction_id">Transaction ID</label>
                    <input type="text" id="transaction_id" name="transaction_id" class="form-control">
                </div>
                
                <button type="submit" name="update_payment" class="btn btn-primary">Update Payment</button>
            </form>
        </div>
    </div>
    
    <script>
        // Get the modal
        const modal = document.getElementById('editModal');
        const closeBtn = document.querySelector('.close');
        
        function editPayment(id, status) {
            document.getElementById('payment_id').value = id;
            document.getElementById('edit_status').value = status;
            modal.style.display = 'block';
        }
        
        closeBtn.addEventListener('click', function() {
            modal.style.display = 'none';
        });
        
        window.addEventListener('click', function(event) {
            if (event.target == modal) {
                modal.style.display = 'none';
            }
        });
    </script>
</body>
</html>