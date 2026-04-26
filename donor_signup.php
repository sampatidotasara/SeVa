<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include "db.php";

if($_SERVER["REQUEST_METHOD"]=="POST"){

$name = mysqli_real_escape_string($conn,$_POST['name']);
$email = mysqli_real_escape_string($conn,$_POST['email']);
$password = $_POST['password'];
$confirm_password = $_POST['confirm_password'];
$contact = mysqli_real_escape_string($conn,$_POST['contact']);
$address = mysqli_real_escape_string($conn,$_POST['address']);

if(empty($name) || empty($email) || empty($password)){
die("Please fill all required fields");
}

if($password != $confirm_password){
die("Passwords do not match");
}

/* check email */
$check = mysqli_query($conn,"SELECT * FROM donor WHERE email='$email'");

if(mysqli_num_rows($check)>0){
die("Email already registered");
}

/* hash password */
$hashed_password = password_hash($password,PASSWORD_DEFAULT);

/* insert donor */
$sql="INSERT INTO donor(name,email,password,contact,address)
VALUES('$name','$email','$hashed_password','$contact','$address')";

if(mysqli_query($conn,$sql)){

$_SESSION['donor_id']=mysqli_insert_id($conn);
$_SESSION['donor_name']=$name;

header("Location: donor_dashboard.php");
exit();

}else{

echo "Database Error: ".mysqli_error($conn);

}

}
?>
