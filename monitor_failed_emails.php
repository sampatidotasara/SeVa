<?php
// Monitor and retry failed emails
include "db.php";

// Retry failed emails (retry_count < 3)
$sql = "SELECT * FROM email_queue WHERE status = 'failed' AND retry_count < 3";
$result = mysqli_query($conn, $sql);

while($email = mysqli_fetch_assoc($result)) {
    // Reset to pending for retry
    $update = "UPDATE email_queue SET status = 'pending' WHERE email_id = {$email['email_id']}";
    mysqli_query($conn, $update);
    echo "[" . date('Y-m-d H:i:s') . "] Retrying email #{$email['email_id']}\n";
}

// Alert admin if too many failures
$failed_count = mysqli_num_rows($result);
if($failed_count > 10) {
    // Send alert to admin
    error_log("WARNING: $failed_count emails failed to send");
}
?>
