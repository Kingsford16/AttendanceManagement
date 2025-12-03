<?php
// includes/header.php
$user_name = getUserName();
$user_role = ucfirst(getUserRole());
?>
<header class="dashboard-header-bar" style="background: var(--primary-color); color: white; padding: 15px 30px; position: fixed; top: 0; left: 260px; right: 0; z-index: 100; display: flex; justify-content: space-between; align-items: center;">
    <div>
        <h2 style="margin: 0;"><?php echo htmlspecialchars($user_name); ?></h2>
        <p style="margin: 0; opacity: 0.9; font-size: 0.9rem;"><?php echo $user_role; ?></p>
    </div>
    <a href="logout.php" class="btn btn-sm" style="background: rgba(255,255,255,0.2); color: white;">
        <i class="fas fa-sign-out-alt"></i> Logout
    </a>
</header>
<div style="height: 80px;"></div> <!-- Spacer -->