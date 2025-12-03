<?php
// dashboards/intern_dashboard.php
$intern_id = getUserId();
$intern_name = getUserName();

// Handle Take Attendance (Bulk)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['take_attendance'])) {
    $session_id = intval($_POST['session_id']);
    $attendance_data = $_POST['attendance'] ?? [];
    
    if (!empty($attendance_data)) {
        $success_count = 0;
        foreach ($attendance_data as $student_id => $status) {
            $student_id = intval($student_id);
            if (in_array($status, ['present', 'late', 'absent', 'excused'])) {
                // Insert or update attendance
                $stmt = $conn->prepare("INSERT INTO attendance (session_id, student_id, status, marked_by) 
                                       VALUES (?, ?, ?, ?) 
                                       ON DUPLICATE KEY UPDATE status = VALUES(status), marked_by = VALUES(marked_by), marked_at = NOW()");
                $stmt->bind_param("iisi", $session_id, $student_id, $status, $intern_id);
                if ($stmt->execute()) {
                    $success_count++;
                }
                $stmt->close();
            }
        }
        setFlashMessage("Attendance marked for $success_count students!", "success");
    } else {
        setFlashMessage("No attendance data submitted.", "warning");
    }
    
    header("Location: dashboard.php");
    exit;
}

// Handle Approve/Reject Student Request
if (isset($_GET['approve_student']) || isset($_GET['reject_student'])) {
    $request_id = intval($_GET['approve_student'] ?? $_GET['reject_student']);
    $action = isset($_GET['approve_student']) ? 'approved' : 'rejected';
    
    // Verify intern has access to this course
    $verify_stmt = $conn->prepare("SELECT cr.course_id, cr.student_id FROM course_requests cr 
                                   JOIN faculty_interns fi ON cr.course_id = fi.course_id 
                                   WHERE cr.id = ? AND fi.intern_id = ?");
    $verify_stmt->bind_param("ii", $request_id, $intern_id);
    $verify_stmt->execute();
    $result = $verify_stmt->get_result();
    
    if ($result->num_rows > 0) {
        $request_data = $result->fetch_assoc();
        
        $stmt = $conn->prepare("UPDATE course_requests SET status = ?, processed_at = NOW(), processed_by = ? WHERE id = ?");
        $stmt->bind_param("sii", $action, $intern_id, $request_id);
        
        if ($stmt->execute()) {
            if ($action === 'approved') {
                $enroll_stmt = $conn->prepare("INSERT IGNORE INTO enrollments (course_id, student_id) VALUES (?, ?)");
                $enroll_stmt->bind_param("ii", $request_data['course_id'], $request_data['student_id']);
                $enroll_stmt->execute();
                $enroll_stmt->close();
            }
            setFlashMessage("Request $action successfully!", "success");
        } else {
            setFlashMessage("Failed to process request.", "error");
        }
        $stmt->close();
    }
    $verify_stmt->close();
    
    header("Location: dashboard.php");
    exit;
}

// Get assigned courses
$assigned_courses = [];
$stmt = $conn->prepare("SELECT c.id, c.course_code, c.course_name, c.description, u.full_name as faculty_name,
                        (SELECT COUNT(*) FROM enrollments WHERE course_id = c.id AND status = 'active') as enrolled_count,
                        (SELECT COUNT(*) FROM sessions WHERE course_id = c.id AND status = 'completed') as total_sessions
                        FROM courses c 
                        JOIN users u ON c.faculty_id = u.id
                        JOIN faculty_interns fi ON c.id = fi.course_id
                        WHERE fi.intern_id = ? AND fi.status = 'active'
                        ORDER BY c.course_name ASC");
$stmt->bind_param("i", $intern_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $assigned_courses[] = $row;
}
$stmt->close();

// Get pending requests for assigned courses
$pending_requests = [];
$stmt = $conn->prepare("SELECT cr.id, cr.requested_at, u.full_name as student_name, u.email as student_email, 
                        u.user_id as student_id_number, c.course_code, c.course_name
                        FROM course_requests cr
                        JOIN users u ON cr.student_id = u.id
                        JOIN courses c ON cr.course_id = c.id
                        JOIN faculty_interns fi ON c.id = fi.course_id
                        WHERE fi.intern_id = ? AND cr.status = 'pending'
                        ORDER BY cr.requested_at ASC");
$stmt->bind_param("i", $intern_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $pending_requests[] = $row;
}
$stmt->close();

// Get upcoming sessions
$upcoming_sessions = [];
$stmt = $conn->prepare("SELECT s.*, c.course_code, c.course_name,
                        (SELECT COUNT(*) FROM attendance WHERE session_id = s.id) as attendance_count,
                        (SELECT COUNT(*) FROM enrollments WHERE course_id = s.course_id AND status = 'active') as total_students
                        FROM sessions s
                        JOIN courses c ON s.course_id = c.id
                        JOIN faculty_interns fi ON c.id = fi.course_id
                        WHERE fi.intern_id = ? AND s.session_date >= CURDATE()
                        ORDER BY s.session_date ASC, s.start_time ASC
                        LIMIT 10");
$stmt->bind_param("i", $intern_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $upcoming_sessions[] = $row;
}
$stmt->close();

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Intern Dashboard - Ashesi Attendance</title>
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
                <h1>Faculty Intern Dashboard</h1>
                <p>Welcome, <?php echo htmlspecialchars($intern_name); ?>!</p>
            </div>

            <div class="dashboard-grid">
                <aside class="dashboard-side">
                    <div class="profile-card">
                        <h3><?php echo htmlspecialchars($intern_name); ?></h3>
                        <p class="muted">Faculty Intern</p>
                    </div>

                    <div class="side-stats">
                        <div class="stat-card small">
                            <i class="fas fa-book"></i>
                            <div>
                                <h4><?php echo count($assigned_courses); ?></h4>
                                <p>Assigned</p>
                            </div>
                        </div>
                        <div class="stat-card small">
                            <i class="fas fa-user-clock"></i>
                            <div>
                                <h4><?php echo count($pending_requests); ?></h4>
                                <p>Pending</p>
                            </div>
                        </div>
                        <div class="stat-card small">
                            <i class="fas fa-calendar-alt"></i>
                            <div>
                                <h4><?php echo count($upcoming_sessions); ?></h4>
                                <p>Upcoming</p>
                            </div>
                        </div>
                    </div>

                    <div class="side-actions">
                        <a href="take_attendance.php" class="btn btn-block btn-primary">
                            <i class="fas fa-clipboard-check"></i> Take Attendance
                        </a>
                        <a href="view_course.php" class="btn btn-block btn-secondary">View Courses</a>
                    </div>
                </aside>

                <section class="dashboard-content">
            <!-- Assigned Courses Section -->
                <h2><i class="fas fa-book"></i> My Assigned Courses</h2>
                <?php if (empty($assigned_courses)): ?>
                    <p class="empty-state">You haven't been assigned to any courses yet.</p>
                <?php else: ?>
                    <div class="courses-grid">
                        <?php foreach ($assigned_courses as $course): ?>
                            <div class="course-card">
                                <div class="course-header">
                                    <h3><?php echo htmlspecialchars($course['course_code']); ?></h3>
                                    <span class="badge badge-success">Active</span>
                                </div>
                                <h4><?php echo htmlspecialchars($course['course_name']); ?></h4>
                                <p class="course-instructor">
                                    <i class="fas fa-user-tie"></i> 
                                    <?php echo htmlspecialchars($course['faculty_name']); ?>
                                </p>
                                <?php if ($course['description']): ?>
                                    <p class="course-description"><?php echo htmlspecialchars(substr($course['description'], 0, 100)); ?>...</p>
                                <?php endif; ?>
                                <div class="course-stats">
                                    <div class="stat">
                                        <span class="stat-value"><?php echo $course['enrolled_count']; ?></span>
                                        <span class="stat-label">Students</span>
                                    </div>
                                    <div class="stat">
                                        <span class="stat-value"><?php echo $course['total_sessions']; ?></span>
                                        <span class="stat-label">Sessions</span>
                                    </div>
                                </div>
                                <div class="course-actions">
                                    <a href="view_course.php?id=<?php echo $course['id']; ?>" class="btn btn-sm btn-primary">
                                        <i class="fas fa-eye"></i> View Details
                                    </a>
                                    <a href="take_attendance.php?course_id=<?php echo $course['id']; ?>" class="btn btn-sm btn-secondary">
                                        <i class="fas fa-clipboard-check"></i> Attendance
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
            
            <!-- Pending Approvals Section -->
            <section class="dashboard-section">
                <h2><i class="fas fa-user-check"></i> Student Course Requests</h2>
                <?php if (empty($pending_requests)): ?>
                    <p class="empty-state">No pending requests at this time.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Student Name</th>
                                    <th>Student ID</th>
                                    <th>Email</th>
                                    <th>Course</th>
                                    <th>Requested</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pending_requests as $request): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($request['student_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($request['student_id_number']); ?></td>
                                        <td><?php echo htmlspecialchars($request['student_email']); ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($request['course_code']); ?></strong><br>
                                            <small><?php echo htmlspecialchars($request['course_name']); ?></small>
                                        </td>
                                        <td><?php echo date('M d, Y', strtotime($request['requested_at'])); ?></td>
                                        <td>
                                            <a href="?approve_student=<?php echo $request['id']; ?>" 
                                               class="btn btn-sm btn-success" 
                                               onclick="return confirm('Approve this request?')">
                                                <i class="fas fa-check"></i> Approve
                                            </a>
                                            <a href="?reject_student=<?php echo $request['id']; ?>" 
                                               class="btn btn-sm btn-danger" 
                                               onclick="return confirm('Reject this request?')">
                                                <i class="fas fa-times"></i> Reject
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
            
            <!-- Upcoming Sessions Section -->
            <section class="dashboard-section">
                <h2><i class="fas fa-calendar-alt"></i> Upcoming Sessions</h2>
                <?php if (empty($upcoming_sessions)): ?>
                    <p class="empty-state">No upcoming sessions scheduled.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Course</th>
                                    <th>Title</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Location</th>
                                    <th>Attendance</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($upcoming_sessions as $session): 
                                    $attendance_rate = $session['total_students'] > 0 
                                        ? round(($session['attendance_count'] / $session['total_students']) * 100) 
                                        : 0;
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($session['course_code']); ?></strong><br>
                                            <small><?php echo htmlspecialchars($session['course_name']); ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars($session['title'] ?: 'Class Session'); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($session['session_date'])); ?></td>
                                        <td><?php echo date('g:i A', strtotime($session['start_time'])) . ' - ' . date('g:i A', strtotime($session['end_time'])); ?></td>
                                        <td><?php echo htmlspecialchars($session['location'] ?: 'TBA'); ?></td>
                                        <td>
                                            <?php echo $session['attendance_count']; ?> / <?php echo $session['total_students']; ?>
                                            <span class="text-muted">(<?php echo $attendance_rate; ?>%)</span>
                                        </td>
                                        <td>
                                            <span class="badge badge-<?php 
                                                echo $session['status'] === 'active' ? 'success' : 
                                                    ($session['status'] === 'completed' ? 'secondary' : 'warning'); 
                                            ?>">
                                                <?php echo ucfirst($session['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($session['status'] === 'scheduled' || $session['status'] === 'active'): ?>
                                                <a href="take_attendance.php?session_id=<?php echo $session['id']; ?>" 
                                                   class="btn btn-sm btn-primary">
                                                    <i class="fas fa-clipboard-check"></i> Take Attendance
                                                </a>
                                            <?php else: ?>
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
        </main>
    </div>
    
    <script src="assets/js/main.js"></script>
</body>
</html>