<?php
// dashboard.php
require_once 'config/database.php';
require_once 'includes/auth.php';

requireLogin();

$role = getUserRole();

// Route to appropriate dashboard based on role
switch ($role) {
    case 'faculty':
        require_once 'dashboards/faculty_dashboard.php';
        break;
    case 'intern':
        require_once 'dashboards/intern_dashboard.php';
        break;
    case 'student':
        require_once 'dashboards/student_dashboard.php';
        break;
    default:
        session_destroy();
        header('Location: index.php');
        exit;
}
?>