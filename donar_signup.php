<?php
session_start();
include "db.php";

if($_SERVER["REQUEST_METHOD"] == "POST"){

$name = mysqli_real_escape_string($conn, $_POST['name']);
$email = mysqli_real_escape_string($conn, $_POST['email']);
$password = $_POST['password'];
$confirm = $_POST['confirm_password'];
$contact = mysqli_real_escape_string($conn, $_POST['contact'] ?? '');
$address = mysqli_real_escape_string($conn, $_POST['address'] ?? '');

if($password != $confirm){
die("Password does not match");
}

$hash = password_hash($password, PASSWORD_DEFAULT);

$sql = "INSERT INTO donor(name, email, password, contact, address)
VALUES('$name','$email','$hash','$contact','$address')";

if(mysqli_query($conn, $sql)){

$donor_id = mysqli_insert_id($conn);

$_SESSION['donor_id'] = $donor_id;
$_SESSION['donor_name'] = $name;

header("Location: donor_dashboard.php");
exit();

}else{

echo "Database Error: ".mysqli_error($conn);

}

}
?>
