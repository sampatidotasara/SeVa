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
    $name = mysqli_real_escape_string($conn, trim($_POST['name']));
    $employee_id = mysqli_real_escape_string($conn, trim($_POST['employee_id']));
    $phone = mysqli_real_escape_string($conn, trim($_POST['phone']));
    $email = mysqli_real_escape_string($conn, trim($_POST['email']));
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];
    
    // Validate inputs
    if(empty($name) || empty($employee_id) || empty($phone) || empty($email) || empty($password)) {
        echo "<script>alert('❌ All fields are required!'); window.location.href='admin_signup.html';</script>";
        exit();
    }
    
    if($password != $confirm) {
        echo "<script>alert('❌ Passwords do not match!'); window.location.href='admin_signup.html';</script>";
        exit();
    }
    
    if(strlen($password) < 6) {
        echo "<script>alert('❌ Password must be at least 6 characters!'); window.location.href='admin_signup.html';</script>";
        exit();
    }
    
    if(!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo "<script>alert('❌ Invalid email format!'); window.location.href='admin_signup.html';</script>";
        exit();
    }
    
    // Check if email already exists
    $check_email = "SELECT email FROM admin WHERE email = '$email'";
    $email_result = mysqli_query($conn, $check_email);
    
    if(mysqli_num_rows($email_result) > 0) {
        echo "<script>alert('❌ Email already registered!'); window.location.href='admin_signup.html';</script>";
        exit();
    }
    
    // Check if employee_id already exists
    $check_emp = "SELECT employee_id FROM admin WHERE employee_id = '$employee_id'";
    $emp_result = mysqli_query($conn, $check_emp);
    
    if(mysqli_num_rows($emp_result) > 0) {
        echo "<script>alert('❌ Employee ID already exists!'); window.location.href='admin_signup.html';</script>";
        exit();
    }
    
    // Check if username (using email as username) already exists
    $check_username = "SELECT username FROM admin WHERE username = '$email'";
    $username_result = mysqli_query($conn, $check_username);
    
    if(mysqli_num_rows($username_result) > 0) {
        echo "<script>alert('❌ Username already exists!'); window.location.href='admin_signup.html';</script>";
        exit();
    }
    
    // Hash password
    $hash = password_hash($password, PASSWORD_DEFAULT);
    
    // Insert into database - using email as username
    $sql = "INSERT INTO admin (name, employee_id, phone, email, username, password) 
            VALUES ('$name', '$employee_id', '$phone', '$email', '$email', '$hash')";
    
    if(mysqli_query($conn, $sql)){
        $_SESSION['admin_id'] = mysqli_insert_id($conn);
        $_SESSION['admin_name'] = $name;
        $_SESSION['admin_email'] = $email;
        
        echo "<script>
            alert('✅ Registration successful!');
            window.location.href = 'admin_dashboard.php';
        </script>";
        exit();
    } else {
        echo "Database Error: " . mysqli_error($conn);
    }
}
?>
