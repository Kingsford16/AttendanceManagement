<?php
// includes/auth.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Check if user is logged in
 * @return bool
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}


/**
 * Require user to be logged in
 * Redirects to login page if not authenticated
 */
function requireLogin() {
    if (!isLoggedIn()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        header('Location: index.php');
        exit;
    }
}

/**
 * Require user to have specific role(s)
 * @param string|array $allowedRoles Role or array of roles
 */
function requireRole($allowedRoles) {
    requireLogin();
    
    if (!is_array($allowedRoles)) {
        $allowedRoles = [$allowedRoles];
    }
    
    if (!in_array($_SESSION['role'], $allowedRoles)) {
        setFlashMessage("You don't have permission to access this page.", "error");
        header('Location: dashboard.php');
        exit;
    }
}

/**
 * Get current user ID
 * @return int|null
 */
function getUserId() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current user role
 * @return string|null
 */
function getUserRole() {
    return $_SESSION['role'] ?? null;
}

/**
 * Get current user name
 * @return string|null
 */
function getUserName() {
    return $_SESSION['full_name'] ?? null;
}

/**
 * Get current user email
 * @return string|null
 */
function getUserEmail() {
    return $_SESSION['email'] ?? null;
}


/**
 * Set flash message for next page load
 * @param string $message Message to display
 * @param string $type Type: success, error, warning, info
 */
function setFlashMessage($message, $type = 'info') {
    $_SESSION['flash_message'] = [
        'message' => $message,
        'type' => $type
    ];
}

/**
 * Get and clear flash message
 * @return array|null Array with 'message' and 'type' keys, or null
 */
function getFlashMessage() {
    if (isset($_SESSION['flash_message'])) {
        $flash = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
        return $flash;
    }
    return null;
}

/**
 * Sanitize user input
 * @param string $data Input data
 * @return string Sanitized data
 */
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Validate email address
 * @param string $email Email to validate
 * @return bool
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate password strength
 * @param string $password Password to validate
 * @param int $minLength Minimum length (default: 6)
 * @return array Array with 'valid' (bool) and 'errors' (array)
 */
function validatePassword($password, $minLength = 6) {
    $errors = [];
    
    if (strlen($password) < $minLength) {
        $errors[] = "Password must be at least $minLength characters long.";
    }
    
    // Optional: Add more password requirements
    // if (!preg_match('/[A-Z]/', $password)) {
    //     $errors[] = "Password must contain at least one uppercase letter.";
    // }
    // if (!preg_match('/[a-z]/', $password)) {
    //     $errors[] = "Password must contain at least one lowercase letter.";
    // }
    // if (!preg_match('/[0-9]/', $password)) {
    //     $errors[] = "Password must contain at least one number.";
    // }
    
    return [
        'valid' => empty($errors),
        'errors' => $errors
    ];
}

/**
 * Generate random attendance code
 * @param int $length Code length (default: 6)
 * @return string Random code
 */
function generateAttendanceCode($length = 6) {
    $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // Exclude similar characters (I, O, 1, 0)
    $code = '';
    $max = strlen($characters) - 1;
    
    for ($i = 0; $i < $length; $i++) {
        $code .= $characters[random_int(0, $max)];
    }
    
    return $code;
}

/**
 * Check if attendance code is valid
 * @param string $code Code to check
 * @param int $sessionId Session ID
 * @return bool
 */
function isValidAttendanceCode($code, $sessionId = null) {
    global $conn;
    
    if ($sessionId) {
        $stmt = $conn->prepare("SELECT id FROM sessions WHERE id = ? AND attendance_code = ? AND code_expires_at > NOW()");
        $stmt->bind_param("is", $sessionId, $code);
    } else {
        $stmt = $conn->prepare("SELECT id FROM sessions WHERE attendance_code = ? AND code_expires_at > NOW() AND status = 'active'");
        $stmt->bind_param("s", $code);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    $isValid = $result->num_rows > 0;
    $stmt->close();
    
    return $isValid;
}

/**
 * Format date for display
 * @param string $date Date string
 * @param string $format Format (default: 'M d, Y')
 * @return string Formatted date
 */
function formatDate($date, $format = 'M d, Y') {
    return date($format, strtotime($date));
}

/**
 * Format time for display
 * @param string $time Time string
 * @param string $format Format (default: 'g:i A')
 * @return string Formatted time
 */
function formatTime($time, $format = 'g:i A') {
    return date($format, strtotime($time));
}

/**
 * Calculate attendance percentage
 * @param int $attended Number of sessions attended
 * @param int $total Total number of sessions
 * @return int Percentage (0-100)
 */
function calculateAttendanceRate($attended, $total) {
    if ($total <= 0) {
        return 0;
    }
    return round(($attended / $total) * 100);
}

/**
 * Get attendance status class for styling
 * @param string $status Attendance status
 * @return string CSS class name
 */
function getAttendanceStatusClass($status) {
    $classes = [
        'present' => 'success',
        'late' => 'warning',
        'absent' => 'danger',
        'excused' => 'info'
    ];
    
    return $classes[$status] ?? 'secondary';
}

/**
 * Get attendance rate class based on percentage
 * @param int $rate Attendance rate percentage
 * @return string CSS class name
 */
function getAttendanceRateClass($rate) {
    if ($rate >= 75) {
        return 'success';
    } elseif ($rate >= 50) {
        return 'warning';
    } else {
        return 'danger';
    }
}

/**
 * Check if user owns a course
 * @param int $courseId Course ID
 * @param int $userId User ID (optional, uses current user if not provided)
 * @return bool
 */
function userOwnsCourse($courseId, $userId = null) {
    global $conn;
    
    if ($userId === null) {
        $userId = getUserId();
    }
    
    $stmt = $conn->prepare("SELECT id FROM courses WHERE id = ? AND faculty_id = ?");
    $stmt->bind_param("ii", $courseId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $owns = $result->num_rows > 0;
    $stmt->close();
    
    return $owns;
}

/**
 * Check if user is enrolled in a course
 * @param int $courseId Course ID
 * @param int $userId User ID (optional, uses current user if not provided)
 * @return bool
 */
function isEnrolledInCourse($courseId, $userId = null) {
    global $conn;
    
    if ($userId === null) {
        $userId = getUserId();
    }
    
    $stmt = $conn->prepare("SELECT id FROM enrollments WHERE course_id = ? AND student_id = ? AND status = 'active'");
    $stmt->bind_param("ii", $courseId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $enrolled = $result->num_rows > 0;
    $stmt->close();
    
    return $enrolled;
}

/**
 * Check if intern is assigned to a course
 * @param int $courseId Course ID
 * @param int $userId User ID (optional, uses current user if not provided)
 * @return bool
 */
function isAssignedToCourse($courseId, $userId = null) {
    global $conn;
    
    if ($userId === null) {
        $userId = getUserId();
    }
    
    $stmt = $conn->prepare("SELECT id FROM faculty_interns WHERE course_id = ? AND intern_id = ? AND status = 'active'");
    $stmt->bind_param("ii", $courseId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $assigned = $result->num_rows > 0;
    $stmt->close();
    
    return $assigned;
}

/**
 * Log user activity (optional - for audit trail)
 * @param string $action Action performed
 * @param string $details Additional details
 */
function logActivity($action, $details = '') {
    global $conn;
    
    $userId = getUserId();
    if (!$userId) {
        return;
    }
    
    // Uncomment if you have an activity_log table
    /*
    $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action, details, created_at) VALUES (?, ?, ?, NOW())");
    $stmt->bind_param("iss", $userId, $action, $details);
    $stmt->execute();
    $stmt->close();
    */
}

/**
 * Prevent CSRF attacks - Generate token
 * @return string CSRF token
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token
 * @param string $token Token to verify
 * @return bool
 */
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Get CSRF token input field HTML
 * @return string HTML input field
 */
function csrfTokenField() {
    $token = generateCSRFToken();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token) . '">';
}

/**
 * Redirect to a URL
 * @param string $url URL to redirect to
 * @param int $statusCode HTTP status code (default: 302)
 */
function redirect($url, $statusCode = 302) {
    header("Location: $url", true, $statusCode);
    exit;
}

/**
 * Check if request is POST
 * @return bool
 */
function isPost() {
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/**
 * Check if request is GET
 * @return bool
 */
function isGet() {
    return $_SERVER['REQUEST_METHOD'] === 'GET';
}

/**
 * Get current page URL
 * @return string
 */
function getCurrentUrl() {
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    return $protocol . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
}

/**
 * Truncate text to specified length
 * @param string $text Text to truncate
 * @param int $length Maximum length
 * @param string $suffix Suffix to add (default: '...')
 * @return string
 */
function truncateText($text, $length = 100, $suffix = '...') {
    if (strlen($text) <= $length) {
        return $text;
    }
    return substr($text, 0, $length) . $suffix;
}

/**
 * Convert array to CSV and download
 * @param array $data Data array
 * @param string $filename Filename
 */
function exportToCSV($data, $filename = 'export.csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    
    if (!empty($data)) {
        // Write headers
        fputcsv($output, array_keys($data[0]));
        
        // Write data
        foreach ($data as $row) {
            fputcsv($output, $row);
        }
    }
    
    fclose($output);
    exit;
}

/**
 * Display success message and redirect
 * @param string $message Success message
 * @param string $url URL to redirect to
 */
function successRedirect($message, $url = 'dashboard.php') {
    setFlashMessage($message, 'success');
    redirect($url);
}

/**
 * Display error message and redirect
 * @param string $message Error message
 * @param string $url URL to redirect to
 */
function errorRedirect($message, $url = 'dashboard.php') {
    setFlashMessage($message, 'error');
    redirect($url);
}

/**
 * Check if user has permission for an action
 * @param string $permission Permission to check
 * @return bool
 */
function hasPermission($permission) {
    $role = getUserRole();
    
    $permissions = [
        'faculty' => ['create_course', 'manage_course', 'create_session', 'approve_student', 'view_reports', 'assign_intern'],
        'intern' => ['take_attendance', 'approve_student', 'view_course', 'view_students'],
        'student' => ['request_course', 'mark_attendance', 'view_attendance']
    ];
    
    return isset($permissions[$role]) && in_array($permission, $permissions[$role]);
}
?>