<?php
// Send peak hour notifications to delivery personnel
include "db.php";
include "message_handler.php";

$current_hour = date('H');
$is_peak_hour = ($current_hour >= 18 && $current_hour <= 21) || ($current_hour >= 13 && $current_hour <= 14);

if($is_peak_hour) {
    $messageHandler = new MessageHandler($conn);
    
    // Get all available delivery personnel
    $delivery_query = mysqli_query($conn, "SELECT delivery_id, name FROM delivery_personnel WHERE status = 'available'");
    
    while($delivery = mysqli_fetch_assoc($delivery_query)) {
        $message = "🚀 Peak Hour Alert!\n\n";
        $message .= "It's peak delivery time. Expect higher earnings!\n";
        $message .= "Peak surcharge: +₹20 per delivery\n";
        $message .= "Stay online to maximize your earnings! 💰";
        
        $messageHandler->sendMessage([
            'sender_type' => 'system',
            'sender_id' => 0,
            'receiver_type' => 'delivery',
            'receiver_id' => $delivery['delivery_id'],
            'donation_id' => null,
            'message_type' => 'notification',
            'subject' => '🚀 Peak Hour Alert!',
            'message' => $message,
            'priority' => 'high'
        ]);
    }
    
    echo "[" . date('Y-m-d H:i:s') . "] Peak hour notifications sent\n";
}
?>
