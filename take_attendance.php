<?php
// take_attendance.php
require_once 'config/database.php';
require_once 'includes/auth.php';

requireRole(['intern', 'faculty']);

$user_id = getUserId();
$session_id = intval($_GET['session_id'] ?? 0);

if ($session_id <= 0) {
    setFlashMessage("Invalid session.", "error");
    header("Location: dashboard.php");
    exit;
}

// Handle attendance submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_attendance'])) {
    $attendance_data = $_POST['attendance'] ?? [];
    
    if (!empty($attendance_data)) {
        $success_count = 0;
        foreach ($attendance_data as $student_id => $status) {
            $student_id = intval($student_id);
            if (in_array($status, ['present', 'late', 'absent', 'excused'])) {
                $stmt = $conn->prepare("INSERT INTO attendance (session_id, student_id, status, marked_by) 
                                       VALUES (?, ?, ?, ?) 
                                       ON DUPLICATE KEY UPDATE status = VALUES(status), marked_by = VALUES(marked_by), marked_at = NOW()");
                $stmt->bind_param("iisi", $session_id, $student_id, $status, $user_id);
                if ($stmt->execute()) {
                    $success_count++;
                }
                $stmt->close();
            }
        }
        
        // Update session status to completed if not already
        $update_stmt = $conn->prepare("UPDATE sessions SET status = 'completed' WHERE id = ? AND status != 'completed'");
        $update_stmt->bind_param("i", $session_id);
        $update_stmt->execute();
        $update_stmt->close();
        
        setFlashMessage("Attendance marked for $success_count students!", "success");
        header("Location: dashboard.php");
        exit;
    }
}

// Get session details
$session = null;
$stmt = $conn->prepare("SELECT s.*, c.course_code, c.course_name, c.id as course_id FROM sessions s 
                       JOIN courses c ON s.course_id = c.id WHERE s.id = ?");
$stmt->bind_param("i", $session_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    $session = $result->fetch_assoc();
}
$stmt->close();

if (!$session) {
    setFlashMessage("Session not found.", "error");
    header("Location: dashboard.php");
    exit;
}

// Get enrolled students
$students = [];
$stmt = $conn->prepare("SELECT u.id, u.full_name, u.user_id, u.email, 
                       a.status as current_status, a.marked_at
                       FROM enrollments e
                       JOIN users u ON e.student_id = u.id
                       LEFT JOIN attendance a ON a.student_id = u.id AND a.session_id = ?
                       WHERE e.course_id = ? AND e.status = 'active'
                       ORDER BY u.full_name ASC");
$stmt->bind_param("ii", $session_id, $session['course_id']);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}
$stmt->close();

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Take Attendance - Ashesi Attendance</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .attendance-grid {
            display: grid;
            gap: 15px;
        }
        
        .student-attendance-row {
            background: white;
            padding: 15px;
            border-radius: 8px;
            border: 2px solid #e0e0e0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.3s;
        }
        
        .student-attendance-row:hover {
            border-color: var(--primary-color);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .student-info {
            flex: 1;
        }
        
        .student-name {
            font-weight: 600;
            font-size: 1.1rem;
            color: var(--dark-gray);
        }
        
        .student-id {
            color: #666;
            font-size: 0.9rem;
        }
        
        .attendance-options {
            display: flex;
            gap: 10px;
        }
        
        .attendance-radio {
            display: none;
        }
        
        .attendance-label {
            padding: 10px 20px;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s;
            font-weight: 500;
            border: 2px solid transparent;
        }
        
        .attendance-label.present {
            background: #e8f5e9;
            color: #2e7d32;
        }
        
        .attendance-label.late {
            background: #fff3e0;
            color: #ef6c00;
        }
        
        .attendance-label.absent {
            background: #ffebee;
            color: #c62828;
        }
        
        .attendance-label.excused {
            background: #e3f2fd;
            color: #1565c0;
        }
        
        .attendance-radio:checked + .attendance-label {
            border-color: currentColor;
            font-weight: 700;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }
        
        .quick-actions {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .already-marked {
            opacity: 0.7;
            background: #f5f5f5;
        }
    </style>
</head>
<body class="dashboard-body">
    <?php include 'includes/header.php'; ?>
    
    <div class="dashboard-container">
        <?php include 'includes/sidebar.php'; ?>
        
        <main class="dashboard-main">
            <?php if ($flash): ?>
                <div class="alert alert-<?php echo $flash['type']; ?>">
                    <i class="fas fa-info-circle"></i>
                    <?php echo htmlspecialchars($flash['message']); ?>
                </div>
            <?php endif; ?>
            
            <div class="dashboard-header">
                <h1>Take Attendance</h1>
                <p>
                    <strong><?php echo htmlspecialchars($session['course_code']); ?></strong> - 
                    <?php echo htmlspecialchars($session['course_name']); ?>
                </p>
            </div>
            
            <section class="dashboard-section">
                <div class="session-info" style="background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 20px;">
                    <h3><?php echo htmlspecialchars($session['title'] ?: 'Class Session'); ?></h3>
                    <p>
                        <i class="fas fa-calendar"></i> 
                        <strong>Date:</strong> <?php echo date('l, F d, Y', strtotime($session['session_date'])); ?>
                    </p>
                    <p>
                        <i class="fas fa-clock"></i> 
                        <strong>Time:</strong> 
                        <?php echo date('g:i A', strtotime($session['start_time'])); ?> - 
                        <?php echo date('g:i A', strtotime($session['end_time'])); ?>
                    </p>
                    <?php if ($session['location']): ?>
                        <p>
                            <i class="fas fa-map-marker-alt"></i> 
                            <strong>Location:</strong> <?php echo htmlspecialchars($session['location']); ?>
                        </p>
                    <?php endif; ?>
                    <p>
                        <i class="fas fa-users"></i> 
                        <strong>Total Students:</strong> <?php echo count($students); ?>
                    </p>
                </div>
                
                <form method="POST" id="attendance-form">
                    <input type="hidden" name="submit_attendance" value="1">
                    
                    <div class="quick-actions">
                        <button type="button" class="btn btn-sm btn-success" onclick="markAll('present')">
                            <i class="fas fa-check-double"></i> Mark All Present
                        </button>
                        <button type="button" class="btn btn-sm btn-danger" onclick="markAll('absent')">
                            <i class="fas fa-times-circle"></i> Mark All Absent
                        </button>
                        <button type="button" class="btn btn-sm btn-secondary" onclick="resetAll()">
                            <i class="fas fa-undo"></i> Reset All
                        </button>
                    </div>
                    
                    <?php if (empty($students)): ?>
                        <p class="empty-state">No students enrolled in this course.</p>
                    <?php else: ?>
                        <div class="attendance-grid">
                            <?php foreach ($students as $index => $student): ?>
                                <div class="student-attendance-row <?php echo $student['current_status'] ? 'already-marked' : ''; ?>">
                                    <div class="student-info">
                                        <div class="student-name">
                                            <?php echo htmlspecialchars($student['full_name']); ?>
                                            <?php if ($student['current_status']): ?>
                                                <span class="badge badge-<?php 
                                                    echo $student['current_status'] === 'present' ? 'success' : 
                                                        ($student['current_status'] === 'late' ? 'warning' : 'danger'); 
                                                ?>">
                                                    Already marked: <?php echo ucfirst($student['current_status']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="student-id">
                                            ID: <?php echo htmlspecialchars($student['user_id']); ?> | 
                                            <?php echo htmlspecialchars($student['email']); ?>
                                        </div>
                                    </div>
                                    
                                    <div class="attendance-options">
                                        <input type="radio" 
                                               id="present_<?php echo $student['id']; ?>" 
                                               name="attendance[<?php echo $student['id']; ?>]" 
                                               value="present" 
                                               class="attendance-radio"
                                               <?php echo $student['current_status'] === 'present' ? 'checked' : ''; ?>>
                                        <label for="present_<?php echo $student['id']; ?>" class="attendance-label present">
                                            <i class="fas fa-check"></i> Present
                                        </label>
                                        
                                        <input type="radio" 
                                               id="late_<?php echo $student['id']; ?>" 
                                               name="attendance[<?php echo $student['id']; ?>]" 
                                               value="late" 
                                               class="attendance-radio"
                                               <?php echo $student['current_status'] === 'late' ? 'checked' : ''; ?>>
                                        <label for="late_<?php echo $student['id']; ?>" class="attendance-label late">
                                            <i class="fas fa-clock"></i> Late
                                        </label>
                                        
                                        <input type="radio" 
                                               id="absent_<?php echo $student['id']; ?>" 
                                               name="attendance[<?php echo $student['id']; ?>]" 
                                               value="absent" 
                                               class="attendance-radio"
                                               <?php echo $student['current_status'] === 'absent' ? 'checked' : ''; ?>>
                                        <label for="absent_<?php echo $student['id']; ?>" class="attendance-label absent">
                                            <i class="fas fa-times"></i> Absent
                                        </label>
                                        
                                        <input type="radio" 
                                               id="excused_<?php echo $student['id']; ?>" 
                                               name="attendance[<?php echo $student['id']; ?>]" 
                                               value="excused" 
                                               class="attendance-radio"
                                               <?php echo $student['current_status'] === 'excused' ? 'checked' : ''; ?>>
                                        <label for="excused_<?php echo $student['id']; ?>" class="attendance-label excused">
                                            <i class="fas fa-user-check"></i> Excused
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <div style="margin-top: 30px; display: flex; gap: 10px;">
                            <button type="submit" class="btn btn-primary" style="flex: 1;">
                                <i class="fas fa-save"></i> Save Attendance
                            </button>
                            <a href="dashboard.php" class="btn btn-secondary">
                                <i class="fas fa-arrow-left"></i> Cancel
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </section>
        </main>
    </div>
    
    <script src="assets/js/main.js"></script>
    <script>
        function markAll(status) {
            const radios = document.querySelectorAll(`input[value="${status}"]`);
            radios.forEach(radio => {
                radio.checked = true;
            });
        }
        
        function resetAll() {
            const radios = document.querySelectorAll('.attendance-radio');
            radios.forEach(radio => {
                radio.checked = false;
            });
        }
        
        // Confirm before submission
        document.getElementById('attendance-form').addEventListener('submit', function(e) {
            const checkedCount = document.querySelectorAll('.attendance-radio:checked').length;
            const totalStudents = <?php echo count($students); ?>;
            
            if (checkedCount < totalStudents) {
                if (!confirm(`You have marked ${checkedCount} out of ${totalStudents} students. Continue anyway?`)) {
                    e.preventDefault();
                }
            }
        });
    </script>
</body>
</html>