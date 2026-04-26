<?php
// Check for expired food donations (older than 24 hours)
include "db.php";

$expiry_time = date('Y-m-d H:i:s', strtotime('-24 hours'));

$sql = "UPDATE donation SET status = 'expired' 
        WHERE status = 'pending' AND donation_date < '$expiry_time'";
        
if(mysqli_query($conn, $sql)) {
    $affected = mysqli_affected_rows($conn);
    echo "[" . date('Y-m-d H:i:s') . "] Expired $affected donations\n";
    
    // Notify donors about expired donations
    if($affected > 0) {
        $donations_query = mysqli_query($conn, "SELECT d.*, don.name, don.email 
            FROM donation d 
            JOIN donor don ON d.donor_id = don.donor_id 
            WHERE d.status = 'expired' AND d.donation_date < '$expiry_time'");
        
        while($donation = mysqli_fetch_assoc($donations_query)) {
            // Send notification to donor
            $message = "Your food donation from " . date('d M Y', strtotime($donation['donation_date'])) . 
                       " has expired as no NGO accepted it within 24 hours.";
            // Add to message queue
        }
    }
}
?>
