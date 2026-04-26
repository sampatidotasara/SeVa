<?php
session_start();
include "db.php";

if (!isset($_SESSION['donor_id'])) {
    header("Location: donor_login.html");
    exit();
}

$donor_id = $_SESSION['donor_id'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Donate Food - SeVa</title>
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
        .container {
            display: flex;
            min-height: calc(100vh - 70px);
        }
        .form-container {
            flex: 1;
            padding: 30px;
            background: white;
            overflow-y: auto;
            max-width: 500px;
        }
        .map-container {
            flex: 2;
            position: sticky;
            top: 0;
            height: calc(100vh - 70px);
        }
        #map {
            height: 100%;
            width: 100%;
        }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }
        input, textarea, select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
        }
        button {
            background: #4CAF50;
            color: white;
            padding: 14px 30px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 600;
            width: 100%;
        }
        .location-btn {
            background: #2196F3;
            margin-top: 10px;
        }
        .selected-location {
            background: #e8f5e9;
            padding: 10px;
            border-radius: 8px;
            margin-top: 10px;
            font-size: 12px;
        }
        h2 {
            color: #4CAF50;
            margin-bottom: 20px;
        }
        .ngo-suggestion {
            background: #fff3e0;
            padding: 15px;
            border-radius: 8px;
            margin-top: 20px;
            border-left: 4px solid #FF9800;
            display: none;
        }
        @media (max-width: 768px) {
            .container {
                flex-direction: column;
            }
            .map-container {
                height: 400px;
                position: relative;
            }
            .form-container {
                max-width: 100%;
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
    
    <div class="container">
        <div class="form-container">
            <h2><i class="fas fa-hand-holding-heart"></i> Donate Food</h2>
            
            <form id="donationForm" method="POST" action="process_donation.php">
                <div class="form-group">
                    <label>Food Details</label>
                    <textarea name="food_details" rows="3" required placeholder="Describe the food items (e.g., Rice, Vegetables, Bread)..."></textarea>
                </div>
                
                <div class="form-group">
                    <label>Quantity (kg)</label>
                    <input type="number" name="quantity" step="0.1" required placeholder="e.g., 5.5">
                </div>
                
                <div class="form-group">
                    <label>Pickup Address</label>
                    <input type="text" id="pickup_address" name="pickup_address" required placeholder="Click on map to select location">
                </div>
                
                <button type="button" class="location-btn" onclick="getCurrentLocation()">
                    <i class="fas fa-location-dot"></i> Use My Current Location
                </button>
                
                <input type="hidden" id="pickup_lat" name="pickup_lat">
                <input type="hidden" id="pickup_lng" name="pickup_lng">
                
                <div class="selected-location" id="locationInfo"></div>
                
                <div id="ngoInfo" class="ngo-suggestion">
                    <strong><i class="fas fa-building"></i> Suggested NGO:</strong>
                    <p id="ngoName"></p>
                    <p id="ngoDistance"></p>
                </div>
                
                <div class="form-group">
                    <label>Additional Notes</label>
                    <textarea name="notes" rows="2" placeholder="Special instructions for pickup..."></textarea>
                </div>
                
                <button type="submit">Submit Donation</button>
            </form>
        </div>
        
        <div class="map-container">
            <div id="map"></div>
        </div>
    </div>
    
    <script>
        let map;
        let marker;
        let ngoMarkers = [];
        let ngos = [];
        
        // NGO data from PHP
        const ngoData = <?php
            $sql = "SELECT ngo_id, name, location, latitude, longitude FROM ngo WHERE latitude IS NOT NULL";
            $result = mysqli_query($conn, $sql);
            $ngos = [];
            while ($row = mysqli_fetch_assoc($result)) {
                $ngos[] = $row;
            }
            echo json_encode($ngos);
        ?>;
        
        function initMap() {
            const defaultCenter = [28.6139, 77.2090];
            
            map = L.map('map').setView(defaultCenter, 12);
            
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors',
                maxZoom: 19
            }).addTo(map);
            
            // Add NGO markers
            ngoData.forEach(ngo => {
                const customIcon = L.divIcon({
                    html: '<div style="background: #FF4444; width: 30px; height: 30px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 16px;"><i class="fas fa-building"></i></div>',
                    iconSize: [30, 30],
                    className: 'ngo-marker'
                });
                
                const ngoMarker = L.marker([ngo.latitude, ngo.longitude], { icon: customIcon }).addTo(map);
                ngoMarker.bindPopup(`
                    <b>${ngo.name}</b><br>
                    ${ngo.location}<br>
                    <button onclick="selectNGO(${ngo.ngo_id})">Select this NGO</button>
                `);
                
                ngoMarkers.push({ marker: ngoMarker, data: ngo });
            });
            
            map.on('click', function(e) {
                const lat = e.latlng.lat;
                const lng = e.latlng.lng;
                placeMarker(lat, lng);
                reverseGeocode(lat, lng);
            });
        }
        
        function placeMarker(lat, lng) {
            if (marker) {
                map.removeLayer(marker);
            }
            
            const customIcon = L.divIcon({
                html: '<div style="background: #4CAF50; width: 30px; height: 30px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 16px;"><i class="fas fa-map-marker-alt"></i></div>',
                iconSize: [30, 30],
                className: 'pickup-marker'
            });
            
            marker = L.marker([lat, lng], { icon: customIcon, draggable: true }).addTo(map);
            
            marker.on('dragend', function(e) {
                const pos = marker.getLatLng();
                reverseGeocode(pos.lat, pos.lng);
            });
            
            document.getElementById('pickup_lat').value = lat;
            document.getElementById('pickup_lng').value = lng;
            
            findNearestNGO(lat, lng);
        }
        
        function reverseGeocode(lat, lng) {
            fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}&zoom=18&addressdetails=1`)
                .then(response => response.json())
                .then(data => {
                    if (data.display_name) {
                        document.getElementById('pickup_address').value = data.display_name.substring(0, 200);
                        document.getElementById('locationInfo').innerHTML = `
                            <strong>Selected Location:</strong><br>
                            📍 Lat: ${lat.toFixed(6)}<br>
                            📍 Lng: ${lng.toFixed(6)}<br>
                            📍 Address: ${data.display_name.substring(0, 150)}...
                        `;
                    }
                })
                .catch(error => console.log('Geocoding error:', error));
        }
        
        function findNearestNGO(lat, lng) {
            let nearest = null;
            let minDistance = Infinity;
            
            function calculateDistance(lat1, lon1, lat2, lon2) {
                const R = 6371;
                const dLat = (lat2 - lat1) * Math.PI / 180;
                const dLon = (lon2 - lon1) * Math.PI / 180;
                const a = Math.sin(dLat/2) * Math.sin(dLat/2) +
                          Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                          Math.sin(dLon/2) * Math.sin(dLon/2);
                const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
                return R * c;
            }
            
            ngoData.forEach(ngo => {
                const distance = calculateDistance(lat, lng, ngo.latitude, ngo.longitude);
                if (distance < minDistance) {
                    minDistance = distance;
                    nearest = ngo;
                }
            });
            
            if (nearest && minDistance <= 20) {
                document.getElementById('ngoInfo').style.display = 'block';
                document.getElementById('ngoName').innerHTML = `<i class="fas fa-building"></i> ${nearest.name} (${nearest.location})`;
                document.getElementById('ngoDistance').innerHTML = `<i class="fas fa-road"></i> Distance: ${minDistance.toFixed(2)} km`;
                
                // Highlight nearest NGO
                ngoMarkers.forEach(item => {
                    if (item.data.ngo_id === nearest.ngo_id) {
                        item.marker.openPopup();
                        map.setView([item.data.latitude, item.data.longitude], 13);
                    }
                });
            }
        }
        
        function getCurrentLocation() {
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(function(position) {
                    const lat = position.coords.latitude;
                    const lng = position.coords.longitude;
                    map.setView([lat, lng], 15);
                    placeMarker(lat, lng);
                    reverseGeocode(lat, lng);
                }, function(error) {
                    alert('Error getting location: ' + error.message);
                });
            } else {
                alert('Geolocation is not supported by this browser');
            }
        }
        
        function selectNGO(ngoId) {
            document.getElementById('selected_ngo').value = ngoId;
            alert('NGO selected for this donation!');
        }
        
        window.addEventListener('load', initMap);
    </script>
</body>
</html>
