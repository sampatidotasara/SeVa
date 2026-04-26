<?php
// System health check
include "db.php";

$issues = [];

// Check database connection
if(!mysqli_ping($conn)) {
    $issues[] = "Database connection failed";
}

// Check disk space
$free_space = disk_free_space("/var/www/html");
$free_gb = $free_space / 1024 / 1024 / 1024;
if($free_gb < 1) {
    $issues[] = "Low disk space: " . round($free_gb, 2) . " GB remaining";
}

// Check pending emails
$pending_query = mysqli_query($conn, "SELECT COUNT(*) as count FROM email_queue WHERE status = 'pending'");
$pending = mysqli_fetch_assoc($pending_query);
if($pending['count'] > 100) {
    $issues[] = "Email queue backlog: " . $pending['count'] . " pending emails";
}

// Log issues
if(count($issues) > 0) {
    error_log("HEALTH CHECK ISSUES: " . implode(", ", $issues));
    echo "[" . date('Y-m-d H:i:s') . "] Issues found: " . implode(", ", $issues) . "\n";
} else {
    echo "[" . date('Y-m-d H:i:s') . "] System health OK\n";
}
?>
