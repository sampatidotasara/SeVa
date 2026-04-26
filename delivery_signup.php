<?php
session_start();
include "db.php";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $contact = mysqli_real_escape_string($conn, $_POST['contact']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $vehicle_type = mysqli_real_escape_string($conn, $_POST['vehicle_type']);
    $license_no = mysqli_real_escape_string($conn, $_POST['license_no']);
    $vehicle_no = mysqli_real_escape_string($conn, $_POST['vehicle_no']);
    $address = mysqli_real_escape_string($conn, $_POST['address']);
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];
    
    if($password != $confirm) {
        die("❌ Passwords do not match. <a href='delivery_signup.html'>Go back</a>");
    }
    if(strlen($password) < 6) {
        die("❌ Password must be at least 6 characters. <a href='delivery_signup.html'>Go back</a>");
    }
    
    $check = mysqli_query($conn, "SELECT * FROM delivery_personnel WHERE email='$email'");
    if(mysqli_num_rows($check) > 0) {
        die("❌ Email already registered. <a href='delivery_login.html'>Login here</a>");
    }
    
    $sql = "INSERT INTO delivery_personnel (name, contact, email, vehicle_type, license_no, vehicle_no, address, password, status) 
            VALUES ('$name', '$contact', '$email', '$vehicle_type', '$license_no', '$vehicle_no', '$address', '$password', 'available')";
    
    if(mysqli_query($conn, $sql)) {
        $id = mysqli_insert_id($conn);
        $_SESSION['delivery_id'] = $id;
        $_SESSION['delivery_name'] = $name;
        echo "<script>alert('✅ Registration successful! Welcome to SeVa Delivery!'); window.location.href='delivery_dashboard.php';</script>";
    } else {
        echo "Error: " . mysqli_error($conn);
    }
}
?>
