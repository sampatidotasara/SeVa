<?php
session_start();
include "db.php";
include "event_triggers.php";

if(!isset($_SESSION['ngo_id'])){
    header("Location: ngo_login.php");
    exit();
}

$ngo_id = $_SESSION['ngo_id'];
$donation_id = $_GET['id'] ?? 0;

// Update donation status
$update_sql = "UPDATE donation SET ngo_id = $ngo_id, status = 'accepted' WHERE donation_id = $donation_id";
if(mysqli_query($conn, $update_sql)) {
    // Get donor info
    $donation_query = mysqli_query($conn, "SELECT donor_id FROM donation WHERE donation_id = $donation_id");
    $donation = mysqli_fetch_assoc($donation_query);
    
    // Trigger event
    $eventTrigger = new EventTrigger($conn);
    $eventTrigger->onDonationAccepted($donation_id, $ngo_id, $donation['donor_id']);
    
    header("Location: ngo_dashboard.php?accepted=1");
} else {
    header("Location: ngo_dashboard.php?error=1");
}
?>
