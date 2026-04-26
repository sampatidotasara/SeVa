<?php
session_start();
include "db.php";

if (!isset($_SESSION['admin_id'])) {
    exit();
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$sql = "SELECT d.*, dp.name as partner_name, dp.contact as partner_contact, dp.vehicle_no,
        dn.food_details, dn.quantity, dn.donation_date,
        don.name as donor_name, don.address as donor_address, don.contact as donor_contact,
        n.name as ngo_name, n.location as ngo_location
        FROM delivery d
        LEFT JOIN delivery_personnel dp ON d.delivery_person_id = dp.delivery_id
        LEFT JOIN donation dn ON d.donation_id = dn.donation_id
        LEFT JOIN donor don ON dn.donor_id = don.donor_id
        LEFT JOIN ngo n ON dn.ngo_id = n.ngo_id
        WHERE d.delivery_id = $id";

$result = mysqli_query($conn, $sql);
$row = mysqli_fetch_assoc($result);

if($row):
?>
<style>
.detail-row { margin-bottom: 10px; padding: 8px; background: #f8f9fa; border-radius: 8px; }
.detail-label { font-weight: 600; color: #0b4f3a; width: 150px; display: inline-block; }
.badge { padding: 4px 10px; border-radius: 20px; font-size: 0.85rem; display: inline-block; }
.badge.pending { background: #fff3cd; color: #856404; }
.badge.in_transit { background: #cce5ff; color: #004085; }
.badge.delivered { background: #d4edda; color: #155724; }
.badge.cancelled { background: #f8d7da; color: #721c24; }
</style>
<div style="padding: 10px;">
    <div class="detail-row"><span class="detail-label">Delivery ID:</span> #<?php echo $row['delivery_id']; ?></div>
    <div class="detail-row"><span class="detail-label">Status:</span> <span class="badge <?php echo $row['status']; ?>"><?php echo ucfirst($row['status']); ?></span></div>
    
    <h4 style="margin: 15px 0 10px; color: #0b4f3a;">Donation Details</h4>
    <div class="detail-row"><span class="detail-label">Food:</span> <?php echo nl2br(htmlspecialchars($row['food_details'])); ?></div>
    <div class="detail-row"><span class="detail-label">Quantity:</span> <?php echo $row['quantity']; ?> kg</div>
    <div class="detail-row"><span class="detail-label">Donation Date:</span> <?php echo date('d M Y', strtotime($row['donation_date'])); ?></div>
    
    <h4 style="margin: 15px 0 10px; color: #0b4f3a;">Pickup Location (Donor)</h4>
    <div class="detail-row"><span class="detail-label">Name:</span> <?php echo htmlspecialchars($row['donor_name']); ?></div>
    <div class="detail-row"><span class="detail-label">Address:</span> <?php echo nl2br(htmlspecialchars($row['donor_address'])); ?></div>
    <div class="detail-row"><span class="detail-label">Contact:</span> <?php echo htmlspecialchars($row['donor_contact']); ?></div>
    
    <h4 style="margin: 15px 0 10px; color: #0b4f3a;">Dropoff Location (NGO)</h4>
    <div class="detail-row"><span class="detail-label">Name:</span> <?php echo htmlspecialchars($row['ngo_name']); ?></div>
    <div class="detail-row"><span class="detail-label">Location:</span> <?php echo htmlspecialchars($row['ngo_location']); ?></div>
    
    <h4 style="margin: 15px 0 10px; color: #0b4f3a;">Delivery Partner</h4>
    <div class="detail-row"><span class="detail-label">Name:</span> <?php echo htmlspecialchars($row['partner_name']); ?></div>
    <div class="detail-row"><span class="detail-label">Vehicle:</span> <?php echo htmlspecialchars($row['vehicle_no']); ?></div>
    <div class="detail-row"><span class="detail-label">Contact:</span> <?php echo htmlspecialchars($row['partner_contact']); ?></div>
    <div class="detail-row"><span class="detail-label">Pickup Time:</span> <?php echo $row['pickup_time'] ? date('d M Y h:i A', strtotime($row['pickup_time'])) : 'Not scheduled'; ?></div>
    <div class="detail-row"><span class="detail-label">Delivery Time:</span> <?php echo $row['delivery_time'] ? date('d M Y h:i A', strtotime($row['delivery_time'])) : 'Not delivered'; ?></div>
    <?php if($row['distance_km']): ?>
    <div class="detail-row"><span class="detail-label">Distance:</span> <?php echo $row['distance_km']; ?> km</div>
    <div class="detail-row"><span class="detail-label">Estimated Time:</span> <?php echo $row['estimated_time']; ?> minutes</div>
    <?php endif; ?>
</div>
<?php else: ?>
<p>No details found for delivery ID: <?php echo $id; ?></p>
<?php endif; ?>
