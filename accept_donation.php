<?php
session_start();
include "db.php";
include "message_handler.php";
include "event_triggers.php";

// Check if NGO is logged in
if(!isset($_SESSION['ngo_id'])){
    header("Location: ngo_login.html");
    exit();
}

$ngo_id = $_SESSION['ngo_id'];
$donation_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if($donation_id > 0) {
    // Check if donation exists and is pending
    $check_sql = "SELECT d.*, don.name as donor_name, don.email as donor_email 
                  FROM donation d 
                  LEFT JOIN donor don ON d.donor_id = don.donor_id 
                  WHERE d.donation_id = $donation_id AND (d.ngo_id IS NULL OR d.ngo_id = 0) AND d.status = 'pending'";
    $check_result = mysqli_query($conn, $check_sql);
    
    if(mysqli_num_rows($check_result) > 0) {
        $donation = mysqli_fetch_assoc($check_result);
        
        // Update donation with NGO ID and set status to 'accepted'
        $update_sql = "UPDATE donation SET ngo_id = $ngo_id, status = 'accepted' WHERE donation_id = $donation_id";
        
        if(mysqli_query($conn, $update_sql)) {
            
            // DO NOT CREATE DELIVERY RECORD HERE - ADMIN WILL ASSIGN
            
            // Initialize message handler and event trigger
            $messageHandler = new MessageHandler($conn);
            $eventTrigger = new EventTrigger($conn);
            
            // Trigger event for donation accepted
            $eventTrigger->onDonationAccepted($donation_id, $ngo_id, $donation['donor_id']);
            
            // Send notification to donor
            $ngo_info = mysqli_fetch_assoc(mysqli_query($conn, "SELECT name FROM ngo WHERE ngo_id = $ngo_id"));
            
            $donor_message = "✅ Your donation has been accepted!\n\n";
            $donor_message .= "NGO: " . $ngo_info['name'] . " has accepted your food donation.\n";
            $donor_message .= "Donation ID: #" . $donation_id . "\n";
            $donor_message .= "Food: " . $donation['food_details'] . "\n";
            $donor_message .= "Quantity: " . $donation['quantity'] . " kg\n\n";
            $donor_message .= "The admin will assign a delivery partner soon to pick up the food.\n";
            $donor_message .= "Thank you for your generosity! 🙏";
            
            $messageHandler->sendMessage([
                'sender_type' => 'ngo',
                'sender_id' => $ngo_id,
                'receiver_type' => 'donor',
                'receiver_id' => $donation['donor_id'],
                'donation_id' => $donation_id,
                'message_type' => 'notification',
                'subject' => '✅ Donation Accepted!',
                'message' => $donor_message,
                'priority' => 'high'
            ]);
            
            // Add notification for NGO
            $ngo_notification = "You have successfully accepted donation #$donation_id!\n\n";
            $ngo_notification .= "The admin will assign a delivery partner shortly to pick up the food from the donor.";
            
            $messageHandler->sendMessage([
                'sender_type' => 'system',
                'sender_id' => 0,
                'receiver_type' => 'ngo',
                'receiver_id' => $ngo_id,
                'donation_id' => $donation_id,
                'message_type' => 'notification',
                'subject' => '✅ Donation Accepted Successfully!',
                'message' => $ngo_notification,
                'priority' => 'normal'
            ]);
            
            header("Location: ngo_dashboard.php?accepted=1");
            exit();
        } else {
            header("Location: ngo_dashboard.php?error=Failed to accept donation");
            exit();
        }
    } else {
        header("Location: ngo_dashboard.php?error=Donation not available");
        exit();
    }
} else {
    header("Location: ngo_dashboard.php");
    exit();
}
?>
