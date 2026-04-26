<?php
// Generate weekly analytics report
include "db.php";

$week_start = date('Y-m-d', strtotime('-7 days'));
$week_end = date('Y-m-d');

$stats_query = mysqli_query($conn, "SELECT 
    COUNT(*) as total_donations,
    SUM(quantity) as total_food,
    COUNT(DISTINCT donor_id) as unique_donors,
    COUNT(DISTINCT ngo_id) as active_ngos,
    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_deliveries
FROM donation 
WHERE donation_date BETWEEN '$week_start' AND '$week_end'");

$stats = mysqli_fetch_assoc($stats_query);

$report = "📈 Weekly Report ($week_start to $week_end)\n\n";
$report .= "📊 Donations: " . $stats['total_donations'] . "\n";
$report .= "🍽️ Food Saved: " . $stats['total_food'] . " kg\n";
$report .= "👥 Active Donors: " . $stats['unique_donors'] . "\n";
$report .= "🏢 Active NGOs: " . $stats['active_ngos'] . "\n";
$report .= "✅ Deliveries: " . $stats['completed_deliveries'] . "\n\n";
$report .= "Together we're making a difference! 🌟";

// Save to file
file_put_contents("/var/www/html/seva/reports/weekly_report_" . date('Ymd') . ".txt", $report);

echo "[" . date('Y-m-d H:i:s') . "] Weekly report generated\n";
?>
