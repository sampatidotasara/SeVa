<?php
session_start();
include "db.php";

$data = json_decode(file_get_contents('php://input'), true);
$lat = $data['lat'] ?? 0;
$lng = $data['lng'] ?? 0;
$delivery_id = $data['delivery_id'] ?? 0;

if($lat && $lng && $delivery_id) {
    $sql = "INSERT INTO sos_alerts (delivery_id, latitude, longitude) VALUES ($delivery_id, $lat, $lng)";
    mysqli_query($conn, $sql);
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false]);
}
?>
