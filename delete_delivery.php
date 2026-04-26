<?php
session_start();
include "db.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if($id) {
    mysqli_query($conn, "DELETE FROM delivery_personnel WHERE delivery_id = $id");
    header("Location: admin_dashboard.php?user_deleted=1");
} else {
    header("Location: admin_dashboard.php?error=1");
}
?>
