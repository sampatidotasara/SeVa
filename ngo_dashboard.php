<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include "db.php";
include "message_handler.php";

// Check if NGO is logged in
if(!isset($_SESSION['ngo_id'])){
    header("Location: ngo_login.html");
    exit();
}

$ngo_id = $_SESSION['ngo_id'];
$ngo_name = $_SESSION['ngo_name'];

// Initialize message handler
$messageHandler = new MessageHandler($conn);
$unreadCount = $messageHandler->getUnreadCount('ngo', $ngo_id);
$messages = $messageHandler->getUserMessages('ngo', $ngo_id, 5);
$notifications = $messageHandler->getNotifications('ngo', $ngo_id, 5);

// Send message
if(isset($_POST['send_message'])) {
    $receiver_type = $_POST['receiver_type'];
    $receiver_id = intval($_POST['receiver_id']);
    $subject = mysqli_real_escape_string($conn, $_POST['subject']);
    $message_text = mysqli_real_escape_string($conn, $_POST['message']);
    
    $messageHandler->sendMessage([
        'sender_type' => 'ngo',
        'sender_id' => $ngo_id,
        'receiver_type' => $receiver_type,
        'receiver_id' => $receiver_id,
        'donation_id' => null,
        'message_type' => 'notification',
        'subject' => $subject,
        'message' => $message_text,
        'priority' => 'normal'
    ]);
    echo "<script>alert('Message sent!'); window.location.href='ngo_dashboard.php';</script>";
}

// Handle feedback submission
if(isset($_POST['submit_feedback'])) {
    $delivery_id = intval($_POST['delivery_id']);
    $rating = intval($_POST['rating']);
    $comments = mysqli_real_escape_string($conn, $_POST['comments']);
    
    $check_feedback = mysqli_query($conn, "SELECT feedback_id FROM feedback WHERE delivery_id = $delivery_id");
    if(mysqli_num_rows($check_feedback) == 0) {
        $insert_feedback = "INSERT INTO feedback (delivery_id, rating, comments) VALUES ($delivery_id, $rating, '$comments')";
        if(mysqli_query($conn, $insert_feedback)) {
            $feedback_message = '<div class="alert success"><i class="fas fa-check-circle"></i> Thank you for your feedback!</div>';
        } else {
            $feedback_message = '<div class="alert error"><i class="fas fa-exclamation-triangle"></i> Error submitting feedback.</div>';
        }
    } else {
        $feedback_message = '<div class="alert error"><i class="fas fa-exclamation-triangle"></i> Feedback already submitted for this delivery.</div>';
    }
}

// Get NGO profile with location
$profile_sql = "SELECT * FROM ngo WHERE ngo_id = '$ngo_id'";
$profile_result = mysqli_query($conn, $profile_sql);
$profile = mysqli_fetch_assoc($profile_result);

// Set default values for profile fields
$profile['name'] = $profile['name'] ?? '';
$profile['email'] = $profile['email'] ?? '';
$profile['contact'] = $profile['contact'] ?? '';
$profile['location'] = $profile['location'] ?? '';
$profile['phone'] = $profile['phone'] ?? '';
$profile['contact_person'] = $profile['contact_person'] ?? '';
$profile['registration_no'] = $profile['registration_no'] ?? '';
$profile['photo'] = $profile['photo'] ?? '';
$profile['latitude'] = $profile['latitude'] ?? null;
$profile['longitude'] = $profile['longitude'] ?? null;

// Set profile photo path
$profile_photo = !empty($profile['photo']) && file_exists('uploads/' . $profile['photo']) ? 'uploads/' . $profile['photo'] : 'https://via.placeholder.com/40?text=NGO';
$profile_photo_large = !empty($profile['photo']) && file_exists('uploads/' . $profile['photo']) ? 'uploads/' . $profile['photo'] : 'https://via.placeholder.com/150?text=NGO';

// Get stats
$stats_sql = "SELECT 
    COUNT(*) as total_donations,
    SUM(CASE WHEN status = 'pending' AND (ngo_id IS NULL OR ngo_id = 0) THEN 1 ELSE 0 END) as available,
    SUM(CASE WHEN status = 'accepted' OR status = 'in_transit' OR status = 'picked_up' THEN 1 ELSE 0 END) as accepted,
    SUM(CASE WHEN status = 'completed' OR status = 'delivered' THEN 1 ELSE 0 END) as completed
    FROM donation WHERE ngo_id = '$ngo_id' OR (ngo_id IS NULL AND status = 'pending')";
$stats_result = mysqli_query($conn, $stats_sql);
$stats = mysqli_fetch_assoc($stats_result);

// Get available donations with location
$available_sql = "SELECT d.*, don.name as donor_name, don.address, don.contact, don.latitude, don.longitude
                  FROM donation d 
                  LEFT JOIN donor don ON d.donor_id = don.donor_id 
                  WHERE (d.ngo_id IS NULL OR d.ngo_id = 0 OR d.ngo_id = '') AND d.status = 'pending'
                  ORDER BY d.donation_date DESC";
$available_result = mysqli_query($conn, $available_sql);

// Get active deliveries
$accepted_sql = "SELECT d.*, 
                 don.name as donor_name, 
                 don.contact as donor_contact, 
                 don.address as donor_address,
                 del.delivery_id,
                 del.status as delivery_status, 
                 del.delivery_person_id, 
                 dp.name as delivery_person_name,
                 dp.contact as delivery_person_contact,
                 dp.vehicle_no
                  FROM donation d 
                  LEFT JOIN donor don ON d.donor_id = don.donor_id
                  LEFT JOIN delivery del ON d.donation_id = del.donation_id
                  LEFT JOIN delivery_personnel dp ON del.delivery_person_id = dp.delivery_id
                  WHERE d.ngo_id = '$ngo_id' AND d.status IN ('accepted', 'in_transit', 'picked_up')
                  ORDER BY 
                    CASE d.status 
                        WHEN 'in_transit' THEN 1
                        WHEN 'picked_up' THEN 2
                        WHEN 'accepted' THEN 3
                        ELSE 4
                    END,
                    d.donation_date DESC";
$accepted_result = mysqli_query($conn, $accepted_sql);

// Get history with feedback status
$history_sql = "SELECT d.*, don.name as donor_name, 
                del.delivery_id, del.status as delivery_status, del.delivery_time,
                dp.name as delivery_person_name,
                f.rating, f.comments, f.feedback_id
                FROM donation d 
                LEFT JOIN donor don ON d.donor_id = don.donor_id
                LEFT JOIN delivery del ON d.donation_id = del.donation_id
                LEFT JOIN delivery_personnel dp ON del.delivery_person_id = dp.delivery_id
                LEFT JOIN feedback f ON del.delivery_id = f.delivery_id
                WHERE d.ngo_id = '$ngo_id' AND d.status IN ('completed', 'delivered')
                ORDER BY d.donation_date DESC";
$history_result = mysqli_query($conn, $history_sql);

// Get donors for messaging
$donor_query = mysqli_query($conn, "SELECT donor_id, name FROM donor");

// Profile update message
$profile_message = '';
if(isset($_GET['profile_updated'])){
    $profile_message = '<div class="alert success"><i class="fas fa-check-circle"></i> Profile updated successfully!</div>';
}
if(isset($_GET['accepted'])){
    $profile_message = '<div class="alert success"><i class="fas fa-check-circle"></i> Donation accepted successfully! A delivery partner will be assigned.</div>';
}
if(isset($feedback_message)){
    $profile_message = $feedback_message;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SeVa NGO Dashboard</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Roboto, system-ui, sans-serif; }
        body { background: #f4f7f2; }

        .navbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 15px 40px;
            background: white;
            box-shadow: 0 2px 15px rgba(0,0,0,0.08);
        }
        .logo { font-size: 2rem; font-weight: 700; background: linear-gradient(45deg, #0b4f3a, #2c9e63); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .user-menu { display: flex; align-items: center; gap: 20px; }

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

        .profile-info {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 6px 16px 6px 10px;
            background: #f0f7f0;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.3s;
        }
        .profile-info:hover { background: #e0f0e0; transform: scale(1.02); }
        .profile-avatar { width: 38px; height: 38px; border-radius: 50%; object-fit: cover; border: 2px solid #2c9e63; }
        .user-name { font-weight: 600; color: #0b4f3a; }

        .main-container { display: flex; min-height: calc(100vh - 80px); }

        .menu-sidebar {
            width: 300px;
            background: white;
            padding: 30px 20px;
            box-shadow: 2px 0 15px rgba(0,0,0,0.05);
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .menu-title { color: #0b4f3a; font-size: 1.2rem; font-weight: 600; margin-bottom: 30px; text-align: center; padding-bottom: 15px; border-bottom: 2px solid #e8f5e9; width: 100%; }

        .circle-menu-container {
            position: relative;
            width: 260px;
            height: 260px;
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
            width: 90px;
            height: 90px;
            border-radius: 50%;
            background: white;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 5px;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            border: 3px solid transparent;
            color: #2d3748;
        }
        .menu-item i { font-size: 28px; color: #2c9e63; transition: all 0.3s; }
        .menu-item span { font-size: 12px; font-weight: 500; text-align: center; }
        .menu-item:hover { transform: scale(1.1); box-shadow: 0 12px 25px rgba(44, 158, 99, 0.3); border-color: #2c9e63; }
        .menu-item.active {
            background: linear-gradient(135deg, #2c9e63, #0b4f3a);
            color: white;
            box-shadow: 0 10px 25px rgba(44, 158, 99, 0.4);
            border: 3px solid #feb47b;
        }
        .menu-item.active i { color: white; }
        .menu-item.active span { color: white; }

        .menu-center {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #2c9e63, #0b4f3a);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 1.5rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            border: 3px solid white;
            z-index: 10;
            cursor: pointer;
        }

        .main-content { flex: 1; padding: 40px; overflow-y: auto; }
        .content-section { display: none; animation: fadeIn 0.4s ease-out; }
        .content-section.active { display: block; }

        .welcome-section {
            margin-bottom: 30px;
            background: linear-gradient(135deg, #0b4f3a, #2c9e63);
            padding: 30px;
            border-radius: 15px;
            color: white;
        }
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 15px;
            text-align: center;
            transition: transform 0.3s;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            cursor: pointer;
        }
        .stat-card:hover { transform: translateY(-5px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .stat-card i { font-size: 2.2rem; color: #2c9e63; margin-bottom: 10px; }
        .stat-card h3 { font-size: 1.8rem; color: #0b4f3a; }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 30px 0 20px;
        }
        .section-header h2 {
            color: #0b4f3a;
            font-size: 1.5rem;
            padding-left: 15px;
            position: relative;
        }
        .section-header h2::before {
            content: '';
            position: absolute;
            left: 0;
            top: 50%;
            transform: translateY(-50%);
            width: 5px;
            height: 30px;
            background: #2c9e63;
            border-radius: 5px;
        }
        .view-all {
            color: #2c9e63;
            text-decoration: none;
            font-weight: 500;
            padding: 8px 16px;
            background: #e8f5e9;
            border-radius: 20px;
            transition: 0.3s;
            cursor: pointer;
        }
        .view-all:hover { background: #2c9e63; color: white; }

        .donation-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }
        .donation-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            border-left: 5px solid #2c9e63;
            transition: 0.3s;
        }
        .donation-card:hover { transform: translateX(5px); }
        .donation-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        .donation-id { font-weight: bold; color: #0b4f3a; }
        .status {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            display: inline-block;
        }
        .status.pending { background: #fff3cd; color: #856404; }
        .status.accepted { background: #cce5ff; color: #004085; }
        .status.completed { background: #d4edda; color: #155724; }
        .status.in_transit { background: #fff3cd; color: #856404; }
        .status.picked_up { background: #e3f2fd; color: #1976d2; }
        .status.delivered { background: #d4edda; color: #155724; }

        .action-btn {
            padding: 8px 16px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            margin-top: 10px;
            margin-right: 8px;
        }
        .accept-btn { background: #2c9e63; color: white; }
        .accept-btn:hover { background: #0b4f3a; }
        .feedback-btn { background: #FF9800; color: white; }
        .feedback-btn:hover { background: #f57c00; }
        .view-feedback-btn { background: #9c27b0; color: white; }
        .view-feedback-btn:hover { background: #7b1fa2; }

        .map-btn, .view-map-btn {
            background: #2196F3;
            color: white;
            padding: 6px 12px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 12px;
            margin: 2px;
        }
        .btn {
            background: #2c9e63;
            color: white;
            padding: 8px 15px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            text-decoration: none;
            display: inline-block;
        }
        .btn:hover { background: #0b4f3a; }

        .table-container {
            background: white;
            padding: 20px;
            border-radius: 15px;
            overflow-x: auto;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 12px 10px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        th { background: #f4f7f2; color: #0b4f3a; }

        /* Message Card Styles */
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
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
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
        .no-messages, .no-notifications { 
            padding: 40px; 
            text-align: center; 
            color: #718096; 
        }
        
        .compose-btn {
            background: #FF9800;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 20px;
            cursor: pointer;
            font-size: 12px;
        }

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
            position: relative;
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
        .compose-form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #0b4f3a;
        }
        .compose-form-group input, .compose-form-group select, .compose-form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 8px;
        }
        .compose-submit-btn {
            background: #2c9e63;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            width: 100%;
        }

        .profile-card {
            background: white;
            padding: 30px;
            border-radius: 20px;
            max-width: 600px;
            margin: auto;
        }
        .profile-image-container {
            text-align: center;
            margin-bottom: 25px;
            position: relative;
        }
        .profile-image-container img {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid #2c9e63;
        }
        .camera-icon {
            position: absolute;
            bottom: 10px;
            right: calc(50% - 75px);
            background: #2c9e63;
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            cursor: pointer;
        }
        .profile-field { margin-bottom: 20px; }
        .profile-field label {
            font-weight: 600;
            color: #0b4f3a;
            display: block;
            margin-bottom: 8px;
        }
        .profile-field input {
            width: 100%;
            padding: 12px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
        }
        .profile-field input[readonly] { background: #f8f9fa; }
        .profile-actions {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }
        .edit-profile-btn, .save-profile-btn, .cancel-edit-btn, .logout-btn {
            padding: 12px 25px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            flex: 1;
            text-align: center;
            text-decoration: none;
        }
        .edit-profile-btn { background: #2c9e63; color: white; }
        .save-profile-btn { background: #2196F3; color: white; display: none; }
        .cancel-edit-btn { background: #f44336; color: white; display: none; }
        .logout-btn { background: #e27c3d; color: white; }

        .no-data { text-align: center; color: #718096; padding: 40px; }
        .update-location-btn {
            background: #FF9800;
            color: white;
            padding: 8px 16px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            margin-top: 10px;
        }
        .alert {
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .alert.success {
            background: #d4edda;
            color: #155724;
            border-left: 3px solid #28a745;
        }
        .alert.error {
            background: #f8d7da;
            color: #721c24;
            border-left: 3px solid #dc3545;
        }

        .rating-stars {
            display: flex;
            gap: 10px;
            margin: 10px 0;
        }
        .rating-star {
            font-size: 30px;
            cursor: pointer;
            color: #ddd;
            transition: 0.3s;
        }
        .rating-star:hover, .rating-star.active {
            color: #FFD700;
        }
        .feedback-view {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 8px;
            margin-top: 10px;
        }
        .feedback-rating {
            color: #FFD700;
            font-size: 16px;
        }

        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        @media (max-width: 768px) {
            .donation-grid { grid-template-columns: 1fr; }
            .main-container { flex-direction: column; }
            .menu-sidebar { width: 100%; }
        }
    </style>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
</head>
<body>
    <nav class="navbar">
        <div class="logo">SeVa</div>
        <div class="user-menu">
            <div class="notification-bell" onclick="openNotifications()">
                <i class="fas fa-bell"></i>
                <?php if($unreadCount > 0): ?>
                    <span class="notification-count"><?php echo $unreadCount; ?></span>
                <?php endif; ?>
            </div>
            <div class="profile-info" onclick="showSection('profile')">
                <img src="<?php echo $profile_photo; ?>" alt="Profile" class="profile-avatar" id="navbarAvatar">
                <span class="user-name"><?php echo htmlspecialchars($ngo_name); ?></span>
            </div>
        </div>
    </nav>

    <div class="main-container">
        <div class="menu-sidebar">
            <div class="menu-title">NGO Navigation</div>
            <div class="circle-menu-container">
                <div class="circle-menu" id="circleMenu">
                    <div class="menu-item active" onclick="showSection('dashboard', this)" data-index="0"><i class="fas fa-tachometer-alt"></i><span>Dashboard</span></div>
                    <div class="menu-item" onclick="showSection('available', this)" data-index="1"><i class="fas fa-hand-holding-heart"></i><span>Available</span></div>
                    <div class="menu-item" onclick="showSection('deliveries', this)" data-index="2"><i class="fas fa-truck"></i><span>Active</span></div>
                    <div class="menu-item" onclick="showSection('history', this)" data-index="3"><i class="fas fa-history"></i><span>History</span></div>
                    <div class="menu-item" onclick="showSection('messages', this)" data-index="4"><i class="fas fa-envelope"></i><span>Messages</span><?php if($unreadCount > 0): ?><span style="position: absolute; top: -5px; right: -5px; background: #f44336; color: white; font-size: 10px; padding: 2px 5px; border-radius: 50%;"><?php echo $unreadCount; ?></span><?php endif; ?></div>
                    <div class="menu-item" onclick="showSection('notifications', this)" data-index="5"><i class="fas fa-bell"></i><span>Notifs</span></div>
                    <div class="menu-item" onclick="showSection('profile', this)" data-index="6"><i class="fas fa-user"></i><span>Profile</span></div>
                </div>
                <div class="menu-center" onclick="resetMenuRotation()">N</div>
            </div>
            <p style="color: #718096; font-size: 0.9rem; margin-top: 30px; text-align: center;"><i class="fas fa-sync-alt"></i> Click to rotate</p>
        </div>

        <div class="main-content">
            <!-- Dashboard Section -->
            <div id="dashboard-section" class="content-section active">
                <div class="welcome-section"><h1>Welcome, <?php echo htmlspecialchars($ngo_name); ?>!</h1><p>Together we can fight hunger</p></div>
                <?php echo $profile_message; ?>

                <div style="margin-bottom: 20px; text-align: right;"><button class="compose-btn" onclick="openComposeModal()"><i class="fas fa-plus"></i> Compose Message</button></div>

                <!-- Messages Panel -->
                <div class="messages-panel">
                    <div class="messages-header" onclick="toggleMessagesList()"><h3><i class="fas fa-envelope"></i> Recent Messages</h3><button class="toggle-messages"><i class="fas fa-chevron-down"></i></button></div>
                    <div class="messages-list" id="messagesList" style="display: none;">
                        <?php if(mysqli_num_rows($messages) > 0): ?>
                            <?php $count = 0; while($msg = mysqli_fetch_assoc($messages)): if($count++ >= 5) break; ?>
                            <div class="message-card <?php echo $msg['is_read'] ? 'read' : 'unread'; ?>" onclick="viewMessage(<?php echo $msg['message_id']; ?>, '<?php echo addslashes($msg['subject']); ?>', '<?php echo addslashes($msg['message']); ?>', '<?php echo addslashes($msg['sender_name']); ?>', '<?php echo $msg['created_at']; ?>')">
                                <div class="message-header">
                                    <span class="message-sender"><i class="fas fa-user"></i> <?php echo htmlspecialchars($msg['sender_name']); ?></span>
                                    <span class="message-date"><?php echo date('d M Y, h:i A', strtotime($msg['created_at'])); ?></span>
                                </div>
                                <div class="message-subject">📧 <?php echo htmlspecialchars($msg['subject']); ?></div>
                                <div class="message-preview"><?php echo htmlspecialchars(substr($msg['message'], 0, 80)); ?>...</div>
                                <div class="message-status <?php echo $msg['is_read'] ? 'status-read' : 'status-unread'; ?>">
                                    <?php echo $msg['is_read'] ? '✓ Read' : '● New'; ?>
                                </div>
                            </div>
                            <?php endwhile; ?>
                            <div style="padding: 10px; text-align: center;"><a href="#" onclick="showSection('messages'); return false;">View All Messages →</a></div>
                        <?php else: ?><div class="no-messages">No messages yet</div><?php endif; ?>
                    </div>
                </div>

                <!-- Notifications Panel -->
                <div class="notifications-panel">
                    <div class="notifications-header" onclick="toggleNotificationsList()"><h3><i class="fas fa-bell"></i> Recent Notifications</h3><button class="toggle-messages"><i class="fas fa-chevron-down"></i></button></div>
                    <div class="notifications-list" id="notificationsList" style="display: none;">
                        <?php if(mysqli_num_rows($notifications) > 0): ?>
                            <?php $count = 0; while($notif = mysqli_fetch_assoc($notifications)): if($count++ >= 5) break; ?>
                            <div class="notification-card <?php echo $notif['is_read'] ? 'read' : 'unread'; ?>" onclick="viewNotification(<?php echo $notif['notification_id']; ?>, '<?php echo addslashes($notif['title']); ?>', '<?php echo addslashes($notif['message']); ?>', '<?php echo $notif['created_at']; ?>')">
                                <div class="notification-header">
                                    <span class="notification-title"><i class="fas fa-bell"></i> <?php echo htmlspecialchars($notif['title']); ?></span>
                                    <span class="notification-date"><?php echo date('d M Y, h:i A', strtotime($notif['created_at'])); ?></span>
                                </div>
                                <div class="notification-preview"><?php echo htmlspecialchars(substr($notif['message'], 0, 80)); ?>...</div>
                                <div class="message-status <?php echo $notif['is_read'] ? 'status-read' : 'status-unread'; ?>">
                                    <?php echo $notif['is_read'] ? '✓ Read' : '● New'; ?>
                                </div>
                            </div>
                            <?php endwhile; ?>
                            <div style="padding: 10px; text-align: center;"><a href="#" onclick="showSection('notifications'); return false;">View All Notifications →</a></div>
                        <?php else: ?><div class="no-notifications">No notifications yet</div><?php endif; ?>
                    </div>
                </div>

                <div class="stats-container">
                    <div class="stat-card" onclick="showSection('history')"><i class="fas fa-hand-holding-heart"></i><h3><?php echo $stats['total_donations'] ?? 0; ?></h3><p>Total Donations</p></div>
                    <div class="stat-card" onclick="showSection('available')"><i class="fas fa-clock"></i><h3><?php echo $stats['available'] ?? 0; ?></h3><p>Available</p></div>
                    <div class="stat-card" onclick="showSection('deliveries')"><i class="fas fa-check-circle"></i><h3><?php echo $stats['accepted'] ?? 0; ?></h3><p>Active Deliveries</p></div>
                    <div class="stat-card" onclick="showSection('history')"><i class="fas fa-truck"></i><h3><?php echo $stats['completed'] ?? 0; ?></h3><p>Completed</p></div>
                </div>

                <div class="section-header"><h2>Recent Available Donations</h2><div class="view-all" onclick="showSection('available')">View All</div></div>
                <div class="donation-grid">
                    <?php $count = 0; if($available_result && mysqli_num_rows($available_result) > 0): mysqli_data_seek($available_result, 0); while($row = mysqli_fetch_assoc($available_result)): if($count++ >= 2) break; ?>
                    <div class="donation-card">
                        <div class="donation-header"><span class="donation-id">#<?php echo $row['donation_id']; ?></span><span class="status pending">Available</span></div>
                        <p><strong>🍽️ Food:</strong> <?php echo htmlspecialchars(substr($row['food_details'], 0, 50)); ?>...</p>
                        <p><strong>⚖️ Quantity:</strong> <?php echo $row['quantity']; ?> kg</p>
                        <p><strong>👤 Donor:</strong> <?php echo htmlspecialchars($row['donor_name']); ?></p>
                        <p><strong>📍 Address:</strong> <?php echo htmlspecialchars(substr($row['address'], 0, 50)); ?>...</p>
                        <button class="action-btn accept-btn" onclick="acceptDonation(<?php echo $row['donation_id']; ?>)"><i class="fas fa-check"></i> Accept</button>
                        <?php if($row['latitude'] && $row['longitude'] && $row['latitude'] != 0 && $row['longitude'] != 0): ?>
                        <button class="map-btn" onclick="showDonorLocation(<?php echo $row['latitude']; ?>, <?php echo $row['longitude']; ?>, '<?php echo addslashes($row['donor_name']); ?>')"><i class="fas fa-map-marker-alt"></i> View on Map</button>
                        <?php endif; ?>
                    </div>
                    <?php endwhile; else: ?><div class="no-data" style="grid-column: span 2;">No available donations at the moment</div><?php endif; ?>
                </div>

                <!-- NGO Location Map Card -->
                <div class="section-header" style="margin-top: 30px;"><h2>Your NGO Location</h2></div>
                <div style="background: white; border-radius: 15px; padding: 20px; height: 400px;">
                    <div id="ngoLocationMap" style="height: 100%; width: 100%; border-radius: 10px;"></div>
                    <?php if(!$profile['latitude'] || !$profile['longitude'] || $profile['latitude'] == 0 || $profile['longitude'] == 0): ?>
                    <div style="text-align: center; margin-top: 15px;"><button class="update-location-btn" onclick="showSection('profile')"><i class="fas fa-map-marker-alt"></i> Update NGO Location in Profile</button></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Available Donations Section -->
            <div id="available-section" class="content-section">
                <div class="section-header"><h2>Available Donations</h2></div>
                <div class="table-container">
                    <?php if($available_result && mysqli_num_rows($available_result) > 0): mysqli_data_seek($available_result, 0); ?>
                    <table>
                        <thead><tr><th>ID</th><th>Food</th><th>Qty</th><th>Donor</th><th>Location</th><th>Map</th><th>Action</th></tr></thead>
                        <tbody><?php while($row = mysqli_fetch_assoc($available_result)): ?>
                        <tr>
                            <td>#<?php echo $row['donation_id']; ?></td>
                            <td><?php echo htmlspecialchars(substr($row['food_details'], 0, 30)); ?>...</td>
                            <td><?php echo $row['quantity']; ?> kg</td>
                            <td><?php echo htmlspecialchars($row['donor_name']); ?><br><small><?php echo $row['contact']; ?></small></td>
                            <td><?php echo htmlspecialchars(substr($row['address'], 0, 30)); ?>...</td>
                            <td><?php if($row['latitude'] && $row['longitude'] && $row['latitude'] != 0 && $row['longitude'] != 0): ?><button class="map-btn" onclick="showDonorLocation(<?php echo $row['latitude']; ?>, <?php echo $row['longitude']; ?>, '<?php echo addslashes($row['donor_name']); ?>')"><i class="fas fa-map-marker-alt"></i> Map</button><?php else: ?><span style="color:#999;">No location</span><?php endif; ?></td>
                            <td><button class="action-btn accept-btn" onclick="acceptDonation(<?php echo $row['donation_id']; ?>)">Accept</button></td>
                        </tr>
                        <?php endwhile; ?></tbody>
                    </table>
                    <?php else: ?><div class="no-data">No available donations</div><?php endif; ?>
                </div>
            </div>

            <!-- Active Deliveries Section - Removed NGO Map column -->
            <div id="deliveries-section" class="content-section">
                <div class="section-header"><h2>Active Deliveries</h2></div>
                <div class="table-container">
                    <?php if($accepted_result && mysqli_num_rows($accepted_result) > 0): ?>
                    <table>
                        <thead><tr><th>ID</th><th>Food</th><th>Donor</th><th>Delivery Partner</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php while($row = mysqli_fetch_assoc($accepted_result)): ?>
                            <tr>
                                <td>#<?php echo $row['donation_id']; ?></td>
                                <td><?php echo htmlspecialchars(substr($row['food_details'], 0, 30)); ?>...</td>
                                <td><?php echo htmlspecialchars($row['donor_name']); ?><br><small>📞 <?php echo $row['donor_contact']; ?></small></td>
                                <td><?php if($row['delivery_person_name']): ?><strong><?php echo htmlspecialchars($row['delivery_person_name']); ?></strong><br><small>📞 <?php echo $row['delivery_person_contact']; ?></small><br><small>🚗 <?php echo $row['vehicle_no']; ?></small><?php else: ?><span style="color:#FF9800;">Assigning...</span><?php endif; ?></td>
                                <td><span class="status <?php echo $row['status']; ?>"><?php echo ucfirst(str_replace('_', ' ', $row['status'])); ?></span></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                    <?php else: ?><div class="no-data">No active deliveries</div><?php endif; ?>
                </div>
            </div>

            <!-- History Section with Feedback -->
            <div id="history-section" class="content-section">
                <div class="section-header"><h2>Donation History</h2></div>
                <div class="table-container">
                    <?php if($history_result && mysqli_num_rows($history_result) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Food</th>
                                <th>Donor</th>
                                <th>Delivery Partner</th>
                                <th>Delivery Time</th>
                                <th>Status</th>
                                <th>Feedback</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($row = mysqli_fetch_assoc($history_result)): ?>
                            <tr>
                                <td><?php echo date('d M Y', strtotime($row['donation_date'])); ?></td>
                                <td><?php echo htmlspecialchars(substr($row['food_details'], 0, 30)); ?>...</td>
                                <td><?php echo htmlspecialchars($row['donor_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['delivery_person_name'] ?? 'Not Assigned'); ?></td>
                                <td><?php echo $row['delivery_time'] ? date('d M Y, h:i A', strtotime($row['delivery_time'])) : '-'; ?></td>
                                <td><span class="status <?php echo $row['status']; ?>"><?php echo ucfirst($row['status']); ?></span></td>
                                <td>
                                    <?php if($row['feedback_id']): ?>
                                        <div class="feedback-view">
                                            <div class="feedback-rating">
                                                <?php for($i=1; $i<=5; $i++): ?>
                                                    <i class="fas fa-star<?php echo $i <= $row['rating'] ? '' : '-o'; ?>" style="color: <?php echo $i <= $row['rating'] ? '#FFD700' : '#ddd'; ?>"></i>
                                                <?php endfor; ?>
                                            </div>
                                            <small><?php echo htmlspecialchars(substr($row['comments'], 0, 50)); ?></small>
                                        </div>
                                    <?php else: ?>
                                        <span style="color: #999;">No feedback yet</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if($row['delivery_id'] && !$row['feedback_id']): ?>
                                        <button class="action-btn feedback-btn" onclick="openFeedbackModal(<?php echo $row['delivery_id']; ?>)">
                                            <i class="fas fa-star"></i> Give Feedback
                                        </button>
                                    <?php elseif($row['feedback_id']): ?>
                                        <button class="action-btn view-feedback-btn" onclick="viewFeedbackDetails(<?php echo $row['rating']; ?>, '<?php echo addslashes($row['comments']); ?>')">
                                            <i class="fas fa-eye"></i> View Feedback
                                        </button>
                                    <?php else: ?>
                                        <span style="color: #999;">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                    <?php else: ?><div class="no-data">No history found</div><?php endif; ?>
                </div>
            </div>

            <!-- Messages Section - Improved Card Layout -->
            <div id="messages-section" class="content-section">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px;">
                    <h1 style="color: #0b4f3a;"><i class="fas fa-envelope"></i> All Messages</h1>
                    <button class="compose-btn" onclick="openComposeModal()"><i class="fas fa-plus"></i> Compose Message</button>
                </div>
                
                <div class="filter-buttons" style="display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap;">
                    <button class="btn" style="padding:6px 15px; font-size:12px;" onclick="filterMessagesCard('all', this)">All Messages</button>
                    <button class="btn" style="padding:6px 15px; font-size:12px;" onclick="filterMessagesCard('unread', this)">Unread</button>
                    <button class="btn" style="padding:6px 15px; font-size:12px;" onclick="filterMessagesCard('read', this)">Read</button>
                </div>
                
                <div id="messagesContainer" style="max-height: 500px; overflow-y: auto;">
                    <?php $allMessages = $messageHandler->getUserMessages('ngo', $ngo_id, 50); if(mysqli_num_rows($allMessages) > 0): ?>
                        <?php while($msg = mysqli_fetch_assoc($allMessages)): ?>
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
                        <div class="no-messages">📭 No messages found</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Notifications Section - Improved Card Layout -->
            <div id="notifications-section" class="content-section">
                <h1 style="color: #0b4f3a; margin-bottom: 20px;"><i class="fas fa-bell"></i> All Notifications</h1>
                
                <div class="filter-buttons" style="display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap;">
                    <button class="btn" style="padding:6px 15px; font-size:12px;" onclick="filterNotificationsCard('all', this)">All</button>
                    <button class="btn" style="padding:6px 15px; font-size:12px;" onclick="filterNotificationsCard('unread', this)">Unread</button>
                    <button class="btn" style="padding:6px 15px; font-size:12px;" onclick="filterNotificationsCard('read', this)">Read</button>
                </div>
                
                <div id="notificationsContainer" style="max-height: 500px; overflow-y: auto;">
                    <?php $allNotifs = $messageHandler->getNotifications('ngo', $ngo_id, 50); if(mysqli_num_rows($allNotifs) > 0): ?>
                        <?php while($notif = mysqli_fetch_assoc($allNotifs)): ?>
                        <div class="notification-card <?php echo $notif['is_read'] ? 'read' : 'unread'; ?>" data-read="<?php echo $notif['is_read']; ?>" onclick="viewNotification(<?php echo $notif['notification_id']; ?>, '<?php echo addslashes($notif['title']); ?>', '<?php echo addslashes($notif['message']); ?>', '<?php echo $notif['created_at']; ?>')">
                            <div class="notification-header">
                                <span class="notification-title"><i class="fas fa-bell"></i> <?php echo htmlspecialchars($notif['title']); ?></span>
                                <span class="notification-date"><i class="far fa-clock"></i> <?php echo date('d M Y, h:i A', strtotime($notif['created_at'])); ?></span>
                            </div>
                            <div class="notification-preview"><?php echo htmlspecialchars(substr($notif['message'], 0, 100)); ?>...</div>
                            <div class="message-status <?php echo $notif['is_read'] ? 'status-read' : 'status-unread'; ?>">
                                <?php echo $notif['is_read'] ? '<i class="fas fa-check-circle"></i> Read' : '<i class="fas fa-circle"></i> New'; ?>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="no-notifications">🔔 No notifications found</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Profile Section -->
            <div id="profile-section" class="content-section">
                <?php echo $profile_message; ?>
                <div class="section-header"><h2>My Profile</h2></div>
                <div class="profile-card">
                    <form method="POST" action="update_ngo_profile.php" enctype="multipart/form-data">
                        <div class="profile-image-container"><img id="profileImage" src="<?php echo $profile_photo_large; ?>" alt="Profile Photo"><div class="camera-icon" onclick="document.getElementById('photoInput').click()"><i class="fas fa-camera"></i></div><input type="file" name="photo" id="photoInput" style="display: none;" accept="image/*" onchange="previewImage(this)"></div>
                        <div class="profile-field"><label>NGO Name</label><input type="text" name="name" id="profileName" value="<?php echo htmlspecialchars($profile['name']); ?>" readonly></div>
                        <div class="profile-field"><label>Registration Number</label><input type="text" name="registration_no" id="profileRegNo" value="<?php echo htmlspecialchars($profile['registration_no']); ?>" readonly></div>
                        <div class="profile-field"><label>Contact Person</label><input type="text" name="contact_person" id="profileContactPerson" value="<?php echo htmlspecialchars($profile['contact_person']); ?>" readonly></div>
                        <div class="profile-field"><label>Phone</label><input type="text" name="phone" id="profilePhone" value="<?php echo htmlspecialchars($profile['phone']); ?>" readonly></div>
                        <div class="profile-field"><label>Contact (Alternate)</label><input type="text" name="contact" id="profileContact" value="<?php echo htmlspecialchars($profile['contact']); ?>" readonly></div>
                        <div class="profile-field"><label>Email</label><input type="email" name="email" id="profileEmail" value="<?php echo htmlspecialchars($profile['email']); ?>" readonly></div>
                        <div class="profile-field"><label>Location Address</label><input type="text" name="location" id="profileLocation" value="<?php echo htmlspecialchars($profile['location']); ?>" readonly></div>
                        <div class="profile-field"><label>Latitude</label><input type="text" name="latitude" id="profileLat" value="<?php echo htmlspecialchars($profile['latitude']); ?>" readonly></div>
                        <div class="profile-field"><label>Longitude</label><input type="text" name="longitude" id="profileLng" value="<?php echo htmlspecialchars($profile['longitude']); ?>" readonly></div>
                        <div class="profile-actions"><button type="button" class="edit-profile-btn" id="editBtn" onclick="enableEditing()"><i class="fas fa-edit"></i> Edit Profile</button><button type="submit" class="save-profile-btn" id="saveBtn"><i class="fas fa-save"></i> Save Changes</button><button type="button" class="cancel-edit-btn" id="cancelBtn" onclick="cancelEditing()"><i class="fas fa-times"></i> Cancel</button><a href="logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a></div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Modals -->
    <div id="composeModal" class="modal"><div class="modal-content"><div class="modal-header"><h3>Compose Message</h3><button class="close-modal" onclick="closeComposeModal()">&times;</button></div><div class="modal-body"><form method="POST" action=""><div class="compose-form-group"><label>Send To</label><select name="receiver_type" required><option value="donor">Donor</option><option value="delivery">Delivery Partner</option></select></div><div class="compose-form-group"><label>Select Recipient</label><select name="receiver_id" required><option value="">-- Select --</option><?php $donor_query = mysqli_query($conn, "SELECT donor_id, name FROM donor"); while($donor = mysqli_fetch_assoc($donor_query)): ?><option value="<?php echo $donor['donor_id']; ?>"><?php echo htmlspecialchars($donor['name']); ?> (Donor)</option><?php endwhile; ?><?php $delivery_query = mysqli_query($conn, "SELECT delivery_id, name FROM delivery_personnel"); while($delivery = mysqli_fetch_assoc($delivery_query)): ?><option value="<?php echo $delivery['delivery_id']; ?>"><?php echo htmlspecialchars($delivery['name']); ?> (Delivery)</option><?php endwhile; ?></select></div><div class="compose-form-group"><label>Subject</label><input type="text" name="subject" required></div><div class="compose-form-group"><label>Message</label><textarea name="message" rows="5" required></textarea></div><input type="hidden" name="send_message" value="1"><button type="submit" class="compose-submit-btn">Send Message</button></form></div></div></div>

    <div id="feedbackModal" class="modal"><div class="modal-content"><div class="modal-header"><h3><i class="fas fa-star"></i> Submit Feedback</h3><button class="close-modal" onclick="closeFeedbackModal()">&times;</button></div><div class="modal-body"><form method="POST" action=""><input type="hidden" name="delivery_id" id="feedback_delivery_id"><div class="compose-form-group"><label>Rating</label><div class="rating-stars" id="ratingStars"><i class="fas fa-star rating-star" data-rating="1" onclick="setRating(1)"></i><i class="fas fa-star rating-star" data-rating="2" onclick="setRating(2)"></i><i class="fas fa-star rating-star" data-rating="3" onclick="setRating(3)"></i><i class="fas fa-star rating-star" data-rating="4" onclick="setRating(4)"></i><i class="fas fa-star rating-star" data-rating="5" onclick="setRating(5)"></i></div><input type="hidden" name="rating" id="feedback_rating" required></div><div class="compose-form-group"><label>Comments</label><textarea name="comments" id="feedback_comments" rows="4" placeholder="Share your experience with this delivery..." required></textarea></div><button type="submit" name="submit_feedback" class="compose-submit-btn">Submit Feedback</button></form></div></div></div>

    <div id="viewFeedbackModal" class="modal"><div class="modal-content"><div class="modal-header"><h3><i class="fas fa-star"></i> Feedback Details</h3><button class="close-modal" onclick="closeViewFeedbackModal()">&times;</button></div><div class="modal-body"><div class="compose-form-group"><label>Rating</label><div id="viewRatingStars" style="font-size: 24px;"></div></div><div class="compose-form-group"><label>Comments</label><p id="viewComments" style="background: #f8f9fa; padding: 12px; border-radius: 8px;"></p></div></div></div></div>

    <div id="mapModal" class="modal"><div class="modal-content"><div class="modal-header"><h3 id="locationTitle">Location Map</h3><button class="close-modal" onclick="closeMap()">&times;</button></div><div class="modal-body"><div id="routeMap"></div></div></div></div>

    <div id="messageModal" class="modal"><div class="modal-content"><div class="modal-header"><h3 id="msgSubject"></h3><button class="close-modal" onclick="closeMessageModal()">&times;</button></div><div class="modal-body"><p><strong>From:</strong> <span id="msgSender"></span></p><p><strong>Date:</strong> <span id="msgDate"></span></p><hr><p id="msgBody" style="white-space: pre-wrap;"></p></div></div></div>

    <div id="notificationModal" class="modal"><div class="modal-content"><div class="modal-header"><h3 id="notifTitle"></h3><button class="close-modal" onclick="closeNotificationModal()">&times;</button></div><div class="modal-body"><p><strong>Date:</strong> <span id="notifDate"></span></p><hr><p id="notifBody" style="white-space: pre-wrap;"></p></div></div></div>

    <script>
        let currentMap = null;
        let ngoMap = null;
        let ngoMapInitialized = false;
        let currentRating = 0;
        
        const ngoLat = "<?php echo $profile['latitude']; ?>";
        const ngoLng = "<?php echo $profile['longitude']; ?>";
        const ngoName = "<?php echo addslashes($profile['name']); ?>";
        const ngoAddress = "<?php echo addslashes($profile['location']); ?>";
        
        function initNGOLocationMap() {
            const mapContainer = document.getElementById('ngoLocationMap');
            if(!mapContainer || ngoMapInitialized) return;
            if(ngoLat && ngoLng && ngoLat != 0 && ngoLng != 0 && ngoLat != 'null' && ngoLng != 'null' && ngoLat != '' && ngoLng != '') {
                setTimeout(function() {
                    if(ngoMap) ngoMap.remove();
                    var latNum = parseFloat(ngoLat);
                    var lngNum = parseFloat(ngoLng);
                    ngoMap = L.map('ngoLocationMap').setView([latNum, lngNum], 15);
                    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap contributors' }).addTo(ngoMap);
                    const ngoIcon = L.divIcon({ html: '<div style="background: #2c9e63; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 20px;"><i class="fas fa-building"></i></div>', iconSize: [40, 40] });
                    L.marker([latNum, lngNum], { icon: ngoIcon }).addTo(ngoMap).bindPopup('<b>' + ngoName + '</b><br>' + ngoAddress + '<br>📍 Your NGO Location').openPopup();
                    ngoMapInitialized = true;
                }, 100);
            } else {
                mapContainer.innerHTML = '<div style="display: flex; align-items: center; justify-content: center; height: 100%; flex-direction: column;"><i class="fas fa-map-marker-alt" style="font-size: 50px; color: #ccc; margin-bottom: 15px;"></i><p style="color: #999;">No location set. Please update your profile with location coordinates.</p><button class="update-location-btn" onclick="showSection(\'profile\')">Update Location</button></div>';
            }
        }
        
        function showDonorLocation(lat, lng, name) {
            var latNum = parseFloat(lat);
            var lngNum = parseFloat(lng);
            if(isNaN(latNum) || isNaN(lngNum) || latNum == 0 || lngNum == 0) { alert('Location coordinates not available.'); return; }
            document.getElementById('locationTitle').innerHTML = name + "'s Pickup Location";
            document.getElementById('mapModal').style.display = 'flex';
            setTimeout(function() {
                if(currentMap) currentMap.remove();
                currentMap = L.map('routeMap').setView([latNum, lngNum], 15);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(currentMap);
                var customIcon = L.divIcon({ html: '<div style="background: #2196F3; width: 35px; height: 35px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white;"><i class="fas fa-user"></i></div>', iconSize: [35, 35] });
                L.marker([latNum, lngNum], { icon: customIcon }).addTo(currentMap).bindPopup('<b>' + name + '</b><br>📍 Pickup Location').openPopup();
            }, 100);
        }
        
        function showNGOLocation() {
            if(!ngoLat || !ngoLng || ngoLat == 0 || ngoLng == 0 || ngoLat == 'null' || ngoLng == 'null') { alert('NGO location not set. Please update your profile with location coordinates.'); return; }
            var latNum = parseFloat(ngoLat);
            var lngNum = parseFloat(ngoLng);
            document.getElementById('locationTitle').innerHTML = ngoName + " (Your NGO Location)";
            document.getElementById('mapModal').style.display = 'flex';
            setTimeout(function() {
                if(currentMap) currentMap.remove();
                currentMap = L.map('routeMap').setView([latNum, lngNum], 15);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(currentMap);
                var customIcon = L.divIcon({ html: '<div style="background: #2c9e63; width: 35px; height: 35px; border-radius: 50%; display: flex; align-items: center; justify-content; center; color: white;"><i class="fas fa-building"></i></div>', iconSize: [35, 35] });
                L.marker([latNum, lngNum], { icon: customIcon }).addTo(currentMap).bindPopup('<b>' + ngoName + '</b><br>' + ngoAddress + '<br>🏢 NGO Location').openPopup();
            }, 100);
        }
        
        function closeMap() { document.getElementById('mapModal').style.display = 'none'; if(currentMap) { currentMap.remove(); currentMap = null; } }
        function acceptDonation(id) { if(confirm('Accept this donation?')) window.location.href = 'accept_donation.php?id=' + id; }
        function toggleMessagesList() { var list = document.getElementById('messagesList'); if(list) list.style.display = list.style.display === 'none' ? 'block' : 'none'; }
        function toggleNotificationsList() { var list = document.getElementById('notificationsList'); if(list) list.style.display = list.style.display === 'none' ? 'block' : 'none'; }
        function openNotifications() { showSection('notifications'); }
        function openComposeModal() { document.getElementById('composeModal').style.display = 'flex'; }
        function closeComposeModal() { document.getElementById('composeModal').style.display = 'none'; }
        
        function openFeedbackModal(deliveryId) {
            document.getElementById('feedback_delivery_id').value = deliveryId;
            document.getElementById('feedback_rating').value = '';
            document.getElementById('feedback_comments').value = '';
            currentRating = 0;
            var stars = document.querySelectorAll('.rating-star');
            stars.forEach(function(star) { star.style.color = '#ddd'; });
            document.getElementById('feedbackModal').style.display = 'flex';
        }
        
        function closeFeedbackModal() { document.getElementById('feedbackModal').style.display = 'none'; }
        
        function setRating(rating) {
            currentRating = rating;
            document.getElementById('feedback_rating').value = rating;
            var stars = document.querySelectorAll('.rating-star');
            stars.forEach(function(star, index) {
                if(index < rating) star.style.color = '#FFD700';
                else star.style.color = '#ddd';
            });
        }
        
        function viewFeedbackDetails(rating, comments) {
            var starsHtml = '';
            for(var i = 1; i <= 5; i++) {
                if(i <= rating) starsHtml += '<i class="fas fa-star" style="color: #FFD700; font-size: 24px;"></i> ';
                else starsHtml += '<i class="far fa-star" style="color: #ddd; font-size: 24px;"></i> ';
            }
            document.getElementById('viewRatingStars').innerHTML = starsHtml;
            document.getElementById('viewComments').innerHTML = comments;
            document.getElementById('viewFeedbackModal').style.display = 'flex';
        }
        
        function closeViewFeedbackModal() { document.getElementById('viewFeedbackModal').style.display = 'none'; }
        
        function viewMessage(id, subject, message, sender, date) {
            document.getElementById('msgSubject').innerHTML = subject;
            document.getElementById('msgSender').innerHTML = sender;
            document.getElementById('msgDate').innerHTML = date;
            document.getElementById('msgBody').innerHTML = message;
            document.getElementById('messageModal').style.display = 'flex';
            fetch('mark_message_read.php', { method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: 'message_id=' + id });
        }
        function closeMessageModal() { document.getElementById('messageModal').style.display = 'none'; }
        
        function viewNotification(id, title, message, date) {
            document.getElementById('notifTitle').innerHTML = title;
            document.getElementById('notifDate').innerHTML = date;
            document.getElementById('notifBody').innerHTML = message;
            document.getElementById('notificationModal').style.display = 'flex';
            fetch('mark_notification_read.php', { method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: 'notification_id=' + id });
        }
        function closeNotificationModal() { document.getElementById('notificationModal').style.display = 'none'; }
        
        function filterMessagesCard(status, btn) {
            var cards = document.querySelectorAll('#messagesContainer .message-card');
            var btns = document.querySelectorAll('#messages-section .btn');
            for(var i = 0; i < btns.length; i++) btns[i].classList.remove('active');
            btn.classList.add('active');
            for(var i = 0; i < cards.length; i++) {
                if(status === 'all') cards[i].style.display = '';
                else if(status === 'unread') cards[i].style.display = cards[i].getAttribute('data-read') == '0' ? '' : 'none';
                else cards[i].style.display = cards[i].getAttribute('data-read') == '1' ? '' : 'none';
            }
        }
        
        function filterNotificationsCard(status, btn) {
            var cards = document.querySelectorAll('#notificationsContainer .notification-card');
            var btns = document.querySelectorAll('#notifications-section .btn');
            for(var i = 0; i < btns.length; i++) btns[i].classList.remove('active');
            btn.classList.add('active');
            for(var i = 0; i < cards.length; i++) {
                if(status === 'all') cards[i].style.display = '';
                else if(status === 'unread') cards[i].style.display = cards[i].getAttribute('data-read') == '0' ? '' : 'none';
                else cards[i].style.display = cards[i].getAttribute('data-read') == '1' ? '' : 'none';
            }
        }
        
        function enableEditing() {
            var fields = ['profileName', 'profileRegNo', 'profileContactPerson', 'profilePhone', 'profileContact', 'profileEmail', 'profileLocation', 'profileLat', 'profileLng'];
            for(var i = 0; i < fields.length; i++) { var f = document.getElementById(fields[i]); if(f) f.readOnly = false; }
            document.getElementById('editBtn').style.display = 'none';
            document.getElementById('saveBtn').style.display = 'block';
            document.getElementById('cancelBtn').style.display = 'block';
        }
        function cancelEditing() { location.reload(); }
        function previewImage(input) { if(input.files && input.files[0]) { var reader = new FileReader(); reader.onload = function(e) { document.getElementById('profileImage').src = e.target.result; document.getElementById('navbarAvatar').src = e.target.result; }; reader.readAsDataURL(input.files[0]); } }
        
        function showSection(section, element) {
            if(element && element.classList && element.classList.contains('menu-item')) {
                var index = parseInt(element.dataset.index);
                if(!isNaN(index)) { var anglePerItem = 360 / menuItems.length; circleMenu.style.transform = 'rotate(' + (-(index * anglePerItem)) + 'deg)'; }
                for(var i = 0; i < menuItems.length; i++) menuItems[i].classList.remove('active');
                element.classList.add('active');
            } else if(element && element.classList && element.classList.contains('profile-info')) {
                for(var i = 0; i < menuItems.length; i++) menuItems[i].classList.remove('active');
                menuItems[6].classList.add('active');
                var anglePerItem = 360 / menuItems.length; circleMenu.style.transform = 'rotate(' + (-(6 * anglePerItem)) + 'deg)';
            }
            var sections = document.querySelectorAll('.content-section');
            for(var i = 0; i < sections.length; i++) sections[i].classList.remove('active');
            var target = document.getElementById(section + '-section');
            if(target) target.classList.add('active');
            if(section === 'dashboard') { setTimeout(function() { if(!ngoMapInitialized) initNGOLocationMap(); }, 100); }
        }
        
        function resetMenuRotation() { circleMenu.style.transform = 'rotate(0deg)'; }
        
        var circleMenu = document.getElementById('circleMenu');
        var menuItems = document.querySelectorAll('.menu-item');
        var radius = 100, centerX = 130, centerY = 130, itemSize = 90;
        function positionMenuItems() { for(var i = 0; i < menuItems.length; i++) { var item = menuItems[i]; var angle = (2 * Math.PI * i / menuItems.length) - Math.PI / 2; item.style.left = (centerX + radius * Math.cos(angle) - itemSize / 2) + 'px'; item.style.top = (centerY + radius * Math.sin(angle) - itemSize / 2) + 'px'; } }
        positionMenuItems();
        window.addEventListener('resize', positionMenuItems);
        document.addEventListener('DOMContentLoaded', function() { initNGOLocationMap(); });
        window.onclick = function(event) { var modal = document.getElementById('mapModal'); if(event.target == modal) closeMap(); if(event.target.classList && event.target.classList.contains('modal')) event.target.style.display = 'none'; }
    </script>
</body>
</html>
