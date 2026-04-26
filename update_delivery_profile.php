<?php
session_start();
include "db.php";

if (!isset($_SESSION['delivery_id'])) {
    header("Location: delivery_login.html");
    exit();
}

$delivery_id = $_SESSION['delivery_id'];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = mysqli_real_escape_string($conn, $_POST['name'] ?? '');
    $email = mysqli_real_escape_string($conn, $_POST['email'] ?? '');
    $contact = mysqli_real_escape_string($conn, $_POST['contact'] ?? '');
    $vehicle_no = mysqli_real_escape_string($conn, $_POST['vehicle_no'] ?? '');
    $vehicle_type = mysqli_real_escape_string($conn, $_POST['vehicle_type'] ?? '');
    $license_no = mysqli_real_escape_string($conn, $_POST['license_no'] ?? '');
    $address = mysqli_real_escape_string($conn, $_POST['address'] ?? '');
    
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
        if (!is_dir('uploads')) mkdir('uploads', 0777, true);
        $ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
        $photo_name = 'delivery_' . time() . '_' . $delivery_id . '.' . $ext;
        if (move_uploaded_file($_FILES['photo']['tmp_name'], 'uploads/' . $photo_name)) {
            mysqli_query($conn, "UPDATE delivery_personnel SET photo = '$photo_name' WHERE delivery_id = $delivery_id");
        }
    }
    
    $sql = "UPDATE delivery_personnel SET name='$name', email='$email', contact='$contact', vehicle_no='$vehicle_no', vehicle_type='$vehicle_type', license_no='$license_no', address='$address' WHERE delivery_id=$delivery_id";
    
    if (mysqli_query($conn, $sql)) {
        $_SESSION['delivery_name'] = $name;
        header("Location: delivery_dashboard.php?profile_updated=1");
    } else {
        header("Location: delivery_dashboard.php");
    }
}
?>
