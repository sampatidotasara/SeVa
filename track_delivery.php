<?php
session_start();
include "db.php";

$donation_id = $_GET['id'] ?? 0;

// Get delivery details
$sql = "SELECT d.*, 
        don.food_details, don.quantity, don.pickup_address, don.pickup_lat, don.pickup_lng,
        n.name as ngo_name, n.location as ngo_location, n.latitude as ngo_lat, n.longitude as ngo_lng,
        dp.name as delivery_name, dp.contact as delivery_contact, dp.vehicle_no,
        del.pickup_time, del.delivery_time, del.current_lat, del.current_lng, 
        del.distance_km, del.estimated_time
        FROM donation don
        LEFT JOIN ngo n ON don.ngo_id = n.ngo_id
        LEFT JOIN delivery del ON don.donation_id = del.donation_id
        LEFT JOIN delivery_personnel dp ON del.delivery_person_id = dp.delivery_id
        WHERE don.donation_id = $donation_id";

$result = mysqli_query($conn, $sql);
$delivery = mysqli_fetch_assoc($result);

if (!$delivery) {
    die("Donation not found.");
}

// Determine status step
$status_step = 1;
if ($delivery['delivery_time']) {
    $status_step = 3;
} elseif ($delivery['pickup_time']) {
    $status_step = 2;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Tracking - SeVa</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f5f5;
        }
        .navbar {
            background: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .logo {
            font-size: 1.8rem;
            font-weight: bold;
            background: linear-gradient(45deg, #0b4f3a, #2c9e63);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .back-btn {
            background: #666;
            color: white;
            padding: 8px 20px;
            border: none;
            border-radius: 20px;
            cursor: pointer;
            text-decoration: none;
        }
        .tracking-container {
            max-width: 1200px;
            margin: 20px auto;
            padding: 0 20px;
        }
        .tracking-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 20px;
            text-align: center;
        }
        .status-timeline {
            display: flex;
            justify-content: space-between;
            margin-bottom: 20px;
            position: relative;
            background: white;
            padding: 20px;
            border-radius: 15px;
        }
        .status-timeline::before {
            content: '';
            position: absolute;
            top: 50px;
            left: 60px;
            right: 60px;
            height: 3px;
            background: #e0e0e0;
            z-index: 1;
        }
        .status-step {
            flex: 1;
            text-align: center;
            position: relative;
            z-index: 2;
        }
        .status-icon {
            width: 60px;
            height: 60px;
            background: white;
            border: 3px solid #e0e0e0;
            border-radius: 50%;
            margin: 0 auto 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            transition: all 0.3s;
        }
        .status-step.completed .status-icon {
            background: #4CAF50;
            border-color: #4CAF50;
            color: white;
        }
        .status-step.active .status-icon {
            border-color: #FF9800;
            background: #FF9800;
            color: white;
            animation: pulse 1.5s infinite;
        }
        @keyframes pulse {
            0% { transform: scale(1); box-shadow: 0 0 0 0 rgba(255,152,0,0.7); }
            70% { transform: scale(1.05); box-shadow: 0 0 0 10px rgba(255,152,0,0); }
            100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(255,152,0,0); }
        }
        .status-label {
            font-size: 12px;
            color: #666;
        }
        .status-step.completed .status-label {
            color: #4CAF50;
            font-weight: bold;
        }
        .status-step.active .status-label {
            color: #FF9800;
            font-weight: bold;
        }
        .map-container {
            background: white;
            border-radius: 15px;
            padding: 15px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        #map {
            height: 450px;
            border-radius: 10px;
        }
        .delivery-info {
            background: white;
            border-radius: 15px;
            padding: 20px;
        }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        .info-card {
            padding: 12px;
            background: #f8f9fa;
            border-radius: 10px;
        }
        .info-card i {
            font-size: 20px;
            color: #4CAF50;
            margin-right: 8px;
        }
        .delivery-person-card {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            margin-bottom: 20px;
        }
        .eta-box {
            text-align: center;
            padding: 10px 20px;
            background: #FF9800;
            border-radius: 10px;
            margin-left: auto;
        }
        .eta-value {
            font-size: 28px;
            font-weight: bold;
        }
        .live-badge {
            background: #f44336;
            color: white;
            padding: 3px 8px;
            border-radius: 20px;
            font-size: 10px;
            margin-left: 8px;
            animation: blink 1s infinite;
        }
        @keyframes blink {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }
        @media (max-width: 768px) {
            .status-icon {
                width: 45px;
                height: 45px;
                font-size: 18px;
            }
            .status-label {
                font-size: 10px;
            }
        }
    </style>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
</head>
<body>
    <nav class="navbar">
        <div class="logo">SeVa</div>
        <a href="donor_dashboard.php" class="back-btn"><i class="fas fa-arrow-left"></i> Dashboard</a>
    </nav>
    
    <div class="tracking-container">
        <div class="tracking-header">
            <h1><i class="fas fa-truck"></i> Live Tracking</h1>
            <p>Donation #<?php echo $donation_id; ?> • <?php echo htmlspecialchars(substr($delivery['food_details'], 0, 50)); ?></p>
        </div>
        
        <div class="status-timeline">
            <div class="status-step <?php echo $status_step >= 1 ? 'completed' : ''; ?>">
                <div class="status-icon">
                    <i class="fas fa-clipboard-list"></i>
                </div>
                <div class="status-label">Order Confirmed</div>
            </div>
            <div class="status-step <?php echo $status_step >= 2 ? 'completed' : ($status_step == 1 ? 'active' : ''); ?>">
                <div class="status-icon">
                    <i class="fas fa-utensils"></i>
                </div>
                <div class="status-label">Food Picked Up</div>
            </div>
            <div class="status-step <?php echo $status_step >= 3 ? 'completed' : ($status_step == 2 ? 'active' : ''); ?>">
                <div class="status-icon">
                    <i class="fas fa-hand-holding-heart"></i>
                </div>
                <div class="status-label">Delivered to NGO</div>
            </div>
        </div>
        
        <?php if ($delivery['delivery_name']): ?>
        <div class="delivery-person-card">
            <i class="fas fa-motorcycle" style="font-size: 40px;"></i>
            <div>
                <h3><?php echo htmlspecialchars($delivery['delivery_name']); ?></h3>
                <p><i class="fas fa-phone"></i> <?php echo $delivery['delivery_contact']; ?></p>
                <p><i class="fas fa-truck"></i> <?php echo $delivery['vehicle_no']; ?></p>
            </div>
            <div class="eta-box">
                <div class="eta-value" id="etaValue"><?php echo $delivery['estimated_time'] ?? '10'; ?> min</div>
                <small>Estimated Arrival</small>
                <span class="live-badge">LIVE</span>
            </div>
        </div>
        <?php endif; ?>
        
        <div class="map-container">
            <div id="map"></div>
        </div>
        
        <div class="delivery-info">
            <h3><i class="fas fa-info-circle"></i> Delivery Details</h3>
            <div class="info-grid">
                <div class="info-card">
                    <i class="fas fa-store"></i>
                    <strong>Pickup Location:</strong><br>
                    <?php echo htmlspecialchars(substr($delivery['pickup_address'], 0, 100)); ?>
                </div>
                <div class="info-card">
                    <i class="fas fa-building"></i>
                    <strong>NGO:</strong><br>
                    <?php echo htmlspecialchars($delivery['ngo_name'] ?? 'Assigning...'); ?>
                </div>
                <div class="info-card">
                    <i class="fas fa-weight-hanging"></i>
                    <strong>Quantity:</strong><br>
                    <?php echo $delivery['quantity']; ?> kg
                </div>
                <div class="info-card">
                    <i class="fas fa-road"></i>
                    <strong>Distance:</strong><br>
                    <?php echo $delivery['distance_km'] ?? 'Calculating'; ?> km
                </div>
            </div>
        </div>
    </div>
    
    <script>
        let map;
        let pickupMarker, ngoMarker, deliveryMarker;
        let routingControl;
        
        const pickup = { lat: <?php echo $delivery['pickup_lat']; ?>, lng: <?php echo $delivery['pickup_lng']; ?> };
        const ngo = { lat: <?php echo $delivery['ngo_lat'] ?? $delivery['pickup_lat']; ?>, lng: <?php echo $delivery['ngo_lng'] ?? $delivery['pickup_lng']; ?> };
        let current = { lat: <?php echo $delivery['current_lat'] ?? $delivery['pickup_lat']; ?>, lng: <?php echo $delivery['current_lng'] ?? $delivery['pickup_lng']; ?> };
        
        function initMap() {
            map = L.map('map').setView([pickup.lat, pickup.lng], 13);
            
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors',
                maxZoom: 19
            }).addTo(map);
            
            // Pickup marker
            const pickupIcon = L.divIcon({
                html: '<div style="background: #4CAF50; width: 35px; height: 35px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 18px;"><i class="fas fa-store"></i></div>',
                iconSize: [35, 35],
                className: 'custom-icon'
            });
            pickupMarker = L.marker([pickup.lat, pickup.lng], { icon: pickupIcon }).addTo(map);
            pickupMarker.bindPopup('<b>📍 Pickup Location</b><br>Food will be picked up here');
            
            // NGO marker
            const ngoIcon = L.divIcon({
                html: '<div style="background: #FF4444; width: 35px; height: 35px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 18px;"><i class="fas fa-building"></i></div>',
                iconSize: [35, 35],
                className: 'custom-icon'
            });
            ngoMarker = L.marker([ngo.lat, ngo.lng], { icon: ngoIcon }).addTo(map);
            ngoMarker.bindPopup('<b>🏢 NGO Location</b><br>Food will be delivered here');
            
            // Delivery marker
            const deliveryIcon = L.divIcon({
                html: '<div style="background: #2196F3; width: 35px; height: 35px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 18px; animation: bounce 0.5s infinite;"><i class="fas fa-motorcycle"></i></div>',
                iconSize: [35, 35],
                className: 'custom-icon'
            });
            deliveryMarker = L.marker([current.lat, current.lng], { icon: deliveryIcon }).addTo(map);
            deliveryMarker.bindPopup('<b>🛵 Delivery Person</b><br>On the way to pickup');
            
            // Add CSS animation
            const style = document.createElement('style');
            style.textContent = `
                @keyframes bounce {
                    0%, 100% { transform: translateY(0); }
                    50% { transform: translateY(-5px); }
                }
            `;
            document.head.appendChild(style);
            
            // Fit bounds
            const bounds = L.latLngBounds([pickup, ngo, current]);
            map.fitBounds(bounds);
            
            // Simulate real-time updates (every 10 seconds)
            setInterval(updateLocation, 10000);
        }
        
        function updateLocation() {
            // Simulate movement (in production, fetch from database)
            if (current.lat < pickup.lat - 0.005) {
                current.lat += 0.002;
                current.lng += 0.002;
                deliveryMarker.setLatLng([current.lat, current.lng]);
                
                // Update ETA
                const remaining = Math.max(1, Math.ceil(Math.random() * 10));
                document.getElementById('etaValue').innerHTML = remaining + ' min';
                
                // Center map on delivery person
                map.setView([current.lat, current.lng], 13);
            }
        }
        
        window.addEventListener('load', initMap);
    </script>
</body>
</html>
