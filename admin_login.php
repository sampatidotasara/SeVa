<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include "db.php";

// Check connection
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

if($_SERVER["REQUEST_METHOD"] == "POST"){
    
    // Get and sanitize form data
    $email = mysqli_real_escape_string($conn, trim($_POST['email']));
    $password = $_POST['password'];
    
    // Validate inputs
    if(empty($email) || empty($password)) {
        echo "<script>alert('❌ Email and password are required!'); window.location.href='admin_login.html';</script>";
        exit();
    }
    
    // Try to login with email or username
    $sql = "SELECT * FROM admin WHERE email = '$email' OR username = '$email'";
    $result = mysqli_query($conn, $sql);
    
    if(!$result) {
        die("Query failed: " . mysqli_error($conn));
    }
    
    if(mysqli_num_rows($result) == 1){
        $admin = mysqli_fetch_assoc($result);
        
        // Verify password
        if(password_verify($password, $admin['password'])){
            // Set session variables
            $_SESSION['admin_id'] = $admin['admin_id'];
            $_SESSION['admin_name'] = $admin['name'];
            $_SESSION['admin_email'] = $admin['email'];
            $_SESSION['admin_username'] = $admin['username'];
            
            // Redirect to dashboard
            header("Location: admin_dashboard.php");
            exit();
        } else {
            // Invalid password
            echo "<script>
                alert('❌ Invalid password! Please try again.');
                window.location.href = 'admin_login.html';
            </script>";
            exit();
        }
    } else {
        // Email not found
        echo "<script>
            alert('❌ Email not found! Please check your credentials.');
            window.location.href = 'admin_login.html';
        </script>";
        exit();
    }
} else {
    // If someone tries to access this file directly without POST
    header("Location: admin_login.html");
    exit();
}
?>
