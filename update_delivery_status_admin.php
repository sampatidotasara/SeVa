<?php
session_start();
include "db.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

$delivery_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$status = isset($_GET['status']) ? mysqli_real_escape_string($conn, $_GET['status']) : '';

if($delivery_id && $status) {
    mysqli_query($conn, "UPDATE delivery_personnel SET status = '$status' WHERE delivery_id = $delivery_id");
    header("Location: admin_dashboard.php?user_updated=1");
} else {
    header("Location: admin_dashboard.php");
}
exit();
?>
