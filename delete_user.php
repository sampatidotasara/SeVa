<?php
session_start();
include "db.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

$type = isset($_GET['type']) ? $_GET['type'] : '';
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if($type && $id) {
    if($type == 'donor') {
        $sql = "DELETE FROM donor WHERE donor_id = $id";
    } elseif($type == 'ngo') {
        $sql = "DELETE FROM ngo WHERE ngo_id = $id";
    } elseif($type == 'delivery') {
        $sql = "DELETE FROM delivery_personnel WHERE delivery_id = $id";
    } else {
        header("Location: admin_dashboard.php?delete_error=1");
        exit();
    }
    
    if(mysqli_query($conn, $sql)) {
        header("Location: admin_dashboard.php?user_deleted=1");
        exit();
    }
}
header("Location: admin_dashboard.php?delete_error=1");
exit();
?>
