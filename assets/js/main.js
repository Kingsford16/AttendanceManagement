// assets/js/main.js

// Auto-hide alerts after 5 seconds
document.addEventListener('DOMContentLoaded', function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.style.transition = 'opacity 0.5s';
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 500);
        }, 5000);
    });
    
    // Auto-uppercase attendance code input
    const attendanceCodeInput = document.getElementById('attendance_code');
    if (attendanceCodeInput) {
        attendanceCodeInput.addEventListener('input', function() {
            this.value = this.value.toUpperCase();
        });
    }
});

// Toggle section visibility
function toggleSection(id) {
    const section = document.getElementById(id);
    if (section) {
        section.style.display = section.style.display === 'none' ? 'grid' : 'none';
    }
}

// Confirm actions
function confirmAction(message) {
    return confirm(message);
}

// Copy to clipboard
function copyToClipboard(text) {
    navigator.clipboard.writeText(text).then(() => {
        alert('Copied to clipboard: ' + text);
    });
}