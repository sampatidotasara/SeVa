<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include "db.php";

// Check if admin is logged in
if(!isset($_SESSION['admin_id'])){
    header("Location: admin_login.html");
    exit();
}

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $donation_id = isset($_POST['donation_id']) ? intval($_POST['donation_id']) : 0;
    $delivery_person_id = isset($_POST['delivery_person_id']) ? intval($_POST['delivery_person_id']) : 0;
    $pickup_time = isset($_POST['pickup_time']) ? mysqli_real_escape_string($conn, $_POST['pickup_time']) : '';
    
    if($donation_id > 0 && $delivery_person_id > 0 && !empty($pickup_time)) {
        
        // Check if delivery already exists
        $check = mysqli_query($conn, "SELECT delivery_id FROM delivery WHERE donation_id = $donation_id");
        
        if(mysqli_num_rows($check) == 0) {
            // Insert new delivery record - using 'pending' status instead of 'assigned'
            $sql = "INSERT INTO delivery (donation_id, delivery_person_id, pickup_time, status) 
                    VALUES ($donation_id, $delivery_person_id, '$pickup_time', 'pending')";
            
            if(mysqli_query($conn, $sql)) {
                // Update delivery person status
                mysqli_query($conn, "UPDATE delivery_personnel SET status = 'busy' WHERE delivery_id = $delivery_person_id");
                // Update donation status
                mysqli_query($conn, "UPDATE donation SET status = 'in_transit' WHERE donation_id = $donation_id");
                
                header("Location: admin_dashboard.php?delivery_assigned=1");
                exit();
            } else {
                $error = mysqli_error($conn);
                header("Location: admin_dashboard.php?delivery_error=1&msg=" . urlencode($error));
                exit();
            }
        } else {
            // Update existing delivery - using 'pending' status
            $sql = "UPDATE delivery SET delivery_person_id = $delivery_person_id, pickup_time = '$pickup_time', status = 'pending' 
                    WHERE donation_id = $donation_id";
            
            if(mysqli_query($conn, $sql)) {
                mysqli_query($conn, "UPDATE delivery_personnel SET status = 'busy' WHERE delivery_id = $delivery_person_id");
                mysqli_query($conn, "UPDATE donation SET status = 'in_transit' WHERE donation_id = $donation_id");
                
                header("Location: admin_dashboard.php?delivery_assigned=1");
                exit();
            } else {
                $error = mysqli_error($conn);
                header("Location: admin_dashboard.php?delivery_error=1&msg=" . urlencode($error));
                exit();
            }
        }
    } else {
        header("Location: admin_dashboard.php?delivery_error=1&msg=Missing required fields");
        exit();
    }
} else {
    header("Location: admin_dashboard.php");
    exit();
}
?>
