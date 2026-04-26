<?php
// Send daily summary to all users
include "db.php";
include "message_handler.php";

$messageHandler = new MessageHandler($conn);

// Get today's statistics
$today = date('Y-m-d');
$stats_query = mysqli_query($conn, "SELECT 
    COUNT(CASE WHEN user_type = 'donor' THEN 1 END) as new_donors,
    COUNT(CASE WHEN user_type = 'ngo' THEN 1 END) as new_ngos,
    (SELECT COUNT(*) FROM donation WHERE DATE(donation_date) = '$today') as total_donations,
    (SELECT COALESCE(SUM(quantity), 0) FROM donation WHERE DATE(donation_date) = '$today') as total_food,
    (SELECT COUNT(*) FROM delivery WHERE DATE(delivery_time) = '$today' AND status = 'delivered') as deliveries_completed
FROM users WHERE DATE(created_at) = '$today'");

$stats = mysqli_fetch_assoc($stats_query);

$summary = "📊 Daily Summary - " . date('d M Y') . "\n\n";
$summary .= "📦 New Donations: " . $stats['total_donations'] . "\n";
$summary .= "🍽️ Total Food Shared: " . $stats['total_food'] . " kg\n";
$summary .= "🚚 Deliveries Completed: " . $stats['deliveries_completed'] . "\n";
$summary .= "👥 New Donors: " . $stats['new_donors'] . "\n";
$summary .= "🏢 New NGOs: " . $stats['new_ngos'] . "\n\n";
$summary .= "Thank you for making a difference! 🙏";

// Send to admin
$messageHandler->sendMessage([
    'sender_type' => 'system',
    'sender_id' => 0,
    'receiver_type' => 'ngo',
    'receiver_id' => 1, // Admin NGO ID
    'donation_id' => null,
    'message_type' => 'notification',
    'subject' => '📊 Daily Summary Report',
    'message' => $summary,
    'priority' => 'normal'
]);

echo "[" . date('Y-m-d H:i:s') . "] Daily summary sent\n";
?>
