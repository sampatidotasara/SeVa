<?php
session_start();
include "db.php";

if (!isset($_SESSION['delivery_id'])) {
    header("Location: delivery_login.html");
    exit();
}

$delivery_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$status = isset($_GET['status']) ? $_GET['status'] : '';

if($delivery_id && $status) {
    $update_sql = "UPDATE delivery SET status = '$status'";
    
    if($status == 'delivered') {
        $update_sql .= ", delivery_time = NOW()";
        // Also update donation status
        $delivery_data = mysqli_query($conn, "SELECT donation_id FROM delivery WHERE delivery_id = $delivery_id");
        if($row = mysqli_fetch_assoc($delivery_data)) {
            mysqli_query($conn, "UPDATE donation SET status = 'completed' WHERE donation_id = {$row['donation_id']}");
        }
    }
    
    $update_sql .= " WHERE delivery_id = $delivery_id";
    
    if(mysqli_query($conn, $update_sql)) {
        header("Location: delivery_dashboard.php?updated=1");
        exit();
    }
}
header("Location: delivery_dashboard.php");
exit();
?>
