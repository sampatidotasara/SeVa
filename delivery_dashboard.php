<?php
session_start();
include "db.php";
include "message_handler.php";

// ============================================
// DRL DYNAMIC DELIVERY PRICING (from the PDF)
// ============================================

function calculateDeliveryPrice($dropoff_region, $distance_km = 5, $vehicle_type = 'car') {
    $max_price = 530;
    $max_generalized_cost = 535;
    
    $value_of_time = [
        'Downtown' => 5.0,
        'Inner_Ring' => 1.2,
        'Suburban' => 0.8
    ];
    
    $operational_cost = [
        'car' => 1.0,
        'drone' => 2.0
    ];
    
    $delivery_time = $distance_km / 0.5;
    $vot = isset($value_of_time[$dropoff_region]) ? $value_of_time[$dropoff_region] : 1.2;
    $op_cost = isset($operational_cost[$vehicle_type]) ? $operational_cost[$vehicle_type] : 1.0;
    
    $price_from_gc = $max_generalized_cost - ($vot * $delivery_time);
    $min_price = $op_cost * $delivery_time;
    $price = max($price_from_gc, $min_price);
    $price = min($price, $max_price);
    $price = max($price, 20);
    
    return round($price, 2);
}

function getDeliveryRegion($pincode = '') {
    $downtown_pincodes = ['560001', '560002', '560025', '560027', '560051'];
    $suburban_pincodes = ['560100', '560103', '560105', '560108', '560110'];
    
    if (in_array($pincode, $downtown_pincodes)) {
        return 'Downtown';
    } elseif (in_array($pincode, $suburban_pincodes)) {
        return 'Suburban';
    } else {
        return 'Inner_Ring';
    }
}

function calculateDistance($lat1, $lon1, $lat2, $lon2) {
    $earth_radius = 6371;
    $d_lat = deg2rad($lat2 - $lat1);
    $d_lon = deg2rad($lon2 - $lon1);
    $a = sin($d_lat/2) * sin($d_lat/2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($d_lon/2) * sin($d_lon/2);
    $c = 2 * asin(sqrt($a));
    return round($earth_radius * $c, 1);
}

// ============================================
// END OF DRL PRICING SYSTEM
// ============================================

if(!isset($_SESSION['delivery_id'])){
    header("Location: delivery_login.php");
    exit();
}

$delivery_id = $_SESSION['delivery_id'];
$delivery_name = $_SESSION['delivery_name'];

$messageHandler = new MessageHandler($conn);
$unreadCount = $messageHandler->getUnreadCount('delivery', $delivery_id);
$messages = $messageHandler->getUserMessages('delivery', $delivery_id, 20);
$sentMessages = $messageHandler->getSentMessages('delivery', $delivery_id, 20);
$notifications = $messageHandler->getNotifications('delivery', $delivery_id, 10);

$notif_unread = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM notifications WHERE user_type='delivery' AND user_id=$delivery_id AND is_read=0"));
$notifUnreadCount = $notif_unread['count'] ?? 0;
$totalUnread = $unreadCount + $notifUnreadCount;

if(isset($_POST['send_message'])) {
    $receiver_type = $_POST['receiver_type'];
    $receiver_id = intval($_POST['receiver_id']);
    $subject = mysqli_real_escape_string($conn, $_POST['subject']);
    $message_text = mysqli_real_escape_string($conn, $_POST['message']);
    
    $result = $messageHandler->sendMessage([
        'sender_type' => 'delivery',
        'sender_id' => $delivery_id,
        'receiver_type' => $receiver_type,
        'receiver_id' => $receiver_id,
        'subject' => $subject,
        'message' => $message_text
    ]);
    
    if($result) {
        $success_message = '<div class="alert success">✓ Message sent successfully!</div>';
        $messages = $messageHandler->getUserMessages('delivery', $delivery_id, 20);
        $sentMessages = $messageHandler->getSentMessages('delivery', $delivery_id, 20);
        $unreadCount = $messageHandler->getUnreadCount('delivery', $delivery_id);
    } else {
        $error_message = '<div class="alert error">✗ Failed to send message.</div>';
    }
}

$profile = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM delivery_personnel WHERE delivery_id = $delivery_id"));
$profile_photo = !empty($profile['photo']) && file_exists('uploads/' . $profile['photo']) ? 'uploads/' . $profile['photo'] : 'https://ui-avatars.com/api/?name='.urlencode($delivery_name).'&background=2c9e63&color=fff&size=150';
$profile_photo_small = !empty($profile['photo']) && file_exists('uploads/' . $profile['photo']) ? 'uploads/' . $profile['photo'] : 'https://ui-avatars.com/api/?name='.urlencode($delivery_name).'&background=2c9e63&color=fff&size=40';

$total_deliveries = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM delivery WHERE delivery_person_id = $delivery_id"));
$pending_deliveries = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM delivery WHERE delivery_person_id = $delivery_id AND status='pending'"));
$in_transit = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM delivery WHERE delivery_person_id = $delivery_id AND status='in_transit'"));
$delivered = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM delivery WHERE delivery_person_id = $delivery_id AND status='delivered'"));

$earnings = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(delivery_fee) as total FROM delivery WHERE delivery_person_id = $delivery_id AND status='delivered'"));
$total_earnings = $earnings['total'] ?? 0;
$completed_deliveries = $delivered['count'] ?? 0;

$current_delivery = mysqli_fetch_assoc(mysqli_query($conn, "SELECT d.*, dn.food_details, don.name as donor_name, dn.donation_id
    FROM delivery d 
    LEFT JOIN donation dn ON d.donation_id = dn.donation_id 
    LEFT JOIN donor don ON dn.donor_id = don.donor_id 
    WHERE d.delivery_person_id = $delivery_id AND d.status IN ('pending', 'in_transit') LIMIT 1"));

$history_sql = "SELECT d.*, dn.food_details, dn.quantity, don.name as donor_name, n.name as ngo_name, d.delivery_fee, d.delivery_time
    FROM delivery d 
    LEFT JOIN donation dn ON d.donation_id = dn.donation_id 
    LEFT JOIN donor don ON dn.donor_id = don.donor_id 
    LEFT JOIN ngo n ON dn.ngo_id = n.ngo_id 
    WHERE d.delivery_person_id = $delivery_id AND d.status = 'delivered'
    ORDER BY d.delivery_time DESC";
$history_result = mysqli_query($conn, $history_sql);

$message = '';
if(isset($_GET['status_updated'])) $message = '<div class="alert success">✓ Delivery status updated!</div>';
if(isset($_GET['profile_updated'])) $message = '<div class="alert success">✓ Profile updated!</div>';
if(isset($success_message)) $message = $success_message;
if(isset($error_message)) $message = $error_message;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SeVa Delivery Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', sans-serif; }
        body { background: #f4f7f2; }
        
        .navbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 15px 40px;
            background: white;
            box-shadow: 0 2px 15px rgba(0,0,0,0.08);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .logo { font-size: 2rem; font-weight: 700; background: linear-gradient(45deg, #0b4f3a, #2c9e63); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .user-menu { display: flex; align-items: center; gap: 20px; }
        
        .status-badge { display: flex; align-items: center; gap: 8px; padding: 6px 16px; background: #f0f7f0; border-radius: 40px; font-weight: 500; color: #2c9e63; }
        .status-dot { width: 10px; height: 10px; background: #2c9e63; border-radius: 50%; animation: pulse 2s infinite; }
        @keyframes pulse { 0%,100% { opacity: 1; } 50% { opacity: 0.5; } }
        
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
        
        .profile-info { display: flex; align-items: center; gap: 12px; padding: 6px 16px 6px 10px; background: #f0f7f0; border-radius: 40px; cursor: pointer; transition: 0.3s; }
        .profile-info:hover { background: #e0f0e0; transform: scale(1.02); }
        .profile-avatar { width: 38px; height: 38px; border-radius: 50%; object-fit: cover; border: 2px solid #2c9e63; }
        .user-name { font-weight: 600; color: #0b4f3a; }
        
        .main-container { display: flex; min-height: calc(100vh - 80px); }
        
        /* Circular Menu Sidebar */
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
        .menu-title { color: #0b4f3a; font-size: 1.2rem; font-weight: 600; margin-bottom: 30px; text-align: center; padding-bottom: 15px; border-bottom: 2px solid #e8f5e9; width: 100%; }
        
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
        .rotate-hint a { color: #e27c3d; text-decoration: none; }
        
        .main-content { flex: 1; padding: 40px; overflow-y: auto; }
        .content-section { display: none; animation: fadeIn 0.4s ease-out; }
        .content-section.active { display: block; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 15px;
            text-align: center;
            cursor: pointer;
            transition: 0.3s;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .stat-card:hover { transform: translateY(-5px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .stat-card i { font-size: 2.2rem; color: #2c9e63; margin-bottom: 10px; }
        .stat-card h3 { font-size: 1.8rem; color: #0b4f3a; }
        .stat-card p { color: #718096; }
        
        .earnings-card {
            background: linear-gradient(135deg, #FF9800, #F44336);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            color: white;
            cursor: pointer;
            transition: 0.3s;
        }
        .earnings-card:hover { transform: translateY(-3px); }
        .earnings-card h3 { font-size: 1.8rem; margin-top: 10px; }
        
        .card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
            flex-wrap: wrap;
        }
        .card-header h3 { color: #0b4f3a; }
        .btn {
            background: #2c9e63;
            color: white;
            padding: 8px 15px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
            text-decoration: none;
            display: inline-block;
            transition: 0.3s;
        }
        .btn:hover { background: #0b4f3a; }
        .compose-btn {
            background: #FF9800;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 20px;
            cursor: pointer;
            font-size: 12px;
            transition: 0.3s;
        }
        .compose-btn:hover { background: #f57c00; transform: scale(1.05); }
        
        /* Message Card Styles - Clickable & Attractive */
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
        .messages-list, .notifications-list {
            max-height: 350px;
            overflow-y: auto;
            padding: 15px;
        }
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
        .no-messages, .no-notifications { padding: 40px; text-align: center; color: #718096; }
        
        /* Table Styles - Properly Aligned */
        .table-wrapper {
            background: white;
            border-radius: 15px;
            overflow-x: auto;
            margin-top: 10px;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 600px;
        }
        .data-table th, .data-table td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        .data-table th {
            background: #f4f7f2;
            color: #0b4f3a;
            font-weight: 600;
            font-size: 14px;
        }
        .data-table td {
            color: #333;
            font-size: 13px;
        }
        .data-table tr:hover {
            background: #f8f9fa;
        }
        
        .status-badge-small {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-in_transit { background: #cce5ff; color: #004085; }
        .status-delivered { background: #d4edda; color: #155724; }
        
        .earning-amount { color: #FF9800; font-weight: bold; }
        
        .profile-card {
            background: white;
            border-radius: 20px;
            padding: 30px;
            max-width: 600px;
            margin: auto;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        .profile-img { text-align: center; margin-bottom: 25px; position: relative; }
        .profile-img img { width: 120px; height: 120px; border-radius: 50%; object-fit: cover; border: 4px solid #2c9e63; }
        .camera-btn {
            position: absolute;
            bottom: 5px;
            right: calc(50% - 65px);
            background: #2c9e63;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            cursor: pointer;
        }
        .profile-field { margin-bottom: 20px; }
        .profile-field label { font-weight: 600; color: #0b4f3a; display: block; margin-bottom: 8px; }
        .profile-field input, .profile-field textarea { width: 100%; padding: 12px; border: 2px solid #e2e8f0; border-radius: 10px; font-size: 14px; }
        .profile-field input[readonly] { background: #f8f9fa; }
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        .modal-content {
            background: white;
            border-radius: 15px;
            width: 90%;
            max-width: 500px;
            max-height: 80vh;
            overflow-y: auto;
        }
        .modal-header {
            padding: 15px 20px;
            background: linear-gradient(135deg, #0b4f3a, #2c9e63);
            color: white;
            border-radius: 15px 15px 0 0;
            display: flex;
            justify-content: space-between;
        }
        .modal-body { padding: 20px; }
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
        .no-data { text-align: center; padding: 40px; color: #718096; }
        
        .view-all-link {
            display: block;
            padding: 10px;
            text-align: center;
            color: #2c9e63;
            text-decoration: none;
            font-weight: 500;
            border-top: 1px solid #eee;
        }
        .view-all-link:hover { background: #f8f9fa; }
        
        .filter-buttons {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .filter-btn {
            background: #f4f7f2;
            padding: 6px 15px;
            border-radius: 20px;
            cursor: pointer;
            border: none;
            transition: 0.3s;
            font-size: 12px;
        }
        .filter-btn:hover, .filter-btn.active {
            background: #2c9e63;
            color: white;
        }
        
        @media (max-width: 900px) {
            .main-container { flex-direction: column; }
            .menu-sidebar { width: 100%; position: relative; top: 0; height: auto; }
            .circle-menu-container { width: 250px; height: 250px; }
            .menu-item { width: 70px; height: 70px; }
            .menu-item i { font-size: 22px; }
            .menu-item span { font-size: 9px; }
            .menu-center { width: 55px; height: 55px; font-size: 1.4rem; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .navbar { padding: 15px 20px; }
            .main-content { padding: 20px; }
        }
        
        @media (max-width: 600px) {
            .stats-grid { grid-template-columns: 1fr; }
            .card-header { flex-direction: column; gap: 10px; }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="logo">SeVa</div>
        <div class="user-menu">
            <div class="status-badge"><span class="status-dot"></span> Online</div>
            <div class="notification-bell" onclick="showSection('notifications', null)">
                <i class="fas fa-bell"></i>
                <?php if($totalUnread > 0): ?>
                    <span class="notification-count"><?php echo $totalUnread; ?></span>
                <?php endif; ?>
            </div>
            <div class="profile-info" onclick="showSection('profile', null)">
                <img src="<?php echo $profile_photo_small; ?>" class="profile-avatar" id="navbarAvatar">
                <span class="user-name"><?php echo htmlspecialchars($delivery_name); ?></span>
            </div>
        </div>
    </nav>

    <div class="main-container">
        <div class="menu-sidebar">
            <div class="menu-title">Delivery Navigation</div>
            <div class="circle-menu-container">
                <div class="circle-menu" id="circleMenu">
                    <div class="menu-item active" onclick="showSection('dashboard', this)" data-index="0">
                        <i class="fas fa-tachometer-alt"></i><span>Dashboard</span>
                    </div>
                    <div class="menu-item" onclick="showSection('deliveries', this)" data-index="1">
                        <i class="fas fa-tasks"></i><span>Deliveries</span>
                    </div>
                    <div class="menu-item" onclick="showSection('history', this)" data-index="2">
                        <i class="fas fa-history"></i><span>History</span>
                    </div>
                    <div class="menu-item" onclick="showSection('messages', this)" data-index="3">
                        <i class="fas fa-envelope"></i><span>Messages</span>
                    </div>
                    <div class="menu-item" onclick="showSection('notifications', this)" data-index="4">
                        <i class="fas fa-bell"></i><span>Notifs</span>
                    </div>
                    <div class="menu-item" onclick="showSection('profile', this)" data-index="5">
                        <i class="fas fa-user"></i><span>Profile</span>
                    </div>
                </div>
                <div class="menu-center" onclick="resetMenuRotation()">D</div>
            </div>
            <div class="rotate-hint"><i class="fas fa-sync-alt"></i> Click to rotate</div>
            <div class="rotate-hint" style="margin-top: 10px;">
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>

        <div class="main-content">
            <?php echo $message; ?>
            
            <!-- Dashboard Section -->
            <div id="dashboard-section" class="content-section active">
                <div class="stats-grid">
                    <div class="stat-card" onclick="showSection('deliveries', null)"><i class="fas fa-truck"></i><h3><?php echo $total_deliveries['count'] ?? 0; ?></h3><p>Total Deliveries</p></div>
                    <div class="stat-card" onclick="showSection('deliveries', null)"><i class="fas fa-clock"></i><h3><?php echo $pending_deliveries['count'] ?? 0; ?></h3><p>Pending</p></div>
                    <div class="stat-card" onclick="showSection('deliveries', null)"><i class="fas fa-road"></i><h3><?php echo $in_transit['count'] ?? 0; ?></h3><p>In Transit</p></div>
                    <div class="stat-card" onclick="showSection('history', null)"><i class="fas fa-check-circle"></i><h3><?php echo $delivered['count'] ?? 0; ?></h3><p>Delivered</p></div>
                </div>
                
                <div class="earnings-card" onclick="showSection('history', null)">
                    <i class="fas fa-rupee-sign"></i> Total Earnings
                    <h3>₹<?php echo number_format($total_earnings, 2); ?></h3>
                    <small>Click to view history</small>
                </div>
                
                <div style="margin-bottom: 20px; text-align: right;">
                    <button class="compose-btn" onclick="openComposeModal()"><i class="fas fa-plus"></i> Compose Message</button>
                </div>

                <!-- Messages Panel - Clickable Cards -->
                <div class="messages-panel">
                    <div class="messages-header" onclick="toggleMessagesList()">
                        <h3><i class="fas fa-envelope"></i> Recent Messages</h3>
                        <button style="background:none; border:none; color:white;"><i class="fas fa-chevron-down"></i></button>
                    </div>
                    <div class="messages-list" id="messagesList" style="display: none;">
                        <?php if(mysqli_num_rows($messages) > 0): ?>
                            <?php 
                            mysqli_data_seek($messages, 0);
                            $count = 0; 
                            while($msg = mysqli_fetch_assoc($messages)): 
                                if($count++ >= 5) break;
                            ?>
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
                            <a href="#" class="view-all-link" onclick="showSection('messages', null); return false;">View All Messages →</a>
                        <?php else: ?>
                            <div class="no-messages">📭 No messages yet</div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Notifications Panel - Clickable Cards -->
                <div class="notifications-panel">
                    <div class="notifications-header" onclick="toggleNotificationsList()">
                        <h3><i class="fas fa-bell"></i> Recent Notifications</h3>
                        <button style="background:none; border:none; color:white;"><i class="fas fa-chevron-down"></i></button>
                    </div>
                    <div class="notifications-list" id="notificationsList" style="display: none;">
                        <?php if(mysqli_num_rows($notifications) > 0): ?>
                            <?php 
                            mysqli_data_seek($notifications, 0);
                            $count = 0;
                            while($notif = mysqli_fetch_assoc($notifications)): 
                                if($count++ >= 5) break;
                            ?>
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
                            <a href="#" class="view-all-link" onclick="showSection('notifications', null); return false;">View All Notifications →</a>
                        <?php else: ?>
                            <div class="no-notifications">🔔 No notifications yet</div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <?php if($current_delivery): ?>
                <div class="card">
                    <div class="card-header">
                        <span><strong>Current Delivery #<?php echo $current_delivery['delivery_id']; ?></strong></span>
                        <span class="status-badge-small status-<?php echo $current_delivery['status']; ?>"><?php echo strtoupper($current_delivery['status']); ?></span>
                    </div>
                    <p><strong>🍽️ Food:</strong> <?php echo $current_delivery['food_details']; ?></p>
                    <p><strong>👤 Donor:</strong> <?php echo $current_delivery['donor_name']; ?></p>
                    <?php if($current_delivery['status'] == 'pending'): ?>
                        <a href="update_delivery_status.php?id=<?php echo $current_delivery['donation_id']; ?>&status=in_transit" class="btn" onclick="return confirm('Start this delivery?')">Start Delivery</a>
                    <?php elseif($current_delivery['status'] == 'in_transit'): ?>
                        <a href="update_delivery_status.php?id=<?php echo $current_delivery['donation_id']; ?>&status=delivered" class="btn" onclick="return confirm('Mark as delivered?')">Mark Delivered</a>
                    <?php endif; ?>
                </div>
                <?php else: ?>
                <div class="card">
                    <div class="no-data">🚚 No active deliveries</div>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Deliveries Section - Properly Aligned Table -->
            <div id="deliveries-section" class="content-section">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-tasks"></i> My Deliveries</h3>
                        <span class="status-badge-small status-pending">Total: <?php echo $total_deliveries['count'] ?? 0; ?></span>
                    </div>
                    <div class="table-wrapper">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Donor Name</th>
                                    <th>Food Items</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $deliveries = mysqli_query($conn, "SELECT d.*, dn.food_details, don.name as donor_name, dn.donation_id
                                    FROM delivery d 
                                    LEFT JOIN donation dn ON d.donation_id = dn.donation_id 
                                    LEFT JOIN donor don ON dn.donor_id = don.donor_id 
                                    WHERE d.delivery_person_id = $delivery_id ORDER BY d.delivery_id DESC");
                                if(mysqli_num_rows($deliveries) > 0):
                                    while($row = mysqli_fetch_assoc($deliveries)): ?>
                                    <tr>
                                        <td><strong>#<?php echo $row['delivery_id']; ?></strong></td>
                                        <td><?php echo htmlspecialchars($row['donor_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars(substr($row['food_details'] ?? 'N/A', 0, 40)); ?>...</td>
                                        <td>
                                            <span class="status-badge-small status-<?php echo $row['status']; ?>">
                                                <?php echo strtoupper($row['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if($row['status'] == 'pending'): ?>
                                                <a href="update_delivery_status.php?id=<?php echo $row['donation_id']; ?>&status=in_transit" class="btn" style="padding:5px 12px; font-size:12px;" onclick="return confirm('Start this delivery?')">Start</a>
                                            <?php elseif($row['status'] == 'in_transit'): ?>
                                                <a href="update_delivery_status.php?id=<?php echo $row['donation_id']; ?>&status=delivered" class="btn" style="padding:5px 12px; font-size:12px;" onclick="return confirm('Mark as delivered?')">Complete</a>
                                            <?php else: ?>
                                                <span class="status-badge-small status-delivered">✓ Completed</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endwhile; 
                                else: ?>
                                    <tr>
                                        <td colspan="5" class="no-data">No deliveries found</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- History Section - Properly Aligned Table -->
            <div id="history-section" class="content-section">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-history"></i> Delivery History & Earnings</h3>
                    </div>
                    <div style="margin-bottom: 20px; padding: 15px; background: #e8f5e9; border-radius: 10px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
                        <div><strong><i class="fas fa-rupee-sign"></i> Total Earnings:</strong></div>
                        <div><span style="font-size: 1.8rem; color: #FF9800; font-weight: bold;">₹<?php echo number_format($total_earnings, 2); ?></span></div>
                        <div><small> from <?php echo $completed_deliveries; ?> deliveries</small></div>
                    </div>
                    <?php if(mysqli_num_rows($history_result) > 0): ?>
                    <div class="table-wrapper">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Donor</th>
                                    <th>NGO</th>
                                    <th>Food</th>
                                    <th>Qty</th>
                                    <th>Earnings</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($row = mysqli_fetch_assoc($history_result)): ?>
                                <tr>
                                    <td><?php echo date('d M Y', strtotime($row['delivery_time'])); ?></td>
                                    <td><?php echo htmlspecialchars($row['donor_name'] ?? 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars($row['ngo_name'] ?? 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars(substr($row['food_details'] ?? 'N/A', 0, 30)); ?>...</td>
                                    <td><?php echo $row['quantity'] ?? 'N/A'; ?> kg</td>
                                    <td class="earning-amount">₹<?php echo number_format($row['delivery_fee'] ?? 0, 2); ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="no-data">No delivery history found</div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Messages Section - Clickable Cards -->
            <div id="messages-section" class="content-section">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px;">
                    <h1 style="color: #0b4f3a;"><i class="fas fa-envelope"></i> Messages</h1>
                    <button class="compose-btn" onclick="openComposeModal()"><i class="fas fa-plus"></i> Compose Message</button>
                </div>
                
                <div class="filter-buttons">
                    <button class="filter-btn active" onclick="filterMessages('all', this)">All Messages</button>
                    <button class="filter-btn" onclick="filterMessages('unread', this)">Unread</button>
                    <button class="filter-btn" onclick="filterMessages('read', this)">Read</button>
                </div>
                
                <div id="messagesContainer" style="max-height: 500px; overflow-y: auto;">
                    <?php 
                    mysqli_data_seek($messages, 0);
                    $allMessages = $messages;
                    if(mysqli_num_rows($allMessages) > 0):
                        while($msg = mysqli_fetch_assoc($allMessages)): ?>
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
                        <div class="no-messages" style="padding: 40px; text-align: center;">📭 No messages found</div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Notifications Section - Clickable Cards -->
            <div id="notifications-section" class="content-section">
                <h1 style="color: #0b4f3a; margin-bottom: 20px;"><i class="fas fa-bell"></i> Notifications</h1>
                
                <div class="filter-buttons">
                    <button class="filter-btn active" onclick="filterNotifications('all', this)">All</button>
                    <button class="filter-btn" onclick="filterNotifications('unread', this)">Unread</button>
                    <button class="filter-btn" onclick="filterNotifications('read', this)">Read</button>
                </div>
                
                <div id="notificationsContainer" style="max-height: 500px; overflow-y: auto;">
                    <?php 
                    mysqli_data_seek($notifications, 0);
                    $allNotifs = $notifications;
                    if(mysqli_num_rows($allNotifs) > 0):
                        while($notif = mysqli_fetch_assoc($allNotifs)): ?>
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
                        <div class="no-notifications" style="padding: 40px; text-align: center;">🔔 No notifications found</div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Profile Section -->
            <div id="profile-section" class="content-section">
                <div class="profile-card">
                    <div style="background: linear-gradient(135deg, #FF9800, #F44336); padding: 15px; border-radius: 10px; margin-bottom: 20px; color: white; text-align: center;">
                        <i class="fas fa-rupee-sign" style="font-size: 1.5rem;"></i>
                        <h3>Total Earnings</h3>
                        <h2 style="font-size: 2rem;">₹<?php echo number_format($total_earnings, 2); ?></h2>
                        <small>From <?php echo $completed_deliveries; ?> completed deliveries</small>
                    </div>
                    
                    <form method="POST" action="update_delivery_profile.php" enctype="multipart/form-data">
                        <div class="profile-img">
                            <img id="profileImage" src="<?php echo $profile_photo; ?>">
                            <div class="camera-btn" onclick="document.getElementById('photoInput').click()"><i class="fas fa-camera"></i></div>
                            <input type="file" name="photo" id="photoInput" style="display:none" onchange="previewImage(this)">
                        </div>
                        <div class="profile-field"><label>Full Name</label><input type="text" name="name" value="<?php echo htmlspecialchars($profile['name']); ?>"></div>
                        <div class="profile-field"><label>Email</label><input type="email" name="email" value="<?php echo htmlspecialchars($profile['email'] ?? ''); ?>"></div>
                        <div class="profile-field"><label>Phone Number</label><input type="text" name="contact" value="<?php echo htmlspecialchars($profile['contact'] ?? ''); ?>"></div>
                        <div class="profile-field"><label>Vehicle Number</label><input type="text" name="vehicle_no" value="<?php echo htmlspecialchars($profile['vehicle_no'] ?? ''); ?>"></div>
                        <div class="profile-field"><label>Address</label><textarea name="address" rows="3"><?php echo htmlspecialchars($profile['address'] ?? ''); ?></textarea></div>
                        <button type="submit" class="btn" style="width:100%;">Update Profile</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Compose Message Modal -->
    <div id="composeModal" class="modal">
        <div class="modal-content">
            <div class="modal-header"><h3>Compose Message</h3><button class="close-modal" onclick="closeComposeModal()">&times;</button></div>
            <div class="modal-body">
                <form method="POST">
                    <div class="compose-form-group">
                        <label>Send To</label>
                        <select name="receiver_type" required>
                            <option value="ngo">NGO</option>
                            <option value="donor">Donor</option>
                        </select>
                    </div>
                    <div class="compose-form-group">
                        <label>Select Recipient</label>
                        <select name="receiver_id" required>
                            <option value="">-- Select --</option>
                            <?php 
                            $ngos = mysqli_query($conn, "SELECT ngo_id, name FROM ngo");
                            while($n = mysqli_fetch_assoc($ngos)): ?>
                            <option value="<?php echo $n['ngo_id']; ?>"><?php echo htmlspecialchars($n['name']); ?> (NGO)</option>
                            <?php endwhile; ?>
                            <?php 
                            $donors = mysqli_query($conn, "SELECT donor_id, name FROM donor");
                            while($d = mysqli_fetch_assoc($donors)): ?>
                            <option value="<?php echo $d['donor_id']; ?>"><?php echo htmlspecialchars($d['name']); ?> (Donor)</option>
                            <?php endwhile; ?>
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

    <!-- Message View Modal -->
    <div id="messageModal" class="modal">
        <div class="modal-content">
            <div class="modal-header"><h3 id="msgSubject"></h3><button class="close-modal" onclick="closeMessageModal()">&times;</button></div>
            <div class="modal-body">
                <p><strong>From:</strong> <span id="msgSender"></span></p>
                <p><strong>Date:</strong> <span id="msgDate"></span></p>
                <hr>
                <p id="msgBody" style="white-space: pre-wrap;"></p>
            </div>
        </div>
    </div>

    <!-- Notification View Modal -->
    <div id="notificationModal" class="modal">
        <div class="modal-content">
            <div class="modal-header"><h3 id="notifTitle"></h3><button class="close-modal" onclick="closeNotificationModal()">&times;</button></div>
            <div class="modal-body">
                <p><strong>Date:</strong> <span id="notifDate"></span></p>
                <hr>
                <p id="notifBody" style="white-space: pre-wrap;"></p>
            </div>
        </div>
    </div>

    <script>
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
            var list = document.getElementById('messagesList');
            if(list) list.style.display = list.style.display === 'none' ? 'block' : 'none';
        }
        
        function toggleNotificationsList() {
            var list = document.getElementById('notificationsList');
            if(list) list.style.display = list.style.display === 'none' ? 'block' : 'none';
        }
        
        function openComposeModal() { document.getElementById('composeModal').style.display = 'flex'; }
        function closeComposeModal() { document.getElementById('composeModal').style.display = 'none'; }
        
        function viewMessage(id, subject, message, sender, date) {
            document.getElementById('msgSubject').innerHTML = subject;
            document.getElementById('msgSender').innerHTML = sender;
            document.getElementById('msgDate').innerHTML = date;
            document.getElementById('msgBody').innerHTML = message;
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
            document.getElementById('notifBody').innerHTML = message;
            document.getElementById('notificationModal').style.display = 'flex';
            
            fetch('mark_notification_read.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'notification_id=' + id
            });
        }
        
        function closeMessageModal() { document.getElementById('messageModal').style.display = 'none'; }
        function closeNotificationModal() { document.getElementById('notificationModal').style.display = 'none'; }
        
        function filterMessages(status, btn) {
            var cards = document.querySelectorAll('#messagesContainer .message-card');
            var btns = document.querySelectorAll('#messages-section .filter-btn');
            for(var i = 0; i < btns.length; i++) btns[i].classList.remove('active');
            btn.classList.add('active');
            for(var i = 0; i < cards.length; i++) {
                if(status === 'all') cards[i].style.display = '';
                else if(status === 'unread') cards[i].style.display = cards[i].getAttribute('data-read') == '0' ? '' : 'none';
                else cards[i].style.display = cards[i].getAttribute('data-read') == '1' ? '' : 'none';
            }
        }
        
        function filterNotifications(status, btn) {
            var cards = document.querySelectorAll('#notificationsContainer .notification-card');
            var btns = document.querySelectorAll('#notifications-section .filter-btn');
            for(var i = 0; i < btns.length; i++) btns[i].classList.remove('active');
            btn.classList.add('active');
            for(var i = 0; i < cards.length; i++) {
                if(status === 'all') cards[i].style.display = '';
                else if(status === 'unread') cards[i].style.display = cards[i].getAttribute('data-read') == '0' ? '' : 'none';
                else cards[i].style.display = cards[i].getAttribute('data-read') == '1' ? '' : 'none';
            }
        }
        
        function showSection(section, element) {
            // Update circular menu rotation and active state
            if(element && element.classList && element.classList.contains('menu-item')) {
                var index = parseInt(element.getAttribute('data-index'));
                if(!isNaN(index)) rotateToTop(index);
                for(var i = 0; i < menuItems.length; i++) menuItems[i].classList.remove('active');
                element.classList.add('active');
            } else if(element && element.classList && element.classList.contains('profile-info')) {
                for(var i = 0; i < menuItems.length; i++) menuItems[i].classList.remove('active');
                menuItems[5].classList.add('active');
                rotateToTop(5);
            } else if(section === 'notifications') {
                for(var i = 0; i < menuItems.length; i++) menuItems[i].classList.remove('active');
                menuItems[4].classList.add('active');
                rotateToTop(4);
            } else if(section === 'messages') {
                for(var i = 0; i < menuItems.length; i++) menuItems[i].classList.remove('active');
                menuItems[3].classList.add('active');
                rotateToTop(3);
            } else if(section === 'history') {
                for(var i = 0; i < menuItems.length; i++) menuItems[i].classList.remove('active');
                menuItems[2].classList.add('active');
                rotateToTop(2);
            } else if(section === 'deliveries') {
                for(var i = 0; i < menuItems.length; i++) menuItems[i].classList.remove('active');
                menuItems[1].classList.add('active');
                rotateToTop(1);
            } else if(section === 'dashboard') {
                for(var i = 0; i < menuItems.length; i++) menuItems[i].classList.remove('active');
                menuItems[0].classList.add('active');
                rotateToTop(0);
            }
            
            // Show section
            var sections = document.querySelectorAll('.content-section');
            for(var i = 0; i < sections.length; i++) sections[i].classList.remove('active');
            var target = document.getElementById(section + '-section');
            if(target) target.classList.add('active');
        }
        
        function previewImage(input) {
            if(input.files && input.files[0]) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('profileImage').src = e.target.result;
                    document.getElementById('navbarAvatar').src = e.target.result;
                };
                reader.readAsDataURL(input.files[0]);
            }
        }
        
        // Initialize circular menu
        positionMenuItems();
        window.addEventListener('resize', positionMenuItems);
        
        window.onclick = function(event) {
            if(event.target.classList.contains('modal')) event.target.style.display = 'none';
        }
    </script>
</body>
</html>
