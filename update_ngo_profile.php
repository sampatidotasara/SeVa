<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include "db.php";

if (!isset($_SESSION['ngo_id'])) {
    header("Location: ngo_login.html");
    exit();
}

$ngo_id = $_SESSION['ngo_id'];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    $name = mysqli_real_escape_string($conn, $_POST['name'] ?? '');
    $email = mysqli_real_escape_string($conn, $_POST['email'] ?? '');
    $contact = mysqli_real_escape_string($conn, $_POST['contact'] ?? '');
    $location = mysqli_real_escape_string($conn, $_POST['location'] ?? '');
    $phone = mysqli_real_escape_string($conn, $_POST['phone'] ?? '');
    $contact_person = mysqli_real_escape_string($conn, $_POST['contact_person'] ?? '');
    $registration_no = mysqli_real_escape_string($conn, $_POST['registration_no'] ?? '');
    $latitude = mysqli_real_escape_string($conn, $_POST['latitude'] ?? null);
    $longitude = mysqli_real_escape_string($conn, $_POST['longitude'] ?? null);
    
    // Handle photo upload
    $photo_sql = "";
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
        $file_type = $_FILES['photo']['type'];
        
        if (in_array($file_type, $allowed_types)) {
            if (!is_dir('uploads')) {
                mkdir('uploads', 0777, true);
            }
            
            $extension = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
            $photo_name = 'ngo_' . time() . '_' . $ngo_id . '.' . $extension;
            $target_path = 'uploads/' . $photo_name;
            
            if (move_uploaded_file($_FILES['photo']['tmp_name'], $target_path)) {
                $photo_sql = ", photo = '$photo_name'";
            }
        }
    }
    
    // Update query
    $sql = "UPDATE ngo SET 
            name = '$name', 
            email = '$email', 
            contact = '$contact', 
            location = '$location',
            phone = '$phone',
            contact_person = '$contact_person',
            registration_no = '$registration_no',
            latitude = " . ($latitude ? "'$latitude'" : "NULL") . ",
            longitude = " . ($longitude ? "'$longitude'" : "NULL") . "
            $photo_sql
            WHERE ngo_id = '$ngo_id'";
    
    if (mysqli_query($conn, $sql)) {
        $_SESSION['ngo_name'] = $name;
        header("Location: ngo_dashboard.php?profile_updated=1");
        exit();
    } else {
        header("Location: ngo_dashboard.php?profile_error=1");
        exit();
    }
} else {
    header("Location: ngo_dashboard.php");
    exit();
}
?>
