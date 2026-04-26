<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include "db.php";

// Check if already logged in
if(isset($_SESSION['donor_id'])){
    header("Location: donor_dashboard.php");
    exit();
}

if($_SERVER["REQUEST_METHOD"] == "POST"){
    
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $password = $_POST['password'];
    
    $sql = "SELECT * FROM donor WHERE email = '$email'";
    $result = mysqli_query($conn, $sql);
    
    if(mysqli_num_rows($result) == 1){
        $row = mysqli_fetch_assoc($result);
        
        if(password_verify($password, $row['password'])){
            $_SESSION['donor_id'] = $row['donor_id'];
            $_SESSION['donor_name'] = $row['name'];
            $_SESSION['donor_email'] = $row['email'];
            
            // Redirect to dashboard
            header("Location: donor_dashboard.php");
            exit();
        } else {
            echo "<script>
                alert('❌ Invalid password!');
                window.location.href = 'donor_login.html';
            </script>";
        }
    } else {
        echo "<script>
            alert('❌ Email not found! Please sign up first.');
            window.location.href = 'donor_signup.html';
        </script>";
    }
} else {
    // If accessed directly, redirect to login page
    header("Location: donor_dashboard.html");
    exit();
}
?>
