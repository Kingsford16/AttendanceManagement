<?php
// dashboards/student_dashboard.php
$student_id = getUserId();
$student_name = getUserName();

// Handle course request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_course'])) {
    $course_id = intval($_POST['course_id']);
    
    // Check if already requested
    $check_stmt = $conn->prepare("SELECT id FROM course_requests WHERE course_id = ? AND student_id = ?");
    $check_stmt->bind_param("ii", $course_id, $student_id);
    $check_stmt->execute();
    $check_stmt->store_result();
    
    if ($check_stmt->num_rows > 0) {
        setFlashMessage("You have already requested this course.", "warning");
    } else {
        $stmt = $conn->prepare("INSERT INTO course_requests (course_id, student_id) VALUES (?, ?)");
        $stmt->bind_param("ii", $course_id, $student_id);
        
        if ($stmt->execute()) {
            setFlashMessage("Course request submitted successfully!", "success");
        } else {
            setFlashMessage("Failed to submit course request.", "error");
        }
        $stmt->close();
    }
    $check_stmt->close();
    
    header("Location: dashboard.php");
    exit;
}

// Handle attendance marking
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_attendance'])) {
    $attendance_code = sanitizeInput($_POST['attendance_code']);
    
    // Find active session with this code
    $stmt = $conn->prepare("SELECT s.id, s.course_id FROM sessions s 
                            JOIN enrollments e ON s.course_id = e.course_id 
                            WHERE s.attendance_code = ? AND s.status = 'active' 
                            AND s.code_expires_at > NOW() AND e.student_id = ? AND e.status = 'active' 
                            LIMIT 1");
    $stmt->bind_param("si", $attendance_code, $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $session = $result->fetch_assoc();
        $session_id = $session['id'];
        
        // Check if already marked
        $check_att = $conn->prepare("SELECT id FROM attendance WHERE session_id = ? AND student_id = ?");
        $check_att->bind_param("ii", $session_id, $student_id);
        $check_att->execute();
        $check_att->store_result();
        
        if ($check_att->num_rows > 0) {
            setFlashMessage("You have already marked attendance for this session.", "warning");
        } else {
            // Determine if late (after 10 minutes)
            $time_stmt = $conn->prepare("SELECT TIMESTAMPDIFF(MINUTE, start_time, NOW()) as minutes_late FROM sessions WHERE id = ?");
            $time_stmt->bind_param("i", $session_id);
            $time_stmt->execute();
            $time_result = $time_stmt->get_result();
            $time_data = $time_result->fetch_assoc();
            $status = ($time_data['minutes_late'] > 10) ? 'late' : 'present';
            $time_stmt->close();
            
            $att_stmt = $conn->prepare("INSERT INTO attendance (session_id, student_id, status) VALUES (?, ?, ?)");
            $att_stmt->bind_param("iis", $session_id, $student_id, $status);
            
            if ($att_stmt->execute()) {
                setFlashMessage("Attendance marked successfully as $status!", "success");
            } else {
                setFlashMessage("Failed to mark attendance.", "error");
            }
            $att_stmt->close();
        }
        $check_att->close();
    } else {
        setFlashMessage("Invalid or expired attendance code.", "error");
    }
    $stmt->close();
    
    header("Location: dashboard.php");
    exit;
}

// Get available courses
$available_courses = [];
$stmt = $conn->prepare("SELECT c.id, c.course_code, c.course_name, c.description, u.full_name as instructor_name,
                        (SELECT COUNT(*) FROM enrollments WHERE course_id = c.id) as enrolled_count,
                        CASE WHEN cr.id IS NOT NULL THEN cr.status ELSE NULL END as request_status
                        FROM courses c 
                        JOIN users u ON c.faculty_id = u.id 
                        LEFT JOIN course_requests cr ON c.id = cr.course_id AND cr.student_id = ?
                        WHERE c.status = 'active'
                        ORDER BY c.course_name ASC");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $available_courses[] = $row;
}
$stmt->close();

// Get enrolled courses
$enrolled_courses = [];
$stmt = $conn->prepare("SELECT c.id, c.course_code, c.course_name, u.full_name as instructor_name,
                        (SELECT COUNT(*) FROM sessions WHERE course_id = c.id AND status = 'completed') as total_sessions,
                        (SELECT COUNT(*) FROM attendance a JOIN sessions s ON a.session_id = s.id 
                         WHERE s.course_id = c.id AND a.student_id = ? AND a.status IN ('present', 'late')) as attended_sessions
                        FROM courses c 
                        JOIN users u ON c.faculty_id = u.id
                        JOIN enrollments e ON c.id = e.course_id
                        WHERE e.student_id = ? AND e.status = 'active'
                        ORDER BY c.course_name ASC");
$stmt->bind_param("ii", $student_id, $student_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $enrolled_courses[] = $row;
}
$stmt->close();

// Get recent attendance records
$attendance_records = [];
$stmt = $conn->prepare("SELECT c.course_code, c.course_name, s.session_date, s.start_time, a.status, a.marked_at
                        FROM attendance a
                        JOIN sessions s ON a.session_id = s.id
                        JOIN courses c ON s.course_id = c.id
                        WHERE a.student_id = ?
                        ORDER BY a.marked_at DESC
                        LIMIT 10");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $attendance_records[] = $row;
}
$stmt->close();

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard - Ashesi Attendance</title>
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
                <h1>Student Dashboard</h1>
                <p>Welcome, <?php echo htmlspecialchars($student_name); ?>!</p>
            </div>

            <div class="dashboard-grid">
                <aside class="dashboard-side">
                    <div class="profile-card">
                        <h3><?php echo htmlspecialchars($student_name); ?></h3>
                        <p class="muted">Student</p>
                    </div>

                    <div class="side-stats">
                        <div class="stat-card small">
                            <i class="fas fa-book-open"></i>
                            <div>
                                <h4><?php echo count($enrolled_courses); ?></h4>
                                <p>Enrolled</p>
                            </div>
                        </div>
                        <div class="stat-card small">
                            <i class="fas fa-plus-circle"></i>
                            <div>
                                <h4><?php echo count($available_courses); ?></h4>
                                <p>Available</p>
                            </div>
                        </div>
                        <div class="stat-card small">
                            <i class="fas fa-history"></i>
                            <div>
                                <h4><?php echo count($attendance_records); ?></h4>
                                <p>Recent</p>
                            </div>
                        </div>
                    </div>

                    <div class="side-actions">
                        <button class="btn btn-block btn-primary" onclick="document.getElementById('attendance_code').focus();">
                            <i class="fas fa-qrcode"></i> Quick Mark
                        </button>
                        <a href="view_attendance.php" class="btn btn-block btn-secondary">View Attendance</a>
                    </div>
                </aside>

                <section class="dashboard-content">
            <!-- Mark Attendance Section -->
                <h2><i class="fas fa-qrcode"></i> Mark Attendance</h2>
                <div class="attendance-form-container">
                    <form method="POST" class="attendance-form">
                        <input type="hidden" name="mark_attendance" value="1">
                        <div class="form-group">
                            <label for="attendance_code">Enter Attendance Code</label>
                            <input type="text" id="attendance_code" name="attendance_code" 
                                   placeholder="Enter code from instructor" required 
                                   pattern="[A-Z0-9]{6}" maxlength="6" 
                                   style="text-transform: uppercase;">
                            <small>Enter the 6-character code provided by your instructor</small>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-check-circle"></i> Submit Attendance
                        </button>
                    </form>
                </div>
            </section>
            
            <!-- My Courses Section -->
            <section class="dashboard-section">
                <h2><i class="fas fa-book-open"></i> My Enrolled Courses</h2>
                <?php if (empty($enrolled_courses)): ?>
                    <p class="empty-state">You are not enrolled in any courses yet. Request to join courses below.</p>
                <?php else: ?>
                    <div class="courses-grid">
                        <?php foreach ($enrolled_courses as $course): 
                            $attendance_rate = $course['total_sessions'] > 0 
                                ? round(($course['attended_sessions'] / $course['total_sessions']) * 100) 
                                : 0;
                            $rate_class = $attendance_rate >= 75 ? 'good' : ($attendance_rate >= 50 ? 'warning' : 'danger');
                        ?>
                            <div class="course-card">
                                <div class="course-header">
                                    <h3><?php echo htmlspecialchars($course['course_code']); ?></h3>
                                    <span class="attendance-badge <?php echo $rate_class; ?>">
                                        <?php echo $attendance_rate; ?>%
                                    </span>
                                </div>
                                <h4><?php echo htmlspecialchars($course['course_name']); ?></h4>
                                <p class="course-instructor">
                                    <i class="fas fa-user-tie"></i> 
                                    <?php echo htmlspecialchars($course['instructor_name']); ?>
                                </p>
                                <div class="course-stats">
                                    <div class="stat">
                                        <span class="stat-value"><?php echo $course['attended_sessions']; ?></span>
                                        <span class="stat-label">Attended</span>
                                    </div>
                                    <div class="stat">
                                        <span class="stat-value"><?php echo $course['total_sessions']; ?></span>
                                        <span class="stat-label">Total Sessions</span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
            
            <!-- Available Courses Section -->
            <section class="dashboard-section">
                <h2><i class="fas fa-plus-circle"></i> Request to Join Courses</h2>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Course Code</th>
                                <th>Course Name</th>
                                <th>Instructor</th>
                                <th>Enrolled</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($available_courses as $course): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($course['course_code']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($course['course_name']); ?></td>
                                    <td><?php echo htmlspecialchars($course['instructor_name']); ?></td>
                                    <td><?php echo $course['enrolled_count']; ?> students</td>
                                    <td>
                                        <?php if ($course['request_status'] === 'pending'): ?>
                                            <span class="badge badge-warning">Pending</span>
                                        <?php elseif ($course['request_status'] === 'approved'): ?>
                                            <span class="badge badge-success">Approved</span>
                                        <?php elseif ($course['request_status'] === 'rejected'): ?>
                                            <span class="badge badge-danger">Rejected</span>
                                        <?php else: ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="request_course" value="1">
                                                <input type="hidden" name="course_id" value="<?php echo $course['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-primary">
                                                    <i class="fas fa-paper-plane"></i> Request
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
            
            <!-- Recent Attendance Section -->
            <section class="dashboard-section">
                <h2><i class="fas fa-history"></i> Recent Attendance Records</h2>
                <?php if (empty($attendance_records)): ?>
                    <p class="empty-state">No attendance records yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Course</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Status</th>
                                    <th>Marked At</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($attendance_records as $record): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($record['course_code']); ?></strong><br>
                                            <small><?php echo htmlspecialchars($record['course_name']); ?></small>
                                        </td>
                                        <td><?php echo date('M d, Y', strtotime($record['session_date'])); ?></td>
                                        <td><?php echo date('g:i A', strtotime($record['start_time'])); ?></td>
                                        <td>
                                            <span class="badge badge-<?php 
                                                echo $record['status'] === 'present' ? 'success' : 
                                                    ($record['status'] === 'late' ? 'warning' : 'danger'); 
                                            ?>">
                                                <?php echo ucfirst($record['status']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M d, g:i A', strtotime($record['marked_at'])); ?></td>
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