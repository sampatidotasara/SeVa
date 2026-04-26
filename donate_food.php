<?php

include "db.php";

$donor_id = $_POST['donor_id'];
$ngo_id = $_POST['ngo_id'];
$food = $_POST['food_details'];
$quantity = $_POST['quantity'];

$sql = "INSERT INTO donation(donor_id,ngo_id,food_details,quantity,status)
VALUES('$donor_id','$ngo_id','$food','$quantity','Pending')";

if(mysqli_query($conn,$sql)){
    echo "Donation submitted successfully";
}else{
    echo "Error";
}

?>
