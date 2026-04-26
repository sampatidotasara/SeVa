<?php
session_start();
include "db.php";

if (!isset($_SESSION['admin_id'])) {
    exit();
}

$type = isset($_GET['type']) ? $_GET['type'] : '';
$id = intval($_GET['id']);

if($type == 'donor') {
    $sql = "SELECT donor_id as id, name, email, contact, address FROM donor WHERE donor_id = $id";
} elseif($type == 'ngo') {
    $sql = "SELECT ngo_id as id, name, location, email, contact FROM ngo WHERE ngo_id = $id";
} elseif($type == 'delivery') {
    $sql = "SELECT delivery_id as id, name, contact, vehicle_no, email, status FROM delivery_personnel WHERE delivery_id = $id";
} else {
    exit();
}

$result = mysqli_query($conn, $sql);
$row = mysqli_fetch_assoc($result);
header('Content-Type: application/json');
echo json_encode($row);
?>
