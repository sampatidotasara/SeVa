<?php
session_start();
include "db.php";
include "message_handler.php";
include "event_triggers.php";

// Check if delivery person is logged in
if(!isset($_SESSION['delivery_id'])){
    header("Location: delivery_login.php");
    exit();
}

$delivery_id = $_SESSION['delivery_id'];
$donation_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$new_status = isset($_GET['status']) ? $_GET['status'] : '';

if($donation_id > 0 && !empty($new_status)) {
    
    // Calculate delivery fee if completing
    $delivery_fee = 0;
    if($new_status == 'delivered') {
        // Get distance from donor to NGO
        $distance_query = mysqli_query($conn, "SELECT 
            d.pickup_lat, d.pickup_lng, n.latitude as ngo_lat, n.longitude as ngo_lng,
            don.name as donor_name, n.name as ngo_name
            FROM donation d 
            LEFT JOIN ngo n ON d.ngo_id = n.ngo_id 
            LEFT JOIN donor don ON d.donor_id = don.donor_id
            WHERE d.donation_id = $donation_id");
        
        $locations = mysqli_fetch_assoc($distance_query);
        
        if($locations['pickup_lat'] && $locations['pickup_lng'] && 
           $locations['ngo_lat'] && $locations['ngo_lng']) {
            
            $lat1 = floatval($locations['pickup_lat']);
            $lon1 = floatval($locations['pickup_lng']);
            $lat2 = floatval($locations['ngo_lat']);
            $lon2 = floatval($locations['ngo_lng']);
            
            // Calculate distance using Haversine formula
            $R = 6371; // Earth radius in km
            $dLat = deg2rad($lat2 - $lat1);
            $dLon = deg2rad($lon2 - $lon1);
            $a = sin($dLat/2) * sin($dLat/2) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon/2) * sin($dLon/2);
            $c = 2 * atan2(sqrt($a), sqrt(1-$a));
            $distance = $R * $c;
            
            // Dynamic pricing based on distance
            $base_fee = 40;
            $per_km_rate = 10;
            $delivery_fee = $base_fee + ($distance * $per_km_rate);
            $delivery_fee = round($delivery_fee);
        } else {
            $delivery_fee = 50; // Default fee
        }
    }
    
    // Update delivery status
    if($new_status == 'delivered') {
        $update_sql = "UPDATE delivery SET status = '$new_status', delivery_fee = $delivery_fee, delivery_time = NOW() 
                       WHERE donation_id = $donation_id AND delivery_person_id = $delivery_id";
    } else {
        $update_sql = "UPDATE delivery SET status = '$new_status' 
                       WHERE donation_id = $donation_id AND delivery_person_id = $delivery_id";
    }
    
    if(mysqli_query($conn, $update_sql)) {
        // Update donation status if needed
        if($new_status == 'in_transit') {
            mysqli_query($conn, "UPDATE donation SET status = 'in_transit' WHERE donation_id = $donation_id");
        } elseif($new_status == 'delivered') {
            mysqli_query($conn, "UPDATE donation SET status = 'delivered' WHERE donation_id = $donation_id");
        }
        
        // Initialize event trigger and message handler
        $eventTrigger = new EventTrigger($conn);
        $messageHandler = new MessageHandler($conn);
        
        if($new_status == 'in_transit') {
            // Send notification that delivery has started
            $delivery_info = mysqli_fetch_assoc(mysqli_query($conn, "SELECT name FROM delivery_personnel WHERE delivery_id = $delivery_id"));
            
            $donation_info = mysqli_fetch_assoc(mysqli_query($conn, "SELECT donor_id, ngo_id FROM donation WHERE donation_id = $donation_id"));
            
            // Notify donor
            $donor_message = "🚚 Your delivery has been picked up!\n\n";
            $donor_message .= "Delivery partner " . $delivery_info['name'] . " has started the delivery.\n";
            $donor_message .= "You can track the delivery status in real-time.\n\n";
            $donor_message .= "Thank you for your donation! 🙏";
            
            $messageHandler->sendMessage([
                'sender_type' => 'delivery',
                'sender_id' => $delivery_id,
                'receiver_type' => 'donor',
                'receiver_id' => $donation_info['donor_id'],
                'donation_id' => $donation_id,
                'message_type' => 'update',
                'subject' => '🚚 Delivery Started!',
                'message' => $donor_message,
                'priority' => 'high'
            ]);
            
            // Notify NGO
            $ngo_message = "🚚 Food delivery has started!\n\n";
            $ngo_message .= "Delivery partner " . $delivery_info['name'] . " is on the way.\n";
            $ngo_message .= "Estimated delivery time: 30-45 minutes.";
            
            $messageHandler->sendMessage([
                'sender_type' => 'delivery',
                'sender_id' => $delivery_id,
                'receiver_type' => 'ngo',
                'receiver_id' => $donation_info['ngo_id'],
                'donation_id' => $donation_id,
                'message_type' => 'update',
                'subject' => '🚚 Food Delivery Started!',
                'message' => $ngo_message,
                'priority' => 'high'
            ]);
            
        } elseif($new_status == 'delivered') {
            // Trigger delivery completed event
            $eventTrigger->onDeliveryCompleted($delivery_id, $donation_id, $delivery_fee);
        }
        
        header("Location: delivery_dashboard.php?status_updated=1");
        exit();
    } else {
        header("Location: delivery_dashboard.php?error=Failed to update status");
        exit();
    }
} else {
    header("Location: delivery_dashboard.php");
    exit();
}
?>
