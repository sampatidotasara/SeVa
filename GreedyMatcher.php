<?php
class GreedyMatcher {
    private $conn;
    
    public function __construct($conn) {
        $this->conn = $conn;
    }
    
    // Calculate distance using Haversine formula
    public function calculateDistance($lat1, $lon1, $lat2, $lon2) {
        if (!$lat1 || !$lon1 || !$lat2 || !$lon2) return 999;
        
        $lat1 = deg2rad($lat1);
        $lon1 = deg2rad($lon1);
        $lat2 = deg2rad($lat2);
        $lon2 = deg2rad($lon2);
        
        $dlat = $lat2 - $lat1;
        $dlon = $lon2 - $lon1;
        
        $a = sin($dlat/2) * sin($dlat/2) + 
             cos($lat1) * cos($lat2) * 
             sin($dlon/2) * sin($dlon/2);
        
        $c = 2 * atan2(sqrt($a), sqrt(1-$a));
        $distance = 6371 * $c;
        
        return round($distance, 2);
    }
    
    // Greedy algorithm to find best NGO
    public function findBestNGO($donor_lat, $donor_lng) {
        $sql = "SELECT ngo_id, name, location, latitude, longitude, status 
                FROM ngo 
                WHERE latitude IS NOT NULL AND longitude IS NOT NULL 
                AND status = 'active'";
        
        $result = mysqli_query($this->conn, $sql);
        $ngos = [];
        
        while ($ngo = mysqli_fetch_assoc($result)) {
            $distance = $this->calculateDistance(
                $donor_lat, $donor_lng, 
                $ngo['latitude'], $ngo['longitude']
            );
            
            // Get pending donations count for this NGO
            $pending_sql = "SELECT COUNT(*) as pending FROM donation WHERE ngo_id = {$ngo['ngo_id']} AND status = 'pending'";
            $pending_result = mysqli_query($this->conn, $pending_sql);
            $pending = mysqli_fetch_assoc($pending_result);
            
            $ngo['distance'] = $distance;
            // Greedy score: lower distance and lower pending = higher score
            $ngo['score'] = (100 - ($distance * 2)) - ($pending['pending'] * 5);
            $ngos[] = $ngo;
        }
        
        // Sort by score (highest first)
        usort($ngos, function($a, $b) {
            return $b['score'] <=> $a['score'];
        });
        
        return !empty($ngos) ? $ngos[0] : null;
    }
    
    // Find best delivery person (closest to pickup)
    public function findBestDeliveryPerson($pickup_lat, $pickup_lng) {
        $sql = "SELECT delivery_id, name, contact, vehicle_no, current_lat, current_lng, status 
                FROM delivery_personnel 
                WHERE status = 'available' 
                AND current_lat IS NOT NULL AND current_lng IS NOT NULL";
        
        $result = mysqli_query($this->conn, $sql);
        $delivery_persons = [];
        
        while ($dp = mysqli_fetch_assoc($result)) {
            $distance = $this->calculateDistance(
                $pickup_lat, $pickup_lng,
                $dp['current_lat'], $dp['current_lng']
            );
            
            $dp['distance'] = $distance;
            $dp['eta'] = ceil($distance * 3); // 3 minutes per km
            $delivery_persons[] = $dp;
        }
        
        // Sort by distance (closest first)
        usort($delivery_persons, function($a, $b) {
            return $a['distance'] <=> $b['distance'];
        });
        
        return !empty($delivery_persons) ? $delivery_persons[0] : null;
    }
}
?>
