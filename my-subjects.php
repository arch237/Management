<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in and is student
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header('Location: index.php');
    exit();
}

// Initialize variables
$student = [];
$currentClass = [];
$subjects = [];
$teachers = [];

// Get student information
try {
    $stmt = $pdo->prepare("
        SELECT s.*, u.first_name, u.last_name, u.email, u.is_approved
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        WHERE u.id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $student = $stmt->fetch();
} catch (PDOException $e) {
    error_log("Error fetching student info: " . $e->getMessage());
}

// Check if student is approved
if (!$student || !$student['is_approved']) {
    header('Location: student.php');
    exit();
}

// Get current class
try {
    $stmt = $pdo->prepare("
        SELECT c.* 
        FROM classes c 
        JOIN class_students cs ON c.id = cs.class_id 
        WHERE cs.student_id = ? AND cs.is_current = TRUE
    ");
    $stmt->execute([$student['id']]);
    $currentClass = $stmt->fetch();
} catch (PDOException $e) {
    error_log("Error fetching current class: " . $e->getMessage());
}

// Get subjects for current class with teacher information
if ($currentClass) {
    try {
        $stmt = $pdo->prepare("
            SELECT s.*, ts.teacher_id, u.first_name, u.last_name, u.email
            FROM subjects s
            JOIN class_subjects cs ON s.id = cs.subject_id
            LEFT JOIN teacher_subjects ts ON s.id = ts.subject_id AND ts.class_id = ?
            LEFT JOIN staff st ON ts.teacher_id = st.id
            LEFT JOIN users u ON st.user_id = u.id
            WHERE cs.class_id = ?
            ORDER BY s.name
        ");
        $stmt->execute([$currentClass['id'], $currentClass['id']]);
        $subjects = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching subjects: " . $e->getMessage());
    }
}

// Get all subject teachers for the current class
if ($currentClass) {
    try {
        $stmt = $pdo->prepare("
            SELECT ts.subject_id, st.id as teacher_id, 
                   u.first_name, u.last_name, u.email
            FROM teacher_subjects ts
            JOIN staff st ON ts.teacher_id = st.id
            JOIN users u ON st.user_id = u.id
            WHERE ts.class_id = ?
            ORDER BY ts.subject_id
        ");
        $stmt->execute([$currentClass['id']]);
        $teachers = $stmt->fetchAll();
        
        // Group teachers by subject
        $teachersBySubject = [];
        foreach ($teachers as $teacher) {
            $teachersBySubject[$teacher['subject_id']][] = $teacher;
        }
    } catch (PDOException $e) {
        error_log("Error fetching teachers: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Subjects - Student Dashboard</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #3f37c9;
            --success: #4cc9f0;
            --info: #4895ef;
            --warning: #f72585;
            --danger: #e63946;
            --light: #f8f9fa;
            --dark: #212529;
            --bg-light: #f5f7fb;
            --card-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        
        .subjects-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 1rem;
        }
        
        .subject-card {
            background: white;
            border-radius: 10px;
            box-shadow: var(--card-shadow);
            padding: 1.2rem;
            transition: transform 0.3s;
            border-top: 4px solid var(--primary);
            display: flex;
            flex-direction: column;
        }
        
        .subject-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 15px rgba(0, 0, 0, 0.1);
        }
        
        .subject-card h3 {
            color: var(--primary);
            margin-bottom: 5px;
        }
        
        .subject-code {
            color: #777;
            font-size: 0.9rem;
            margin-bottom: 10px;
        }
        
        .subject-desc {
            color: #555;
            margin-bottom: 15px;
            flex-grow: 1;
        }
        
        .teacher-info {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
            padding: 8px 0;
            border-top: 1px solid #eee;
        }
        
        .teacher-info i {
            margin-right: 8px;
            color: var(--info);
        }
        
        .subject-actions {
            margin-top: auto;
        }
        
        .class-info {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 1rem;
        }
        
        .info-item {
            display: flex;
            flex-direction: column;
            background: #f7f9ff;
            padding: 10px 15px;
            border-radius: 8px;
            min-width: 150px;
        }
        
        .info-label {
            font-size: 0.8rem;
            color: #777;
        }
        
        .info-value {
            font-weight: bold;
            color: var(--dark);
        }
        
        .no-data {
            text-align: center;
            padding: 2rem;
            color: #6c757d;
        }
        
        .no-data i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #dee2e6;
        }
        
        /* Responsive styles */
        @media (max-width: 768px) {
            .subjects-grid {
                grid-template-columns: 1fr;
            }
            
            .class-info {
                flex-direction: column;
            }
            
            .info-item {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="header" style="height:12%;">
        <div class="logo">STUDENT INTERFACE</div>
        <div class="user-info">
            <img src="uploads/<?php echo $_SESSION['profile_image'] ?? 'default.png'; ?>" alt="User">
            <span><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
            <button class="logout-btn" onclick="location.href='logout.php'">Logout</button>
        </div>
    </div>
    
    <div class="sidebar">
        <ul class="sidebar-menu">
            <li><a href="student.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="my-grades.php"><i class="fas fa-file-alt"></i> My Grades</a></li>
            <li><a href="my-attendance.php"><i class="fas fa-calendar-alt"></i> Attendance</a></li>
            <li class="active"><a href="#"><i class="fas fa-book"></i> Subjects</a></li>
            <li><a href="my-performance.php"><i class="fas fa-chart-line"></i> Performance</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1>My Subjects</h1>
        
        <?php if ($currentClass): ?>
            <div class="card">
                <h2>Current Class Information</h2>
                <div class="class-info">
                    <div class="info-item">
                        <span class="info-label">Class Name</span>
                        <span class="info-value"><?php echo htmlspecialchars($currentClass['name']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Grade Level</span>
                        <span class="info-value"><?php echo htmlspecialchars($currentClass['grade_level']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Section</span>
                        <span class="info-value"><?php echo htmlspecialchars($currentClass['section']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Room</span>
                        <span class="info-value"><?php echo htmlspecialchars($currentClass['room'] ?? 'N/A'); ?></span>
                    </div>
                </div>
            </div>
            
            <div class="card">
                <h2>My Subjects</h2>
                
                <?php if (!empty($subjects)): ?>
                    <div class="subjects-grid">
                        <?php foreach ($subjects as $subject): ?>
                            <div class="subject-card">
                                <h3><?php echo htmlspecialchars($subject['name']); ?></h3>
                                <p class="subject-code"><?php echo htmlspecialchars($subject['subject_code']); ?></p>
                                <p class="subject-desc"><?php echo htmlspecialchars($subject['description'] ?? 'No description available'); ?></p>
                                
                                <?php if ($subject['teacher_id']): ?>
                                    <div class="teacher-info">
                                        <i class="fas fa-chalkboard-teacher"></i>
                                        <span><?php echo htmlspecialchars($subject['first_name'] . ' ' . $subject['last_name']); ?></span>
                                    </div>
                                <?php else: ?>
                                    <div class="teacher-info">
                                        <i class="fas fa-question-circle"></i>
                                        <span>Teacher not assigned</span>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="subject-actions">
                                    <a href="my-grades.php?subject=<?php echo $subject['id']; ?>" class="btn btn-secondary">
                                        <i class="fas fa-chart-bar"></i> View Grades
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="no-data">
                        <i class="fas fa-book-open"></i>
                        <p>No subjects assigned to your class yet.</p>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="card">
                <h2>Subject Teachers</h2>
                
                <?php if (!empty($teachers)): ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Teacher</th>
                                <th>Email</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjects as $subject): ?>
                                <?php 
                                // Check if this subject has teachers assigned
                                $subjectTeachers = [];
                                if (isset($teachersBySubject[$subject['id']])) {
                                    $subjectTeachers = $teachersBySubject[$subject['id']];
                                }
                                ?>
                                
                                <?php if (!empty($subjectTeachers)): ?>
                                    <?php foreach ($subjectTeachers as $teacher): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($subject['name']); ?></td>
                                            <td><?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name']); ?></td>
                                            <td><?php echo htmlspecialchars($teacher['email']); ?></td>
                                            <td>
                                                <a href="mailto:<?php echo $teacher['email']; ?>" class="btn btn-primary">
                                                    <i class="fas fa-envelope"></i> Email
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($subject['name']); ?></td>
                                        <td colspan="3" style="color: #6c757d; font-style: italic;">
                                            No teacher assigned for this subject
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="no-data">
                        <i class="fas fa-user-tie"></i>
                        <p>No teacher information available yet.</p>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="card">
                <h2>No Class Assigned</h2>
                <div class="no-data">
                    <i class="fas fa-exclamation-circle"></i>
                    <p>You have not been assigned to a class yet. Please contact the administration.</p>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        // Simple JavaScript to enhance the UI
        document.addEventListener('DOMContentLoaded', function() {
            // Add hover effects to subject cards
            const subjectCards = document.querySelectorAll('.subject-card');
            subjectCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-5px)';
                    this.style.boxShadow = '0 8px 15px rgba(0, 0, 0, 0.1)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                    this.style.boxShadow = '0 4px 6px rgba(0, 0, 0, 0.1)';
                });
            });
            
            // Add confirmation for email actions
            const emailButtons = document.querySelectorAll('a[href^="mailto:"]');
            emailButtons.forEach(button => {
                button.addEventListener('click', function() {
                    const teacherName = this.closest('tr').querySelector('td:nth-child(2)').textContent;
                    console.log('Preparing email to: ' + teacherName);
                    // The mailto link will handle the rest
                });
            });
        });
    </script>
</body>
</html>