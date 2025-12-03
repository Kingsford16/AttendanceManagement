<?php
// view_course.php
require_once 'config/database.php';
require_once 'includes/auth.php';

requireLogin();

$user_id = getUserId();
$user_role = getUserRole();
$course_id = intval($_GET['id'] ?? 0);

if ($course_id <= 0) {
    setFlashMessage("Invalid course.", "error");
    header("Location: dashboard.php");
    exit;
}

// Get course details
$course = null;
$stmt = $conn->prepare("SELECT c.*, u.full_name as faculty_name, u.email as faculty_email,
                       (SELECT COUNT(*) FROM enrollments WHERE course_id = c.id AND status = 'active') as enrolled_count,
                       (SELECT COUNT(*) FROM course_requests WHERE course_id = c.id AND status = 'pending') as pending_requests
                       FROM courses c 
                       JOIN users u ON c.faculty_id = u.id 
                       WHERE c.id = ?");
$stmt->bind_param("i", $course_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    $course = $result->fetch_assoc();
}
$stmt->close();

if (!$course) {
    setFlashMessage("Course not found.", "error");
    header("Location: dashboard.php");
    exit;
}

// Check if user has access to this course
$has_access = false;
if ($user_role === 'faculty' && $course['faculty_id'] == $user_id) {
    $has_access = true;
} elseif ($user_role === 'intern') {
    // Check if intern is assigned to this course
    $check_stmt = $conn->prepare("SELECT id FROM faculty_interns WHERE course_id = ? AND intern_id = ? AND status = 'active'");
    $check_stmt->bind_param("ii", $course_id, $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $has_access = $check_result->num_rows > 0;
    $check_stmt->close();
} elseif ($user_role === 'student') {
    // Check if student is enrolled
    $check_stmt = $conn->prepare("SELECT id FROM enrollments WHERE course_id = ? AND student_id = ? AND status = 'active'");
    $check_stmt->bind_param("ii", $course_id, $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $has_access = $check_result->num_rows > 0;
    $check_stmt->close();
}

// Get enrolled students
$students = [];
$stmt = $conn->prepare("SELECT u.id, u.full_name, u.user_id, u.email, e.enrolled_at,
                       (SELECT COUNT(*) FROM attendance a 
                        JOIN sessions s ON a.session_id = s.id 
                        WHERE s.course_id = ? AND a.student_id = u.id AND a.status IN ('present', 'late')) as attended,
                       (SELECT COUNT(*) FROM sessions WHERE course_id = ? AND status = 'completed') as total_sessions
                       FROM enrollments e
                       JOIN users u ON e.student_id = u.id
                       WHERE e.course_id = ? AND e.status = 'active'
                       ORDER BY u.full_name ASC");
$stmt->bind_param("iii", $course_id, $course_id, $course_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}
$stmt->close();

// Get sessions
$sessions = [];
$stmt = $conn->prepare("SELECT s.*, 
                       (SELECT COUNT(*) FROM attendance WHERE session_id = s.id) as attendance_count
                       FROM sessions s
                       WHERE s.course_id = ?
                       ORDER BY s.session_date DESC, s.start_time DESC");
$stmt->bind_param("i", $course_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $sessions[] = $row;
}
$stmt->close();

// Get assigned interns (for faculty view)
$interns = [];
if ($user_role === 'faculty' && $course['faculty_id'] == $user_id) {
    $stmt = $conn->prepare("SELECT u.id, u.full_name, u.email, u.user_id, fi.assigned_at
                           FROM faculty_interns fi
                           JOIN users u ON fi.intern_id = u.id
                           WHERE fi.course_id = ? AND fi.status = 'active'
                           ORDER BY u.full_name ASC");
    $stmt->bind_param("i", $course_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $interns[] = $row;
    }
    $stmt->close();
}

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($course['course_code']); ?> - Course Details</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
                <h1><?php echo htmlspecialchars($course['course_code']); ?></h1>
                <p><?php echo htmlspecialchars($course['course_name']); ?></p>
            </div>
            
            <!-- Course Information -->
            <section class="dashboard-section">
                <h2><i class="fas fa-info-circle"></i> Course Information</h2>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div>
                        <p><strong>Course Code:</strong> <?php echo htmlspecialchars($course['course_code']); ?></p>
                        <p><strong>Course Name:</strong> <?php echo htmlspecialchars($course['course_name']); ?></p>
                        <p><strong>Instructor:</strong> <?php echo htmlspecialchars($course['faculty_name']); ?></p>
                        <p><strong>Email:</strong> <?php echo htmlspecialchars($course['faculty_email']); ?></p>
                    </div>
                    <div>
                        <p><strong>Semester:</strong> <?php echo htmlspecialchars($course['semester'] ?: 'N/A'); ?></p>
                        <p><strong>Year:</strong> <?php echo htmlspecialchars($course['year'] ?: 'N/A'); ?></p>
                        <p><strong>Enrolled Students:</strong> <?php echo $course['enrolled_count']; ?> / <?php echo $course['max_students']; ?></p>
                        <p><strong>Status:</strong> 
                            <span class="badge badge-<?php echo $course['status'] === 'active' ? 'success' : 'secondary'; ?>">
                                <?php echo ucfirst($course['status']); ?>
                            </span>
                        </p>
                    </div>
                </div>
                
                <?php if ($course['description']): ?>
                    <div style="margin-top: 20px;">
                        <p><strong>Description:</strong></p>
                        <p><?php echo nl2br(htmlspecialchars($course['description'])); ?></p>
                    </div>
                <?php endif; ?>
            </section>
            
            <!-- Enrolled Students -->
            <section class="dashboard-section">
                <h2><i class="fas fa-users"></i> Enrolled Students (<?php echo count($students); ?>)</h2>
                <?php if (empty($students)): ?>
                    <p class="empty-state">No students enrolled yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Student ID</th>
                                    <th>Email</th>
                                    <th>Enrolled Date</th>
                                    <th>Attendance</th>
                                    <th>Attendance Rate</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $student): 
                                    $attendance_rate = $student['total_sessions'] > 0 
                                        ? round(($student['attended'] / $student['total_sessions']) * 100) 
                                        : 0;
                                    $rate_class = $attendance_rate >= 75 ? 'success' : ($attendance_rate >= 50 ? 'warning' : 'danger');
                                ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($student['full_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($student['user_id']); ?></td>
                                        <td><?php echo htmlspecialchars($student['email']); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($student['enrolled_at'])); ?></td>
                                        <td><?php echo $student['attended']; ?> / <?php echo $student['total_sessions']; ?></td>
                                        <td>
                                            <span class="badge badge-<?php echo $rate_class; ?>">
                                                <?php echo $attendance_rate; ?>%
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
            
            <!-- Sessions -->
            <section class="dashboard-section">
                <h2><i class="fas fa-calendar-alt"></i> Class Sessions (<?php echo count($sessions); ?>)</h2>
                <?php if (empty($sessions)): ?>
                    <p class="empty-state">No sessions created yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Title</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Location</th>
                                    <th>Attendance Code</th>
                                    <th>Students Marked</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($sessions as $session): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($session['title'] ?: 'Class Session'); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($session['session_date'])); ?></td>
                                        <td>
                                            <?php echo date('g:i A', strtotime($session['start_time'])); ?> - 
                                            <?php echo date('g:i A', strtotime($session['end_time'])); ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($session['location'] ?: 'N/A'); ?></td>
                                        <td><code><?php echo htmlspecialchars($session['attendance_code']); ?></code></td>
                                        <td><?php echo $session['attendance_count']; ?></td>
                                        <td>
                                            <span class="badge badge-<?php 
                                                echo $session['status'] === 'active' ? 'success' : 
                                                    ($session['status'] === 'completed' ? 'secondary' : 'warning'); 
                                            ?>">
                                                <?php echo ucfirst($session['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($user_role === 'faculty' || $user_role === 'intern'): ?>
                                                <a href="view_attendance.php?session_id=<?php echo $session['id']; ?>" 
                                                   class="btn btn-sm btn-secondary">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
            
            <!-- Assigned Interns (Faculty only) -->
            <?php if (!empty($interns)): ?>
                <section class="dashboard-section">
                    <h2><i class="fas fa-user-friends"></i> Assigned Interns (<?php echo count($interns); ?>)</h2>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>ID</th>
                                    <th>Email</th>
                                    <th>Assigned Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($interns as $intern): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($intern['full_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($intern['user_id']); ?></td>
                                        <td><?php echo htmlspecialchars($intern['email']); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($intern['assigned_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>
            
            <div style="margin-top: 20px;">
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
        </main>
    </div>
    
    <script src="assets/js/main.js"></script>
</body>
</html>