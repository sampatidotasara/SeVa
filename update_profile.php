<?php
session_start();
include "db.php";

// Check if donor is logged in
if(!isset($_SESSION['donor_id'])){
    header("Location: donor_login.php");
    exit();
}

$donor_id = $_SESSION['donor_id'];

if($_SERVER['REQUEST_METHOD'] == 'POST'){
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $contact = mysqli_real_escape_string($conn, $_POST['contact']);
    $address = mysqli_real_escape_string($conn, $_POST['address']);
    
    // Handle photo upload
    $photo_updated = false;
    $photo_name = null;
    
    if(isset($_FILES['photo']) && $_FILES['photo']['error'] == 0){
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['photo']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if(in_array($ext, $allowed)){
            // Create uploads directory if not exists
            if(!is_dir('uploads')){
                mkdir('uploads', 0777, true);
            }
            
            $photo_name = time() . '_' . preg_replace('/[^a-zA-Z0-9.]/', '_', $filename);
            $upload_path = 'uploads/' . $photo_name;
            
            if(move_uploaded_file($_FILES['photo']['tmp_name'], $upload_path)){
                $photo_updated = true;
            }
        }
    }
    
    // Update profile
    if($photo_updated){
        $sql = "UPDATE donor SET name=?, email=?, contact=?, address=?, photo=? WHERE donor_id=?";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "sssssi", $name, $email, $contact, $address, $photo_name, $donor_id);
    } else {
        $sql = "UPDATE donor SET name=?, email=?, contact=?, address=? WHERE donor_id=?";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "ssssi", $name, $email, $contact, $address, $donor_id);
    }
    
    if(mysqli_stmt_execute($stmt)){
        // Update session variables
        $_SESSION['donor_name'] = $name;
        header("Location: donor_dashboard.php?profile_updated=1");
    } else {
        header("Location: donor_dashboard.php?profile_error=1");
    }
    mysqli_stmt_close($stmt);
} else {
    header("Location: donor_dashboard.php");
}
?>
