<?php
session_start();
if (!isset($_SESSION['donor_id']) || !isset($_SESSION['last_donation'])) {
    header("Location: donor_login.html");
    exit();
}

$donation = $_SESSION['last_donation'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Donation Confirmed - SeVa</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            padding: 20px;
        }
        .confirmation-card {
            background: white;
            border-radius: 20px;
            padding: 40px;
            max-width: 500px;
            width: 100%;
            text-align: center;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            animation: slideIn 0.5s ease-out;
        }
        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-50px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .success-icon {
            width: 80px;
            height: 80px;
            background: #4CAF50;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            animation: scaleIn 0.5s ease-out;
        }
        @keyframes scaleIn {
            from { transform: scale(0); }
            to { transform: scale(1); }
        }
        .success-icon i {
            font-size: 40px;
            color: white;
        }
        h1 {
            color: #333;
            margin-bottom: 10px;
        }
        .donation-id {
            background: #f0f0f0;
            padding: 10px;
            border-radius: 10px;
            margin: 20px 0;
            font-family: monospace;
            font-size: 18px;
        }
        .info-box {
            background: #e8f5e9;
            padding: 20px;
            border-radius: 10px;
            margin: 20px 0;
            text-align: left;
        }
        .info-item {
            padding: 10px 0;
            border-bottom: 1px solid #c8e6c9;
        }
        .info-item:last-child {
            border-bottom: none;
        }
        .track-btn, .dashboard-btn {
            background: #FF9800;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 10px;
            width: 100%;
            text-decoration: none;
            display: inline-block;
        }
        .dashboard-btn {
            background: #2196F3;
        }
    </style>
</head>
<body>
    <div class="confirmation-card">
        <div class="success-icon">
            <i class="fas fa-check"></i>
        </div>
        
        <h1>Donation Confirmed!</h1>
        <p>Thank you for helping reduce food waste</p>
        
        <div class="donation-id">
            <strong>Donation ID:</strong> #<?php echo $donation['donation_id']; ?>
        </div>
        
        <div class="info-box">
            <div class="info-item">
                <i class="fas fa-building"></i> <strong>Assigned NGO:</strong><br>
                <?php echo htmlspecialchars($donation['ngo_name']); ?>
                <?php if ($donation['distance'] > 0): ?>
                    <br><small>📏 Distance: <?php echo $donation['distance']; ?> km</small>
                <?php endif; ?>
            </div>
            <div class="info-item">
                <i class="fas fa-motorcycle"></i> <strong>Delivery Partner:</strong><br>
                <?php echo htmlspecialchars($donation['delivery_name']); ?>
                <?php if ($donation['eta'] > 0): ?>
                    <br><small>⏱️ ETA: <?php echo $donation['eta']; ?> minutes</small>
                <?php endif; ?>
            </div>
        </div>
        
        <a href="track_delivery.php?id=<?php echo $donation['donation_id']; ?>" class="track-btn">
            <i class="fas fa-map-marker-alt"></i> Track Your Donation Live
        </a>
        
        <a href="donor_dashboard.php" class="dashboard-btn">
            <i class="fas fa-tachometer-alt"></i> Go to Dashboard
        </a>
    </div>
</body>
</html>
