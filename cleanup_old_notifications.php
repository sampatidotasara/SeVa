<?php
// Clean up old notifications (older than 30 days)
include "db.php";

$cutoff_date = date('Y-m-d H:i:s', strtotime('-30 days'));

// Archive old messages
$archive_sql = "INSERT INTO messages_archive SELECT * FROM messages WHERE created_at < '$cutoff_date'";
mysqli_query($conn, $archive_sql);

// Delete old messages
$delete_sql = "DELETE FROM messages WHERE created_at < '$cutoff_date'";
mysqli_query($conn, $delete_sql);

$deleted = mysqli_affected_rows($conn);

// Delete old notifications
$delete_notifications = "DELETE FROM notifications WHERE created_at < '$cutoff_date' AND is_read = 1";
mysqli_query($conn, $delete_notifications);

echo "[" . date('Y-m-d H:i:s') . "] Cleaned up $deleted old messages\n";
?>
