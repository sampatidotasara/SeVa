<?php
session_start();
include "db.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

$user_type = $_POST['user_type'];
$user_id = intval($_POST['user_id']);

if($user_type == 'donor') {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $contact = mysqli_real_escape_string($conn, $_POST['contact']);
    $address = mysqli_real_escape_string($conn, $_POST['address']);
    $sql = "UPDATE donor SET name='$name', email='$email', contact='$contact', address='$address' WHERE donor_id=$user_id";
} elseif($user_type == 'ngo') {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $location = mysqli_real_escape_string($conn, $_POST['location']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $contact = mysqli_real_escape_string($conn, $_POST['contact']);
    $sql = "UPDATE ngo SET name='$name', location='$location', email='$email', contact='$contact' WHERE ngo_id=$user_id";
} elseif($user_type == 'delivery') {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $vehicle_no = mysqli_real_escape_string($conn, $_POST['vehicle_no']);
    $contact = mysqli_real_escape_string($conn, $_POST['contact']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $status = mysqli_real_escape_string($conn, $_POST['status']);
    $sql = "UPDATE delivery_personnel SET name='$name', vehicle_no='$vehicle_no', contact='$contact', email='$email', status='$status' WHERE delivery_id=$user_id";
} else {
    header("Location: admin_dashboard.php");
    exit();
}

if(mysqli_query($conn, $sql)) {
    header("Location: admin_dashboard.php?user_updated=1");
} else {
    header("Location: admin_dashboard.php?delivery_error=1");
}
?>
