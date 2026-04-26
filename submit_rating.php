<?php
session_start();
include "db.php";

$data = json_decode(file_get_contents('php://input'), true);
$delivery_id = $data['delivery_id'] ?? 0;
$rating = $data['rating'] ?? 0;

if($delivery_id && $rating) {
    $check = mysqli_query($conn, "SELECT * FROM ratings WHERE delivery_id = $delivery_id");
    if(mysqli_num_rows($check) > 0) {
        mysqli_query($conn, "UPDATE ratings SET rating = $rating WHERE delivery_id = $delivery_id");
    } else {
        mysqli_query($conn, "INSERT INTO ratings (delivery_id, rating, delivery_person_id) VALUES ($delivery_id, $rating, {$_SESSION['delivery_id']})");
    }
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false]);
}
?>
