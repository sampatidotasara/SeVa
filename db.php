<?php
$servername = "localhost";
$username = "seva_user";
$password = "123456";
$dbname = "seva";

// Create connection
$conn = mysqli_connect($servername, $username, $password, $dbname);

// Check connection
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

// Set charset
mysqli_set_charset($conn, "utf8");

// Uncomment for testing
// echo "Connected successfully";
?>
