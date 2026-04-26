<?php
class EventTrigger {
    private $conn;
    private $messageHandler;
    
    public function __construct($conn) {
        $this->conn = $conn;
        $this->messageHandler = new MessageHandler($conn);
    }
    
    // Trigger 1: Donor adds food donation
    public function onDonationCreated($donation_id, $donor_id, $food_details, $quantity) {
        // Get all active NGOs
        $ngo_query = mysqli_query($this->conn, "SELECT ngo_id, name FROM ngo WHERE status = 'active'");
        
        while($ngo = mysqli_fetch_assoc($ngo_query)) {
            $message = "🍽️ New Food Donation Available!\n\n";
            $message .= "Food: " . $food_details . "\n";
            $message .= "Quantity: " . $quantity . " kg\n";
            $message .= "Donation ID: #" . $donation_id . "\n\n";
            $message .= "Please log in to accept this donation.";
            
            $this->messageHandler->sendMessage([
                'sender_type' => 'donor',
                'sender_id' => $donor_id,
                'receiver_type' => 'ngo',
                'receiver_id' => $ngo['ngo_id'],
                'donation_id' => $donation_id,
                'message_type' => 'notification',
                'subject' => '📢 New Food Donation Available!',
                'message' => $message,
                'priority' => 'high'
            ]);
        }
        
        // Also send confirmation to donor
        $donor_message = "✅ Your donation has been submitted successfully!\n\n";
        $donor_message .= "Food: " . $food_details . "\n";
        $donor_message .= "Quantity: " . $quantity . " kg\n";
        $donor_message .= "Donation ID: #" . $donation_id . "\n\n";
        $donor_message .= "NGOs will be notified about your donation. Thank you for helping reduce food waste!";
        
        $this->messageHandler->sendMessage([
            'sender_type' => 'system',
            'sender_id' => 0,
            'receiver_type' => 'donor',
            'receiver_id' => $donor_id,
            'donation_id' => $donation_id,
            'message_type' => 'notification',
            'subject' => '✅ Donation Submitted Successfully!',
            'message' => $donor_message,
            'priority' => 'normal'
        ]);
    }
    
    // Trigger 2: NGO accepts donation
    public function onDonationAccepted($donation_id, $ngo_id, $donor_id) {
        // Get NGO name
        $ngo_query = mysqli_query($this->conn, "SELECT name FROM ngo WHERE ngo_id = $ngo_id");
        $ngo = mysqli_fetch_assoc($ngo_query);
        $ngo_name = $ngo['name'];
        
        // Get donation details
        $donation_query = mysqli_query($this->conn, "SELECT food_details, quantity FROM donation WHERE donation_id = $donation_id");
        $donation = mysqli_fetch_assoc($donation_query);
        
        // Message to donor
        $donor_message = "✅ Your donation has been accepted!\n\n";
        $donor_message .= "NGO: " . $ngo_name . " has accepted your food donation.\n";
        $donor_message .= "Donation ID: #" . $donation_id . "\n";
        $donor_message .= "Food: " . $donation['food_details'] . "\n";
        $donor_message .= "Quantity: " . $donation['quantity'] . " kg\n\n";
        $donor_message .= "A delivery partner will be assigned soon to pick up the food.";
        
        $this->messageHandler->sendMessage([
            'sender_type' => 'ngo',
            'sender_id' => $ngo_id,
            'receiver_type' => 'donor',
            'receiver_id' => $donor_id,
            'donation_id' => $donation_id,
            'message_type' => 'update',
            'subject' => '✅ Donation Accepted!',
            'message' => $donor_message,
            'priority' => 'high'
        ]);
        
        // Message to NGO confirming acceptance
        $ngo_message = "✅ You have successfully accepted donation #$donation_id!\n\n";
        $ngo_message .= "Food: " . $donation['food_details'] . "\n";
        $ngo_message .= "Quantity: " . $donation['quantity'] . " kg\n\n";
        $ngo_message .= "A delivery partner will be assigned shortly to pick up the food from the donor.";
        
        $this->messageHandler->sendMessage([
            'sender_type' => 'system',
            'sender_id' => 0,
            'receiver_type' => 'ngo',
            'receiver_id' => $ngo_id,
            'donation_id' => $donation_id,
            'message_type' => 'notification',
            'subject' => '✅ Donation Accepted Successfully!',
            'message' => $ngo_message,
            'priority' => 'normal'
        ]);
    }
    
    // Trigger 3: Delivery picks up food
    public function onFoodPickedUp($delivery_id, $donation_id) {
        $donation_query = mysqli_query($this->conn, "SELECT donor_id, ngo_id FROM donation WHERE donation_id = $donation_id");
        $donation = mysqli_fetch_assoc($donation_query);
        
        $delivery_query = mysqli_query($this->conn, "SELECT name FROM delivery_personnel WHERE delivery_id = $delivery_id");
        $delivery = mysqli_fetch_assoc($delivery_query);
        
        $donor_message = "🍴 Food Picked Up!\n\n";
        $donor_message .= "Delivery partner " . $delivery['name'] . " has picked up the food.\n";
        $donor_message .= "Donation ID: #" . $donation_id . "\n\n";
        $donor_message .= "Thank you for your generous donation!";
        
        $this->messageHandler->sendMessage([
            'sender_type' => 'delivery',
            'sender_id' => $delivery_id,
            'receiver_type' => 'donor',
            'receiver_id' => $donation['donor_id'],
            'donation_id' => $donation_id,
            'message_type' => 'update',
            'subject' => '🍴 Food Picked Up!',
            'message' => $donor_message,
            'priority' => 'normal'
        ]);
        
        $ngo_message = "🍴 Food En Route!\n\n";
        $ngo_message .= "Food has been picked up and is on its way to your location.\n";
        $ngo_message .= "Delivery Partner: " . $delivery['name'] . "\n";
        $ngo_message .= "Donation ID: #" . $donation_id;
        
        $this->messageHandler->sendMessage([
            'sender_type' => 'delivery',
            'sender_id' => $delivery_id,
            'receiver_type' => 'ngo',
            'receiver_id' => $donation['ngo_id'],
            'donation_id' => $donation_id,
            'message_type' => 'update',
            'subject' => '🍴 Food En Route!',
            'message' => $ngo_message,
            'priority' => 'normal'
        ]);
    }
    
    // Trigger 4: Delivery completed
    public function onDeliveryCompleted($delivery_id, $donation_id, $delivery_fee) {
        $donation_query = mysqli_query($this->conn, "SELECT donor_id, ngo_id FROM donation WHERE donation_id = $donation_id");
        $donation = mysqli_fetch_assoc($donation_query);
        
        $delivery_query = mysqli_query($this->conn, "SELECT name FROM delivery_personnel WHERE delivery_id = $delivery_id");
        $delivery = mysqli_fetch_assoc($delivery_query);
        
        $ngo_query = mysqli_query($this->conn, "SELECT name FROM ngo WHERE ngo_id = {$donation['ngo_id']}");
        $ngo = mysqli_fetch_assoc($ngo_query);
        
        $donor_query = mysqli_query($this->conn, "SELECT name FROM donor WHERE donor_id = {$donation['donor_id']}");
        $donor = mysqli_fetch_assoc($donor_query);
        
        // Message to donor
        $donor_message = "✅ Delivery Completed!\n\n";
        $donor_message .= "Your food donation has been successfully delivered to " . $ngo['name'] . ".\n";
        $donor_message .= "Donation ID: #" . $donation_id . "\n\n";
        $donor_message .= "Thank you for helping fight hunger! 🙏";
        
        $this->messageHandler->sendMessage([
            'sender_type' => 'system',
            'sender_id' => 0,
            'receiver_type' => 'donor',
            'receiver_id' => $donation['donor_id'],
            'donation_id' => $donation_id,
            'message_type' => 'notification',
            'subject' => '✅ Delivery Completed!',
            'message' => $donor_message,
            'priority' => 'normal'
        ]);
        
        // Message to NGO
        $ngo_message = "✅ Food Received!\n\n";
        $ngo_message .= "You have successfully received food from " . $donor['name'] . ".\n";
        $ngo_message .= "Donation ID: #" . $donation_id . "\n\n";
        $ngo_message .= "Thank you for serving the community! 🙏";
        
        $this->messageHandler->sendMessage([
            'sender_type' => 'system',
            'sender_id' => 0,
            'receiver_type' => 'ngo',
            'receiver_id' => $donation['ngo_id'],
            'donation_id' => $donation_id,
            'message_type' => 'notification',
            'subject' => '✅ Food Received!',
            'message' => $ngo_message,
            'priority' => 'normal'
        ]);
        
        // Message to delivery personnel about earnings
        $delivery_message = "💰 Delivery Complete - Payment Received!\n\n";
        $delivery_message .= "You have successfully completed delivery #" . $delivery_id . "\n";
        $delivery_message .= "Earned: ₹" . number_format($delivery_fee, 2) . "\n";
        $delivery_message .= "Thank you for your service! 🚚";
        
        $this->messageHandler->sendMessage([
            'sender_type' => 'system',
            'sender_id' => 0,
            'receiver_type' => 'delivery',
            'receiver_id' => $delivery_id,
            'donation_id' => $donation_id,
            'message_type' => 'notification',
            'subject' => '💰 Payment Received!',
            'message' => $delivery_message,
            'priority' => 'normal'
        ]);
    }
}
?>
