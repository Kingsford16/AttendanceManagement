<?php
// view_attendance.php
require_once 'config/database.php';
require_once 'includes/auth.php';

requireRole(['faculty', 'intern']);

$user_id = getUserId();
$session_id = intval($_GET['session_id'] ?? 0);

if ($session_id <= 0) {
    setFlashMessage("Invalid session.", "error");
    header("Location: dashboard.php");
    exit;
}

// Get session details with course info
$session = null;
$stmt = $conn->prepare("SELECT s.*, c.course_code, c.course_name, c.id as course_id, c.faculty_id,
                       u.full_name as faculty_name
                       FROM sessions s 
                       JOIN courses c ON s.course_id = c.id
                       JOIN users u ON c.faculty_id = u.id
                       WHERE s.id = ?");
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

// Verify user has access
$has_access = false;
if (getUserRole() === 'faculty' && $session['faculty_id'] == $user_id) {
    $has_access = true;
} elseif (getUserRole() === 'intern') {
    $check_stmt = $conn->prepare("SELECT id FROM faculty_interns WHERE course_id = ? AND intern_id = ? AND status = 'active'");
    $check_stmt->bind_param("ii", $session['course_id'], $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $has_access = $check_result->num_rows > 0;
    $check_stmt->close();
}

if (!$has_access) {
    setFlashMessage("You don't have access to this session.", "error");
    header("Location: dashboard.php");
    exit;
}

// Get attendance records
$attendance_records = [];
$stmt = $conn->prepare("SELECT u.id, u.full_name, u.user_id, u.email,
                       a.status, a.marked_at,
                       CASE 
                           WHEN a.id IS NOT NULL THEN 1
                           ELSE 0
                       END as has_attendance
                       FROM enrollments e
                       JOIN users u ON e.student_id = u.id
                       LEFT JOIN attendance a ON a.student_id = u.id AND a.session_id = ?
                       WHERE e.course_id = ? AND e.status = 'active'
                       ORDER BY u.full_name ASC");
$stmt->bind_param("ii", $session_id, $session['course_id']);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $attendance_records[] = $row;
}
$stmt->close();

// Calculate statistics
$total_students = count($attendance_records);
$present_count = 0;
$late_count = 0;
$absent_count = 0;
$excused_count = 0;
$not_marked = 0;

foreach ($attendance_records as $record) {
    if (!$record['has_attendance']) {
        $not_marked++;
    } else {
        switch ($record['status']) {
            case 'present':
                $present_count++;
                break;
            case 'late':
                $late_count++;
                break;
            case 'absent':
                $absent_count++;
                break;
            case 'excused':
                $excused_count++;
                break;
        }
    }
}

$attendance_rate = $total_students > 0 ? round((($present_count + $late_count) / $total_students) * 100) : 0;

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Attendance - <?php echo htmlspecialchars($session['course_code']); ?></title>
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
                <h1>Session Attendance Report</h1>
                <p>
                    <strong><?php echo htmlspecialchars($session['course_code']); ?></strong> - 
                    <?php echo htmlspecialchars($session['course_name']); ?>
                </p>
            </div>
            
            <!-- Session Information -->
            <section class="dashboard-section">
                <h2><i class="fas fa-info-circle"></i> Session Details</h2>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px;">
                    <div>
                        <p><strong>Title:</strong> <?php echo htmlspecialchars($session['title'] ?: 'Class Session'); ?></p>
                        <p><strong>Date:</strong> <?php echo date('l, F d, Y', strtotime($session['session_date'])); ?></p>
                        <p><strong>Time:</strong> 
                            <?php echo date('g:i A', strtotime($session['start_time'])); ?> - 
                            <?php echo date('g:i A', strtotime($session['end_time'])); ?>
                        </p>
                    </div>
                    <div>
                        <p><strong>Location:</strong> <?php echo htmlspecialchars($session['location'] ?: 'N/A'); ?></p>
                        <p><strong>Instructor:</strong> <?php echo htmlspecialchars($session['faculty_name']); ?></p>
                        <p><strong>Status:</strong> 
                            <span class="badge badge-<?php 
                                echo $session['status'] === 'active' ? 'success' : 
                                    ($session['status'] === 'completed' ? 'secondary' : 'warning'); 
                            ?>">
                                <?php echo ucfirst($session['status']); ?>
                            </span>
                        </p>
                    </div>
                    <div>
                        <p><strong>Attendance Code:</strong> <code style="font-size: 1.2rem; font-weight: bold;"><?php echo htmlspecialchars($session['attendance_code']); ?></code></p>
                        <p><strong>Code Expires:</strong> <?php echo date('M d, Y g:i A', strtotime($session['code_expires_at'])); ?></p>
                    </div>
                </div>
            </section>
            
            <!-- Attendance Statistics -->
            <section class="dashboard-section">
                <h2><i class="fas fa-chart-pie"></i> Attendance Summary</h2>
                <div class="stats-grid">
                    <div class="stat-card">
                        <i class="fas fa-users"></i>
                        <div>
                            <h3><?php echo $total_students; ?></h3>
                            <p>Total Students</p>
                        </div>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-check-circle" style="color: #28a745;"></i>
                        <div>
                            <h3><?php echo $present_count; ?></h3>
                            <p>Present</p>
                        </div>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-clock" style="color: #ffc107;"></i>
                        <div>
                            <h3><?php echo $late_count; ?></h3>
                            <p>Late</p>
                        </div>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-times-circle" style="color: #dc3545;"></i>
                        <div>
                            <h3><?php echo $absent_count; ?></h3>
                            <p>Absent</p>
                        </div>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-user-check" style="color: #17a2b8;"></i>
                        <div>
                            <h3><?php echo $excused_count; ?></h3>
                            <p>Excused</p>
                        </div>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-question-circle" style="color: #6c757d;"></i>
                        <div>
                            <h3><?php echo $not_marked; ?></h3>
                            <p>Not Marked</p>
                        </div>
                    </div>
                </div>
                
                <div style="margin-top: 20px; padding: 15px; background: #f8f9fa; border-radius: 8px; text-align: center;">
                    <h3 style="margin: 0;">
                        Attendance Rate: 
                        <span class="badge badge-<?php echo getAttendanceRateClass($attendance_rate); ?>" style="font-size: 1.5rem; padding: 10px 20px;">
                            <?php echo $attendance_rate; ?>%
                        </span>
                    </h3>
                </div>
            </section>
            
            <!-- Detailed Attendance Records -->
            <section class="dashboard-section">
                <h2><i class="fas fa-list"></i> Detailed Attendance Records</h2>
                
                <div style="margin-bottom: 20px; display: flex; gap: 10px; flex-wrap: wrap;">
                    <button class="btn btn-sm btn-secondary" onclick="exportToCSV()">
                        <i class="fas fa-download"></i> Export to CSV
                    </button>
                    <button class="btn btn-sm btn-secondary" onclick="window.print()">
                        <i class="fas fa-print"></i> Print
                    </button>
                    <select id="filterStatus" onchange="filterTable()" class="form-input" style="width: auto; padding: 8px;">
                        <option value="all">All Students</option>
                        <option value="present">Present Only</option>
                        <option value="late">Late Only</option>
                        <option value="absent">Absent Only</option>
                        <option value="excused">Excused Only</option>
                        <option value="not_marked">Not Marked</option>
                    </select>
                </div>
                
                <?php if (empty($attendance_records)): ?>
                    <p class="empty-state">No students enrolled in this course.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table" id="attendanceTable">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Student Name</th>
                                    <th>Student ID</th>
                                    <th>Email</th>
                                    <th>Status</th>
                                    <th>Marked At</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($attendance_records as $index => $record): ?>
                                    <tr data-status="<?php echo $record['has_attendance'] ? $record['status'] : 'not_marked'; ?>">
                                        <td><?php echo $index + 1; ?></td>
                                        <td><strong><?php echo htmlspecialchars($record['full_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($record['user_id']); ?></td>
                                        <td><?php echo htmlspecialchars($record['email']); ?></td>
                                        <td>
                                            <?php if ($record['has_attendance']): ?>
                                                <span class="badge badge-<?php echo getAttendanceStatusClass($record['status']); ?>">
                                                    <?php echo ucfirst($record['status']); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge badge-secondary">Not Marked</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($record['marked_at']): ?>
                                                <?php echo date('M d, Y g:i A', strtotime($record['marked_at'])); ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
            
            <div style="margin-top: 20px; display: flex; gap: 10px;">
                <a href="view_course.php?id=<?php echo $session['course_id']; ?>" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Back to Course
                </a>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-home"></i> Dashboard
                </a>
            </div>
        </main>
    </div>
    
    <script src="assets/js/main.js"></script>
    <script>
        function filterTable() {
            const filter = document.getElementById('filterStatus').value;
            const rows = document.querySelectorAll('#attendanceTable tbody tr');
            
            rows.forEach(row => {
                const status = row.getAttribute('data-status');
                if (filter === 'all' || status === filter) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }
        
        function exportToCSV() {
            const table = document.getElementById('attendanceTable');
            const rows = table.querySelectorAll('tr');
            let csv = [];
            
            rows.forEach(row => {
                const cells = row.querySelectorAll('td, th');
                const rowData = [];
                cells.forEach(cell => {
                    rowData.push('"' + cell.textContent.trim().replace(/"/g, '""') + '"');
                });
                csv.push(rowData.join(','));
            });
            
            const csvContent = csv.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'attendance_<?php echo $session['course_code'] . '_' . date('Y-m-d', strtotime($session['session_date'])); ?>.csv';
            a.click();
            window.URL.revokeObjectURL(url);
        }
    </script>
    
    <style media="print">
        .sidebar, .dashboard-header-bar, .btn, select, .alert {
            display: none !important;
        }
        body {
            background: white !important;
        }
        .dashboard-main {
            margin-left: 0 !important;
        }
    </style>
</body>
</html>