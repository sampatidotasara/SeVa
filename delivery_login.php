<?php
session_start();
include "db.php";

$email = mysqli_real_escape_string($conn, $_POST['email']);
$password = $_POST['password'];

$result = mysqli_query($conn, "SELECT * FROM delivery_personnel WHERE email='$email' AND password='$password'");

if(mysqli_num_rows($result) == 1) {
    $delivery = mysqli_fetch_assoc($result);
    $_SESSION['delivery_id'] = $delivery['delivery_id'];
    $_SESSION['delivery_name'] = $delivery['name'];
    mysqli_query($conn, "UPDATE delivery_personnel SET status='available' WHERE delivery_id={$delivery['delivery_id']}");
    header("Location: delivery_dashboard.php");
} else {
    echo "<script>alert('❌ Invalid email or password'); window.location.href='delivery_login.html';</script>";
}
?>
