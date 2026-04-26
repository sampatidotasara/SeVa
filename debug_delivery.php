<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "Step 1: Starting debug...<br>";

session_start();
echo "Step 2: Session started<br>";

include "db.php";
echo "Step 3: Database included<br>";

// Check connection
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}
echo "Step 4: Database connected<br>";

// Check if session exists
if(!isset($_SESSION['delivery_id'])){
    echo "Step 5: No session - redirecting to login<br>";
    header("Location: delivery_login.html");
    exit();
}
echo "Step 5: Session exists - ID: " . $_SESSION['delivery_id'] . "<br>";

$delivery_id = $_SESSION['delivery_id'];
$delivery_name = $_SESSION['delivery_name'];
echo "Step 6: Delivery name: " . $delivery_name . "<br>";

// Test simple query
$test_sql = "SELECT * FROM delivery_person WHERE delivery_person_id = $delivery_id";
$test_result = mysqli_query($conn, $test_sql);
if (!$test_result) {
    die("Error in test query: " . mysqli_error($conn));
}
echo "Step 7: Test query successful<br>";

echo "<h3>All steps completed successfully!</h3>";
?>
