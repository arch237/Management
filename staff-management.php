<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: index.php');
    exit();
}

// Initialize messages
$success = '';
$error = '';

// Handle staff approval
if (isset($_GET['approve'])) {
    $staffId = filter_var($_GET['approve'], FILTER_VALIDATE_INT);
    if ($staffId) {
        try {
            $stmt = $pdo->prepare("UPDATE staff SET is_approved = TRUE WHERE id = ?");
            if ($stmt->execute([$staffId])) {
                $success = "Staff member approved successfully";
            } else {
                $error = "Failed to approve staff member";
            }
        } catch (PDOException $e) {
            $error = "Error approving staff: " . $e->getMessage();
        }
    } else {
        $error = "Invalid staff ID";
    }
}

// Handle staff deletion
if (isset($_GET['delete'])) {
    $staffId = filter_var($_GET['delete'], FILTER_VALIDATE_INT);
    if ($staffId) {
        try {
            // First get user_id from staff table
            $stmt = $pdo->prepare("SELECT user_id FROM staff WHERE id = ?");
            $stmt->execute([$staffId]);
            $userId = $stmt->fetchColumn();
            
            if ($userId) {
                // Delete from staff table
                $stmt = $pdo->prepare("DELETE FROM staff WHERE id = ?");
                $stmt->execute([$staffId]);
                
                // Update user role to student (or keep as staff but mark as inactive)
                $stmt = $pdo->prepare("UPDATE users SET role = 'student' WHERE id = ?");
                $stmt->execute([$userId]);
                
                $success = "Staff member removed successfully";
            } else {
                $error = "Staff member not found";
            }
        } catch (PDOException $e) {
            $error = "Error removing staff: " . $e->getMessage();
        }
    } else {
        $error = "Invalid staff ID";
    }
}

// Handle staff update
if (isset($_POST['update_staff'])) {
    $staffId = filter_var($_POST['staff_id'], FILTER_VALIDATE_INT);
    $department = filter_var($_POST['department'], FILTER_SANITIZE_STRING);
    $position = filter_var($_POST['position'], FILTER_SANITIZE_STRING);
    $salary = filter_var($_POST['salary'], FILTER_SANITIZE_STRING);
    
    if ($staffId && $department && $position) {
        try {
            $stmt = $pdo->prepare("UPDATE staff SET department = ?, position = ?, salary = ? WHERE id = ?");
            if ($stmt->execute([$department, $position, $salary, $staffId])) {
                $success = "Staff information updated successfully";
            } else {
                $error = "Failed to update staff information";
            }
        } catch (PDOException $e) {
            $error = "Error updating staff: " . $e->getMessage();
        }
    } else {
        $error = "Please fill all required fields";
    }
}

// Get all staff members
try {
    $staffMembers = $pdo->query("
        SELECT s.*, u.first_name, u.last_name, u.email, u.username, u.profile_image, u.is_approved as user_approved
        FROM staff s 
        JOIN users u ON s.user_id = u.id 
        ORDER BY u.first_name, u.last_name
    ")->fetchAll();
} catch (PDOException $e) {
    $error = "Error fetching staff: " . $e->getMessage();
    $staffMembers = [];
}

// Get pending staff approvals
try {
    $pendingStaff = $pdo->query("
        SELECT s.*, u.first_name, u.last_name, u.email, u.username
        FROM staff s 
        JOIN users u ON s.user_id = u.id 
        WHERE s.is_approved = FALSE 
        ORDER BY u.created_at DESC
    ")->fetchAll();
} catch (PDOException $e) {
    $pendingStaff = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Management - Admin</title>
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
            overflow: auto;
            background-color: rgba(0,0,0,0.5);
        }
        .modal-content {
            background-color: #fefefe;
            margin: 10% auto;
            padding: 20px;
            border: 1px solid #888;
            width: 50%;
            border-radius: 5px;
        }
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }
        .close:hover {
            color: black;
        }
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
        .status-pending {
            background-color: #ff9800;
            color: white;
        }
        .status-approved {
            background-color: #4caf50;
            color: white;
        }
    </style>
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">STAFF MANAGEMENT</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="admin-dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="admin.php"><i class="fas fa-users"></i> User Management</a></li>
            <li><a href="admin-classes-subjects.php"><i class="fas fa-book"></i> Classes & Subjects</a></li>
            <li class="active"><a href="staff-management.php"><i class="fas fa-chalkboard-teacher"></i> Staff Management</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> Student Records</a></li>
            <li><a href="report-cards.php"><i class="fas fa-clipboard-list"></i> Report Cards</a></li>
            <li><a href="payments.php"><i class="fas fa-credit-card"></i> Payment Management</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> Notifications</a></li>
<li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
<?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'staff'): ?>
<li><a href="send-notification.php"><i class="fas fa-paper-plane"></i> Send Notification</a></li>
<?php endif; ?>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>Staff Management</h1>
        
        <?php if (!empty($success)): ?>
            <div class="success-message"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <!-- Pending Approvals Section -->
        <?php if (!empty($pendingStaff)): ?>
        <div class="card">
            <h2>Pending Staff Approvals</h2>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Staff ID</th>
                        <th>Department</th>
                        <th>Position</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingStaff as $staff): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($staff['first_name'] . ' ' . $staff['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($staff['email']); ?></td>
                            <td><?php echo htmlspecialchars($staff['staff_id']); ?></td>
                            <td><?php echo htmlspecialchars($staff['department'] ?? 'Not set'); ?></td>
                            <td><?php echo htmlspecialchars($staff['position'] ?? 'Not set'); ?></td>
                            <td>
                                <a href="staff-management.php?approve=<?php echo $staff['id']; ?>" class="btn btn-primary">Approve</a>
                                <a href="staff-management.php?delete=<?php echo $staff['id']; ?>" class="btn btn-danger" onclick="return confirm('Are you sure you want to remove this staff member?')">Reject</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        
        <!-- All Staff Members Section -->
        <div class="card">
            <h2>All Staff Members</h2>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Staff ID</th>
                        <th>Department</th>
                        <th>Position</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($staffMembers as $staff): ?>
                        <tr>
                            <td>
                                <img src="uploads/<?php echo $staff['profile_image'] ?? 'default.png'; ?>" alt="Profile" style="width: 30px; height: 30px; border-radius: 50%; margin-right: 10px; vertical-align: middle;">
                                <?php echo htmlspecialchars($staff['first_name'] . ' ' . $staff['last_name']); ?>
                            </td>
                            <td><?php echo htmlspecialchars($staff['email']); ?></td>
                            <td><?php echo htmlspecialchars($staff['staff_id']); ?></td>
                            <td><?php echo htmlspecialchars($staff['department'] ?? 'Not set'); ?></td>
                            <td><?php echo htmlspecialchars($staff['position'] ?? 'Not set'); ?></td>
                            
                            <td>
                                <button class="btn btn-secondary" onclick="openEditModal(<?php echo htmlspecialchars(json_encode($staff)); ?>)">Edit</button>
                                <a href="staff-management.php?delete=<?php echo $staff['id']; ?>" class="btn btn-danger" onclick="return confirm('Are you sure you want to remove this staff member?')">Remove</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Edit Staff Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <h2>Edit Staff Information</h2>
            <form id="editStaffForm" method="POST">
                <input type="hidden" name="staff_id" id="modal_staff_id">
                
                <div class="form-group">
                    <label for="modal_staff_name">Name</label>
                    <input type="text" id="modal_staff_name" class="form-control" disabled>
                </div>
                
                <div class="form-group">
                    <label for="modal_staff_id">Staff ID</label>
                    <input type="text" id="modal_staff_id_display" class="form-control" disabled>
                </div>
                
                <div class="form-group">
                    <label for="modal_department">Department *</label>
                    <input type="text" name="department" id="modal_department" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="modal_position">Position *</label>
                    <input type="text" name="position" id="modal_position" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="modal_salary">Salary</label>
                    <input type="text" name="salary" id="modal_salary" class="form-control">
                </div>
                
                <div class="form-buttons">
                    <button type="submit" name="update_staff" class="btn btn-primary">Update</button>
                    <button type="button" class="btn btn-secondary" onclick="closeEditModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        // Get the modal
        var modal = document.getElementById("editModal");
        
        // Get the <span> element that closes the modal
        var span = document.getElementsByClassName("close")[0];
        
        // Function to open the modal with staff data
        function openEditModal(staff) {
            document.getElementById("modal_staff_id").value = staff.id;
            document.getElementById("modal_staff_name").value = staff.first_name + " " + staff.last_name;
            document.getElementById("modal_staff_id_display").value = staff.staff_id;
            document.getElementById("modal_department").value = staff.department || '';
            document.getElementById("modal_position").value = staff.position || '';
            document.getElementById("modal_salary").value = staff.salary || '';
            
            modal.style.display = "block";
        }
        
        // Function to close the modal
        function closeEditModal() {
            modal.style.display = "none";
        }
        
        // When the user clicks on <span> (x), close the modal
        span.onclick = function() {
            closeEditModal();
        }
        
        // When the user clicks anywhere outside of the modal, close it
        window.onclick = function(event) {
            if (event.target == modal) {
                closeEditModal();
            }
        }
    </script>
</body>
</html>