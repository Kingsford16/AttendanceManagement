<?php
// dashboards/faculty_dashboard.php
$faculty_id = getUserId();
$faculty_name = getUserName();

// Handle Create Course
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_course'])) {
    $course_code = sanitizeInput($_POST['course_code']);
    $course_name = sanitizeInput($_POST['course_name']);
    $description = sanitizeInput($_POST['description'] ?? '');
    $semester = sanitizeInput($_POST['semester'] ?? '');
    $year = intval($_POST['year'] ?? date('Y'));
    $max_students = intval($_POST['max_students'] ?? 50);
    
    // Check if course code exists
    $check_stmt = $conn->prepare("SELECT id FROM courses WHERE course_code = ?");
    $check_stmt->bind_param("s", $course_code);
    $check_stmt->execute();
    $check_stmt->store_result();
    
    if ($check_stmt->num_rows > 0) {
        setFlashMessage("Course code already exists.", "error");
    } else {
        $stmt = $conn->prepare("INSERT INTO courses (course_code, course_name, faculty_id, description, semester, year, max_students) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssissii", $course_code, $course_name, $faculty_id, $description, $semester, $year, $max_students);
        
        if ($stmt->execute()) {
            setFlashMessage("Course created successfully!", "success");
        } else {
            setFlashMessage("Failed to create course.", "error");
        }
        $stmt->close();
    }
    $check_stmt->close();
    
    header("Location: dashboard.php");
    exit;
}

// Handle Approve/Reject Request
if (isset($_GET['action']) && isset($_GET['request_id'])) {
    $action = $_GET['action'];
    $request_id = intval($_GET['request_id']);
    
    if (in_array($action, ['approve', 'reject'])) {
        $status = $action === 'approve' ? 'approved' : 'rejected';
        
        // Verify faculty owns the course
        $verify_stmt = $conn->prepare("SELECT cr.course_id, cr.student_id FROM course_requests cr 
                                       JOIN courses c ON cr.course_id = c.id 
                                       WHERE cr.id = ? AND c.faculty_id = ?");
        $verify_stmt->bind_param("ii", $request_id, $faculty_id);
        $verify_stmt->execute();
        $result = $verify_stmt->get_result();
        
        if ($result->num_rows > 0) {
            $request_data = $result->fetch_assoc();
            
            $stmt = $conn->prepare("UPDATE course_requests SET status = ?, processed_at = NOW(), processed_by = ? WHERE id = ?");
            $stmt->bind_param("sii", $status, $faculty_id, $request_id);
            
            if ($stmt->execute()) {
                // If approved, create enrollment
                if ($status === 'approved') {
                    $enroll_stmt = $conn->prepare("INSERT IGNORE INTO enrollments (course_id, student_id) VALUES (?, ?)");
                    $enroll_stmt->bind_param("ii", $request_data['course_id'], $request_data['student_id']);
                    $enroll_stmt->execute();
                    $enroll_stmt->close();
                }
                
                setFlashMessage("Request $status successfully!", "success");
            } else {
                setFlashMessage("Failed to process request.", "error");
            }
            $stmt->close();
        }
        $verify_stmt->close();
    }
    
    header("Location: dashboard.php");
    exit;
}

// Handle Create Session
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_session'])) {
    $course_id = intval($_POST['course_id']);
    $session_date = $_POST['session_date'];
    $start_time = $_POST['start_time'];
    $end_time = $_POST['end_time'];
    $title = sanitizeInput($_POST['title'] ?? '');
    $location = sanitizeInput($_POST['location'] ?? '');
    
    // Generate attendance code
    $attendance_code = generateAttendanceCode();
    $code_expires = date('Y-m-d H:i:s', strtotime("$session_date $end_time"));
    
    $stmt = $conn->prepare("INSERT INTO sessions (course_id, session_date, start_time, end_time, title, location, attendance_code, code_expires_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssssssi", $course_id, $session_date, $start_time, $end_time, $title, $location, $attendance_code, $code_expires, $faculty_id);
    
    if ($stmt->execute()) {
        setFlashMessage("Session created successfully! Attendance Code: $attendance_code", "success");
    } else {
        setFlashMessage("Failed to create session.", "error");
    }
    $stmt->close();
    
    header("Location: dashboard.php");
    exit;
}

// Get faculty courses
$courses = [];
$stmt = $conn->prepare("SELECT c.*, 
                        (SELECT COUNT(*) FROM enrollments WHERE course_id = c.id AND status = 'active') as enrolled_count,
                        (SELECT COUNT(*) FROM course_requests WHERE course_id = c.id AND status = 'pending') as pending_requests
                        FROM courses c WHERE c.faculty_id = ? ORDER BY c.created_at DESC");
$stmt->bind_param("i", $faculty_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $courses[] = $row;
}
$stmt->close();

// Get pending requests
$pending_requests = [];
$stmt = $conn->prepare("SELECT cr.id, cr.requested_at, u.full_name as student_name, u.email as student_email, u.user_id as student_id_number, 
                        c.course_code, c.course_name
                        FROM course_requests cr
                        JOIN users u ON cr.student_id = u.id
                        JOIN courses c ON cr.course_id = c.id
                        WHERE c.faculty_id = ? AND cr.status = 'pending'
                        ORDER BY cr.requested_at ASC");
$stmt->bind_param("i", $faculty_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $pending_requests[] = $row;
}
$stmt->close();

// Get recent sessions
$recent_sessions = [];
$stmt = $conn->prepare("SELECT s.*, c.course_code, c.course_name,
                        (SELECT COUNT(*) FROM attendance WHERE session_id = s.id) as attendance_count,
                        (SELECT COUNT(*) FROM enrollments WHERE course_id = s.course_id AND status = 'active') as total_students
                        FROM sessions s
                        JOIN courses c ON s.course_id = c.id
                        WHERE c.faculty_id = ?
                        ORDER BY s.session_date DESC, s.start_time DESC
                        LIMIT 10");
$stmt->bind_param("i", $faculty_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $recent_sessions[] = $row;
}
$stmt->close();

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Dashboard - Ashesi Attendance</title>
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
                <h1>Faculty Dashboard</h1>
                <p>Welcome, <?php echo htmlspecialchars($faculty_name); ?>!</p>
            </div>

            <div class="dashboard-grid">
                <aside class="dashboard-side">
                    <div class="profile-card">
                        <h3><?php echo htmlspecialchars($faculty_name); ?></h3>
                        <p class="muted">Faculty</p>
                    </div>

                    <div class="side-stats">
                        <div class="stat-card small">
                            <i class="fas fa-book"></i>
                            <div>
                                <h4><?php echo count($courses); ?></h4>
                                <p>My Courses</p>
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
                            <i class="fas fa-calendar-check"></i>
                            <div>
                                <h4><?php echo count($recent_sessions); ?></h4>
                                <p>Sessions</p>
                            </div>
                        </div>
                    </div>

                    <div class="side-actions">
                        <button class="btn btn-block btn-primary" onclick="toggleSection('create-course-form')">
                            <i class="fas fa-plus-circle"></i> Create Course
                        </button>
                        <a href="view_course.php" class="btn btn-block btn-secondary">View All Courses</a>
                    </div>
                </aside>

                <section class="dashboard-content">
            <!-- Create Course Section -->
                <div class="section-header">
                    <h2><i class="fas fa-plus-circle"></i> Create New Course</h2>
                    <button class="btn btn-sm btn-secondary" onclick="toggleSection('create-course-form')">
                        <i class="fas fa-chevron-down"></i>
                    </button>
                </div>
                <form method="POST" class="form-grid" id="create-course-form" style="display: none;">
                    <input type="hidden" name="create_course" value="1">
                    <div class="form-group">
                        <label for="course_code">Course Code *</label>
                        <input type="text" id="course_code" name="course_code" required>
                    </div>
                    <div class="form-group">
                        <label for="course_name">Course Name *</label>
                        <input type="text" id="course_name" name="course_name" required>
                    </div>
                    <div class="form-group full-width">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" rows="3"></textarea>
                    </div>
                    <div class="form-group">
                        <label for="semester">Semester</label>
                        <select id="semester" name="semester">
                            <option value="">Select Semester</option>
                            <option value="Fall">Fall</option>
                            <option value="Spring">Spring</option>
                            <option value="Summer">Summer</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="year">Year</label>
                        <input type="number" id="year" name="year" value="<?php echo date('Y'); ?>" min="2020" max="2030">
                    </div>
                    <div class="form-group">
                        <label for="max_students">Max Students</label>
                        <input type="number" id="max_students" name="max_students" value="50" min="1">
                    </div>
                    <div class="form-group full-width">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Create Course
                        </button>
                    </div>
                </form>
            </section>
            
            </section>

            <!-- My Courses Section -->
            <section class="dashboard-section">
                <h2><i class="fas fa-book"></i> My Courses</h2>
                <?php if (empty($courses)): ?>
                    <p class="empty-state">You haven't created any courses yet.</p>
                <?php else: ?>
                    <div class="courses-grid">
                        <?php foreach ($courses as $course): ?>
                            <div class="course-card">
                                <div class="course-header">
                                    <h3><?php echo htmlspecialchars($course['course_code']); ?></h3>
                                    <span class="badge badge-<?php echo $course['status'] === 'active' ? 'success' : 'secondary'; ?>">
                                        <?php echo ucfirst($course['status']); ?>
                                    </span>
                                </div>
                                <h4><?php echo htmlspecialchars($course['course_name']); ?></h4>
                                <?php if ($course['description']): ?>
                                    <p class="course-description"><?php echo htmlspecialchars(substr($course['description'], 0, 100)); ?>...</p>
                                <?php endif; ?>
                                <div class="course-stats">
                                    <div class="stat">
                                        <i class="fas fa-users"></i>
                                        <span><?php echo $course['enrolled_count']; ?> enrolled</span>
                                    </div>
                                    <div class="stat">
                                        <i class="fas fa-clock"></i>
                                        <span><?php echo $course['pending_requests']; ?> pending</span>
                                    </div>
                                </div>
                                <div class="course-actions">
                                    <button class="btn btn-sm btn-primary" onclick="showCreateSession(<?php echo $course['id']; ?>, '<?php echo htmlspecialchars($course['course_name']); ?>')">
                                        <i class="fas fa-calendar-plus"></i> Create Session
                                    </button>
                                    <a href="view_course.php?id=<?php echo $course['id']; ?>" class="btn btn-sm btn-secondary">
                                        <i class="fas fa-eye"></i> View Details
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Pending Requests Section -->
            <section class="dashboard-section">
                <h2><i class="fas fa-user-clock"></i> Pending Course Requests</h2>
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
                                            <a href="?action=approve&request_id=<?php echo $request['id']; ?>" 
                                               class="btn btn-sm btn-success" 
                                               onclick="return confirm('Approve this request?')">
                                                <i class="fas fa-check"></i> Approve
                                            </a>
                                            <a href="?action=reject&request_id=<?php echo $request['id']; ?>" 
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

            <!-- Recent Sessions Section -->
            <section class="dashboard-section">
                <h2><i class="fas fa-calendar-alt"></i> Recent Sessions</h2>
                <?php if (empty($recent_sessions)): ?>
                    <p class="empty-state">No sessions created yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Course</th>
                                    <th>Title</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Attendance</th>
                                    <th>Code</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_sessions as $session): 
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
                                        <td>
                                            <?php echo $session['attendance_count']; ?> / <?php echo $session['total_students']; ?>
                                            <span class="text-muted">(<?php echo $attendance_rate; ?>%)</span>
                                        </td>
                                        <td><code><?php echo htmlspecialchars($session['attendance_code']); ?></code></td>
                                        <td>
                                            <span class="badge badge-<?php 
                                                echo $session['status'] === 'active' ? 'success' : 
                                                    ($session['status'] === 'completed' ? 'secondary' : 'warning'); 
                                            ?>">
                                                <?php echo ucfirst($session['status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
                </section>
            </div>
        </main>
    </div>
    
    <!-- Create Session Modal -->
    <div id="createSessionModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal()">&times;</span>
            <h2>Create New Session</h2>
            <form method="POST">
                <input type="hidden" name="create_session" value="1">
                <input type="hidden" id="modal_course_id" name="course_id">
                <p id="modal_course_name" class="text-muted"></p>
                
                <div class="form-group">
                    <label for="session_title">Session Title</label>
                    <input type="text" id="session_title" name="title" placeholder="e.g., Lecture 5: Data Structures">
                </div>
                
                <div class="form-group">
                    <label for="session_date">Date *</label>
                    <input type="date" id="session_date" name="session_date" required>
                </div>
                
                <div class="form-group">
                    <label for="start_time">Start Time *</label>
                    <input type="time" id="start_time" name="start_time" required>
                </div>
                
                <div class="form-group">
                    <label for="end_time">End Time *</label>
                    <input type="time" id="end_time" name="end_time" required>
                </div>
                
                <div class="form-group">
                    <label for="location">Location</label>
                    <input type="text" id="location" name="location" placeholder="e.g., Room 101">
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Create Session
                </button>
            </form>
        </div>
    </div>
    
    <script src="assets/js/main.js"></script>
    <script>
        function toggleSection(id) {
            const section = document.getElementById(id);
            section.style.display = section.style.display === 'none' ? 'grid' : 'none';
        }
        
        function showCreateSession(courseId, courseName) {
            document.getElementById('modal_course_id').value = courseId;
            document.getElementById('modal_course_name').textContent = 'Course: ' + courseName;
            document.getElementById('createSessionModal').style.display = 'block';
        }
        
        function closeModal() {
            document.getElementById('createSessionModal').style.display = 'none';
        }
        
        window.onclick = function(event) {
            const modal = document.getElementById('createSessionModal');
            if (event.target == modal) {
                modal.style.display = 'none';
            }
        }
    </script>
</body>
</html>