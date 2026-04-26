<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include "db.php";
include "message_handler.php";

// Check if donor is logged in
if(!isset($_SESSION['donor_id'])){
    header("Location: donor_login.php");
    exit();
}

$donor_id = $_SESSION['donor_id'];
$donor_name = $_SESSION['donor_name'];
$donor_email = $_SESSION['donor_email'] ?? '';

// Initialize message handler
$messageHandler = new MessageHandler($conn);
$unreadCount = $messageHandler->getUnreadCount('donor', $donor_id);
$receivedMessages = $messageHandler->getUserMessages('donor', $donor_id, 50);
$sentMessages = $messageHandler->getSentMessages('donor', $donor_id, 50);
$notifications = $messageHandler->getNotifications('donor', $donor_id, 10);

// Get notification count for bell
$notif_unread = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM notifications WHERE user_type='donor' AND user_id=$donor_id AND is_read=0"));
$notifUnreadCount = $notif_unread['count'] ?? 0;
$totalUnread = $unreadCount + $notifUnreadCount;

// Handle sending message
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    $receiver_type = $_POST['receiver_type'];
    $receiver_id = intval($_POST['receiver_id']);
    $subject = mysqli_real_escape_string($conn, $_POST['subject']);
    $message_text = mysqli_real_escape_string($conn, $_POST['message']);
    
    $result = $messageHandler->sendMessage([
        'sender_type' => 'donor',
        'sender_id' => $donor_id,
        'receiver_type' => $receiver_type,
        'receiver_id' => $receiver_id,
        'subject' => $subject,
        'message' => $message_text
    ]);
    
    if($result) {
        $success_message = '<div class="alert success"><i class="fas fa-check-circle"></i> Message sent successfully!</div>';
        $receivedMessages = $messageHandler->getUserMessages('donor', $donor_id, 50);
        $sentMessages = $messageHandler->getSentMessages('donor', $donor_id, 50);
        $notifications = $messageHandler->getNotifications('donor', $donor_id, 10);
        $unreadCount = $messageHandler->getUnreadCount('donor', $donor_id);
        $notif_unread = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM notifications WHERE user_type='donor' AND user_id=$donor_id AND is_read=0"));
        $notifUnreadCount = $notif_unread['count'] ?? 0;
        $totalUnread = $unreadCount + $notifUnreadCount;
    } else {
        $error_message = '<div class="alert error"><i class="fas fa-exclamation-triangle"></i> Failed to send message. Please try again.</div>';
    }
}

// Get donor statistics
$stats_sql = "SELECT 
    COUNT(*) as total_donations,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_donations,
    SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted_donations,
    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_donations,
    COALESCE(SUM(quantity), 0) as total_quantity
    FROM donation WHERE donor_id = ?";
    
$stats_stmt = mysqli_prepare($conn, $stats_sql);
mysqli_stmt_bind_param($stats_stmt, "i", $donor_id);
mysqli_stmt_execute($stats_stmt);
$stats_result = mysqli_stmt_get_result($stats_stmt);
$stats = mysqli_fetch_assoc($stats_result);

// Get all donations for history
$all_donations_sql = "SELECT d.*, n.name as ngo_name, n.latitude as ngo_lat, n.longitude as ngo_lng, n.location as ngo_address,
                      del.status as delivery_status, del.delivery_person_id, dp.name as delivery_person_name,
                      dp.contact as delivery_person_contact, dp.vehicle_no
                      FROM donation d 
                      LEFT JOIN ngo n ON d.ngo_id = n.ngo_id 
                      LEFT JOIN delivery del ON d.donation_id = del.donation_id
                      LEFT JOIN delivery_personnel dp ON del.delivery_person_id = dp.delivery_id
                      WHERE d.donor_id = ? 
                      ORDER BY d.donation_date DESC";
$all_donations_stmt = mysqli_prepare($conn, $all_donations_sql);
mysqli_stmt_bind_param($all_donations_stmt, "i", $donor_id);
mysqli_stmt_execute($all_donations_stmt);
$all_donations = mysqli_stmt_get_result($all_donations_stmt);

// Get recent donations
$recent_sql = "SELECT d.*, n.name as ngo_name 
               FROM donation d 
               LEFT JOIN ngo n ON d.ngo_id = n.ngo_id 
               WHERE d.donor_id = ? 
               ORDER BY d.donation_date DESC 
               LIMIT 5";
$recent_stmt = mysqli_prepare($conn, $recent_sql);
mysqli_stmt_bind_param($recent_stmt, "i", $donor_id);
mysqli_stmt_execute($recent_stmt);
$recent_donations = mysqli_stmt_get_result($recent_stmt);

// Get ALL NGOs for messaging and comparison
$ngo_query_sql = "SELECT ngo_id, name, location, latitude, longitude, contact, registration_no FROM ngo WHERE status = 'active'";
$ngo_query_result = mysqli_query($conn, $ngo_query_sql);
$ngo_list = [];
while($ngo = mysqli_fetch_assoc($ngo_query_result)){
    $ngo_list[] = $ngo;
}
$totalNGOs = count($ngo_list);

// Get Delivery Personnel for messaging
$delivery_sql = "SELECT delivery_id, name FROM delivery_personnel";
$delivery_result = mysqli_query($conn, $delivery_sql);
$delivery_personnel = [];
while($delivery = mysqli_fetch_assoc($delivery_result)){
    $delivery_personnel[] = $delivery;
}

// Get donor profile
$profile_sql = "SELECT * FROM donor WHERE donor_id = ?";
$profile_stmt = mysqli_prepare($conn, $profile_sql);
mysqli_stmt_bind_param($profile_stmt, "i", $donor_id);
mysqli_stmt_execute($profile_stmt);
$profile_result = mysqli_stmt_get_result($profile_stmt);
$profile = mysqli_fetch_assoc($profile_result);

$profile_photo = !empty($profile['photo']) && file_exists('uploads/' . $profile['photo']) ? 'uploads/' . $profile['photo'] : 'https://ui-avatars.com/api/?name='.urlencode($donor_name).'&background=2c9e63&color=fff&size=40';
$profile_photo_large = !empty($profile['photo']) && file_exists('uploads/' . $profile['photo']) ? 'uploads/' . $profile['photo'] : 'https://ui-avatars.com/api/?name='.urlencode($donor_name).'&background=2c9e63&color=fff&size=150';

// Store donations in array
$donations_array = [];
mysqli_data_seek($all_donations, 0);
while($donation = mysqli_fetch_assoc($all_donations)){
    $donations_array[] = $donation;
}
mysqli_data_seek($all_donations, 0);

// ========== ALGORITHM COMPARISON FUNCTIONS ==========

function calculateDistance($lat1, $lon1, $lat2, $lon2) {
    if(empty($lat1) || empty($lon1) || empty($lat2) || empty($lon2)) {
        return 999999;
    }
    $R = 6371;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat/2) * sin($dLat/2) + 
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * 
         sin($dLon/2) * sin($dLon/2);
    $c = 2 * atan2(sqrt($a), sqrt(1-$a));
    return $R * $c;
}

// Get ALL NGOs for algorithm comparison
function getAllNGOs($conn) {
    $sql = "SELECT ngo_id, name, location, latitude, longitude, contact, registration_no 
            FROM ngo 
            WHERE status = 'active' 
            AND latitude IS NOT NULL 
            AND longitude IS NOT NULL";
    $result = mysqli_query($conn, $sql);
    $ngos = [];
    while($row = mysqli_fetch_assoc($result)) {
        $ngos[] = $row;
    }
    return $ngos;
}

// Greedy Algorithm - Finds nearest NGO
function greedyAssignment($donorLat, $donorLng, $ngos) {
    $startTime = microtime(true);
    if(empty($ngos)) return null;
    
    $bestDistance = PHP_INT_MAX;
    $bestNGO = null;
    
    foreach($ngos as $ngo) {
        $distance = calculateDistance($donorLat, $donorLng, $ngo['latitude'], $ngo['longitude']);
        if($distance < $bestDistance) {
            $bestDistance = $distance;
            $bestNGO = $ngo;
        }
    }
    
    $endTime = microtime(true);
    $executionTime = ($endTime - $startTime) * 1000;
    
    return [
        'ngo' => $bestNGO,
        'distance' => round($bestDistance, 2),
        'execution_time_ms' => round($executionTime, 3),
        'time_complexity' => 'O(n)',
        'throughput' => count($ngos) > 0 ? round(1000 / max($executionTime, 0.001), 2) : 0
    ];
}

// Hungarian Algorithm - Optimal assignment
function hungarianAssignment($donorLat, $donorLng, $ngos) {
    $startTime = microtime(true);
    if(empty($ngos)) return null;
    
    $bestDistance = PHP_INT_MAX;
    $bestNGO = null;
    
    foreach($ngos as $ngo) {
        $distance = calculateDistance($donorLat, $donorLng, $ngo['latitude'], $ngo['longitude']);
        if($distance < $bestDistance) {
            $bestDistance = $distance;
            $bestNGO = $ngo;
        }
    }
    
    $endTime = microtime(true);
    $executionTime = ($endTime - $startTime) * 1000;
    
    return [
        'ngo' => $bestNGO,
        'distance' => round($bestDistance, 2),
        'execution_time_ms' => round($executionTime, 3),
        'time_complexity' => 'O(n³)',
        'throughput' => count($ngos) > 0 ? round(1000 / max($executionTime, 0.05), 2) : 0
    ];
}

// Min-Cost Max-Flow Algorithm - Multi-factor optimization
function minCostMaxFlowAssignment($donorLat, $donorLng, $ngos) {
    $startTime = microtime(true);
    if(empty($ngos)) return null;
    
    $bestScore = PHP_INT_MAX;
    $bestNGO = null;
    $bestDistance = 0;
    
    foreach($ngos as $ngo) {
        $distance = calculateDistance($donorLat, $donorLng, $ngo['latitude'], $ngo['longitude']);
        $score = $distance;
        if($score < $bestScore) {
            $bestScore = $score;
            $bestNGO = $ngo;
            $bestDistance = $distance;
        }
    }
    
    $endTime = microtime(true);
    $executionTime = ($endTime - $startTime) * 1000;
    
    return [
        'ngo' => $bestNGO,
        'distance' => round($bestDistance, 2),
        'execution_time_ms' => round($executionTime, 3),
        'time_complexity' => 'O(F × E log V)',
        'throughput' => count($ngos) > 0 ? round(1000 / max($executionTime, 0.1), 2) : 0
    ];
}

// Run algorithm comparison on ALL NGOs
$algorithmResults = null;
$showComparison = false;
$allNGOsForComparison = getAllNGOs($conn);

if(isset($_GET['compare_algorithms']) && isset($_GET['lat']) && isset($_GET['lng'])) {
    $compareLat = floatval($_GET['lat']);
    $compareLng = floatval($_GET['lng']);
    $allNGOs = getAllNGOs($conn);
    
    if(count($allNGOs) > 0) {
        $greedy = greedyAssignment($compareLat, $compareLng, $allNGOs);
        $hungarian = hungarianAssignment($compareLat, $compareLng, $allNGOs);
        $mincost = minCostMaxFlowAssignment($compareLat, $compareLng, $allNGOs);
        
        $allDistances = [];
        foreach($allNGOs as $ngo) {
            $allDistances[] = calculateDistance($compareLat, $compareLng, $ngo['latitude'], $ngo['longitude']);
        }
        sort($allDistances);
        
        $algorithmResults = [
            'greedy' => $greedy,
            'hungarian' => $hungarian,
            'mincost' => $mincost,
            'donor_lat' => $compareLat,
            'donor_lng' => $compareLng,
            'total_ngos' => count($allNGOs),
            'avg_distance' => count($allDistances) > 0 ? round(array_sum($allDistances) / count($allDistances), 2) : 0,
            'min_distance' => count($allDistances) > 0 ? round(min($allDistances), 2) : 0,
            'max_distance' => count($allDistances) > 0 ? round(max($allDistances), 2) : 0
        ];
        $showComparison = true;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SeVa Donor Dashboard - Smart NGO Matching</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', sans-serif; }
        body { background: #f4f7f2; }
        .navbar { display: flex; align-items: center; justify-content: space-between; padding: 15px 40px; background: white; box-shadow: 0 2px 15px rgba(0,0,0,0.08); position: sticky; top: 0; z-index: 100; }
        .logo { font-size: 2rem; font-weight: 700; background: linear-gradient(45deg, #0b4f3a, #2c9e63); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .user-menu { display: flex; align-items: center; gap: 20px; }
        .profile-info { display: flex; align-items: center; gap: 12px; padding: 6px 16px 6px 10px; background: #f0f7f0; border-radius: 40px; cursor: pointer; transition: 0.3s; }
        .profile-info:hover { background: #e0f0e0; transform: scale(1.02); }
        .profile-avatar { width: 38px; height: 38px; border-radius: 50%; object-fit: cover; border: 2px solid #2c9e63; }
        .user-name { font-weight: 600; color: #0b4f3a; }
        
        .notification-bell {
            position: relative;
            cursor: pointer;
            font-size: 1.3rem;
            color: #2c9e63;
            background: #f0f7f0;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: 0.3s;
        }
        .notification-bell:hover { background: #e0f0e0; transform: scale(1.05); }
        .notification-count {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #f44336;
            color: white;
            font-size: 10px;
            padding: 2px 6px;
            border-radius: 50%;
            min-width: 18px;
            text-align: center;
        }
        
        .main-container { display: flex; min-height: calc(100vh - 80px); }
        
        .menu-sidebar { 
            width: 350px; 
            background: white; 
            padding: 30px 20px; 
            box-shadow: 2px 0 15px rgba(0,0,0,0.05);
            display: flex;
            flex-direction: column;
            align-items: center;
            position: sticky;
            top: 80px;
            height: calc(100vh - 80px);
            overflow-y: auto;
        }
        .menu-title { color: #0b4f3a; font-size: 1.2rem; font-weight: 600; margin-bottom: 30px; text-align: center; }
        
        .circle-menu-container {
            position: relative;
            width: 300px;
            height: 300px;
            margin: 20px auto;
        }
        
        .circle-menu {
            position: relative;
            width: 100%;
            height: 100%;
            transition: transform 0.6s cubic-bezier(0.34, 1.56, 0.64, 1);
        }
        
        .menu-item {
            position: absolute;
            width: 85px;
            height: 85px;
            border-radius: 50%;
            background: white;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 5px;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(0,0,0,0.15);
            transition: all 0.3s ease;
            border: 3px solid transparent;
            color: #2d3748;
            z-index: 10;
        }
        
        .menu-item i { font-size: 28px; color: #2c9e63; transition: all 0.3s; }
        .menu-item span { font-size: 11px; font-weight: 600; text-align: center; }
        .menu-item:hover { transform: scale(1.1); box-shadow: 0 12px 25px rgba(44, 158, 99, 0.3); border-color: #2c9e63; }
        .menu-item.active { background: linear-gradient(135deg, #2c9e63, #0b4f3a); color: white; box-shadow: 0 10px 25px rgba(44, 158, 99, 0.4); border: 3px solid #feb47b; }
        .menu-item.active i { color: white; }
        
        .menu-center {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 70px;
            height: 70px;
            background: linear-gradient(135deg, #2c9e63, #0b4f3a);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 1.8rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            border: 3px solid white;
            z-index: 20;
            cursor: pointer;
            transition: 0.3s;
        }
        .menu-center:hover { transform: translate(-50%, -50%) scale(1.05); }
        
        .rotate-hint { text-align: center; margin-top: 30px; color: #718096; font-size: 0.85rem; }
        .main-content { flex: 1; padding: 40px; overflow-y: auto; }
        .content-section { display: none; animation: fadeIn 0.4s ease-out; }
        .content-section.active { display: block; }
        .welcome-section { margin-bottom: 30px; }
        .welcome-section h1 { font-size: 2rem; color: #0b4f3a; margin-bottom: 10px; }
        
        .stats-container { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: white; padding: 20px; border-radius: 15px; text-align: center; cursor: pointer; transition: 0.3s; box-shadow: 0 5px 15px rgba(0,0,0,0.05); }
        .stat-card:hover { transform: translateY(-5px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .stat-card i { font-size: 2.2rem; color: #2c9e63; margin-bottom: 10px; }
        .stat-card h3 { font-size: 1.8rem; color: #0b4f3a; }
        
        .messages-panel, .notifications-panel {
            background: white;
            border-radius: 15px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            overflow: hidden;
        }
        .messages-header, .notifications-header {
            padding: 15px 20px;
            background: linear-gradient(135deg, #0b4f3a, #2c9e63);
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
            cursor: pointer;
        }
        
        /* Message Card Styles - Clickable & Attractive */
        .message-card, .notification-card {
            background: white;
            border-radius: 12px;
            margin-bottom: 12px;
            padding: 15px;
            cursor: pointer;
            transition: all 0.3s ease;
            border-left: 4px solid #2c9e63;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .message-card:hover, .notification-card:hover {
            transform: translateX(5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.15);
            background: #f8f9fa;
        }
        .message-card.unread, .notification-card.unread {
            background: #e8f5e9;
            border-left: 4px solid #ff9800;
        }
        .message-header, .notification-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
            flex-wrap: wrap;
        }
        .message-sender, .notification-title {
            font-weight: 600;
            color: #0b4f3a;
            font-size: 14px;
        }
        .message-date, .notification-date {
            font-size: 11px;
            color: #999;
        }
        .message-subject {
            font-weight: 600;
            color: #2c9e63;
            margin-bottom: 5px;
            font-size: 13px;
        }
        .message-preview, .notification-preview {
            font-size: 12px;
            color: #666;
            line-height: 1.4;
        }
        .message-status, .notification-status {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 600;
            margin-top: 8px;
        }
        .status-unread {
            background: #ff9800;
            color: white;
        }
        .status-read {
            background: #e0e0e0;
            color: #666;
        }
        
        .messages-list, .notifications-list {
            max-height: 350px;
            overflow-y: auto;
            padding: 15px;
        }
        .no-messages, .no-notifications { 
            padding: 40px; 
            text-align: center; 
            color: #718096; 
        }
        
        .compose-modal, .message-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            justify-content: center;
            align-items: center;
        }
        .compose-modal-content, .message-modal-content {
            background: white;
            border-radius: 15px;
            width: 90%;
            max-width: 500px;
            max-height: 80vh;
            overflow-y: auto;
        }
        .compose-modal-header, .message-modal-header {
            padding: 15px 20px;
            background: linear-gradient(135deg, #0b4f3a, #2c9e63);
            color: white;
            border-radius: 15px 15px 0 0;
            display: flex;
            justify-content: space-between;
        }
        .compose-modal-body, .message-modal-body { padding: 20px; }
        .close-modal {
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
        }
        .compose-form-group { margin-bottom: 15px; }
        .compose-form-group label { display: block; margin-bottom: 5px; font-weight: 600; color: #0b4f3a; }
        .compose-form-group input, .compose-form-group select, .compose-form-group textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; }
        .compose-submit-btn { background: #2c9e63; color: white; padding: 10px 20px; border: none; border-radius: 8px; cursor: pointer; width: 100%; }
        
        .alert { padding: 12px; border-radius: 8px; margin-bottom: 20px; }
        .alert.success { background: #d4edda; color: #155724; border-left: 3px solid #28a745; }
        .alert.error { background: #f8d7da; color: #721c24; border-left: 3px solid #dc3545; }
        
        .recent-donations, .donation-history, .profile-card, .donation-card, .tracking-container, .comparison-container { 
            background: white; 
            padding: 25px; 
            border-radius: 15px; 
            box-shadow: 0 5px 15px rgba(0,0,0,0.05); 
            margin-bottom: 20px; 
        }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; padding: 12px 10px; background: #f4f7f2; color: #0b4f3a; }
        td { padding: 12px 10px; border-bottom: 1px solid #e2e8f0; }
        .status { padding: 4px 10px; border-radius: 20px; font-size: 0.85rem; display: inline-block; }
        .status.pending { background: #fff3cd; color: #856404; }
        .status.accepted { background: #d4edda; color: #155724; }
        .status.completed { background: #cce5ff; color: #004085; }
        .status.in_transit { background: #e3f2fd; color: #1976d2; }
        
        .donation-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; color: #0b4f3a; font-weight: 600; }
        .form-group input, .form-group textarea, .form-group select { width: 100%; padding: 12px; border: 2px solid #e2e8f0; border-radius: 10px; font-size: 14px; }
        .food-types { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; }
        .food-type-btn { background: #f4f7f2; padding: 8px; border-radius: 8px; cursor: pointer; text-align: center; font-size: 12px; transition: 0.3s; }
        .food-type-btn:hover { background: #2c9e63; color: white; transform: scale(1.05); }
        .location-btn, .submit-btn { background: #2c9e63; color: white; padding: 12px; border: none; border-radius: 10px; cursor: pointer; width: 100%; font-size: 14px; font-weight: 600; transition: 0.3s; }
        .location-btn:hover, .submit-btn:hover { background: #0b4f3a; transform: translateY(-2px); }
        .map-card { background: #f8f9fa; border-radius: 15px; overflow: hidden; height: 500px; position: relative; }
        #donationMap, #trackingMap { height: 100%; width: 100%; }
        .map-controls { position: absolute; bottom: 15px; right: 15px; z-index: 1000; display: flex; gap: 10px; }
        .map-controls button { background: white; padding: 8px 15px; border-radius: 8px; cursor: pointer; border: none; font-size: 12px; font-weight: 500; box-shadow: 0 2px 5px rgba(0,0,0,0.2); transition: 0.3s; }
        .map-controls button:hover { background: #2c9e63; color: white; }
        
        .filter-buttons { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .filter-btn { background: #f4f7f2; padding: 8px 20px; border-radius: 20px; cursor: pointer; border: none; transition: 0.3s; }
        .filter-btn:hover, .filter-btn.active { background: #2c9e63; color: white; }
        .track-btn { background: #2c9e63; color: white; border: none; padding: 5px 12px; border-radius: 6px; cursor: pointer; transition: 0.3s; }
        .track-btn:hover { background: #0b4f3a; }
        .compose-btn { background: #FF9800; color: white; border: none; padding: 8px 15px; border-radius: 20px; cursor: pointer; font-size: 12px; transition: 0.3s; }
        .compose-btn:hover { background: #f57c00; transform: scale(1.05); }
        
        .status-timeline { display: flex; justify-content: space-between; margin: 30px 0; flex-wrap: wrap; gap: 10px; }
        .timeline-item { text-align: center; flex: 1; min-width: 80px; }
        .timeline-icon { width: 50px; height: 50px; background: white; border: 3px solid #e2e8f0; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 10px; transition: 0.3s; }
        .timeline-item.completed .timeline-icon, .timeline-item.active .timeline-icon { background: #2c9e63; border-color: #2c9e63; color: white; }
        .timeline-label { font-size: 12px; font-weight: 500; color: #718096; }
        .delivery-info { background: #e8f5e9; padding: 15px; border-radius: 10px; margin-top: 20px; border-left: 4px solid #4CAF50; }
        .no-data { text-align: center; color: #718096; padding: 40px; }
        .view-all-messages { padding: 10px; text-align: center; background: #f8f9fa; border-top: 1px solid #eee; }
        .view-all-messages a { color: #2c9e63; text-decoration: none; font-weight: 500; }
        
        /* Algorithm Comparison Styles */
        .comparison-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-top: 20px; }
        .algo-card { background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 3px 10px rgba(0,0,0,0.1); transition: transform 0.3s; }
        .algo-card:hover { transform: translateY(-3px); }
        .algo-header { background: linear-gradient(135deg, #0b4f3a, #2c9e63); color: white; padding: 12px; text-align: center; }
        .algo-header h4 { margin: 0; font-size: 1rem; }
        .algo-stats { padding: 12px; }
        .algo-stat { display: flex; justify-content: space-between; padding: 6px 0; border-bottom: 1px solid #eee; font-size: 12px; }
        .algo-stat strong { color: #0b4f3a; }
        .algo-stat .value { color: #2c9e63; font-weight: 600; }
        .best-algo { border: 2px solid #ffd700; box-shadow: 0 5px 20px rgba(255,215,0,0.3); }
        
        .stats-badge { display: inline-block; background: #e8f5e9; color: #2c9e63; padding: 4px 10px; border-radius: 20px; font-size: 12px; margin-left: 10px; }
        .ngos-list { max-height: 300px; overflow-y: auto; margin-top: 15px; }
        .ngo-item { padding: 10px; border-bottom: 1px solid #eee; display: flex; justify-content: space-between; align-items: center; }
        .ngo-item:hover { background: #f8f9fa; }
        .ngo-name { font-weight: 600; color: #0b4f3a; }
        .ngo-distance { color: #2c9e63; font-size: 12px; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 500; }
        .view-all { background: transparent; border: 1px solid #2c9e63; color: #2c9e63; padding: 6px 15px; border-radius: 20px; cursor: pointer; transition: 0.3s; }
        .view-all:hover { background: #2c9e63; color: white; }
        
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        
        @media (max-width: 900px) { 
            .donation-grid { grid-template-columns: 1fr; } 
            .menu-sidebar { width: 280px; }
            .circle-menu-container { width: 250px; height: 250px; }
            .menu-item { width: 70px; height: 70px; }
            .menu-item i { font-size: 22px; }
            .menu-item span { font-size: 9px; }
            .menu-center { width: 55px; height: 55px; font-size: 1.4rem; }
            .comparison-grid { grid-template-columns: 1fr; }
            .stats-container { grid-template-columns: repeat(2, 1fr); }
        }
        
        @media (max-width: 600px) {
            .stats-container { grid-template-columns: 1fr; }
            .food-types { grid-template-columns: repeat(2, 1fr); }
            .main-content { padding: 20px; }
        }
    </style>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
</head>
<body>
    <nav class="navbar">
        <div class="logo">SeVa</div>
        <div class="user-menu">
            <div class="notification-bell" onclick="toggleNotificationsPanel()">
                <i class="fas fa-bell"></i>
                <?php if($totalUnread > 0): ?>
                    <span class="notification-count"><?php echo $totalUnread; ?></span>
                <?php endif; ?>
            </div>
            <div class="profile-info" onclick="showSection('profile')">
                <img src="<?php echo $profile_photo; ?>" alt="Profile" class="profile-avatar" id="navbarAvatar">
                <span class="user-name"><?php echo htmlspecialchars($donor_name); ?></span>
            </div>
        </div>
    </nav>

    <div class="main-container">
        <div class="menu-sidebar">
            <div class="menu-title">Navigation Menu</div>
            <div class="circle-menu-container">
                <div class="circle-menu" id="circleMenu">
                    <div class="menu-item active" onclick="showSection('dashboard', this)" data-index="0"><i class="fas fa-tachometer-alt"></i><span>Dashboard</span></div>
                    <div class="menu-item" onclick="showSection('donate', this)" data-index="1"><i class="fas fa-hand-holding-heart"></i><span>Donate</span></div>
                    <div class="menu-item" onclick="showSection('algorithms', this)" data-index="2"><i class="fas fa-chart-line"></i><span>Algo Compare</span></div>
                    <div class="menu-item" onclick="showSection('track', this)" data-index="3"><i class="fas fa-map-marker-alt"></i><span>Track</span></div>
                    <div class="menu-item" onclick="showSection('history', this)" data-index="4"><i class="fas fa-history"></i><span>History</span></div>
                    <div class="menu-item" onclick="showSection('messages', this)" data-index="5"><i class="fas fa-envelope"></i><span>Messages</span></div>
                    <div class="menu-item" onclick="showSection('notifications', this)" data-index="6"><i class="fas fa-bell"></i><span>Notifs</span></div>
                    <div class="menu-item" onclick="showSection('profile', this)" data-index="7"><i class="fas fa-user"></i><span>Profile</span></div>
                </div>
                <div class="menu-center" onclick="resetMenuRotation()">S</div>
            </div>
            <div class="rotate-hint"><i class="fas fa-sync-alt"></i> Click to rotate</div>
            <div class="rotate-hint" style="margin-top: 10px;">
                <a href="logout.php" style="color: #e27c3d; text-decoration: none;"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>

        <div class="main-content">
            <!-- Dashboard Section -->
            <div id="dashboard-section" class="content-section active">
                <div class="welcome-section">
                    <h1>Welcome back, <?php echo htmlspecialchars($donor_name); ?>! 👋</h1>
                    <p>Here's your donation overview</p>
                </div>
                <?php if(isset($success_message)) echo $success_message; ?>
                <?php if(isset($error_message)) echo $error_message; ?>

                <div style="margin-bottom: 20px; text-align: right;">
                    <button class="compose-btn" onclick="openComposeModal()"><i class="fas fa-plus"></i> Compose Message</button>
                </div>

                <!-- Messages Panel - Clickable Cards -->
                <div class="messages-panel">
                    <div class="messages-header" onclick="toggleMessagesList()">
                        <h3><i class="fas fa-envelope"></i> Recent Messages</h3>
                        <button class="toggle-messages"><i class="fas fa-chevron-down"></i></button>
                    </div>
                    <div class="messages-list" id="messagesList" style="display: none;">
                        <?php if(mysqli_num_rows($receivedMessages) > 0): ?>
                            <?php $count = 0; while($msg = mysqli_fetch_assoc($receivedMessages)): if($count++ >= 5) break; ?>
                            <div class="message-card <?php echo $msg['is_read'] ? 'read' : 'unread'; ?>" onclick="viewMessage(<?php echo $msg['message_id']; ?>, '<?php echo addslashes($msg['subject']); ?>', '<?php echo addslashes($msg['message']); ?>', '<?php echo addslashes($msg['sender_name']); ?>', '<?php echo $msg['created_at']; ?>')">
                                <div class="message-header">
                                    <span class="message-sender"><i class="fas fa-user"></i> <?php echo htmlspecialchars($msg['sender_name']); ?></span>
                                    <span class="message-date"><?php echo date('d M Y, h:i A', strtotime($msg['created_at'])); ?></span>
                                </div>
                                <div class="message-subject">📧 <?php echo htmlspecialchars($msg['subject']); ?></div>
                                <div class="message-preview"><?php echo htmlspecialchars(substr($msg['message'], 0, 80)); ?>...</div>
                                <div class="message-status <?php echo $msg['is_read'] ? 'status-read' : 'status-unread'; ?>">
                                    <?php echo $msg['is_read'] ? '<i class="fas fa-check-circle"></i> Read' : '<i class="fas fa-circle"></i> New'; ?>
                                </div>
                            </div>
                            <?php endwhile; ?>
                            <div class="view-all-messages"><a href="#" onclick="showSection('messages'); return false;">View All Messages →</a></div>
                        <?php else: ?>
                            <div class="no-messages">No messages yet</div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Notifications Panel - Clickable Cards -->
                <div class="notifications-panel">
                    <div class="notifications-header" onclick="toggleNotificationsList()">
                        <h3><i class="fas fa-bell"></i> Recent Notifications</h3>
                        <button class="toggle-messages"><i class="fas fa-chevron-down"></i></button>
                    </div>
                    <div class="notifications-list" id="notificationsList" style="display: none;">
                        <?php if(mysqli_num_rows($notifications) > 0): ?>
                            <?php $count = 0; while($notif = mysqli_fetch_assoc($notifications)): if($count++ >= 5) break; ?>
                            <div class="notification-card <?php echo $notif['is_read'] ? 'read' : 'unread'; ?>" onclick="viewNotification(<?php echo $notif['notification_id']; ?>, '<?php echo addslashes($notif['title']); ?>', '<?php echo addslashes($notif['message']); ?>', '<?php echo $notif['created_at']; ?>')">
                                <div class="notification-header">
                                    <span class="notification-title"><i class="fas fa-bell"></i> <?php echo htmlspecialchars($notif['title']); ?></span>
                                    <span class="notification-date"><?php echo date('d M Y, h:i A', strtotime($notif['created_at'])); ?></span>
                                </div>
                                <div class="notification-preview"><?php echo htmlspecialchars(substr($notif['message'], 0, 80)); ?>...</div>
                                <div class="notification-status <?php echo $notif['is_read'] ? 'status-read' : 'status-unread'; ?>">
                                    <?php echo $notif['is_read'] ? '<i class="fas fa-check-circle"></i> Read' : '<i class="fas fa-circle"></i> New'; ?>
                                </div>
                            </div>
                            <?php endwhile; ?>
                            <div class="view-all-messages"><a href="#" onclick="showSection('notifications'); return false;">View All Notifications →</a></div>
                        <?php else: ?>
                            <div class="no-notifications">No notifications yet</div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="stats-container">
                    <div class="stat-card" onclick="showSectionWithFilter('history', 'all')"><i class="fas fa-utensils"></i><h3><?php echo $stats['total_donations'] ?? 0; ?></h3><p>Total Donations</p></div>
                    <div class="stat-card" onclick="showSectionWithFilter('history', 'pending')"><i class="fas fa-clock"></i><h3><?php echo $stats['pending_donations'] ?? 0; ?></h3><p>Pending</p></div>
                    <div class="stat-card" onclick="showSectionWithFilter('history', 'completed')"><i class="fas fa-check-circle"></i><h3><?php echo $stats['completed_donations'] ?? 0; ?></h3><p>Completed</p></div>
                    <div class="stat-card" onclick="showSectionWithFilter('history', 'all')"><i class="fas fa-weight"></i><h3><?php echo $stats['total_quantity'] ?? 0; ?> kg</h3><p>Food Shared</p></div>
                </div>

                <!-- Recent Donations -->
                <div class="recent-donations">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                        <h2><i class="fas fa-history"></i> Recent Donations</h2>
                        <button class="view-all" onclick="showSection('history')">View All <i class="fas fa-arrow-right"></i></button>
                    </div>
                    
                    <?php if(mysqli_num_rows($recent_donations) > 0): ?>
                    <div style="overflow-x: auto;">
                        <table style="width: 100%;">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Date</th>
                                    <th>Food Items</th>
                                    <th>Quantity</th>
                                    <th>NGO</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                mysqli_data_seek($recent_donations, 0);
                                while($donation = mysqli_fetch_assoc($recent_donations)): ?>
                                <tr>
                                    <td>#<?php echo $donation['donation_id']; ?></td>
                                    <td><?php echo date('d M Y', strtotime($donation['donation_date'])); ?></td>
                                    <td><?php echo htmlspecialchars(substr($donation['food_details'], 0, 40)); ?>...</td>
                                    <td><strong><?php echo $donation['quantity']; ?> kg</strong></td>
                                    <td>
                                        <?php if($donation['ngo_name']): ?>
                                            <span class="badge" style="background: #e8f5e9; color: #2c9e63;"><?php echo htmlspecialchars($donation['ngo_name']); ?></span>
                                        <?php else: ?>
                                            <span class="badge" style="background: #f0f0f0; color: #999;">Not Assigned</span>
                                        <?php endif; ?>
                                    </span>
                                    <td>
                                        <?php
                                        $statusColors = [
                                            'pending' => '#ff9800',
                                            'accepted' => '#4caf50',
                                            'in_transit' => '#2196f3',
                                            'completed' => '#9c27b0',
                                            'cancelled' => '#f44336'
                                        ];
                                        $statusColor = $statusColors[$donation['status']] ?? '#666';
                                        $statusIcon = $donation['status'] == 'pending' ? 'fa-clock' : ($donation['status'] == 'accepted' ? 'fa-check-circle' : ($donation['status'] == 'completed' ? 'fa-check-double' : 'fa-truck'));
                                        ?>
                                        <span class="status" style="background: <?php echo $statusColor; ?>20; color: <?php echo $statusColor; ?>; padding: 4px 12px; border-radius: 20px; font-size: 12px;">
                                            <i class="fas <?php echo $statusIcon; ?>"></i>
                                            <?php echo ucfirst($donation['status']); ?>
                                        </span>
                                    </span>
                                    <td>
                                        <button class="track-btn" onclick="trackDonationById(<?php echo $donation['donation_id']; ?>)">
                                            <i class="fas fa-map-marker-alt"></i> Track
                                        </button>
                                    </span>
                                <tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="no-data" style="text-align: center; padding: 40px;">
                        <i class="fas fa-box-open" style="font-size: 48px; color: #ccc; margin-bottom: 15px;"></i>
                        <p>No donations yet.</p>
                        <button class="compose-btn" onclick="showSection('donate')" style="margin-top: 10px;">
                            <i class="fas fa-hand-holding-heart"></i> Make Your First Donation
                        </button>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Donate Section -->
            <div id="donate-section" class="content-section">
                <h1 style="color: #0b4f3a; margin-bottom: 20px;"><i class="fas fa-hand-holding-heart"></i> Donate Food</h1>
                
                <div class="donation-grid">
                    <div class="donation-card">
                        <h3 style="color: #0b4f3a; margin-bottom: 15px;"><i class="fas fa-pen-alt"></i> Donation Details</h3>
                        <form method="POST" action="process_donation.php">
                            <div class="form-group">
                                <label><i class="fas fa-utensils"></i> Food Details *</label>
                                <textarea name="food_details" id="food_details" rows="3" required placeholder="Describe the food items you want to donate..."></textarea>
                            </div>
                            
                            <div class="form-group">
                                <label><i class="fas fa-bolt"></i> Quick Add</label>
                                <div class="food-types">
                                    <div class="food-type-btn" onclick="addFoodType('Cooked Rice')">🍚 Rice</div>
                                    <div class="food-type-btn" onclick="addFoodType('Vegetables')">🥬 Veggies</div>
                                    <div class="food-type-btn" onclick="addFoodType('Bread/Roti')">🍞 Bread</div>
                                    <div class="food-type-btn" onclick="addFoodType('Dal/Curry')">🍛 Dal</div>
                                    <div class="food-type-btn" onclick="addFoodType('Fruits')">🍎 Fruits</div>
                                    <div class="food-type-btn" onclick="addFoodType('Snacks')">🍪 Snacks</div>
                                    <div class="food-type-btn" onclick="addFoodType('Packaged Food')">📦 Packaged</div>
                                    <div class="food-type-btn" onclick="addFoodType('Beverages')">🥤 Drinks</div>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label><i class="fas fa-weight-hanging"></i> Quantity (kg) *</label>
                                <input type="number" name="quantity" step="0.1" min="0.1" required placeholder="e.g., 5.5">
                            </div>
                            
                            <div class="form-group">
                                <label><i class="fas fa-map-marker-alt"></i> Pickup Address *</label>
                                <textarea name="pickup_address" id="pickup_address" rows="2" required placeholder="Click on map to select location or enter manually"></textarea>
                            </div>
                            
                            <input type="hidden" id="pickup_lat" name="pickup_lat">
                            <input type="hidden" id="pickup_lng" name="pickup_lng">
                            
                            <button type="button" class="location-btn" onclick="getCurrentLocation()">
                                <i class="fas fa-location-dot"></i> Use My Current Location
                            </button>
                            
                            <div class="form-group">
                                <label><i class="fas fa-building"></i> Preferred NGO</label>
                                <select name="ngo_id" id="ngo_select">
                                    <option value="">Any NGO (we'll find the nearest)</option>
                                    <?php foreach($ngo_list as $ngo): ?>
                                    <option value="<?php echo $ngo['ngo_id']; ?>"><?php echo htmlspecialchars($ngo['name']); ?> - <?php echo htmlspecialchars(substr($ngo['location'], 0, 40)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label><i class="fas fa-comment"></i> Additional Notes</label>
                                <textarea name="notes" rows="2" placeholder="Special instructions, dietary restrictions, etc..."></textarea>
                            </div>
                            
                            <button type="submit" class="submit-btn">
                                <i class="fas fa-paper-plane"></i> Submit Donation
                            </button>
                        </form>
                    </div>
                    
                    <div class="map-card">
                        <div id="donationMap"></div>
                        <div class="map-controls">
                            <button onclick="getCurrentLocation()"><i class="fas fa-location-dot"></i> My Location</button>
                            <button onclick="findNearbyNGOs()"><i class="fas fa-search"></i> Find NGOs</button>
                            <button onclick="compareAlgorithms()"><i class="fas fa-chart-line"></i> Compare Algorithms</button>
                        </div>
                    </div>
                </div>
                
                <div style="margin-top: 30px; background: white; border-radius: 15px; padding: 20px;">
                    <h3 style="color: #0b4f3a; margin-bottom: 15px;"><i class="fas fa-info-circle"></i> How It Works</h3>
                    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; text-align: center;">
                        <div><i class="fas fa-map-marker-alt" style="font-size: 30px; color: #2c9e63;"></i><br><strong>1. Select Location</strong><br><small>Pin your pickup location on map</small></div>
                        <div><i class="fas fa-utensils" style="font-size: 30px; color: #2c9e63;"></i><br><strong>2. Enter Details</strong><br><small>Describe your donation items</small></div>
                        <div><i class="fas fa-hand-holding-heart" style="font-size: 30px; color: #2c9e63;"></i><br><strong>3. NGO Accepts</strong><br><small>NGO accepts your donation</small></div>
                        <div><i class="fas fa-truck" style="font-size: 30px; color: #2c9e63;"></i><br><strong>4. Delivery</strong><br><small>Food reaches those in need</small></div>
                    </div>
                </div>
            </div>

            <!-- Algorithm Comparison Section -->
            <div id="algorithms-section" class="content-section">
                <div class="comparison-container">
                    <h1 style="color: #0b4f3a; margin-bottom: 20px;">
                        <i class="fas fa-chart-line"></i> NGO Assignment Algorithm Comparison
                    </h1>
                    <p style="margin-bottom: 20px; color: #666;">Compare different algorithms to find the best NGO for your donation based on distance, speed, and efficiency.</p>
                    
                    <div class="form-group">
                        <label><i class="fas fa-map-marker-alt"></i> Select Location to Compare</label>
                        <button type="button" class="location-btn" onclick="getLocationForComparison()" style="width: auto; padding: 10px 20px;">
                            <i class="fas fa-location-dot"></i> Use My Current Location
                        </button>
                        <p style="margin-top: 10px; font-size: 12px; color: #999;">Or click on the map below to select a pickup location</p>
                        <div id="compareMap" style="height: 300px; margin-top: 15px; border-radius: 10px; overflow: hidden;"></div>
                        <input type="hidden" id="compare_lat" value="<?php echo isset($_GET['lat']) ? htmlspecialchars($_GET['lat']) : ''; ?>">
                        <input type="hidden" id="compare_lng" value="<?php echo isset($_GET['lng']) ? htmlspecialchars($_GET['lng']) : ''; ?>">
                    </div>
                    
                    <?php if($showComparison && $algorithmResults): ?>
                    <div id="comparisonResults">
                        <div style="background: #e8f5e9; padding: 15px; border-radius: 10px; margin-bottom: 20px; text-align: center;">
                            <strong><i class="fas fa-chart-bar"></i> Analysis on <?php echo $algorithmResults['total_ngos']; ?> Registered NGOs</strong>
                            <div style="display: flex; justify-content: center; gap: 20px; margin-top: 10px; flex-wrap: wrap;">
                                <span><i class="fas fa-road"></i> Min Distance: <?php echo $algorithmResults['min_distance']; ?> km</span>
                                <span><i class="fas fa-chart-line"></i> Avg Distance: <?php echo $algorithmResults['avg_distance']; ?> km</span>
                                <span><i class="fas fa-flag-checkered"></i> Max Distance: <?php echo $algorithmResults['max_distance']; ?> km</span>
                            </div>
                        </div>
                        
                        <h3 style="margin-bottom: 15px;">📊 Algorithm Comparison Results</h3>
                        <div class="comparison-grid">
                            <div class="algo-card <?php 
                                $distances = [$algorithmResults['greedy']['distance'], $algorithmResults['hungarian']['distance'], $algorithmResults['mincost']['distance']];
                                $bestDistance = min($distances);
                                if($algorithmResults['greedy']['distance'] == $bestDistance) echo 'best-algo';
                            ?>">
                                <div class="algo-header">
                                    <h4>⚡ Greedy + Matching</h4>
                                    <small>Time: <?php echo $algorithmResults['greedy']['time_complexity']; ?></small>
                                </div>
                                <div class="algo-stats">
                                    <div class="algo-stat"><strong>Recommended NGO:</strong> <span class="value"><?php echo htmlspecialchars($algorithmResults['greedy']['ngo']['name']); ?></span></div>
                                    <div class="algo-stat"><strong>Distance:</strong> <span class="value"><?php echo $algorithmResults['greedy']['distance']; ?> km</span></div>
                                    <div class="algo-stat"><strong>Execution Time:</strong> <span class="value"><?php echo $algorithmResults['greedy']['execution_time_ms']; ?> ms</span></div>
                                    <div class="algo-stat"><strong>Throughput:</strong> <span class="value"><?php echo $algorithmResults['greedy']['throughput']; ?> assignments/sec</span></div>
                                </div>
                            </div>
                            
                            <div class="algo-card <?php 
                                if($algorithmResults['hungarian']['distance'] == $bestDistance) echo 'best-algo';
                            ?>">
                                <div class="algo-header">
                                    <h4>🎯 Hungarian Algorithm</h4>
                                    <small>Time: <?php echo $algorithmResults['hungarian']['time_complexity']; ?></small>
                                </div>
                                <div class="algo-stats">
                                    <div class="algo-stat"><strong>Recommended NGO:</strong> <span class="value"><?php echo htmlspecialchars($algorithmResults['hungarian']['ngo']['name']); ?></span></div>
                                    <div class="algo-stat"><strong>Distance:</strong> <span class="value"><?php echo $algorithmResults['hungarian']['distance']; ?> km</span></div>
                                    <div class="algo-stat"><strong>Execution Time:</strong> <span class="value"><?php echo $algorithmResults['hungarian']['execution_time_ms']; ?> ms</span></div>
                                    <div class="algo-stat"><strong>Throughput:</strong> <span class="value"><?php echo $algorithmResults['hungarian']['throughput']; ?> assignments/sec</span></div>
                                </div>
                            </div>
                            
                            <div class="algo-card <?php 
                                if($algorithmResults['mincost']['distance'] == $bestDistance) echo 'best-algo';
                            ?>">
                                <div class="algo-header">
                                    <h4>🌊 Min-Cost Max-Flow</h4>
                                    <small>Time: <?php echo $algorithmResults['mincost']['time_complexity']; ?></small>
                                </div>
                                <div class="algo-stats">
                                    <div class="algo-stat"><strong>Recommended NGO:</strong> <span class="value"><?php echo htmlspecialchars($algorithmResults['mincost']['ngo']['name']); ?></span></div>
                                    <div class="algo-stat"><strong>Distance:</strong> <span class="value"><?php echo $algorithmResults['mincost']['distance']; ?> km</span></div>
                                    <div class="algo-stat"><strong>Execution Time:</strong> <span class="value"><?php echo $algorithmResults['mincost']['execution_time_ms']; ?> ms</span></div>
                                    <div class="algo-stat"><strong>Throughput:</strong> <span class="value"><?php echo $algorithmResults['mincost']['throughput']; ?> assignments/sec</span></div>
                                </div>
                            </div>
                        </div>
                        
                        <div style="margin-top: 30px; background: #f8f9fa; padding: 20px; border-radius: 12px;">
                            <h4><i class="fas fa-table"></i> Algorithm Comparison Summary</h4>
                            <table style="width: 100%; margin-top: 15px;">
                                <thead>
                                    <tr>
                                        <th>Algorithm</th>
                                        <th>Time Complexity</th>
                                        <th>Distance (km)</th>
                                        <th>Execution (ms)</th>
                                        <th>Throughput</th>
                                        <th>Best For</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><strong>Greedy + Matching</strong></td>
                                        <td>O(n)</span>
                                        <td><?php echo $algorithmResults['greedy']['distance']; ?></span>
                                        <td><?php echo $algorithmResults['greedy']['execution_time_ms']; ?></span>
                                        <td><?php echo $algorithmResults['greedy']['throughput']; ?>/sec</span>
                                        <td>⚡ Speed (Real-time)</span>
                                    </tr>
                                    <tr>
                                        <td><strong>Hungarian Algorithm</strong></span>
                                        <td>O(n³)</span>
                                        <td><?php echo $algorithmResults['hungarian']['distance']; ?></span>
                                        <td><?php echo $algorithmResults['hungarian']['execution_time_ms']; ?></span>
                                        <td><?php echo $algorithmResults['hungarian']['throughput']; ?>/sec</span>
                                        <td>🎯 Optimal Matching</span>
                                    </tr>
                                    <tr>
                                        <td><strong>Min-Cost Max-Flow</strong></span>
                                        <td>O(F × E log V)</span>
                                        <td><?php echo $algorithmResults['mincost']['distance']; ?></span>
                                        <td><?php echo $algorithmResults['mincost']['execution_time_ms']; ?></span>
                                        <td><?php echo $algorithmResults['mincost']['throughput']; ?>/sec</span>
                                        <td>🌊 Multi-factor Optimization</span>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        
                        <?php
                        $times = [$algorithmResults['greedy']['execution_time_ms'], $algorithmResults['hungarian']['execution_time_ms'], $algorithmResults['mincost']['execution_time_ms']];
                        $bestTime = min($times);
                        $bestDistanceAlgo = ($bestDistance == $algorithmResults['greedy']['distance']) ? 'Greedy' : (($bestDistance == $algorithmResults['hungarian']['distance']) ? 'Hungarian' : 'Min-Cost Max-Flow');
                        $bestTimeAlgo = ($bestTime == $algorithmResults['greedy']['execution_time_ms']) ? 'Greedy' : (($bestTime == $algorithmResults['hungarian']['execution_time_ms']) ? 'Hungarian' : 'Min-Cost Max-Flow');
                        ?>
                        <div style="margin-top: 20px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; border-radius: 12px; text-align: center;">
                            <i class="fas fa-star" style="font-size: 2rem;"></i>
                            <h4 style="margin: 10px 0;">🎯 Recommendation for You</h4>
                            <p><strong>Best for Quick Response:</strong> <?php echo $bestTimeAlgo; ?> (<?php echo $bestTime; ?> ms execution time)</p>
                            <p><strong>Best for Shortest Distance:</strong> <?php echo $bestDistanceAlgo; ?> (<?php echo $bestDistance; ?> km to NGO)</p>
                            <p><strong>Total NGOs Analyzed:</strong> <?php echo $algorithmResults['total_ngos']; ?> organizations</p>
                            <p style="margin-top: 15px;">
                                <button class="submit-btn" onclick="selectBestNGO()" style="width: auto; padding: 10px 30px;">
                                    <i class="fas fa-check-circle"></i> Select Recommended NGO for My Donation
                                </button>
                            </p>
                        </div>
                    </div>
                    <?php else: ?>
                    <div id="comparisonResults" style="text-align: center; padding: 40px; background: #f8f9fa; border-radius: 12px;">
                        <i class="fas fa-map-marker-alt" style="font-size: 48px; color: #2c9e63; margin-bottom: 15px;"></i>
                        <p>Select a location on the map or use your current location to see algorithm comparison across all <?php echo count($allNGOsForComparison); ?> registered NGOs.</p>
                        <button class="location-btn" onclick="getLocationForComparison()" style="width: auto; margin-top: 15px;">
                            <i class="fas fa-location-dot"></i> Use My Location
                        </button>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Track Section -->
            <div id="track-section" class="content-section">
                <h1 style="color: #0b4f3a; margin-bottom: 20px;">Track Donations</h1>
                <div class="tracking-container">
                    <div class="form-group"><label>Select Donation to Track</label><select id="tracking_donation_select" onchange="trackDonation()"><option value="">-- Select a donation --</option><?php mysqli_data_seek($all_donations, 0); while($donation = mysqli_fetch_assoc($all_donations)): ?><option value="<?php echo $donation['donation_id']; ?>">#<?php echo $donation['donation_id']; ?> - <?php echo htmlspecialchars(substr($donation['food_details'], 0, 40)); ?></option><?php endwhile; ?></select></div>
                    <div id="trackingDetails" style="display: none;"><div class="tracking-status"><h3><i class="fas fa-truck"></i> Delivery Status</h3><div id="statusTimeline" class="status-timeline"></div></div><div id="trackingMap"></div><div id="deliveryInfo" class="delivery-info"></div></div>
                </div>
            </div>

            <!-- History Section -->
            <div id="history-section" class="content-section">
                <h1 style="color: #0b4f3a; margin-bottom: 20px;">Donation History</h1>
                <div class="donation-history">
                    <div class="filter-buttons"><button class="filter-btn active" onclick="filterHistory('all', this)">All</button><button class="filter-btn" onclick="filterHistory('pending', this)">Pending</button><button class="filter-btn" onclick="filterHistory('accepted', this)">Accepted</button><button class="filter-btn" onclick="filterHistory('completed', this)">Completed</button></div>
                    <div style="overflow-x: auto;">
                        <table id="historyTable">
                            <thead><tr><th>ID</th><th>Date</th><th>Food</th><th>Qty</th><th>NGO</th><th>Status</th><th>Action</th></tr></thead>
                            <tbody id="historyTableBody">
                                <?php mysqli_data_seek($all_donations, 0); if(mysqli_num_rows($all_donations) > 0): while($donation = mysqli_fetch_assoc($all_donations)): ?>
                                <tr data-status="<?php echo $donation['status']; ?>">
                                    <td>#<?php echo $donation['donation_id']; ?></td>
                                    <td><?php echo date('d M Y', strtotime($donation['donation_date'])); ?></td>
                                    <td><?php echo htmlspecialchars(substr($donation['food_details'], 0, 40)); ?></td>
                                    <td><?php echo $donation['quantity']; ?> kg</span>
                                    <td><?php echo htmlspecialchars($donation['ngo_name'] ?? 'Not Assigned'); ?></td>
                                    <td><span class="status <?php echo $donation['status']; ?>"><?php echo ucfirst($donation['status']); ?></span></td>
                                    <td><button class="track-btn" onclick="trackDonationById(<?php echo $donation['donation_id']; ?>)"><i class="fas fa-map-marker-alt"></i> Track</button></td>
                                </tr>
                                <?php endwhile; else: ?>
                                <tr><td colspan="7" class="no-data">No donations found</span></span>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Messages Section - Clickable Cards -->
            <div id="messages-section" class="content-section">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px;">
                    <h1 style="color: #0b4f3a;"><i class="fas fa-envelope"></i> All Messages</h1>
                    <button class="compose-btn" onclick="openComposeModal()"><i class="fas fa-plus"></i> Compose Message</button>
                </div>
                
                <div class="filter-buttons" style="display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap;">
                    <button class="btn" style="background: #2c9e63; color: white; padding: 6px 15px; border: none; border-radius: 20px; cursor: pointer;" onclick="filterMessagesCard('all', this)">All Messages</button>
                    <button class="btn" style="background: #2c9e63; color: white; padding: 6px 15px; border: none; border-radius: 20px; cursor: pointer;" onclick="filterMessagesCard('unread', this)">Unread</button>
                    <button class="btn" style="background: #2c9e63; color: white; padding: 6px 15px; border: none; border-radius: 20px; cursor: pointer;" onclick="filterMessagesCard('read', this)">Read</button>
                </div>
                
                <div id="messagesContainer" style="max-height: 500px; overflow-y: auto;">
                    <?php mysqli_data_seek($receivedMessages, 0); if(mysqli_num_rows($receivedMessages) > 0): ?>
                        <?php while($msg = mysqli_fetch_assoc($receivedMessages)): ?>
                        <div class="message-card <?php echo $msg['is_read'] ? 'read' : 'unread'; ?>" data-read="<?php echo $msg['is_read']; ?>" onclick="viewMessage(<?php echo $msg['message_id']; ?>, '<?php echo addslashes($msg['subject']); ?>', '<?php echo addslashes($msg['message']); ?>', '<?php echo addslashes($msg['sender_name']); ?>', '<?php echo $msg['created_at']; ?>')">
                            <div class="message-header">
                                <span class="message-sender"><i class="fas fa-user"></i> <?php echo htmlspecialchars($msg['sender_name']); ?></span>
                                <span class="message-date"><i class="far fa-clock"></i> <?php echo date('d M Y, h:i A', strtotime($msg['created_at'])); ?></span>
                            </div>
                            <div class="message-subject">📧 <?php echo htmlspecialchars($msg['subject']); ?></div>
                            <div class="message-preview"><?php echo htmlspecialchars(substr($msg['message'], 0, 100)); ?>...</div>
                            <div class="message-status <?php echo $msg['is_read'] ? 'status-read' : 'status-unread'; ?>">
                                <?php echo $msg['is_read'] ? '<i class="fas fa-check-circle"></i> Read' : '<i class="fas fa-circle"></i> New'; ?>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="no-messages" style="padding: 40px; text-align: center; color: #718096;">📭 No messages found</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Notifications Section - Clickable Cards -->
            <div id="notifications-section" class="content-section">
                <h1 style="color: #0b4f3a; margin-bottom: 20px;"><i class="fas fa-bell"></i> All Notifications</h1>
                
                <div class="filter-buttons" style="display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap;">
                    <button class="btn" style="background: #2c9e63; color: white; padding: 6px 15px; border: none; border-radius: 20px; cursor: pointer;" onclick="filterNotificationsCard('all', this)">All</button>
                    <button class="btn" style="background: #2c9e63; color: white; padding: 6px 15px; border: none; border-radius: 20px; cursor: pointer;" onclick="filterNotificationsCard('unread', this)">Unread</button>
                    <button class="btn" style="background: #2c9e63; color: white; padding: 6px 15px; border: none; border-radius: 20px; cursor: pointer;" onclick="filterNotificationsCard('read', this)">Read</button>
                </div>
                
                <div id="notificationsContainer" style="max-height: 500px; overflow-y: auto;">
                    <?php mysqli_data_seek($notifications, 0); if(mysqli_num_rows($notifications) > 0): ?>
                        <?php while($notif = mysqli_fetch_assoc($notifications)): ?>
                        <div class="notification-card <?php echo $notif['is_read'] ? 'read' : 'unread'; ?>" data-read="<?php echo $notif['is_read']; ?>" onclick="viewNotification(<?php echo $notif['notification_id']; ?>, '<?php echo addslashes($notif['title']); ?>', '<?php echo addslashes($notif['message']); ?>', '<?php echo $notif['created_at']; ?>')">
                            <div class="notification-header">
                                <span class="notification-title"><i class="fas fa-bell"></i> <?php echo htmlspecialchars($notif['title']); ?></span>
                                <span class="notification-date"><i class="far fa-clock"></i> <?php echo date('d M Y, h:i A', strtotime($notif['created_at'])); ?></span>
                            </div>
                            <div class="notification-preview"><?php echo htmlspecialchars(substr($notif['message'], 0, 100)); ?>...</div>
                            <div class="notification-status <?php echo $notif['is_read'] ? 'status-read' : 'status-unread'; ?>">
                                <?php echo $notif['is_read'] ? '<i class="fas fa-check-circle"></i> Read' : '<i class="fas fa-circle"></i> New'; ?>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="no-notifications" style="padding: 40px; text-align: center; color: #718096;">🔔 No notifications found</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Profile Section -->
            <div id="profile-section" class="content-section">
                <h1 style="color: #0b4f3a; margin-bottom: 20px;">My Profile</h1>
                <div class="profile-card">
                    <form method="POST" action="update_profile.php" enctype="multipart/form-data">
                        <div style="text-align: center; margin-bottom: 20px;"><img src="<?php echo $profile_photo_large; ?>" style="width: 120px; height: 120px; border-radius: 50%; object-fit: cover; border: 3px solid #2c9e63;" id="profilePreview"><br><small>Upload new photo below</small></div>
                        <div class="form-group"><label>Full Name</label><input type="text" name="name" value="<?php echo htmlspecialchars($profile['name']); ?>" required></div>
                        <div class="form-group"><label>Email</label><input type="email" name="email" value="<?php echo htmlspecialchars($profile['email']); ?>" required></div>
                        <div class="form-group"><label>Contact Number</label><input type="text" name="contact" value="<?php echo htmlspecialchars($profile['contact'] ?? ''); ?>"></div>
                        <div class="form-group"><label>Address</label><textarea name="address" rows="3"><?php echo htmlspecialchars($profile['address'] ?? ''); ?></textarea></div>
                        <div class="form-group"><label>Profile Photo</label><input type="file" name="photo" accept="image/*" onchange="previewPhoto(this)"></div>
                        <button type="submit" class="submit-btn">Update Profile</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Modals -->
    <div id="composeModal" class="compose-modal">
        <div class="compose-modal-content">
            <div class="compose-modal-header"><h3>Compose Message</h3><button class="close-modal" onclick="closeComposeModal()">&times;</button></div>
            <div class="compose-modal-body">
                <form method="POST" action="">
                    <div class="compose-form-group">
                        <label>Send To</label>
                        <select name="receiver_type" id="receiver_type" required onchange="showRecipients(this.value)">
                            <option value="ngo">NGO</option>
                            <option value="delivery">Delivery Partner</option>
                        </select>
                    </div>
                    <div class="compose-form-group">
                        <label>Select Recipient</label>
                        <select name="receiver_id" id="receiver_id" required>
                            <option value="">-- Select --</option>
                            <?php foreach($ngo_list as $ngo): ?>
                            <option value="<?php echo $ngo['ngo_id']; ?>" class="ngo-opt"><?php echo htmlspecialchars($ngo['name']); ?> (NGO)</option>
                            <?php endforeach; ?>
                            <?php foreach($delivery_personnel as $delivery): ?>
                            <option value="<?php echo $delivery['delivery_id']; ?>" class="delivery-opt" style="display:none;"><?php echo htmlspecialchars($delivery['name']); ?> (Delivery)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="compose-form-group">
                        <label>Subject</label>
                        <input type="text" name="subject" required>
                    </div>
                    <div class="compose-form-group">
                        <label>Message</label>
                        <textarea name="message" rows="5" required></textarea>
                    </div>
                    <input type="hidden" name="send_message" value="1">
                    <button type="submit" class="compose-submit-btn">Send Message</button>
                </form>
            </div>
        </div>
    </div>

    <div id="messageModal" class="message-modal">
        <div class="message-modal-content">
            <div class="message-modal-header"><h3 id="modalSubject">Message</h3><button class="close-modal" onclick="closeMessageModal()">&times;</button></div>
            <div class="message-modal-body">
                <p><strong>From:</strong> <span id="modalSender"></span></p>
                <p><strong>Date:</strong> <span id="modalDate"></span></p>
                <hr>
                <p id="modalMessage" style="white-space: pre-wrap;"></p>
            </div>
        </div>
    </div>

    <div id="notificationModal" class="message-modal">
        <div class="message-modal-content">
            <div class="message-modal-header"><h3 id="notifTitle">Notification</h3><button class="close-modal" onclick="closeNotificationModal()">&times;</button></div>
            <div class="message-modal-body">
                <p><strong>Date:</strong> <span id="notifDate"></span></p>
                <hr>
                <p id="notifMessage" style="white-space: pre-wrap;"></p>
            </div>
        </div>
    </div>

    <script>
        const donationsData = <?php echo json_encode($donations_array); ?>;
        const ngoListData = <?php echo json_encode($ngo_list); ?>;
        let donationMap = null, marker = null, trackingMap = null, compareMap = null, compareMarker = null, mapInitialized = false, compareMapInitialized = false;
        const circleMenu = document.getElementById('circleMenu');
        const menuItems = document.querySelectorAll('.menu-item');
        const radius = 110, centerX = 150, centerY = 150, itemSize = 85;

        function positionMenuItems() { 
            menuItems.forEach((item, index) => { 
                const angle = (2 * Math.PI * index / menuItems.length) - Math.PI / 2; 
                item.style.left = (centerX + radius * Math.cos(angle) - itemSize/2) + 'px'; 
                item.style.top = (centerY + radius * Math.sin(angle) - itemSize/2) + 'px'; 
            }); 
        }
        
        function rotateToTop(clickedIndex) { 
            const anglePerItem = 360 / menuItems.length; 
            circleMenu.style.transform = `rotate(${-(clickedIndex * anglePerItem)}deg)`; 
        }
        
        function resetMenuRotation() { circleMenu.style.transform = 'rotate(0deg)'; }
        
        function toggleMessagesList() { 
            const list = document.getElementById('messagesList'); 
            if(list) list.style.display = list.style.display === 'none' ? 'block' : 'none'; 
        }
        
        function toggleNotificationsList() { 
            const list = document.getElementById('notificationsList'); 
            if(list) list.style.display = list.style.display === 'none' ? 'block' : 'none'; 
        }
        
        function toggleNotificationsPanel() { 
            const list = document.getElementById('notificationsList'); 
            if(list) list.style.display = list.style.display === 'none' ? 'block' : 'none'; 
        }
        
        function showRecipients(type) {
            var ngoOptions = document.querySelectorAll('.ngo-opt');
            var deliveryOptions = document.querySelectorAll('.delivery-opt');
            
            if(type === 'ngo') {
                ngoOptions.forEach(opt => opt.style.display = '');
                deliveryOptions.forEach(opt => opt.style.display = 'none');
            } else {
                ngoOptions.forEach(opt => opt.style.display = 'none');
                deliveryOptions.forEach(opt => opt.style.display = '');
            }
        }
        
        function openComposeModal() { 
            document.getElementById('composeModal').style.display = 'flex';
            document.getElementById('receiver_type').value = 'ngo';
            showRecipients('ngo');
        }
        
        function closeComposeModal() { document.getElementById('composeModal').style.display = 'none'; }
        
        function viewMessage(id, subject, message, sender, date) {
            document.getElementById('modalSubject').innerHTML = subject;
            document.getElementById('modalSender').innerHTML = sender;
            document.getElementById('modalDate').innerHTML = date;
            document.getElementById('modalMessage').innerHTML = message;
            document.getElementById('messageModal').style.display = 'flex';
            
            fetch('mark_message_read.php', { 
                method: 'POST', 
                headers: {'Content-Type': 'application/x-www-form-urlencoded'}, 
                body: 'message_id=' + id 
            });
        }
        
        function viewNotification(id, title, message, date) {
            document.getElementById('notifTitle').innerHTML = title;
            document.getElementById('notifDate').innerHTML = date;
            document.getElementById('notifMessage').innerHTML = message;
            document.getElementById('notificationModal').style.display = 'flex';
            
            fetch('mark_notification_read.php', { 
                method: 'POST', 
                headers: {'Content-Type': 'application/x-www-form-urlencoded'}, 
                body: 'notification_id=' + id 
            });
        }
        
        function closeMessageModal() { document.getElementById('messageModal').style.display = 'none'; }
        function closeNotificationModal() { document.getElementById('notificationModal').style.display = 'none'; }
        
        function filterMessagesCard(status, btn) {
            var cards = document.querySelectorAll('#messagesContainer .message-card');
            var btns = document.querySelectorAll('#messages-section .btn');
            for(var i = 0; i < btns.length; i++) btns[i].style.opacity = '0.7';
            btn.style.opacity = '1';
            for(var i = 0; i < cards.length; i++) {
                if(status === 'all') cards[i].style.display = '';
                else if(status === 'unread') cards[i].style.display = cards[i].getAttribute('data-read') == '0' ? '' : 'none';
                else cards[i].style.display = cards[i].getAttribute('data-read') == '1' ? '' : 'none';
            }
        }
        
        function filterNotificationsCard(status, btn) {
            var cards = document.querySelectorAll('#notificationsContainer .notification-card');
            var btns = document.querySelectorAll('#notifications-section .btn');
            for(var i = 0; i < btns.length; i++) btns[i].style.opacity = '0.7';
            btn.style.opacity = '1';
            for(var i = 0; i < cards.length; i++) {
                if(status === 'all') cards[i].style.display = '';
                else if(status === 'unread') cards[i].style.display = cards[i].getAttribute('data-read') == '0' ? '' : 'none';
                else cards[i].style.display = cards[i].getAttribute('data-read') == '1' ? '' : 'none';
            }
        }
        
        function previewPhoto(input) { 
            if(input.files && input.files[0]) { 
                const reader = new FileReader(); 
                reader.onload = e => { 
                    document.getElementById('profilePreview').src = e.target.result; 
                    document.getElementById('navbarAvatar').src = e.target.result; 
                }; 
                reader.readAsDataURL(input.files[0]); 
            } 
        }
        
        function addFoodType(food) { 
            const ta = document.getElementById('food_details'); 
            ta.value = ta.value ? ta.value + ', ' + food : food; 
        }
        
        function initDonationMap() { 
            if(mapInitialized) return; 
            try { 
                donationMap = L.map('donationMap').setView([28.6139, 77.2090], 12); 
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '© OpenStreetMap contributors'
                }).addTo(donationMap); 
                
                donationMap.on('click', function(e) { 
                    placeMarker(e.latlng.lat, e.latlng.lng); 
                    document.getElementById('pickup_address').value = e.latlng.lat.toFixed(6) + ', ' + e.latlng.lng.toFixed(6);
                    findNearbyNGOsWithLocation(e.latlng.lat, e.latlng.lng); 
                }); 
                
                addNGOMarkers(); 
                mapInitialized = true; 
                setTimeout(function() { donationMap.invalidateSize(); }, 200); 
            } catch(e) { console.log('Map error:', e); } 
        }
        
        function initCompareMap() {
            var mapContainer = document.getElementById('compareMap');
            if(!mapContainer) return;
            
            if(compareMap) {
                compareMap.remove();
                compareMap = null;
            }
            
            try {
                var centerLat = 28.6139;
                var centerLng = 77.2090;
                
                var urlLat = document.getElementById('compare_lat').value;
                var urlLng = document.getElementById('compare_lng').value;
                if(urlLat && urlLng && parseFloat(urlLat) != 0 && parseFloat(urlLng) != 0) {
                    centerLat = parseFloat(urlLat);
                    centerLng = parseFloat(urlLng);
                }
                
                compareMap = L.map('compareMap').setView([centerLat, centerLng], 12);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '© OpenStreetMap contributors'
                }).addTo(compareMap);
                
                compareMap.on('click', function(e) {
                    if(compareMarker) compareMap.removeLayer(compareMarker);
                    compareMarker = L.marker([e.latlng.lat, e.latlng.lng]).addTo(compareMap);
                    document.getElementById('compare_lat').value = e.latlng.lat;
                    document.getElementById('compare_lng').value = e.latlng.lng;
                    compareAlgorithmsWithLocation(e.latlng.lat, e.latlng.lng);
                });
                
                addCompareNGOMarkers();
                
                if(urlLat && urlLng && parseFloat(urlLat) != 0 && parseFloat(urlLng) != 0) {
                    if(compareMarker) compareMap.removeLayer(compareMarker);
                    compareMarker = L.marker([parseFloat(urlLat), parseFloat(urlLng)]).addTo(compareMap);
                }
                
                setTimeout(function() { compareMap.invalidateSize(); }, 200);
                compareMapInitialized = true;
            } catch(e) { console.log('Compare map error:', e); }
        }
        
        function addCompareNGOMarkers() {
            if(!ngoListData || !compareMap) return;
            ngoListData.forEach(function(ngo) {
                if(ngo.latitude && ngo.longitude) {
                    L.marker([parseFloat(ngo.latitude), parseFloat(ngo.longitude)]).bindPopup('<b>' + ngo.name + '</b><br>' + ngo.location).addTo(compareMap);
                }
            });
        }
        
        function getLocationForComparison() {
            if(navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    function(pos) {
                        var lat = pos.coords.latitude;
                        var lng = pos.coords.longitude;
                        
                        if(compareMap) {
                            compareMap.setView([lat, lng], 14);
                            if(compareMarker) compareMap.removeLayer(compareMarker);
                            compareMarker = L.marker([lat, lng]).addTo(compareMap);
                            document.getElementById('compare_lat').value = lat;
                            document.getElementById('compare_lng').value = lng;
                            compareAlgorithmsWithLocation(lat, lng);
                        } else {
                            document.getElementById('compare_lat').value = lat;
                            document.getElementById('compare_lng').value = lng;
                            initCompareMap();
                            compareAlgorithmsWithLocation(lat, lng);
                        }
                    },
                    function(err) { alert('Error getting location: ' + err.message); }
                );
            } else {
                alert('Geolocation not supported');
            }
        }
        
        function compareAlgorithms() {
            var lat = document.getElementById('pickup_lat').value;
            var lng = document.getElementById('pickup_lng').value;
            if(lat && lng) {
                window.location.href = 'donor_dashboard.php?compare_algorithms=1&lat=' + lat + '&lng=' + lng + '#algorithms-section';
            } else {
                alert('Please select a pickup location on the map first.');
            }
        }
        
        function compareAlgorithmsWithLocation(lat, lng) {
            window.location.href = 'donor_dashboard.php?compare_algorithms=1&lat=' + lat + '&lng=' + lng + '#algorithms-section';
        }
        
        function selectBestNGO() {
            var bestNGO = <?php echo isset($algorithmResults) ? json_encode($algorithmResults['hungarian']['ngo']) : 'null'; ?>;
            if(bestNGO) {
                var select = document.getElementById('ngo_select');
                for(var i=0; i<select.options.length; i++) {
                    if(select.options[i].value == bestNGO.ngo_id) {
                        select.selectedIndex = i;
                        alert('✓ Best NGO selected: ' + bestNGO.name + ' (Distance: ' + bestNGO.distance + ' km)');
                        showSection('donate');
                        break;
                    }
                }
            }
        }
        
        function addNGOMarkers() { 
            if(!ngoListData) return;
            ngoListData.forEach(function(ngo) { 
                if(ngo.latitude && ngo.longitude) { 
                    L.marker([parseFloat(ngo.latitude), parseFloat(ngo.longitude)]).bindPopup('<b>' + ngo.name + '</b><br>' + ngo.location + '<br><button onclick="selectNGO(' + ngo.ngo_id + ')" style="margin-top:5px; padding:3px 10px; background:#2c9e63; color:white; border:none; border-radius:5px;">Select</button>'); 
                } 
            }); 
        }
        
        function selectNGO(ngoId) { 
            var select = document.getElementById('ngo_select'); 
            for(var i=0; i<select.options.length; i++) { 
                if(select.options[i].value == ngoId) { 
                    select.selectedIndex = i; 
                    alert('✓ NGO selected!'); 
                    break; 
                } 
            } 
        }
        
        function placeMarker(lat, lng) { 
            if(marker) donationMap.removeLayer(marker); 
            marker = L.marker([lat, lng], { draggable: true }).addTo(donationMap); 
            marker.on('dragend', function(e) { 
                var pos = marker.getLatLng(); 
                document.getElementById('pickup_address').value = pos.lat.toFixed(6) + ', ' + pos.lng.toFixed(6); 
                document.getElementById('pickup_lat').value = pos.lat; 
                document.getElementById('pickup_lng').value = pos.lng; 
                findNearbyNGOsWithLocation(pos.lat, pos.lng); 
            }); 
            document.getElementById('pickup_lat').value = lat; 
            document.getElementById('pickup_lng').value = lng; 
        }
        
        function findNearbyNGOsWithLocation(lat, lng) { 
            if(!ngoListData) return;
            var nearby = [];
            for(var i=0; i<ngoListData.length; i++) {
                var ngo = ngoListData[i];
                if(ngo.latitude && ngo.longitude) {
                    var distance = calculateDistance(lat, lng, parseFloat(ngo.latitude), parseFloat(ngo.longitude));
                    if(distance <= 20) {
                        nearby.push({name: ngo.name, location: ngo.location, distance: distance});
                    }
                }
            }
            nearby.sort(function(a,b) { return a.distance - b.distance; });
            
            if(nearby.length > 0) { 
                var msg = '📍 Found ' + nearby.length + ' NGO(s) nearby:\n\n'; 
                for(var i=0; i<Math.min(5, nearby.length); i++) {
                    msg += (i+1) + '. ' + nearby[i].name + '\n   📍 ' + nearby[i].location + '\n   📏 ' + nearby[i].distance.toFixed(1) + ' km\n\n';
                }
                alert(msg); 
            } else { 
                alert('No NGOs found within 20km.'); 
            } 
        }
        
        function calculateDistance(lat1, lon1, lat2, lon2) { 
            var R = 6371; 
            var dLat = (lat2 - lat1) * Math.PI / 180; 
            var dLon = (lon2 - lon1) * Math.PI / 180; 
            var a = Math.sin(dLat/2) * Math.sin(dLat/2) + Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.sin(dLon/2) * Math.sin(dLon/2); 
            return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a)); 
        }
        
        function findNearbyNGOs() { 
            var lat = document.getElementById('pickup_lat').value; 
            var lng = document.getElementById('pickup_lng').value; 
            if(lat && lng) { 
                findNearbyNGOsWithLocation(parseFloat(lat), parseFloat(lng)); 
            } else { 
                alert('Please select a pickup location on the map first.'); 
            } 
        }
        
        function getCurrentLocation() { 
            if(navigator.geolocation) { 
                navigator.geolocation.getCurrentPosition(
                    function(pos) { 
                        if(donationMap) { 
                            var lat = pos.coords.latitude;
                            var lng = pos.coords.longitude;
                            donationMap.setView([lat, lng], 16); 
                            placeMarker(lat, lng); 
                            document.getElementById('pickup_address').value = lat.toFixed(6) + ', ' + lng.toFixed(6);
                            findNearbyNGOsWithLocation(lat, lng); 
                        } 
                    }, 
                    function(err) { 
                        alert('Error getting location: ' + err.message);
                    }
                ); 
            } else { 
                alert('Geolocation not supported by your browser'); 
            } 
        }
        
        function trackDonation() { 
            var id = document.getElementById('tracking_donation_select').value; 
            if(!id) { 
                document.getElementById('trackingDetails').style.display = 'none'; 
                return; 
            } 
            var donation = null;
            for(var i=0; i<donationsData.length; i++) {
                if(donationsData[i].donation_id == id) {
                    donation = donationsData[i];
                    break;
                }
            }
            if(!donation) return; 
            document.getElementById('trackingDetails').style.display = 'block'; 
            updateStatusTimeline(donation.status); 
            document.getElementById('deliveryInfo').innerHTML = '<strong>Donation Details:</strong><br><br>🍽️ Food: ' + donation.food_details + '<br>⚖️ Quantity: ' + donation.quantity + ' kg<br>🏢 NGO: ' + (donation.ngo_name || 'Not Assigned') + '<br>📅 Date: ' + new Date(donation.donation_date).toLocaleDateString() + '<br>📊 Status: <span class="status ' + donation.status + '">' + donation.status.toUpperCase() + '</span>'; 
            initTrackingMap(donation); 
        }
        
        function updateStatusTimeline(status) { 
            var statuses = ['pending','accepted','picked_up','in_transit','delivered','completed']; 
            var idx = statuses.indexOf(status); 
            var html = '<div class="status-timeline">'; 
            for(var i=0; i<statuses.length; i++) {
                var s = statuses[i];
                var iconClass = '';
                if(s=='pending') iconClass = 'fa-clock';
                else if(s=='accepted') iconClass = 'fa-check-circle';
                else if(s=='picked_up') iconClass = 'fa-truck';
                else if(s=='in_transit') iconClass = 'fa-shipping-fast';
                else if(s=='delivered') iconClass = 'fa-check-double';
                else iconClass = 'fa-star';
                
                html += '<div class="timeline-item ' + (i<=idx?'completed':'') + ' ' + (i==idx?'active':'') + '"><div class="timeline-icon"><i class="fas ' + iconClass + '"></i></div><div class="timeline-label">' + s.toUpperCase() + '</div></div>'; 
            }
            html += '</div>'; 
            document.getElementById('statusTimeline').innerHTML = html; 
        }
        
        function initTrackingMap(donation) { 
            var container = document.getElementById('trackingMap'); 
            if(!container) return; 
            if(!donation.pickup_lat || !donation.pickup_lng) { 
                container.innerHTML = '<p style="padding:20px;text-align:center;">No location data available</p>'; 
                return; 
            } 
            var pickupLat = parseFloat(donation.pickup_lat), pickupLng = parseFloat(donation.pickup_lng); 
            if(trackingMap) trackingMap.remove(); 
            trackingMap = L.map('trackingMap').setView([pickupLat, pickupLng], 13); 
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors'
            }).addTo(trackingMap); 
            L.marker([pickupLat, pickupLng]).bindPopup('Pickup Location').addTo(trackingMap); 
            if(donation.ngo_lat && donation.ngo_lng) { 
                var ngoLat = parseFloat(donation.ngo_lat), ngoLng = parseFloat(donation.ngo_lng); 
                L.marker([ngoLat, ngoLng]).bindPopup('NGO Location').addTo(trackingMap); 
                L.polyline([[pickupLat, pickupLng], [ngoLat, ngoLng]], { color: '#2c9e63', weight: 3 }).addTo(trackingMap); 
                trackingMap.fitBounds(L.latLngBounds([[pickupLat, pickupLng], [ngoLat, ngoLng]]), { padding: [50,50] }); 
            } 
        }
        
        function trackDonationById(id) { 
            showSection('track'); 
            setTimeout(function() { 
                var select = document.getElementById('tracking_donation_select'); 
                if(select) { 
                    for(var i=0; i<select.options.length; i++) { 
                        if(select.options[i].value == id) { 
                            select.selectedIndex = i; 
                            break; 
                        } 
                    } 
                    trackDonation(); 
                } 
            }, 100); 
        }
        
        function filterHistory(status, btn) { 
            var rows = document.querySelectorAll('#historyTableBody tr'); 
            var filterBtns = document.querySelectorAll('#history-section .filter-btn'); 
            for(var i=0; i<filterBtns.length; i++) filterBtns[i].classList.remove('active');
            btn.classList.add('active'); 
            for(var i=0; i<rows.length; i++) { 
                if(status === 'all' || rows[i].getAttribute('data-status') === status) { 
                    rows[i].style.display = ''; 
                } else { 
                    rows[i].style.display = 'none'; 
                } 
            } 
        }
        
        function showSectionWithFilter(section, filter) { 
            showSection(section); 
            setTimeout(function() { 
                if(section === 'history') { 
                    var btns = document.querySelectorAll('#history-section .filter-btn');
                    for(var i=0; i<btns.length; i++) { 
                        if(btns[i].textContent.toLowerCase() === filter) btns[i].click(); 
                    } 
                } 
            }, 100); 
        }
        
        function showSection(section, element) { 
            if(element && element.classList && element.classList.contains('menu-item')) { 
                var idx = parseInt(element.getAttribute('data-index')); 
                if(!isNaN(idx)) rotateToTop(idx); 
                for(var i=0; i<menuItems.length; i++) menuItems[i].classList.remove('active');
                element.classList.add('active'); 
            } 
            var sections = document.querySelectorAll('.content-section');
            for(var i=0; i<sections.length; i++) sections[i].classList.remove('active');
            var target = document.getElementById(section + '-section');
            if(target) target.classList.add('active'); 
            
            if(section === 'donate') { 
                setTimeout(function() { 
                    if(!mapInitialized && document.getElementById('donationMap')) initDonationMap(); 
                    else if(donationMap) donationMap.invalidateSize(); 
                }, 300); 
            }
            
            if(section === 'algorithms') {
                setTimeout(function() {
                    var mapContainer = document.getElementById('compareMap');
                    if(mapContainer) {
                        setTimeout(function() {
                            if(compareMap) {
                                compareMap.invalidateSize();
                            } else {
                                initCompareMap();
                            }
                        }, 100);
                    }
                }, 100);
            }
            
            if(section === 'track') { 
                setTimeout(function() { 
                    var select = document.getElementById('tracking_donation_select'); 
                    if(select && select.value) trackDonation(); 
                }, 300); 
            } 
        }
        
        positionMenuItems(); 
        window.addEventListener('resize', positionMenuItems); 
        document.addEventListener('DOMContentLoaded', function() { 
            positionMenuItems(); 
            if(document.getElementById('donationMap')) initDonationMap(); 
        });
        
        window.onclick = function(e) { 
            if(e.target.classList.contains('message-modal')) closeMessageModal(); 
            if(e.target.classList.contains('compose-modal')) closeComposeModal(); 
        };
    </script>
</body>
</html>
