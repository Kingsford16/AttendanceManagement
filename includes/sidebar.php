<?php
// includes/sidebar.php
$role = getUserRole();
?>
<aside class="sidebar">
    <div class="sidebar-header">
        <i class="fas fa-university" style="font-size: 2rem; margin-bottom: 10px;"></i>
        <h3>Ashesi Attendance</h3>
        <p><?php echo ucfirst($role); ?> Portal</p>
    </div>
    
    <nav>
        <ul class="sidebar-nav">
            <li><a href="dashboard.php" class="active"><i class="fas fa-home"></i> Dashboard</a></li>
            
            <?php if ($role === 'student'): ?>
                <li><a href="my_courses.php"><i class="fas fa-book"></i> My Courses</a></li>
                <li><a href="mark_attendance.php"><i class="fas fa-qrcode"></i> Mark Attendance</a></li>
                <li><a href="attendance_history.php"><i class="fas fa-history"></i> Attendance History</a></li>
            <?php elseif ($role === 'faculty'): ?>
                <li><a href="create_course.php"><i class="fas fa-plus-circle"></i> Create Course</a></li>
                <li><a href="my_courses.php"><i class="fas fa-book"></i> My Courses</a></li>
                <li><a href="course_requests.php"><i class="fas fa-user-clock"></i> Course Requests</a></li>
                <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> Sessions</a></li>
                <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
            <?php elseif ($role === 'intern'): ?>
                <li><a href="assigned_courses.php"><i class="fas fa-book"></i> Assigned Courses</a></li>
                <li><a href="take_attendance.php"><i class="fas fa-clipboard-check"></i> Take Attendance</a></li>
                <li><a href="student_approvals.php"><i class="fas fa-user-check"></i> Student Approvals</a></li>
                <li><a href="reports.php"><i class="fas fa-chart-pie"></i> Reports</a></li>
            <?php endif; ?>
            
            <li style="margin-top: 30px; padding-top: 20px; border-top: 1px solid rgba(255,255,255,0.1);">
                <a href="profile.php"><i class="fas fa-user-circle"></i> My Profile</a>
            </li>
            <li><a href="help.php"><i class="fas fa-question-circle"></i> Help</a></li>
        </ul>
    </nav>
</aside>