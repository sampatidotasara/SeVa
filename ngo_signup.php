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
    
    // Get ALL form data including new fields
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $registration_no = mysqli_real_escape_string($conn, $_POST['registration_no']);
    $contact_person = mysqli_real_escape_string($conn, $_POST['contact_person']);
    $phone = mysqli_real_escape_string($conn, $_POST['phone']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $address = mysqli_real_escape_string($conn, $_POST['address']);
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];
    
    // Validation
    if(empty($name) || empty($registration_no) || empty($contact_person) || empty($phone) || empty($email) || empty($address)) {
        echo "<script>alert('❌ All fields are required!'); window.location.href='ngo_signup.html';</script>";
        exit();
    }
    
    if($password != $confirm){
        echo "<script>alert('❌ Passwords do not match!'); window.location.href='ngo_signup.html';</script>";
        exit();
    }
    
    if(strlen($password) < 6){
        echo "<script>alert('❌ Password must be at least 6 characters!'); window.location.href='ngo_signup.html';</script>";
        exit();
    }
    
    // Check if email already exists
    $check_email = "SELECT email FROM ngo WHERE email = '$email'";
    $email_result = mysqli_query($conn, $check_email);
    
    if(mysqli_num_rows($email_result) > 0){
        echo "<script>alert('❌ Email already registered!'); window.location.href='ngo_signup.html';</script>";
        exit();
    }
    
    // Check if registration number already exists
    $check_reg = "SELECT registration_no FROM ngo WHERE registration_no = '$registration_no'";
    $reg_result = mysqli_query($conn, $check_reg);
    
    if(mysqli_num_rows($reg_result) > 0){
        echo "<script>alert('❌ Registration number already exists!'); window.location.href='ngo_signup.html';</script>";
        exit();
    }
    
    // Hash password
    $hash = password_hash($password, PASSWORD_DEFAULT);
    
    // Insert into database with ALL required fields
    $sql = "INSERT INTO ngo (name, registration_no, contact_person, phone, email, address, location, password, status) 
            VALUES ('$name', '$registration_no', '$contact_person', '$phone', '$email', '$address', '$address', '$hash', 'active')";
    
    if(mysqli_query($conn, $sql)){
        $_SESSION['ngo_id'] = mysqli_insert_id($conn);
        $_SESSION['ngo_name'] = $name;
        $_SESSION['ngo_email'] = $email;
        
        echo "<script>
            alert('✅ Registration successful!');
            window.location.href = 'ngo_dashboard.php';
        </script>";
        exit();
    } else {
        echo "Database Error: " . mysqli_error($conn) . "<br>";
        echo "SQL: " . $sql;
    }
}
?>
