<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include "db.php";

class AssignmentAlgorithms {
    private $conn;
    
    public function __construct($conn) {
        $this->conn = $conn;
    }
    
    /**
     * Get available donations and NGOs with location data
     */
    public function getAssignmentData() {
        // Get pending donations with donor location
        $donations_sql = "SELECT d.donation_id, d.food_details, d.quantity, d.pickup_lat, d.pickup_lng, 
                                 d.donor_id, don.name as donor_name
                          FROM donation d
                          LEFT JOIN donor don ON d.donor_id = don.donor_id
                          WHERE d.status = 'pending' 
                          AND d.pickup_lat IS NOT NULL 
                          AND d.pickup_lng IS NOT NULL
                          LIMIT 20";
        $donations_result = mysqli_query($this->conn, $donations_sql);
        $donations = [];
        while($row = mysqli_fetch_assoc($donations_result)) {
            $donations[] = $row;
        }
        
        // Get active NGOs with location data
        $ngos_sql = "SELECT ngo_id, name, location, latitude, longitude, contact
                     FROM ngo 
                     WHERE status = 'active' 
                     AND latitude IS NOT NULL 
                     AND longitude IS NOT NULL";
        $ngos_result = mysqli_query($this->conn, $ngos_sql);
        $ngos = [];
        while($row = mysqli_fetch_assoc($ngos_result)) {
            $ngos[] = $row;
        }
        
        return ['donations' => $donations, 'ngos' => $ngos];
    }
    
    /**
     * Calculate distance between two points using Haversine formula
     */
    private function calculateDistance($lat1, $lon1, $lat2, $lon2) {
        if(empty($lat1) || empty($lon1) || empty($lat2) || empty($lon2)) {
            return 999999; // Very large distance if no coordinates
        }
        $R = 6371; // Earth's radius in km
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat/2) * sin($dLat/2) + 
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * 
             sin($dLon/2) * sin($dLon/2);
        $c = 2 * atan2(sqrt($a), sqrt(1-$a));
        return $R * $c;
    }
    
    /**
     * Build cost matrix (distance between each donation and NGO)
     */
    private function buildCostMatrix($donations, $ngos) {
        $costMatrix = [];
        foreach($donations as $i => $donation) {
            foreach($ngos as $j => $ngo) {
                $distance = $this->calculateDistance(
                    $donation['pickup_lat'], $donation['pickup_lng'],
                    $ngo['latitude'], $ngo['longitude']
                );
                // Cost is distance, but we also consider quantity for prioritization
                $costMatrix[$i][$j] = $distance;
            }
        }
        return $costMatrix;
    }
    
    /**
     * Algorithm 1: Greedy + Matching
     * Time Complexity: O(n log n) or O(n * m)
     * Strategy: Assign each donation to nearest available NGO
     */
    public function greedyAssignment($donations, $ngos) {
        $startTime = microtime(true);
        $assignments = [];
        $assignedNGOs = [];
        
        foreach($donations as $donationIndex => $donation) {
            $bestDistance = PHP_INT_MAX;
            $bestNGOIndex = -1;
            
            foreach($ngos as $ngoIndex => $ngo) {
                if(in_array($ngoIndex, $assignedNGOs)) continue; // NGO already assigned
                
                $distance = $this->calculateDistance(
                    $donation['pickup_lat'], $donation['pickup_lng'],
                    $ngo['latitude'], $ngo['longitude']
                );
                
                if($distance < $bestDistance) {
                    $bestDistance = $distance;
                    $bestNGOIndex = $ngoIndex;
                }
            }
            
            if($bestNGOIndex != -1) {
                $assignments[] = [
                    'donation_id' => $donation['donation_id'],
                    'donation_name' => $donation['donor_name'],
                    'food_details' => $donation['food_details'],
                    'quantity' => $donation['quantity'],
                    'ngo_id' => $ngos[$bestNGOIndex]['ngo_id'],
                    'ngo_name' => $ngos[$bestNGOIndex]['name'],
                    'distance' => round($bestDistance, 2),
                    'cost' => round($bestDistance, 2)
                ];
                $assignedNGOs[] = $bestNGOIndex;
            }
        }
        
        $endTime = microtime(true);
        $executionTime = ($endTime - $startTime) * 1000; // in milliseconds
        
        $totalDistance = array_sum(array_column($assignments, 'distance'));
        $throughput = count($assignments) / ($executionTime / 1000); // assignments per second
        
        return [
            'algorithm' => 'Greedy + Matching',
            'time_complexity' => 'O(n log n)',
            'execution_time_ms' => round($executionTime, 3),
            'throughput' => round($throughput, 2),
            'latency_ms' => round($executionTime / max(1, count($assignments)), 3),
            'total_assignments' => count($assignments),
            'total_distance_km' => round($totalDistance, 2),
            'avg_distance_km' => count($assignments) > 0 ? round($totalDistance / count($assignments), 2) : 0,
            'assignments' => $assignments
        ];
    }
    
    /**
     * Algorithm 2: Hungarian Algorithm (Munkres Assignment)
     * Time Complexity: O(n^3)
     * Strategy: Optimal assignment minimizing total cost
     */
    public function hungarianAssignment($donations, $ngos) {
        $startTime = microtime(true);
        
        $n = count($donations);
        $m = count($ngos);
        
        // If more donations than NGOs, pad the matrix
        $size = max($n, $m);
        $costMatrix = array_fill(0, $size, array_fill(0, $size, PHP_INT_MAX / 2));
        
        for($i = 0; $i < $n; $i++) {
            for($j = 0; $j < $m; $j++) {
                $costMatrix[$i][$j] = $this->calculateDistance(
                    $donations[$i]['pickup_lat'], $donations[$i]['pickup_lng'],
                    $ngos[$j]['latitude'], $ngos[$j]['longitude']
                );
            }
        }
        
        // Apply Hungarian Algorithm
        $assignments = $this->hungarianAlgorithm($costMatrix, $n, $m);
        
        // Build results
        $results = [];
        $totalDistance = 0;
        
        foreach($assignments as $donationIdx => $ngoIdx) {
            if($donationIdx < $n && $ngoIdx < $m && $ngoIdx !== null) {
                $distance = $costMatrix[$donationIdx][$ngoIdx];
                $results[] = [
                    'donation_id' => $donations[$donationIdx]['donation_id'],
                    'donation_name' => $donations[$donationIdx]['donor_name'],
                    'food_details' => $donations[$donationIdx]['food_details'],
                    'quantity' => $donations[$donationIdx]['quantity'],
                    'ngo_id' => $ngos[$ngoIdx]['ngo_id'],
                    'ngo_name' => $ngos[$ngoIdx]['name'],
                    'distance' => round($distance, 2),
                    'cost' => round($distance, 2)
                ];
                $totalDistance += $distance;
            }
        }
        
        $endTime = microtime(true);
        $executionTime = ($endTime - $startTime) * 1000;
        $throughput = count($results) / ($executionTime / 1000);
        
        return [
            'algorithm' => 'Hungarian Algorithm',
            'time_complexity' => 'O(n³)',
            'execution_time_ms' => round($executionTime, 3),
            'throughput' => round($throughput, 2),
            'latency_ms' => round($executionTime / max(1, count($results)), 3),
            'total_assignments' => count($results),
            'total_distance_km' => round($totalDistance, 2),
            'avg_distance_km' => count($results) > 0 ? round($totalDistance / count($results), 2) : 0,
            'assignments' => $results
        ];
    }
    
    /**
     * Hungarian Algorithm Implementation
     */
    private function hungarianAlgorithm($costMatrix, $n, $m) {
        $size = count($costMatrix);
        $u = array_fill(0, $size + 1, 0);
        $v = array_fill(0, $size + 1, 0);
        $p = array_fill(0, $size + 1, 0);
        $way = array_fill(0, $size + 1, 0);
        
        for($i = 1; $i <= $size; $i++) {
            $p[0] = $i;
            $j0 = 0;
            $minv = array_fill(0, $size + 1, PHP_INT_MAX);
            $used = array_fill(0, $size + 1, false);
            
            do {
                $used[$j0] = true;
                $i0 = $p[$j0];
                $delta = PHP_INT_MAX;
                $j1 = 0;
                
                for($j = 1; $j <= $size; $j++) {
                    if(!$used[$j]) {
                        $cur = $costMatrix[$i0 - 1][$j - 1] - $u[$i0] - $v[$j];
                        if($cur < $minv[$j]) {
                            $minv[$j] = $cur;
                            $way[$j] = $j0;
                        }
                        if($minv[$j] < $delta) {
                            $delta = $minv[$j];
                            $j1 = $j;
                        }
                    }
                }
                
                for($j = 0; $j <= $size; $j++) {
                    if($used[$j]) {
                        $u[$p[$j]] += $delta;
                        $v[$j] -= $delta;
                    } else {
                        $minv[$j] -= $delta;
                    }
                }
                $j0 = $j1;
            } while($p[$j0] != 0);
            
            do {
                $j1 = $way[$j0];
                $p[$j0] = $p[$j1];
                $j0 = $j1;
            } while($j0);
        }
        
        $assignment = [];
        for($j = 1; $j <= $size; $j++) {
            if($p[$j] != 0) {
                $assignment[$p[$j] - 1] = $j - 1;
            }
        }
        
        return $assignment;
    }
    
    /**
     * Algorithm 3: Min-Cost Max-Flow
     * Time Complexity: O(F * E log V) or O(n³)
     * Strategy: Maximize flow while minimizing cost
     */
    public function minCostMaxFlowAssignment($donations, $ngos) {
        $startTime = microtime(true);
        
        $n = count($donations);
        $m = count($ngos);
        
        // Build graph for min-cost max-flow
        // Node 0: source, nodes 1-n: donations, nodes n+1 to n+m: NGOs, node n+m+1: sink
        $graph = [];
        $source = 0;
        $sink = $n + $m + 1;
        
        // Initialize graph
        for($i = 0; $i <= $sink; $i++) {
            $graph[$i] = [];
        }
        
        // Add edges from source to donations (capacity 1, cost 0)
        for($i = 1; $i <= $n; $i++) {
            $graph[$source][] = ['to' => $i, 'capacity' => 1, 'cost' => 0, 'rev' => count($graph[$i])];
            $graph[$i][] = ['to' => $source, 'capacity' => 0, 'cost' => 0, 'rev' => count($graph[$source]) - 1];
        }
        
        // Add edges from donations to NGOs (capacity 1, cost = distance)
        for($i = 1; $i <= $n; $i++) {
            for($j = 1; $j <= $m; $j++) {
                $distance = $this->calculateDistance(
                    $donations[$i-1]['pickup_lat'], $donations[$i-1]['pickup_lng'],
                    $ngos[$j-1]['latitude'], $ngos[$j-1]['longitude']
                );
                $cost = round($distance, 2);
                
                $graph[$i][] = ['to' => $n + $j, 'capacity' => 1, 'cost' => $cost, 'rev' => count($graph[$n + $j])];
                $graph[$n + $j][] = ['to' => $i, 'capacity' => 0, 'cost' => -$cost, 'rev' => count($graph[$i]) - 1];
            }
        }
        
        // Add edges from NGOs to sink (capacity 1, cost 0)
        for($j = 1; $j <= $m; $j++) {
            $graph[$n + $j][] = ['to' => $sink, 'capacity' => 1, 'cost' => 0, 'rev' => count($graph[$sink])];
            $graph[$sink][] = ['to' => $n + $j, 'capacity' => 0, 'cost' => 0, 'rev' => count($graph[$n + $j]) - 1];
        }
        
        // Run min-cost max-flow algorithm
        $totalFlow = 0;
        $totalCost = 0;
        $potential = array_fill(0, $sink + 1, 0);
        $prevNode = array_fill(0, $sink + 1, -1);
        $prevEdge = array_fill(0, $sink + 1, -1);
        
        while($totalFlow < $n) {
            $dist = array_fill(0, $sink + 1, PHP_INT_MAX);
            $dist[$source] = 0;
            $inQueue = array_fill(0, $sink + 1, false);
            $queue = [$source];
            $inQueue[$source] = true;
            
            while(!empty($queue)) {
                $node = array_shift($queue);
                $inQueue[$node] = false;
                
                foreach($graph[$node] as $edgeIdx => $edge) {
                    if($edge['capacity'] > 0 && $dist[$edge['to']] > $dist[$node] + $edge['cost'] + $potential[$node] - $potential[$edge['to']]) {
                        $dist[$edge['to']] = $dist[$node] + $edge['cost'] + $potential[$node] - $potential[$edge['to']];
                        $prevNode[$edge['to']] = $node;
                        $prevEdge[$edge['to']] = $edgeIdx;
                        
                        if(!$inQueue[$edge['to']]) {
                                            $queue[] = $edge['to'];
                            $inQueue[$edge['to']] = true;
                        }
                    }
                }
            }
            
            if($dist[$sink] == PHP_INT_MAX) break;
            
            for($i = 0; $i <= $sink; $i++) {
                if($dist[$i] < PHP_INT_MAX) {
                    $potential[$i] += $dist[$i];
                }
            }
            
            $augmentFlow = PHP_INT_MAX;
            for($node = $sink; $node != $source; $node = $prevNode[$node]) {
                $edge = $graph[$prevNode[$node]][$prevEdge[$node]];
                $augmentFlow = min($augmentFlow, $edge['capacity']);
            }
            
            for($node = $sink; $node != $source; $node = $prevNode[$node]) {
                $edge = &$graph[$prevNode[$node]][$prevEdge[$node]];
                $edge['capacity'] -= $augmentFlow;
                $graph[$node][$edge['rev']]['capacity'] += $augmentFlow;
                $totalCost += $augmentFlow * $edge['cost'];
            }
            
            $totalFlow += $augmentFlow;
        }
        
        // Extract assignments from flows
        $assignments = [];
        for($i = 1; $i <= $n; $i++) {
            foreach($graph[$i] as $edge) {
                if($edge['to'] > $n && $edge['to'] <= $n + $m && $edge['capacity'] == 0) {
                    $ngoIdx = $edge['to'] - $n - 1;
                    $distance = $this->calculateDistance(
                        $donations[$i-1]['pickup_lat'], $donations[$i-1]['pickup_lng'],
                        $ngos[$ngoIdx]['latitude'], $ngos[$ngoIdx]['longitude']
                    );
                    
                    $assignments[] = [
                        'donation_id' => $donations[$i-1]['donation_id'],
                        'donation_name' => $donations[$i-1]['donor_name'],
                        'food_details' => $donations[$i-1]['food_details'],
                        'quantity' => $donations[$i-1]['quantity'],
                        'ngo_id' => $ngos[$ngoIdx]['ngo_id'],
                        'ngo_name' => $ngos[$ngoIdx]['name'],
                        'distance' => round($distance, 2),
                        'cost' => round($distance, 2)
                    ];
                    break;
                }
            }
        }
        
        $endTime = microtime(true);
        $executionTime = ($endTime - $startTime) * 1000;
        $throughput = count($assignments) / ($executionTime / 1000);
        
        return [
            'algorithm' => 'Min-Cost Max-Flow',
            'time_complexity' => 'O(F × E log V)',
            'execution_time_ms' => round($executionTime, 3),
            'throughput' => round($throughput, 2),
            'latency_ms' => round($executionTime / max(1, count($assignments)), 3),
            'total_assignments' => count($assignments),
            'total_cost' => round($totalCost, 2),
            'total_distance_km' => round(array_sum(array_column($assignments, 'distance')), 2),
            'avg_distance_km' => count($assignments) > 0 ? round(array_sum(array_column($assignments, 'distance')) / count($assignments), 2) : 0,
            'assignments' => $assignments
        ];
    }
    
    /**
     * Run all algorithms and compare results
     */
    public function compareAlgorithms() {
        $data = $this->getAssignmentData();
        $donations = $data['donations'];
        $ngos = $data['ngos'];
        
        if(count($donations) == 0 || count($ngos) == 0) {
            return ['error' => 'Not enough data for comparison. Need at least one donation and one NGO with location data.'];
        }
        
        $greedyResult = $this->greedyAssignment($donations, $ngos);
        $hungarianResult = $this->hungarianAssignment($donations, $ngos);
        $minCostResult = $this->minCostMaxFlowAssignment($donations, $ngos);
        
        return [
            'greedy' => $greedyResult,
            'hungarian' => $hungarianResult,
            'mincost' => $minCostResult
        ];
    }
}

// Handle AJAX request
if(isset($_GET['action']) && $_GET['action'] == 'compare') {
    $algo = new AssignmentAlgorithms($conn);
    $results = $algo->compareAlgorithms();
    header('Content-Type: application/json');
    echo json_encode($results);
    exit();
}
?>
