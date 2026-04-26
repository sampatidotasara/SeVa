<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include "db.php";
include "message_handler.php";
include "event_triggers.php";
// Check if donor is logged in
if(!isset($_SESSION['donor_id'])){
    header("Location: donor_login.php");
    exit();
}

if($_SERVER['REQUEST_METHOD'] == 'POST'){
    $donor_id = $_SESSION['donor_id'];
    $donor_name = $_SESSION['donor_name'];
    $food_details = mysqli_real_escape_string($conn, $_POST['food_details']);
    $quantity = floatval($_POST['quantity']);
    $pickup_address = mysqli_real_escape_string($conn, $_POST['pickup_address']);
    $pickup_lat = isset($_POST['pickup_lat']) && !empty($_POST['pickup_lat']) ? floatval($_POST['pickup_lat']) : null;
    $pickup_lng = isset($_POST['pickup_lng']) && !empty($_POST['pickup_lng']) ? floatval($_POST['pickup_lng']) : null;
    $ngo_id = !empty($_POST['ngo_id']) ? intval($_POST['ngo_id']) : null;
    $notes = mysqli_real_escape_string($conn, $_POST['notes'] ?? '');
    
    // Validate required fields
    if(empty($food_details) || $quantity <= 0 || empty($pickup_address)){
        header("Location: donor_dashboard.php?error=Please fill all required fields");
        exit();
    }
    
    // FIXED: Correct INSERT statement
    $sql = "INSERT INTO donation (donor_id, ngo_id, food_details, quantity, pickup_address, pickup_lat, pickup_lng, notes, status, donation_date) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())";
    
    $stmt = mysqli_prepare($conn, $sql);
    
    if(!$stmt) {
        header("Location: donor_dashboard.php?error=Database error: " . mysqli_error($conn));
        exit();
    }
    
    // Bind parameters: i=int, s=string, d=double
    mysqli_stmt_bind_param($stmt, "iisdsdds", $donor_id, $ngo_id, $food_details, $quantity, $pickup_address, $pickup_lat, $pickup_lng, $notes);
    
    if(mysqli_stmt_execute($stmt)){
        $donation_id = mysqli_insert_id($conn);
        
        // Trigger event: Donation Created
        $eventTrigger = new EventTrigger($conn);
        $eventTrigger->onDonationCreated($donation_id, $donor_id, $food_details, $quantity);
        
        // Send confirmation message to donor
        $messageHandler = new MessageHandler($conn);
        $confirmation_message = "✅ Your donation has been submitted successfully!\n\n";
        $confirmation_message .= "📦 Donation ID: #" . $donation_id . "\n";
        $confirmation_message .= "🍽️ Food: " . $food_details . "\n";
        $confirmation_message .= "⚖️ Quantity: " . $quantity . " kg\n";
        $confirmation_message .= "📍 Pickup Address: " . $pickup_address . "\n\n";
        $confirmation_message .= "An NGO will review and accept your donation shortly.\n";
        $confirmation_message .= "Thank you for helping reduce food waste! 🙏";
        
        $messageHandler->sendMessage([
            'sender_type' => 'system',
            'sender_id' => 0,
            'receiver_type' => 'donor',
            'receiver_id' => $donor_id,
            'donation_id' => $donation_id,
            'message_type' => 'notification',
            'subject' => '✅ Donation Submitted Successfully!',
            'message' => $confirmation_message,
            'priority' => 'normal'
        ]);
        
        // If NGO was pre-selected, notify that NGO
        if($ngo_id) {
            $ngo_query = mysqli_query($conn, "SELECT name FROM ngo WHERE ngo_id = $ngo_id");
            $ngo = mysqli_fetch_assoc($ngo_query);
            
            $ngo_message = "🔔 New Donation Assigned to You!\n\n";
            $ngo_message .= "A donor has specifically chosen your NGO for this donation.\n";
            $ngo_message .= "🍽️ Food: " . $food_details . "\n";
            $ngo_message .= "⚖️ Quantity: " . $quantity . " kg\n";
            $ngo_message .= "📍 Pickup Address: " . $pickup_address . "\n";
            $ngo_message .= "📦 Donation ID: #" . $donation_id . "\n\n";
            $ngo_message .= "Please review and accept this donation at the earliest.";
            
            $messageHandler->sendMessage([
                'sender_type' => 'donor',
                'sender_id' => $donor_id,
                'receiver_type' => 'ngo',
                'receiver_id' => $ngo_id,
                'donation_id' => $donation_id,
                'message_type' => 'notification',
                'subject' => '🔔 New Donation Assigned to Your NGO',
                'message' => $ngo_message,
                'priority' => 'high'
            ]);
        }
        
        mysqli_stmt_close($stmt);
        header("Location: donor_dashboard.php?success=1");
        exit();
    } else {
        header("Location: donor_dashboard.php?error=Failed to submit donation: " . mysqli_error($conn));
        exit();
    }
} else {
    header("Location: donor_dashboard.php");
    exit();
}
?>
