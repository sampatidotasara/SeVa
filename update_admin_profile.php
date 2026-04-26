<?php
session_start();
include "db.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

$admin_id = $_SESSION['admin_id'];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $employee_id = mysqli_real_escape_string($conn, $_POST['employee_id']);
    $phone = mysqli_real_escape_string($conn, $_POST['phone']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $username = mysqli_real_escape_string($conn, $_POST['username']);
    
    // Handle photo upload
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
        if (!is_dir('uploads')) {
            mkdir('uploads', 0777, true);
        }
        $extension = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
        $photo_name = 'admin_' . time() . '_' . $admin_id . '.' . $extension;
        $target_path = 'uploads/' . $photo_name;
        if (move_uploaded_file($_FILES['photo']['tmp_name'], $target_path)) {
            mysqli_query($conn, "UPDATE admin SET photo = '$photo_name' WHERE admin_id = $admin_id");
        }
    }
    
    $sql = "UPDATE admin SET name='$name', employee_id='$employee_id', phone='$phone', email='$email', username='$username' WHERE admin_id=$admin_id";
    
    if (mysqli_query($conn, $sql)) {
        $_SESSION['admin_name'] = $name;
        header("Location: admin_dashboard.php?profile_updated=1");
    } else {
        header("Location: admin_dashboard.php?error=1");
    }
}
?>
