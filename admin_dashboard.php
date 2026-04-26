<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include "db.php";

// Check if admin is logged in
if(!isset($_SESSION['admin_id'])){
    header("Location: admin_login.html");
    exit();
}

$admin_id = $_SESSION['admin_id'];
$admin_name = $_SESSION['admin_name'];

// Get counts
$donors_result = mysqli_query($conn, "SELECT COUNT(*) as count FROM donor");
$donors = $donors_result ? mysqli_fetch_assoc($donors_result)['count'] : 0;

$ngos_result = mysqli_query($conn, "SELECT COUNT(*) as count FROM ngo");
$ngos = $ngos_result ? mysqli_fetch_assoc($ngos_result)['count'] : 0;

$delivery_result = mysqli_query($conn, "SELECT COUNT(*) as count FROM delivery_personnel");
$delivery = $delivery_result ? mysqli_fetch_assoc($delivery_result)['count'] : 0;

$donations_result = mysqli_query($conn, "SELECT COUNT(*) as count FROM donation");
$donations = $donations_result ? mysqli_fetch_assoc($donations_result)['count'] : 0;

$pending_result = mysqli_query($conn, "SELECT COUNT(*) as count FROM donation WHERE status='pending'");
$pending = $pending_result ? mysqli_fetch_assoc($pending_result)['count'] : 0;

$completed_result = mysqli_query($conn, "SELECT COUNT(*) as count FROM donation WHERE status='completed'");
$completed = $completed_result ? mysqli_fetch_assoc($completed_result)['count'] : 0;

// Get users list with proper null handling
$donors_list = mysqli_query($conn, "SELECT donor_id as id, name, email, contact, address, 'donor' as type FROM donor");
$ngos_list = mysqli_query($conn, "SELECT ngo_id as id, name, location, email, contact, registration_no, contact_person, phone, 'ngo' as type FROM ngo");
$delivery_list = mysqli_query($conn, "SELECT delivery_id as id, name, contact, vehicle_no, email, status, 'delivery' as type FROM delivery_personnel");

// Get all available delivery personnel for assignment
$available_delivery = mysqli_query($conn, "SELECT delivery_id, name, contact, vehicle_no, email, status FROM delivery_personnel WHERE status = 'available' OR status = 'idle'");
$available_count = mysqli_num_rows($available_delivery);

// ========== Show ALL donations that need delivery ==========
$pending_donations_list = mysqli_query($conn, "SELECT 
    d.donation_id,
    d.food_details,
    d.quantity,
    d.donation_date,
    d.status,
    d.ngo_id,
    don.name as donor_name, 
    don.address as donor_address, 
    don.contact as donor_contact,
    n.name as ngo_name,
    n.location as ngo_location
FROM donation d 
LEFT JOIN donor don ON d.donor_id = don.donor_id
LEFT JOIN ngo n ON d.ngo_id = n.ngo_id
WHERE d.status = 'accepted'
AND NOT EXISTS (SELECT 1 FROM delivery WHERE delivery.donation_id = d.donation_id)
ORDER BY d.donation_date DESC");

$pending_count = ($pending_donations_list) ? mysqli_num_rows($pending_donations_list) : 0;

// Get recent donations with delivery info
$recent_donations = mysqli_query($conn, "SELECT d.*, don.name as donor_name, dp.name as delivery_person_name, del.status as delivery_status
    FROM donation d 
    LEFT JOIN donor don ON d.donor_id = don.donor_id 
    LEFT JOIN delivery del ON d.donation_id = del.donation_id
    LEFT JOIN delivery_personnel dp ON del.delivery_person_id = dp.delivery_id
    ORDER BY d.donation_date DESC 
    LIMIT 20");

// Get all donations for detailed view
$all_donations = mysqli_query($conn, "SELECT d.*, don.name as donor_name, don.address as donor_address, don.contact as donor_contact, 
    n.name as ngo_name, n.location as ngo_location, dp.name as delivery_person_name, del.status as delivery_status,
    del.pickup_time, del.delivery_time, del.distance_km, del.estimated_time
    FROM donation d 
    LEFT JOIN donor don ON d.donor_id = don.donor_id 
    LEFT JOIN ngo n ON d.ngo_id = n.ngo_id
    LEFT JOIN delivery del ON d.donation_id = del.donation_id
    LEFT JOIN delivery_personnel dp ON del.delivery_person_id = dp.delivery_id
    ORDER BY d.donation_date DESC");

// Get deliveries with full details
$deliveries = mysqli_query($conn, "SELECT 
    d.delivery_id,
    d.donation_id,
    d.delivery_person_id,
    d.pickup_time,
    d.delivery_time,
    d.status as delivery_status,
    d.distance_km,
    d.estimated_time,
    dp.name as partner_name,
    dp.contact as partner_contact,
    dp.vehicle_no,
    don.name as donor_name,
    don.address as donor_address,
    don.contact as donor_contact,
    dn.food_details,
    dn.quantity,
    dn.donation_date,
    dn.status as donation_status,
    n.name as ngo_name,
    n.location as ngo_location
    FROM delivery d 
    LEFT JOIN delivery_personnel dp ON d.delivery_person_id = dp.delivery_id
    LEFT JOIN donation dn ON d.donation_id = dn.donation_id
    LEFT JOIN donor don ON dn.donor_id = don.donor_id
    LEFT JOIN ngo n ON dn.ngo_id = n.ngo_id
    ORDER BY d.pickup_time DESC");

// Get monthly stats
$monthly_stats = mysqli_query($conn, "SELECT 
    DATE_FORMAT(donation_date, '%Y-%m') as month,
    COUNT(*) as total,
    SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as completed
    FROM donation 
    GROUP BY month 
    ORDER BY month DESC 
    LIMIT 6");

// Get admin profile
$profile_sql = "SELECT * FROM admin WHERE admin_id = '$admin_id'";
$profile_result = mysqli_query($conn, $profile_sql);
$profile = mysqli_fetch_assoc($profile_result);

$profile_photo = !empty($profile['photo']) ? 'uploads/' . $profile['photo'] : 'https://via.placeholder.com/40?text=ADMIN';
$profile_photo_large = !empty($profile['photo']) ? 'uploads/' . $profile['photo'] : 'https://via.placeholder.com/150?text=ADMIN';

// Helper function to safely escape HTML with null handling
function safeHtml($str, $default = '') {
    if ($str === null || $str === '') {
        return $default;
    }
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

// Messages
$profile_message = '';
if(isset($_GET['profile_updated'])) $profile_message = '<div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 10px; margin-bottom: 20px;"><i class="fas fa-check-circle"></i> Profile updated successfully!</div>';
if(isset($_GET['delivery_assigned'])) $profile_message = '<div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 10px; margin-bottom: 20px;"><i class="fas fa-check-circle"></i> Delivery assigned successfully!</div>';
if(isset($_GET['delivery_error'])) $profile_message = '<div style="background: #f8d7da; color: #721c24; padding: 15px; border-radius: 10px; margin-bottom: 20px;"><i class="fas fa-exclamation-triangle"></i> Error assigning delivery!</div>';
if(isset($_GET['user_deleted'])) $profile_message = '<div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 10px; margin-bottom: 20px;"><i class="fas fa-check-circle"></i> User deleted successfully!</div>';
if(isset($_GET['user_updated'])) $profile_message = '<div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 10px; margin-bottom: 20px;"><i class="fas fa-check-circle"></i> User updated successfully!</div>';
if(isset($_GET['donation_status_updated'])) $profile_message = '<div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 10px; margin-bottom: 20px;"><i class="fas fa-check-circle"></i> Donation status updated successfully!</div>';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SeVa Admin Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Roboto, sans-serif; }
        body { background: #f4f7f2; }
        .navbar { display: flex; align-items: center; justify-content: space-between; padding: 15px 40px; background: white; box-shadow: 0 2px 15px rgba(0,0,0,0.08); }
        .logo { font-size: 2rem; font-weight: 700; background: linear-gradient(45deg, #0b4f3a, #2c9e63); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .user-menu { display: flex; align-items: center; gap: 20px; }
        .profile-info { display: flex; align-items: center; gap: 12px; padding: 6px 16px 6px 10px; background: #f0f7f0; border-radius: 40px; cursor: pointer; transition: 0.3s; }
        .profile-info:hover { background: #e0f0e0; }
        .profile-avatar { width: 38px; height: 38px; border-radius: 50%; object-fit: cover; border: 2px solid #2c9e63; }
        .user-name { font-weight: 600; color: #0b4f3a; }
        .main-container { display: flex; min-height: calc(100vh - 80px); }
        .menu-sidebar { width: 300px; background: white; padding: 30px 20px; box-shadow: 2px 0 15px rgba(0,0,0,0.05); display: flex; flex-direction: column; align-items: center; }
        .menu-title { color: #0b4f3a; font-size: 1.2rem; font-weight: 600; margin-bottom: 30px; text-align: center; padding-bottom: 15px; border-bottom: 2px solid #e8f5e9; width: 100%; }
        .circle-menu-container { position: relative; width: 260px; height: 260px; margin: 20px auto; }
        .circle-menu { position: relative; width: 100%; height: 100%; transition: transform 0.6s cubic-bezier(0.34, 1.56, 0.64, 1); }
        .menu-item { position: absolute; width: 90px; height: 90px; border-radius: 50%; background: white; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 5px; cursor: pointer; box-shadow: 0 8px 20px rgba(0,0,0,0.1); transition: all 0.3s ease; border: 3px solid transparent; color: #2d3748; }
        .menu-item i { font-size: 28px; color: #2c9e63; transition: all 0.3s; }
        .menu-item span { font-size: 12px; font-weight: 500; text-align: center; }
        .menu-item:hover { transform: scale(1.1); box-shadow: 0 12px 25px rgba(44, 158, 99, 0.3); border-color: #2c9e63; }
        .menu-item.active { background: linear-gradient(135deg, #2c9e63, #0b4f3a); color: white; box-shadow: 0 10px 25px rgba(44, 158, 99, 0.4); border: 3px solid #feb47b; }
        .menu-item.active i { color: white; }
        .menu-center { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 60px; height: 60px; background: linear-gradient(135deg, #2c9e63, #0b4f3a); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; font-size: 1.5rem; box-shadow: 0 5px 15px rgba(0,0,0,0.2); border: 3px solid white; z-index: 10; cursor: pointer; }
        .main-content { flex: 1; padding: 40px; overflow-y: auto; }
        .content-section { display: none; animation: fadeIn 0.4s ease-out; }
        .content-section.active { display: block; }
        .welcome-section { margin-bottom: 30px; background: linear-gradient(135deg, #0b4f3a, #2c9e63); padding: 30px; border-radius: 15px; color: white; }
        .stats-container { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: white; padding: 20px; border-radius: 15px; text-align: center; transition: transform 0.3s; box-shadow: 0 5px 15px rgba(0,0,0,0.05); cursor: pointer; }
        .stat-card:hover { transform: translateY(-5px); }
        .stat-card i { font-size: 2.2rem; color: #2c9e63; margin-bottom: 10px; }
        .stat-card h3 { font-size: 1.8rem; color: #0b4f3a; }
        .section-header { display: flex; justify-content: space-between; align-items: center; margin: 30px 0 20px; }
        .section-header h2 { color: #0b4f3a; font-size: 1.5rem; padding-left: 15px; position: relative; }
        .section-header h2::before { content: ''; position: absolute; left: 0; top: 50%; transform: translateY(-50%); width: 5px; height: 30px; background: #2c9e63; border-radius: 5px; }
        .view-all { color: #2c9e63; text-decoration: none; font-weight: 500; padding: 8px 16px; background: #e8f5e9; border-radius: 20px; cursor: pointer; }
        .table-container { background: white; padding: 20px; border-radius: 15px; overflow-x: auto; }
        .data-table { width: 100%; border-collapse: collapse; min-width: 600px; }
        .data-table th, .data-table td { padding: 12px 10px; text-align: left; border-bottom: 1px solid #e2e8f0; }
        .data-table th { background: #f4f7f2; color: #0b4f3a; font-weight: 600; }
        .data-table tr:hover { background: #f8f9fa; }
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 0.85rem; display: inline-block; }
        .badge.pending { background: #fff3cd; color: #856404; }
        .badge.completed { background: #d4edda; color: #155724; }
        .badge.accepted { background: #cce5ff; color: #004085; }
        .badge.in_transit { background: #cce5ff; color: #004085; }
        .badge.available { background: #d4edda; color: #155724; }
        .badge.busy { background: #f8d7da; color: #721c24; }
        .badge.idle { background: #e3f2fd; color: #1976d2; }
        .action-btn { padding: 6px 12px; border: none; border-radius: 5px; cursor: pointer; font-size: 0.85rem; margin: 0 5px; }
        .assign-btn { background: #2c9e63; color: white; }
        .edit-btn { background: #2196F3; color: white; }
        .delete-btn { background: #e27c3d; color: white; }
        .view-btn { background: #9c27b0; color: white; }
        .status-btn { background: #FF9800; color: white; }
        .refresh-btn { background: #17a2b8; color: white; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center; }
        .modal-content { background: white; border-radius: 15px; width: 90%; max-width: 500px; padding: 25px; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 10px; border-bottom: 2px solid #e2e8f0; }
        .close-modal { background: none; border: none; font-size: 24px; cursor: pointer; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #0b4f3a; }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 2px solid #e2e8f0; border-radius: 8px; }
        .submit-assign { background: #2c9e63; color: white; padding: 12px; border: none; border-radius: 8px; cursor: pointer; width: 100%; font-weight: 600; }
        .info-box { background: #e8f5e9; padding: 15px; border-radius: 10px; margin-bottom: 20px; border-left: 4px solid #2c9e63; }
        .warning-badge { background: #fff3cd; color: #856404; padding: 5px 10px; border-radius: 5px; font-size: 12px; margin-left: 10px; }
        .no-data { text-align: center; color: #718096; padding: 40px; }
        .profile-card { background: white; padding: 30px; border-radius: 20px; max-width: 600px; margin: auto; }
        .profile-image-container { text-align: center; margin-bottom: 25px; position: relative; }
        .profile-image-container img { width: 150px; height: 150px; border-radius: 50%; object-fit: cover; border: 4px solid #2c9e63; }
        .camera-icon { position: absolute; bottom: 10px; right: calc(50% - 75px); background: #2c9e63; width: 35px; height: 35px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; cursor: pointer; }
        .profile-field { margin-bottom: 20px; }
        .profile-field label { font-weight: 600; color: #0b4f3a; display: block; margin-bottom: 8px; }
        .profile-field input { width: 100%; padding: 12px; border: 2px solid #e2e8f0; border-radius: 10px; }
        .profile-field input[readonly] { background: #f8f9fa; }
        .profile-actions { display: flex; gap: 15px; margin-top: 20px; }
        .edit-profile-btn, .save-profile-btn, .cancel-edit-btn, .logout-btn { padding: 12px 25px; border: none; border-radius: 10px; cursor: pointer; font-weight: 600; flex: 1; text-align: center; text-decoration: none; }
        .edit-profile-btn { background: #2c9e63; color: white; }
        .save-profile-btn { background: #2196F3; color: white; display: none; }
        .cancel-edit-btn { background: #f44336; color: white; display: none; }
        .logout-btn { background: #e27c3d; color: white; }
        
        /* Chart Container */
        .chart-container {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        .chart-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #0b4f3a;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e8f5e9;
        }
        .pie-chart-wrapper {
            max-width: 300px;
            margin: 0 auto;
            position: relative;
        }
        .stats-row {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            margin-top: 20px;
            flex-wrap: wrap;
        }
        .stat-item {
            flex: 1;
            text-align: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
        }
        .stat-value {
            font-size: 1.5rem;
            font-weight: bold;
            color: #2c9e63;
        }
        .stat-label {
            font-size: 0.85rem;
            color: #718096;
        }
        
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        @media (max-width: 768px) { .main-container { flex-direction: column; } .menu-sidebar { width: 100%; } }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="logo">SeVa Admin</div>
        <div class="user-menu">
            <div class="profile-info" onclick="showSection('profile', this)">
                <img src="<?php echo $profile_photo; ?>" alt="Profile" class="profile-avatar" id="navbarAvatar">
                <span class="user-name"><?php echo htmlspecialchars($admin_name); ?></span>
            </div>
        </div>
    </nav>

    <div class="main-container">
        <div class="menu-sidebar">
            <div class="menu-title">Admin Navigation</div>
            <div class="circle-menu-container">
                <div class="circle-menu" id="circleMenu">
                    <div class="menu-item active" onclick="showSection('dashboard', this)" data-index="0"><i class="fas fa-tachometer-alt"></i><span>Dashboard</span></div>
                    <div class="menu-item" onclick="showSection('users', this)" data-index="1"><i class="fas fa-users"></i><span>Users</span></div>
                    <div class="menu-item" onclick="showSection('donations', this)" data-index="2"><i class="fas fa-hand-holding-heart"></i><span>Donations</span></div>
                    <div class="menu-item" onclick="showSection('deliveries', this)" data-index="3"><i class="fas fa-truck"></i><span>Deliveries</span></div>
                    <div class="menu-item" onclick="showSection('reports', this)" data-index="4"><i class="fas fa-chart-bar"></i><span>Reports</span></div>
                </div>
                <div class="menu-center">A</div>
            </div>
        </div>

        <div class="main-content">
            <!-- Dashboard Section -->
            <div id="dashboard-section" class="content-section active">
                <?php echo $profile_message; ?>
                <div class="welcome-section">
                    <h1>Welcome back, <?php echo htmlspecialchars($admin_name); ?>!</h1>
                    <p>Platform Overview</p>
                </div>
                <div class="stats-container">
                    <div class="stat-card" onclick="showSection('users', menuItems[1])"><i class="fas fa-user"></i><h3><?php echo $donors; ?></h3><p>Donors</p></div>
                    <div class="stat-card" onclick="showSection('users', menuItems[1])"><i class="fas fa-building"></i><h3><?php echo $ngos; ?></h3><p>NGOs</p></div>
                    <div class="stat-card" onclick="showSection('users', menuItems[1])"><i class="fas fa-truck"></i><h3><?php echo $delivery; ?></h3><p>Delivery Personnel</p></div>
                    <div class="stat-card" onclick="showSection('donations', menuItems[2])"><i class="fas fa-hand-holding-heart"></i><h3><?php echo $donations; ?></h3><p>Donations</p></div>
                </div>

                <div class="section-header">
                    <h2>Pending Assignments 
                        <span style="font-size: 14px; background: #2c9e63; color: white; padding: 2px 10px; border-radius: 20px;"><?php echo $pending_count; ?> need delivery</span>
                        <?php if($available_count == 0): ?><span class="warning-badge"><i class="fas fa-exclamation-triangle"></i> No delivery partners available</span><?php endif; ?>
                    </h2>
                    <button class="view-all refresh-btn" onclick="location.reload();"><i class="fas fa-sync-alt"></i> Refresh</button>
                </div>
                <div class="table-container">
                    <table class="data-table">
                        <thead><tr><th>ID</th><th>Donor</th><th>Food</th><th>Quantity</th><th>NGO</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php if($pending_donations_list && $pending_count > 0): ?>
                                <?php while($row = mysqli_fetch_assoc($pending_donations_list)): ?>
                                <tr>
                                    <td>#<?php echo $row['donation_id']; ?></td>
                                    <td><?php echo safeHtml($row['donor_name']); ?></td>
                                    <td><?php echo safeHtml(substr($row['food_details'], 0, 30)); ?>...</td>
                                    <td><?php echo $row['quantity']; ?> kg</span>
                                    <td><?php echo safeHtml($row['ngo_name'], 'Not Assigned Yet'); ?></td>
                                    <td><span class="badge <?php echo $row['status']; ?>"><?php echo ucfirst($row['status']); ?></span></td>
                                    <td>
                                        <?php if($available_count > 0): ?>
                                            <button class="action-btn assign-btn" onclick="openAssignModal(<?php echo $row['donation_id']; ?>)">Assign Delivery</button>
                                        <?php else: ?>
                                            <button class="action-btn assign-btn" disabled style="opacity:0.5;">No Delivery Partner</button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="7" class="no-data">
                                    <i class="fas fa-check-circle" style="font-size: 48px; color: #2c9e63; margin-bottom: 10px; display: block;"></i>
                                    No pending assignments!<br><small>When an NGO accepts a donation, it will appear here.</small>
                                <td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="section-header">
                    <h2>Recent Donations</h2>
                    <a class="view-all" onclick="showSection('donations', menuItems[2]); return false;">View All</a>
                </div>
                <div class="table-container">
                    <table class="data-table">
                        <thead><tr><th>ID</th><th>Donor</th><th>Food</th><th>Quantity</th><th>Delivery Partner</th><th>Status</th><th>Date</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php if($recent_donations && mysqli_num_rows($recent_donations) > 0): ?>
                                <?php while($row = mysqli_fetch_assoc($recent_donations)): ?>
                                <tr>
                                    <td>#<?php echo $row['donation_id']; ?></td>
                                    <td><?php echo safeHtml($row['donor_name'], 'N/A'); ?></td>
                                    <td><?php echo safeHtml(substr($row['food_details'], 0, 30)); ?>...</td>
                                    <td><?php echo $row['quantity']; ?> kg</span>
                                    <td><?php echo safeHtml($row['delivery_person_name'], 'Not Assigned'); ?></td>
                                    <td><span class="badge <?php echo $row['status']; ?>"><?php echo ucfirst($row['status']); ?></span></td>
                                    <td><?php echo date('d M', strtotime($row['donation_date'])); ?></td>
                                    <td><button class="action-btn view-btn" onclick="viewDonationDetails(<?php echo $row['donation_id']; ?>)">View</button></td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="8" class="no-data">No donations found</span></span>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Users Section - FIXED: NGOs with safeHtml and Delivery Personnel aligned -->
            <div id="users-section" class="content-section">
                <h1 style="color: #0b4f3a; margin-bottom: 30px;">Manage Users</h1>
                
                <!-- Donors Table -->
                <h3 style="margin: 20px 0 10px;">Donors</h3>
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr><th>ID</th><th>Name</th><th>Email</th><th>Contact</th><th>Address</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php while($row = mysqli_fetch_assoc($donors_list)): ?>
                            <tr>
                                <td><?php echo $row['id']; ?></td>
                                <td><?php echo safeHtml($row['name']); ?></td>
                                <td><?php echo safeHtml($row['email']); ?></td>
                                <td><?php echo safeHtml($row['contact']); ?></td>
                                <td><?php echo safeHtml(substr($row['address'] ?? '', 0, 30)); ?>...</td>
                                <td><button class="action-btn edit-btn" onclick="editUser('donor', <?php echo $row['id']; ?>)">Edit</button><button class="action-btn delete-btn" onclick="deleteUser('donor', <?php echo $row['id']; ?>)">Delete</button></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- NGOs Table - FIXED htmlspecialchars error -->
                <h3 style="margin: 20px 0 10px;">NGOs</h3>
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Location</th>
                                <th>Email</th>
                                <th>Contact Person</th>
                                <th>Phone</th>
                                <th>Registration No</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($row = mysqli_fetch_assoc($ngos_list)): ?>
                            <tr>
                                <td><?php echo $row['id']; ?></td>
                                <td><?php echo safeHtml($row['name']); ?></td>
                                <td><?php echo safeHtml($row['location'] ?? ''); ?></td>
                                <td><?php echo safeHtml($row['email']); ?></td>
                                <td><?php echo safeHtml($row['contact_person'] ?? ''); ?></td>
                                <td><?php echo safeHtml($row['phone'] ?? ''); ?></td>
                                <td><?php echo safeHtml($row['registration_no'] ?? ''); ?></td>
                                <td><button class="action-btn edit-btn" onclick="editUser('ngo', <?php echo $row['id']; ?>)">Edit</button><button class="action-btn delete-btn" onclick="deleteUser('ngo', <?php echo $row['id']; ?>)">Delete</button></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Delivery Personnel Table - PROPERLY ALIGNED -->
                <h3 style="margin: 20px 0 10px;">Delivery Personnel</h3>
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Vehicle No</th>
                                <th>Contact</th>
                                <th>Email</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($row = mysqli_fetch_assoc($delivery_list)): ?>
                            <tr>
                                <td><?php echo $row['id']; ?></td>
                                <td><?php echo safeHtml($row['name']); ?></td>
                                <td><?php echo safeHtml($row['vehicle_no'] ?? 'N/A'); ?></td>
                                <td><?php echo safeHtml($row['contact']); ?></td>
                                <td><?php echo safeHtml($row['email'] ?? 'N/A'); ?></td>
                                <td>
                                    <?php 
                                    $statusClass = '';
                                    if($row['status'] == 'available') $statusClass = 'available';
                                    elseif($row['status'] == 'busy') $statusClass = 'busy';
                                    else $statusClass = 'idle';
                                    ?>
                                    <span class="badge <?php echo $statusClass; ?>"><?php echo ucfirst($row['status']); ?></span>
                                </td>
                                <td>
                                    <button class="action-btn edit-btn" onclick="editUser('delivery', <?php echo $row['id']; ?>)">Edit</button>
                                    <button class="action-btn delete-btn" onclick="deleteUser('delivery', <?php echo $row['id']; ?>)">Delete</button>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Donations Section -->
            <div id="donations-section" class="content-section">
                <h1 style="color: #0b4f3a; margin-bottom: 30px;">Manage Donations</h1>
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr><th>ID</th><th>Donor</th><th>Food</th><th>Quantity</th><th>NGO</th><th>Delivery Partner</th><th>Status</th><th>Date</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php if($all_donations && mysqli_num_rows($all_donations) > 0): ?>
                                <?php while($row = mysqli_fetch_assoc($all_donations)): ?>
                                <tr>
                                    <td>#<?php echo $row['donation_id']; ?></td>
                                    <td><?php echo safeHtml($row['donor_name'], 'N/A'); ?></td>
                                    <td><?php echo safeHtml(substr($row['food_details'], 0, 30)); ?>...</td>
                                    <td><?php echo $row['quantity']; ?> kg</span>
                                    <td><?php echo safeHtml($row['ngo_name'], 'Pending'); ?></td>
                                    <td><?php echo safeHtml($row['delivery_person_name'], 'Not Assigned'); ?></td>
                                    <td><span class="badge <?php echo $row['status']; ?>"><?php echo ucfirst($row['status']); ?></span></td>
                                    <td><?php echo date('d M Y', strtotime($row['donation_date'])); ?></td>
                                    <td><button class="action-btn view-btn" onclick="viewDonationDetails(<?php echo $row['donation_id']; ?>)">View</button><button class="action-btn status-btn" onclick="updateDonationStatus(<?php echo $row['donation_id']; ?>, '<?php echo $row['status']; ?>')">Status</button></td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="9" class="no-data">No donations found</span></span>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Deliveries Section -->
            <div id="deliveries-section" class="content-section">
                <h1 style="color: #0b4f3a; margin-bottom: 30px;">Manage Deliveries</h1>
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Donor</th>
                                <th>NGO</th>
                                <th>Food</th>
                                <th>Quantity</th>
                                <th>Delivery Partner</th>
                                <th>Vehicle</th>
                                <th>Status</th>
                                <th>Pickup Time</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($deliveries && mysqli_num_rows($deliveries) > 0): ?>
                                <?php while($row = mysqli_fetch_assoc($deliveries)): ?>
                                <tr>
                                    <td><strong>#<?php echo $row['delivery_id']; ?></strong></td>
                                    <td><?php echo safeHtml($row['donor_name'], 'N/A'); ?></td>
                                    <td><?php echo safeHtml($row['ngo_name'], 'N/A'); ?></td>
                                    <td><?php echo safeHtml(substr($row['food_details'] ?? 'N/A', 0, 25)); ?>...</span>
                                    <td><?php echo $row['quantity'] ?? 'N/A'; ?> kg</span>
                                    <td><?php echo safeHtml($row['partner_name'], 'Unassigned'); ?></td>
                                    <td><?php echo safeHtml($row['vehicle_no'], '-'); ?></td>
                                    <td>
                                        <?php 
                                        $status = $row['delivery_status'] ?? 'pending';
                                        $badgeClass = '';
                                        if($status == 'assigned') $badgeClass = 'accepted';
                                        elseif($status == 'picked_up') $badgeClass = 'in_transit';
                                        elseif($status == 'delivered') $badgeClass = 'completed';
                                        else $badgeClass = $status;
                                        ?>
                                        <span class="badge <?php echo $badgeClass; ?>"><?php echo ucfirst($status); ?></span>
                                    </span>
                                    <td><?php echo $row['pickup_time'] ? date('d M H:i', strtotime($row['pickup_time'])) : '-'; ?></td>
                                    <td>
                                        <button class="action-btn view-btn" onclick="viewDeliveryDetails(<?php echo $row['delivery_id']; ?>)">
                                            <i class="fas fa-eye"></i> View
                                        </button>
                                    </span>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="10" class="no-data">
                                        <i class="fas fa-truck" style="font-size: 48px; color: #ccc; margin-bottom: 10px; display: block;"></i>
                                        No deliveries found
                                    </span>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Reports Section with Pie Chart -->
            <div id="reports-section" class="content-section">
                <h1 style="color: #0b4f3a; margin-bottom: 20px;">Reports & Analytics</h1>
                
                <!-- Pie Chart for Success Rate -->
                <div class="chart-container">
                    <div class="chart-title">
                        <i class="fas fa-chart-pie"></i> Donation Success Rate
                    </div>
                    <div style="display: flex; flex-wrap: wrap; gap: 30px; align-items: center;">
                        <div class="pie-chart-wrapper">
                            <canvas id="successRateChart" style="max-height: 250px;"></canvas>
                        </div>
                        <div style="flex: 1;">
                            <div class="stats-row">
                                <div class="stat-item">
                                    <div class="stat-value"><?php echo $completed; ?></div>
                                    <div class="stat-label">Completed Donations</div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-value"><?php echo $pending; ?></div>
                                    <div class="stat-label">Pending Donations</div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-value"><?php echo $donations ? round(($completed/$donations)*100) : 0; ?>%</div>
                                    <div class="stat-label">Success Rate</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Status Distribution Chart -->
                <div class="chart-container">
                    <div class="chart-title">
                        <i class="fas fa-chart-bar"></i> Donation Status Distribution
                    </div>
                    <canvas id="statusChart" style="max-height: 300px;"></canvas>
                </div>
                
                <div class="stats-container">
                    <div class="stat-card"><i class="fas fa-calendar"></i><h3><?php echo $donations; ?></h3><p>Total Donations</p></div>
                    <div class="stat-card"><i class="fas fa-check-circle"></i><h3><?php echo $completed; ?></h3><p>Completed</p></div>
                    <div class="stat-card"><i class="fas fa-clock"></i><h3><?php echo $pending; ?></h3><p>Pending</p></div>
                    <div class="stat-card"><i class="fas fa-percent"></i><h3><?php echo $donations ? round(($completed/$donations)*100) : 0; ?>%</h3><p>Success Rate</p></div>
                </div>
                
                <div class="section-header">
                    <h2>Monthly Statistics</h2>
                </div>
                <div class="table-container">
                    <table class="data-table">
                        <thead><tr><th>Month</th><th>Total Donations</th><th>Completed</th><th>Success Rate</th></tr></thead>
                        <tbody>
                            <?php while($row = mysqli_fetch_assoc($monthly_stats)): ?>
                            <tr>
                                <td><?php echo $row['month']; ?></td>
                                <td><?php echo $row['total']; ?></td>
                                <td><?php echo $row['completed']; ?></span>
                                <td><?php echo $row['total'] ? round(($row['completed']/$row['total'])*100) : 0; ?>%</span>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Profile Section -->
            <div id="profile-section" class="content-section">
                <h1 style="color: #0b4f3a; margin-bottom: 30px;">Admin Profile</h1>
                <div class="profile-card">
                    <form method="POST" action="update_admin_profile.php" enctype="multipart/form-data">
                        <div class="profile-image-container">
                            <img id="profileImage" src="<?php echo $profile_photo_large; ?>">
                            <div class="camera-icon" onclick="document.getElementById('photoInput').click()"><i class="fas fa-camera"></i></div>
                            <input type="file" name="photo" id="photoInput" style="display: none;" accept="image/*" onchange="previewImage(this)">
                        </div>
                        <div class="profile-field"><label>Full Name</label><input type="text" name="name" id="profileName" value="<?php echo safeHtml($profile['name']); ?>" readonly></div>
                        <div class="profile-field"><label>Employee ID</label><input type="text" name="employee_id" id="profileEmpId" value="<?php echo safeHtml($profile['employee_id']); ?>" readonly></div>
                        <div class="profile-field"><label>Phone</label><input type="text" name="phone" id="profilePhone" value="<?php echo safeHtml($profile['phone']); ?>" readonly></div>
                        <div class="profile-field"><label>Email</label><input type="email" name="email" id="profileEmail" value="<?php echo safeHtml($profile['email']); ?>" readonly></div>
                        <div class="profile-field"><label>Username</label><input type="text" name="username" id="profileUsername" value="<?php echo safeHtml($profile['username']); ?>" readonly></div>
                        <div class="profile-actions">
                            <button type="button" class="edit-profile-btn" id="editBtn" onclick="enableEditing()">Edit Profile</button>
                            <button type="submit" class="save-profile-btn" id="saveBtn">Save Changes</button>
                            <button type="button" class="cancel-edit-btn" id="cancelBtn" onclick="cancelEditing()">Cancel</button>
                            <a href="logout.php" class="logout-btn">Logout</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Modals -->
    <div id="assignModal" class="modal"><div class="modal-content"><div class="modal-header"><h3>Assign Delivery Partner</h3><button class="close-modal" onclick="closeModal('assignModal')">&times;</button></div><form method="POST" action="assign_delivery.php"><input type="hidden" name="donation_id" id="assignDonationId"><div class="form-group"><label>Select Delivery Partner</label><select name="delivery_person_id" required><option value="">-- Select --</option><?php if($available_delivery && mysqli_num_rows($available_delivery) > 0){ mysqli_data_seek($available_delivery, 0); while($dp = mysqli_fetch_assoc($available_delivery)){ echo '<option value="'.$dp['delivery_id'].'">'.safeHtml($dp['name']).' - '.safeHtml($dp['vehicle_no']).'</option>'; } } ?></select></div><div class="form-group"><label>Pickup Time</label><input type="datetime-local" name="pickup_time" id="pickupTime" required></div><button type="submit" class="submit-assign">Assign</button></form></div></div>
    <div id="donationModal" class="modal"><div class="modal-content"><div class="modal-header"><h3>Donation Details</h3><button class="close-modal" onclick="closeModal('donationModal')">&times;</button></div><div id="donationDetailsContent"></div></div></div>
    <div id="deliveryModal" class="modal"><div class="modal-content"><div class="modal-header"><h3>Delivery Details</h3><button class="close-modal" onclick="closeModal('deliveryModal')">&times;</button></div><div id="deliveryDetailsContent"></div></div></div>
    <div id="editUserModal" class="modal"><div class="modal-content"><div class="modal-header"><h3 id="editUserTitle">Edit User</h3><button class="close-modal" onclick="closeModal('editUserModal')">&times;</button></div><form id="editUserForm" method="POST" action="update_user.php"><input type="hidden" name="user_type" id="editUserType"><input type="hidden" name="user_id" id="editUserId"><div id="editUserFields"></div><button type="submit" class="submit-assign">Update</button></form></div></div>
    <div id="statusModal" class="modal"><div class="modal-content"><div class="modal-header"><h3>Update Donation Status</h3><button class="close-modal" onclick="closeModal('statusModal')">&times;</button></div><form method="POST" action="update_donation_status.php"><input type="hidden" name="donation_id" id="statusDonationId"><div class="form-group"><label>Status</label><select name="status" id="statusSelect" required><option value="pending">Pending</option><option value="accepted">Accepted</option><option value="in_transit">In Transit</option><option value="completed">Completed</option><option value="cancelled">Cancelled</option></select></div><button type="submit" class="submit-assign">Update</button></form></div></div>

    <script>
        const menuItems = document.querySelectorAll('.menu-item');
        const circleMenu = document.getElementById('circleMenu');
        const radius = 100, centerX = 130, centerY = 130, itemSize = 90;
        
        function positionMenuItems() { 
            menuItems.forEach((item, index) => { 
                const angle = (2 * Math.PI * index / menuItems.length) - Math.PI / 2; 
                item.style.left = (centerX + radius * Math.cos(angle) - itemSize / 2) + 'px'; 
                item.style.top = (centerY + radius * Math.sin(angle) - itemSize / 2) + 'px'; 
            }); 
        }
        positionMenuItems();
        
        function rotateToTop(clickedIndex) { 
            circleMenu.style.transform = `rotate(${-(clickedIndex * 360 / menuItems.length)}deg)`; 
        }
        
        function showSection(section, element) {
            let index = element.classList.contains('menu-item') ? parseInt(element.dataset.index) : (element.classList.contains('profile-info') ? 4 : -1);
            if(index >= 0) rotateToTop(index);
            document.querySelectorAll('.content-section').forEach(s => s.classList.remove('active'));
            document.getElementById(section + '-section').classList.add('active');
            menuItems.forEach(item => item.classList.remove('active'));
            if(index >= 0 && menuItems[index]) menuItems[index].classList.add('active');
            else if(element.classList.contains('menu-item')) element.classList.add('active');
        }
        
        function openAssignModal(id) { 
            document.getElementById('assignDonationId').value = id; 
            document.getElementById('assignModal').style.display = 'flex'; 
            const now = new Date(); 
            now.setHours(now.getHours()+1); 
            document.getElementById('pickupTime').value = now.toISOString().slice(0,16); 
        }
        
        function closeModal(id) { document.getElementById(id).style.display = 'none'; }
        
        function viewDonationDetails(id) { 
            fetch('get_donation_details.php?id='+id).then(r=>r.text()).then(d=>{ 
                document.getElementById('donationDetailsContent').innerHTML=d; 
                document.getElementById('donationModal').style.display='flex'; 
            }).catch(()=>{ 
                document.getElementById('donationDetailsContent').innerHTML='<p style="color:red">Error</p>'; 
                document.getElementById('donationModal').style.display='flex'; 
            }); 
        }
        
        function viewDeliveryDetails(id) { 
            fetch('get_delivery_details.php?id='+id).then(r=>r.text()).then(d=>{ 
                document.getElementById('deliveryDetailsContent').innerHTML=d; 
                document.getElementById('deliveryModal').style.display='flex'; 
            }).catch(()=>{ 
                document.getElementById('deliveryDetailsContent').innerHTML='<p style="color:red">Error</p>'; 
                document.getElementById('deliveryModal').style.display='flex'; 
            }); 
        }
        
        function editUser(type, id) { 
            document.getElementById('editUserType').value=type; 
            document.getElementById('editUserId').value=id; 
            document.getElementById('editUserTitle').innerHTML='Edit '+type; 
            fetch('get_user_details.php?type='+type+'&id='+id).then(r=>r.json()).then(d=>{ 
                let html=''; 
                if(type=='donor') html='<div class="form-group"><label>Name</label><input type="text" name="name" value="'+(d.name||'')+'" required></div><div class="form-group"><label>Email</label><input type="email" name="email" value="'+(d.email||'')+'" required></div><div class="form-group"><label>Contact</label><input type="text" name="contact" value="'+(d.contact||'')+'"></div><div class="form-group"><label>Address</label><textarea name="address">'+(d.address||'')+'</textarea></div>'; 
                else if(type=='ngo') html='<div class="form-group"><label>Name</label><input type="text" name="name" value="'+(d.name||'')+'" required></div><div class="form-group"><label>Location</label><input type="text" name="location" value="'+(d.location||'')+'"></div><div class="form-group"><label>Email</label><input type="email" name="email" value="'+(d.email||'')+'" required></div><div class="form-group"><label>Contact</label><input type="text" name="contact" value="'+(d.contact||'')+'"></div><div class="form-group"><label>Registration No</label><input type="text" name="registration_no" value="'+(d.registration_no||'')+'"></div><div class="form-group"><label>Contact Person</label><input type="text" name="contact_person" value="'+(d.contact_person||'')+'"></div>'; 
                else if(type=='delivery') html='<div class="form-group"><label>Name</label><input type="text" name="name" value="'+(d.name||'')+'" required></div><div class="form-group"><label>Vehicle No</label><input type="text" name="vehicle_no" value="'+(d.vehicle_no||'')+'"></div><div class="form-group"><label>Contact</label><input type="text" name="contact" value="'+(d.contact||'')+'"></div><div class="form-group"><label>Email</label><input type="email" name="email" value="'+(d.email||'')+'"></div><div class="form-group"><label>Status</label><select name="status"><option value="available" '+(d.status=='available'?'selected':'')+'>Available</option><option value="busy" '+(d.status=='busy'?'selected':'')+'>Busy</option><option value="idle" '+(d.status=='idle'?'selected':'')+'>Idle</option></select></div>'; 
                document.getElementById('editUserFields').innerHTML=html; 
                document.getElementById('editUserModal').style.display='flex'; 
            }); 
        }
        
        function updateDonationStatus(id, cur) { 
            document.getElementById('statusDonationId').value=id; 
            document.getElementById('statusSelect').value=cur; 
            document.getElementById('statusModal').style.display='flex'; 
        }
        
        function deleteUser(type,id) { 
            if(confirm('Delete this '+type+'?')) window.location.href='delete_user.php?type='+type+'&id='+id; 
        }
        
        function enableEditing() { 
            document.getElementById('profileName').readOnly=false; 
            document.getElementById('profileEmpId').readOnly=false; 
            document.getElementById('profilePhone').readOnly=false; 
            document.getElementById('profileEmail').readOnly=false; 
            document.getElementById('profileUsername').readOnly=false; 
            document.getElementById('editBtn').style.display='none'; 
            document.getElementById('saveBtn').style.display='block'; 
            document.getElementById('cancelBtn').style.display='block'; 
        }
        
        function cancelEditing() { location.reload(); }
        
        function previewImage(input) { 
            if(input.files && input.files[0]){ 
                const reader=new FileReader(); 
                reader.onload=function(e){ 
                    document.getElementById('profileImage').src=e.target.result; 
                    document.getElementById('navbarAvatar').src=e.target.result; 
                }; 
                reader.readAsDataURL(input.files[0]); 
            } 
        }
        
        // Initialize Charts
        function initCharts() {
            // Success Rate Pie Chart
            const successCtx = document.getElementById('successRateChart');
            if(successCtx) {
                new Chart(successCtx, {
                    type: 'doughnut',
                    data: {
                        labels: ['Completed', 'Pending', 'In Progress'],
                        datasets: [{
                            data: [<?php echo $completed; ?>, <?php echo $pending; ?>, <?php echo $donations - $completed - $pending; ?>],
                            backgroundColor: ['#2c9e63', '#ff9800', '#2196f3'],
                            borderWidth: 0,
                            hoverOffset: 10
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: true,
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: { font: { size: 12 } }
                            },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        const label = context.label || '';
                                        const value = context.raw || 0;
                                        const total = <?php echo $donations; ?>;
                                        const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                                        return `${label}: ${value} (${percentage}%)`;
                                    }
                                }
                            }
                        }
                    }
                });
            }
            
            // Status Distribution Bar Chart
            const statusCtx = document.getElementById('statusChart');
            if(statusCtx) {
                <?php
                $pending_count_db = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM donation WHERE status='pending'"))['count'];
                $accepted_count = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM donation WHERE status='accepted'"))['count'];
                $in_transit_count = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM donation WHERE status='in_transit'"))['count'];
                $completed_count = $completed;
                $cancelled_count = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM donation WHERE status='cancelled'"))['count'];
                ?>
                new Chart(statusCtx, {
                    type: 'bar',
                    data: {
                        labels: ['Pending', 'Accepted', 'In Transit', 'Completed', 'Cancelled'],
                        datasets: [{
                            label: 'Number of Donations',
                            data: [<?php echo $pending_count_db; ?>, <?php echo $accepted_count; ?>, <?php echo $in_transit_count; ?>, <?php echo $completed_count; ?>, <?php echo $cancelled_count; ?>],
                            backgroundColor: ['#ff9800', '#4caf50', '#2196f3', '#2c9e63', '#f44336'],
                            borderRadius: 8
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: true,
                        plugins: {
                            legend: { display: false },
                            tooltip: { callbacks: { label: function(context) { return `${context.raw} donations`; } } }
                        },
                        scales: {
                            y: { beginAtZero: true, title: { display: true, text: 'Number of Donations' } },
                            x: { title: { display: true, text: 'Donation Status' } }
                        }
                    }
                });
            }
        }
        
        window.addEventListener('resize', positionMenuItems);
        document.addEventListener('DOMContentLoaded', function() {
            positionMenuItems();
            initCharts();
        });
        
        window.onclick = function(e) { 
            if(e.target.classList.contains('modal')) e.target.style.display='none'; 
        }
    </script>
</body>
</html>
