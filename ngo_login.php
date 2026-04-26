<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include "db.php";

if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

if($_SERVER["REQUEST_METHOD"] == "POST"){
    
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $password = $_POST['password'];
    
    $sql = "SELECT * FROM ngo WHERE email = '$email'";
    $result = mysqli_query($conn, $sql);
    
    if(!$result) {
        die("Error: " . mysqli_error($conn));
    }
    
    if(mysqli_num_rows($result) == 1){
        $ngo = mysqli_fetch_assoc($result);
        
        if(password_verify($password, $ngo['password'])){
            $_SESSION['ngo_id'] = $ngo['ngo_id'];
            $_SESSION['ngo_name'] = $ngo['name'];
            $_SESSION['ngo_email'] = $ngo['email'];
            
            header("Location: ngo_dashboard.php");
            exit();
        } else {
            echo "<script>alert('❌ Invalid password!'); window.location.href='ngo_login.html';</script>";
        }
    } else {
        echo "<script>alert('❌ Email not found!'); window.location.href='ngo_login.html';</script>";
    }
}
?>
