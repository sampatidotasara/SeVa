<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include "db.php";
include "assignment_algorithms.php";

// Check if admin is logged in
if(!isset($_SESSION['admin_id'])){
    header("Location: admin_login.html");
    exit();
}

$algo = new AssignmentAlgorithms($conn);
$comparisonResults = $algo->compareAlgorithms();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Algorithm Comparison - Donation Assignment</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', sans-serif; }
        body { background: #f4f7f2; padding: 20px; }
        .container { max-width: 1400px; margin: 0 auto; }
        h1 { color: #0b4f3a; text-align: center; margin-bottom: 30px; }
        h2 { color: #0b4f3a; margin: 30px 0 15px; }
        
        .comparison-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 25px;
            margin-bottom: 40px;
        }
        
        .algo-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        
        .algo-card:hover { transform: translateY(-5px); }
        
        .algo-header {
            background: linear-gradient(135deg, #0b4f3a, #2c9e63);
            color: white;
            padding: 20px;
            text-align: center;
        }
        
        .algo-header h3 { font-size: 1.5rem; margin-bottom: 10px; }
        .complexity { font-size: 0.85rem; opacity: 0.9; }
        
        .algo-stats {
            padding: 20px;
        }
        
        .stat-item {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .stat-label { font-weight: 600; color: #4a5568; }
        .stat-value { font-weight: 700; color: #2c9e63; font-size: 1.1rem; }
        
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .badge.best { background: #d4edda; color: #155724; }
        .badge.worst { background: #f8d7da; color: #721c24; }
        
        .chart-container {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .chart-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }
        
        .assignments-table {
            background: white;
            border-radius: 15px;
            padding: 20px;
            overflow-x: auto;
        }
        
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #e2e8f0; }
        th { background: #f4f7f2; color: #0b4f3a; }
        
        .btn-back {
            background: #2c9e63;
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            margin-bottom: 20px;
            font-size: 1rem;
        }
        
        .btn-back:hover { background: #0b4f3a; }
        
        .summary-box {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 30px;
            text-align: center;
        }
        
        @media (max-width: 900px) {
            .comparison-grid { grid-template-columns: 1fr; }
            .chart-row { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="container">
        <button class="btn-back" onclick="window.location.href='admin_dashboard.php'">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </button>
        
        <h1><i class="fas fa-chart-line"></i> Donation Assignment Algorithm Comparison</h1>
        
        <?php if(isset($comparisonResults['error'])): ?>
            <div style="background: #f8d7da; color: #721c24; padding: 20px; border-radius: 10px; text-align: center;">
                <i class="fas fa-exclamation-triangle"></i> <?php echo $comparisonResults['error']; ?>
            </div>
        <?php else: ?>
        
        <div class="summary-box">
            <i class="fas fa-tasks" style="font-size: 2rem;"></i>
            <h3>Assignment Summary</h3>
            <p>Total Donations: <?php echo count($comparisonResults['greedy']['assignments']); ?> | 
               Total NGOs Available: <?php echo count($comparisonResults['greedy']['assignments']); ?></p>
        </div>
        
        <div class="comparison-grid">
            <!-- Greedy Card -->
            <div class="algo-card">
                <div class="algo-header">
                    <h3><i class="fas fa-bolt"></i> Greedy + Matching</h3>
                    <div class="complexity">⏱️ Complexity: <?php echo $comparisonResults['greedy']['time_complexity']; ?></div>
                </div>
                <div class="algo-stats">
                    <div class="stat-item">
                        <span class="stat-label">Execution Time:</span>
                        <span class="stat-value"><?php echo $comparisonResults['greedy']['execution_time_ms']; ?> ms</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Throughput:</span>
                        <span class="stat-value"><?php echo $comparisonResults['greedy']['throughput']; ?> assignments/sec</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Latency:</span>
                        <span class="stat-value"><?php echo $comparisonResults['greedy']['latency_ms']; ?> ms/assignment</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Total Distance:</span>
                        <span class="stat-value"><?php echo $comparisonResults['greedy']['total_distance_km']; ?> km</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Avg Distance:</span>
                        <span class="stat-value"><?php echo $comparisonResults['greedy']['avg_distance_km']; ?> km</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Assignments:</span>
                        <span class="stat-value"><?php echo $comparisonResults['greedy']['total_assignments']; ?></span>
                    </div>
                </div>
            </div>
            
            <!-- Hungarian Card -->
            <div class="algo-card">
                <div class="algo-header">
                    <h3><i class="fas fa-chart-pie"></i> Hungarian Algorithm</h3>
                    <div class="complexity">⏱️ Complexity: <?php echo $comparisonResults['hungarian']['time_complexity']; ?></div>
                </div>
                <div class="algo-stats">
                    <div class="stat-item">
                        <span class="stat-label">Execution Time:</span>
                        <span class="stat-value"><?php echo $comparisonResults['hungarian']['execution_time_ms']; ?> ms</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Throughput:</span>
                        <span class="stat-value"><?php echo $comparisonResults['hungarian']['throughput']; ?> assignments/sec</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Latency:</span>
                        <span class="stat-value"><?php echo $comparisonResults['hungarian']['latency_ms']; ?> ms/assignment</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Total Distance:</span>
                        <span class="stat-value"><?php echo $comparisonResults['hungarian']['total_distance_km']; ?> km</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Avg Distance:</span>
                        <span class="stat-value"><?php echo $comparisonResults['hungarian']['avg_distance_km']; ?> km</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Assignments:</span>
                        <span class="stat-value"><?php echo $comparisonResults['hungarian']['total_assignments']; ?></span>
                    </div>
                </div>
            </div>
            
            <!-- Min-Cost Max-Flow Card -->
            <div class="algo-card">
                <div class="algo-header">
                    <h3><i class="fas fa-project-diagram"></i> Min-Cost Max-Flow</h3>
                    <div class="complexity">⏱️ Complexity: <?php echo $comparisonResults['mincost']['time_complexity']; ?></div>
                </div>
                <div class="algo-stats">
                    <div class="stat-item">
                        <span class="stat-label">Execution Time:</span>
                        <span class="stat-value"><?php echo $comparisonResults['mincost']['execution_time_ms']; ?> ms</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Throughput:</span>
                        <span class="stat-value"><?php echo $comparisonResults['mincost']['throughput']; ?> assignments/sec</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Latency:</span>
                        <span class="stat-value"><?php echo $comparisonResults['mincost']['latency_ms']; ?> ms/assignment</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Total Distance:</span>
                        <span class="stat-value"><?php echo $comparisonResults['mincost']['total_distance_km']; ?> km</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Avg Distance:</span>
                        <span class="stat-value"><?php echo $comparisonResults['mincost']['avg_distance_km']; ?> km</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-label">Assignments:</span>
                        <span class="stat-value"><?php echo $comparisonResults['mincost']['total_assignments']; ?></span>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Charts for Visualization -->
        <div class="chart-container">
            <h2><i class="fas fa-chart-bar"></i> Performance Comparison</h2>
            <div class="chart-row">
                <canvas id="timeChart"></canvas>
                <canvas id="throughputChart"></canvas>
            </div>
            <div class="chart-row">
                <canvas id="distanceChart"></canvas>
                <canvas id="latencyChart"></canvas>
            </div>
        </div>
        
        <!-- Algorithm Recommendation -->
        <div class="chart-container" style="background: linear-gradient(135deg, #f5f7fa, #c3cfe2);">
            <h2><i class="fas fa-star"></i> Recommendation</h2>
            <?php
            $greedyTime = $comparisonResults['greedy']['execution_time_ms'];
            $hungarianTime = $comparisonResults['hungarian']['execution_time_ms'];
            $mincostTime = $comparisonResults['mincost']['execution_time_ms'];
            
            $greedyDist = $comparisonResults['greedy']['total_distance_km'];
            $hungarianDist = $comparisonResults['hungarian']['total_distance_km'];
            $mincostDist = $comparisonResults['mincost']['total_distance_km'];
            
            $bestTime = min($greedyTime, $hungarianTime, $mincostTime);
            $bestDistance = min($greedyDist, $hungarianDist, $mincostDist);
            
            if($bestTime == $greedyTime && $bestDistance == $greedyDist) {
                $recommended = "Greedy + Matching";
                $reason = "Fastest execution time AND shortest total distance";
            } elseif($bestTime == $greedyTime) {
                $recommended = "Greedy + Matching";
                $reason = "Fastest execution time (best for real-time applications)";
            } elseif($bestDistance == $hungarianDist) {
                $recommended = "Hungarian Algorithm";
                $reason = "Shortest total distance (optimal for minimizing travel cost)";
            } else {
                $recommended = "Min-Cost Max-Flow";
                $reason = "Best balance of time and distance optimization";
            }
            ?>
            <div style="text-align: center; padding: 20px;">
                <i class="fas fa-trophy" style="font-size: 3rem; color: #ffd700;"></i>
                <h3 style="margin: 15px 0;">Recommended: <?php echo $recommended; ?></h3>
                <p><strong>Reason:</strong> <?php echo $reason; ?></p>
                <br>
                <table style="width: 100%; max-width: 500px; margin: 0 auto;">
                    <tr>
                        <th>Metric</th>
                        <th>Best Algorithm</th>
                        <th>Value</th>
                    </tr>
                    <tr>
                        <td>Fastest Execution</td>
                        <td><?php echo ($bestTime == $greedyTime) ? 'Greedy' : (($bestTime == $hungarianTime) ? 'Hungarian' : 'Min-Cost'); ?></td>
                        <td><?php echo $bestTime; ?> ms</td>
                    </tr>
                    <tr>
                        <td>Shortest Distance</td>
                        <td><?php echo ($bestDistance == $greedyDist) ? 'Greedy' : (($bestDistance == $hungarianDist) ? 'Hungarian' : 'Min-Cost'); ?></td>
                        <td><?php echo $bestDistance; ?> km</td>
                    </tr>
                </table>
            </div>
        </div>
        
        <!-- Assignment Details -->
        <div class="assignments-table">
            <h2><i class="fas fa-list"></i> Assignment Details (Greedy Algorithm)</h2>
            <table>
                <thead>
                    <tr>
                        <th>Donation ID</th>
                        <th>Donor</th>
                        <th>Food</th>
                        <th>Quantity</th>
                        <th>Assigned NGO</th>
                        <th>Distance (km)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($comparisonResults['greedy']['assignments'] as $assignment): ?>
                    <tr>
                        <td>#<?php echo $assignment['donation_id']; ?></td>
                        <td><?php echo htmlspecialchars($assignment['donation_name']); ?></td>
                        <td><?php echo htmlspecialchars(substr($assignment['food_details'], 0, 30)); ?>...</td>
                        <td><?php echo $assignment['quantity']; ?> kg</td>
                        <td><?php echo htmlspecialchars($assignment['ngo_name']); ?></td>
                        <td><?php echo $assignment['distance']; ?> km</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <div style="text-align: center; margin-top: 30px; padding: 20px; background: #e8f5e9; border-radius: 15px;">
            <h3><i class="fas fa-lightbulb"></i> Algorithm Use Cases</h3>
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-top: 15px;">
                <div>
                    <strong>💰 Greedy</strong><br>
                    Best for: Real-time, large datasets, quick decisions<br>
                    <small>10-25% efficiency drop but fastest execution</small>
                </div>
                <div>
                    <strong>🎯 Hungarian</strong><br>
                    Best for: Optimal assignment, smaller datasets<br>
                    <small>Guarantees minimum total cost</small>
                </div>
                <div>
                    <strong>🌊 Min-Cost Max-Flow</strong><br>
                    Best for: Complex constraints, fairness, capacity limits<br>
                    <small>Most flexible but computationally intensive</small>
                </div>
            </div>
        </div>
        
        <?php endif; ?>
    </div>
    
    <script>
        // Chart.js visualizations
        const greedy = <?php echo json_encode($comparisonResults['greedy'] ?? []); ?>;
        const hungarian = <?php echo json_encode($comparisonResults['hungarian'] ?? []); ?>;
        const mincost = <?php echo json_encode($comparisonResults['mincost'] ?? []); ?>;
        
        // Time Chart
        new Chart(document.getElementById('timeChart'), {
            type: 'bar',
            data: {
                labels: ['Greedy', 'Hungarian', 'Min-Cost Max-Flow'],
                datasets: [{
                    label: 'Execution Time (ms)',
                    data: [greedy.execution_time_ms, hungarian.execution_time_ms, mincost.execution_time_ms],
                    backgroundColor: ['#2c9e63', '#2196F3', '#9c27b0'],
                    borderRadius: 10
                }]
            },
            options: { responsive: true, plugins: { legend: { position: 'top' } } }
        });
        
        // Throughput Chart
        new Chart(document.getElementById('throughputChart'), {
            type: 'bar',
            data: {
                labels: ['Greedy', 'Hungarian', 'Min-Cost Max-Flow'],
                datasets: [{
                    label: 'Throughput (assignments/sec)',
                    data: [greedy.throughput, hungarian.throughput, mincost.throughput],
                    backgroundColor: ['#2c9e63', '#2196F3', '#9c27b0'],
                    borderRadius: 10
                }]
            },
            options: { responsive: true, plugins: { legend: { position: 'top' } } }
        });
        
        // Distance Chart
        new Chart(document.getElementById('distanceChart'), {
            type: 'radar',
            data: {
                labels: ['Total Distance', 'Avg Distance', 'Efficiency'],
                datasets: [
                    { label: 'Greedy', data: [greedy.total_distance_km, greedy.avg_distance_km, 100 - (greedy.total_distance_km / Math.max(greedy.total_distance_km, hungarian.total_distance_km, mincost.total_distance_km) * 100)], borderColor: '#2c9e63', backgroundColor: 'rgba(44, 158, 99, 0.2)' },
                    { label: 'Hungarian', data: [hungarian.total_distance_km, hungarian.avg_distance_km, 100 - (hungarian.total_distance_km / Math.max(greedy.total_distance_km, hungarian.total_distance_km, mincost.total_distance_km) * 100)], borderColor: '#2196F3', backgroundColor: 'rgba(33, 150, 243, 0.2)' },
                    { label: 'Min-Cost', data: [mincost.total_distance_km, mincost.avg_distance_km, 100 - (mincost.total_distance_km / Math.max(greedy.total_distance_km, hungarian.total_distance_km, mincost.total_distance_km) * 100)], borderColor: '#9c27b0', backgroundColor: 'rgba(156, 39, 176, 0.2)' }
                ]
            },
            options: { responsive: true }
        });
        
        // Latency Chart
        new Chart(document.getElementById('latencyChart'), {
            type: 'line',
            data: {
                labels: ['Greedy', 'Hungarian', 'Min-Cost Max-Flow'],
                datasets: [{
                    label: 'Latency (ms per assignment)',
                    data: [greedy.latency_ms, hungarian.latency_ms, mincost.latency_ms],
                    borderColor: '#2c9e63',
                    backgroundColor: 'rgba(44, 158, 99, 0.1)',
                    fill: true,
                    tension: 0.4
                }]
            },
            options: { responsive: true, plugins: { legend: { position: 'top' } } }
        });
    </script>
</body>
</html>
