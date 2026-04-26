<?php
session_start();
include "db.php";

if (!isset($_SESSION['admin_id'])) {
    exit();
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$sql = "SELECT d.*, don.name as donor_name, don.email as donor_email, don.contact as donor_contact, don.address as donor_address,
        n.name as ngo_name, n.location as ngo_location, n.contact as ngo_contact,
        dp.name as delivery_name, dp.vehicle_no, dp.contact as delivery_contact,
        del.pickup_time, del.delivery_time, del.status as delivery_status
        FROM donation d
        LEFT JOIN donor don ON d.donor_id = don.donor_id
        LEFT JOIN ngo n ON d.ngo_id = n.ngo_id
        LEFT JOIN delivery del ON d.donation_id = del.donation_id
        LEFT JOIN delivery_personnel dp ON del.delivery_person_id = dp.delivery_id
        WHERE d.donation_id = $id";

$result = mysqli_query($conn, $sql);
$row = mysqli_fetch_assoc($result);

if($row):
?>
<style>
.detail-row { margin-bottom: 10px; padding: 8px; background: #f8f9fa; border-radius: 8px; }
.detail-label { font-weight: 600; color: #0b4f3a; width: 150px; display: inline-block; }
.badge { padding: 4px 10px; border-radius: 20px; font-size: 0.85rem; display: inline-block; }
.badge.pending { background: #fff3cd; color: #856404; }
.badge.accepted { background: #cce5ff; color: #004085; }
.badge.in_transit { background: #cce5ff; color: #004085; }
.badge.completed { background: #d4edda; color: #155724; }
</style>
<div style="padding: 10px;">
    <div class="detail-row"><span class="detail-label">Donation ID:</span> #<?php echo $row['donation_id']; ?></div>
    <div class="detail-row"><span class="detail-label">Food Details:</span> <?php echo nl2br(htmlspecialchars($row['food_details'])); ?></div>
    <div class="detail-row"><span class="detail-label">Quantity:</span> <?php echo $row['quantity']; ?> kg</div>
    <div class="detail-row"><span class="detail-label">Donation Date:</span> <?php echo date('d M Y h:i A', strtotime($row['donation_date'])); ?></div>
    <div class="detail-row"><span class="detail-label">Status:</span> <span class="badge <?php echo $row['status']; ?>"><?php echo ucfirst($row['status']); ?></span></div>
    
    <h4 style="margin: 15px 0 10px; color: #0b4f3a;">Donor Information</h4>
    <div class="detail-row"><span class="detail-label">Name:</span> <?php echo htmlspecialchars($row['donor_name']); ?></div>
    <div class="detail-row"><span class="detail-label">Email:</span> <?php echo htmlspecialchars($row['donor_email']); ?></div>
    <div class="detail-row"><span class="detail-label">Contact:</span> <?php echo htmlspecialchars($row['donor_contact']); ?></div>
    <div class="detail-row"><span class="detail-label">Address:</span> <?php echo nl2br(htmlspecialchars($row['donor_address'])); ?></div>
    
    <?php if($row['ngo_name']): ?>
    <h4 style="margin: 15px 0 10px; color: #0b4f3a;">NGO Information</h4>
    <div class="detail-row"><span class="detail-label">Name:</span> <?php echo htmlspecialchars($row['ngo_name']); ?></div>
    <div class="detail-row"><span class="detail-label">Location:</span> <?php echo htmlspecialchars($row['ngo_location']); ?></div>
    <div class="detail-row"><span class="detail-label">Contact:</span> <?php echo htmlspecialchars($row['ngo_contact']); ?></div>
    <?php endif; ?>
    
    <?php if($row['delivery_name']): ?>
    <h4 style="margin: 15px 0 10px; color: #0b4f3a;">Delivery Information</h4>
    <div class="detail-row"><span class="detail-label">Delivery Partner:</span> <?php echo htmlspecialchars($row['delivery_name']); ?></div>
    <div class="detail-row"><span class="detail-label">Vehicle No:</span> <?php echo htmlspecialchars($row['vehicle_no']); ?></div>
    <div class="detail-row"><span class="detail-label">Contact:</span> <?php echo htmlspecialchars($row['delivery_contact']); ?></div>
    <div class="detail-row"><span class="detail-label">Pickup Time:</span> <?php echo $row['pickup_time'] ? date('d M Y h:i A', strtotime($row['pickup_time'])) : 'Not scheduled'; ?></div>
    <div class="detail-row"><span class="detail-label">Delivery Time:</span> <?php echo $row['delivery_time'] ? date('d M Y h:i A', strtotime($row['delivery_time'])) : 'Not delivered'; ?></div>
    <?php endif; ?>
</div>
<?php else: ?>
<p>No details found for donation ID: <?php echo $id; ?></p>
<?php endif; ?>
