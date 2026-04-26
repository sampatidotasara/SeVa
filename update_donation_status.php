<?php
session_start();
include "db.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

$donation_id = intval($_POST['donation_id']);
$status = mysqli_real_escape_string($conn, $_POST['status']);

$sql = "UPDATE donation SET status='$status' WHERE donation_id=$donation_id";

if(mysqli_query($conn, $sql)) {
    // If status is completed, also update delivery status
    if($status == 'completed') {
        $del_sql = "UPDATE delivery SET status='delivered', delivery_time=NOW() WHERE donation_id=$donation_id";
        mysqli_query($conn, $del_sql);
    }
    // If status is cancelled, update delivery status too
    if($status == 'cancelled') {
        $del_sql = "UPDATE delivery SET status='cancelled' WHERE donation_id=$donation_id";
        mysqli_query($conn, $del_sql);
    }
    header("Location: admin_dashboard.php?donation_status_updated=1");
} else {
    header("Location: admin_dashboard.php?delivery_error=1");
}
?>
