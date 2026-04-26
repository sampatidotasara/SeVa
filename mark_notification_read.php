<?php
session_start();
include "db.php";
include "message_handler.php";

$user_type = '';
$user_id = 0;

if(isset($_SESSION['donor_id'])) {
    $user_type = 'donor';
    $user_id = $_SESSION['donor_id'];
} elseif(isset($_SESSION['ngo_id'])) {
    $user_type = 'ngo';
    $user_id = $_SESSION['ngo_id'];
} elseif(isset($_SESSION['delivery_id'])) {
    $user_type = 'delivery';
    $user_id = $_SESSION['delivery_id'];
}

if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['notification_id'])) {
    $messageHandler = new MessageHandler($conn);
    $result = $messageHandler->markNotificationAsRead($_POST['notification_id'], $user_type, $user_id);
    echo json_encode(['success' => $result]);
} else {
    echo json_encode(['success' => false]);
}
?>
