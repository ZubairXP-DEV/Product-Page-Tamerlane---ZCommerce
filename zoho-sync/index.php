<?php
/**
 * Zoho Inventory Sync - Dashboard
 */

require_once __DIR__ . '/vendor/autoload.php';

use ZohoSync\Database\Connection;
use ZohoSync\Database\ProductRepository;
use ZohoSync\Api\ZohoApiClient;
use ZohoSync\Services\ProductSyncService;
use ZohoSync\Logger\Logger;

// Load configuration
$dbConfig = require __DIR__ . '/config/database.php';
$zohoConfig = require __DIR__ . '/config/zoho.php';
$appConfig = require __DIR__ . '/config/app.php';

try {
    // Initialize logger
    $logger = new Logger(
        $appConfig['logging']['file'],
        $appConfig['logging']['level'],
        $appConfig['logging']['max_size'],
        $appConfig['logging']['max_files']
    );

    // Initialize database connection
    $db = Connection::getInstance($dbConfig);
    $productRepo = new ProductRepository($db, $logger);
    $zohoApi = new ZohoApiClient($zohoConfig, $logger, $appConfig);
    $syncService = new ProductSyncService($productRepo, $zohoApi, $logger);

    // Get stats
    $stats = $syncService->getProductStats();
    $recentProducts = array_slice($stats['recent_products'], 0, 10);

} catch (Exception $e) {
    $error = $e->getMessage();
    $stats = ['total_products' => 0];
    $recentProducts = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zoho Inventory Sync Dashboard</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f5f5f5;
            color: #333;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .header {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .header h1 {
            color: #2c3e50;
            margin-bottom: 10px;
        }
        
        .header p {
            color: #7f8c8d;
            font-size: 16px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .stat-number {
            font-size: 2.5em;
            font-weight: bold;
            color: #3498db;
            margin-bottom: 10px;
        }
        
        .stat-label {
            color: #7f8c8d;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .actions {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .actions h2 {
            margin-bottom: 20px;
            color: #2c3e50;
        }
        
        .btn {
            display: inline-block;
            padding: 12px 24px;
            background: #3498db;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            margin-right: 10px;
            margin-bottom: 10px;
            transition: background 0.3s;
        }
        
        .btn:hover {
            background: #2980b9;
        }
        
        .btn-success {
            background: #27ae60;
        }
        
        .btn-success:hover {
            background: #229954;
        }
        
        .btn-warning {
            background: #f39c12;
        }
        
        .btn-warning:hover {
            background: #e67e22;
        }
        
        .products-table {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .table-header {
            background: #34495e;
            color: white;
            padding: 20px;
        }
        
        .table-header h2 {
            margin: 0;
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .table th,
        .table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #ecf0f1;
        }
        
        .table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #2c3e50;
        }
        
        .table tr:hover {
            background: #f8f9fa;
        }
        
        .status-active {
            color: #27ae60;
            font-weight: bold;
        }
        
        .status-inactive {
            color: #e74c3c;
            font-weight: bold;
        }
        
        .error {
            background: #e74c3c;
            color: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .webhook-info {
            background: #e8f4fd;
            border: 1px solid #3498db;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .webhook-info h3 {
            color: #2980b9;
            margin-bottom: 10px;
        }
        
        .webhook-url {
            font-family: monospace;
            background: #2c3e50;
            color: #ecf0f1;
            padding: 10px;
            border-radius: 4px;
            word-break: break-all;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Zoho Inventory Sync Dashboard</h1>
            <p>Real-time synchronization between Zoho Inventory and MySQL database</p>
        </div>

        <?php if (isset($error)): ?>
            <div class="error">
                <strong>Error:</strong> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="webhook-info">
            <h3>Webhook Configuration</h3>
            <p>To enable real-time sync, configure this webhook URL in your Zoho Inventory settings:</p>
            <div class="webhook-url"><?php echo $appConfig['webhook']['base_url'] . $appConfig['webhook']['endpoints']['sync']; ?></div>
            <p><strong>Events:</strong> items.create, items.update, items.delete</p>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo number_format($stats['total_products']); ?></div>
                <div class="stat-label">Total Products</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo count($recentProducts); ?></div>
                <div class="stat-label">Recent Products</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo date('H:i'); ?></div>
                <div class="stat-label">Last Updated</div>
            </div>
        </div>

        <div class="actions">
            <h2>Actions</h2>
            <a href="sync.php" class="btn btn-success">Full Sync</a>
            <a href="webhook-setup.php" class="btn btn-warning">Setup Webhooks</a>
            <a href="logs/zoho_sync.log" class="btn" target="_blank">View Logs</a>
        </div>

        <?php if (!empty($recentProducts)): ?>
            <div class="products-table">
                <div class="table-header">
                    <h2>Recent Products</h2>
                </div>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Item ID</th>
                            <th>Name</th>
                            <th>SKU</th>
                            <th>Status</th>
                            <th>Type</th>
                            <th>Rate</th>
                            <th>Stock</th>
                            <th>Last Modified</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentProducts as $product): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($product['item_id']); ?></td>
                                <td><?php echo htmlspecialchars($product['name']); ?></td>
                                <td><?php echo htmlspecialchars($product['sku'] ?? 'N/A'); ?></td>
                                <td>
                                    <span class="status-<?php echo $product['status'] === 'active' ? 'active' : 'inactive'; ?>">
                                        <?php echo htmlspecialchars($product['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($product['product_type'] ?? 'N/A'); ?></td>
                                <td>$<?php echo number_format($product['rate'], 2); ?></td>
                                <td><?php echo number_format($product['stock_on_hand'], 2); ?></td>
                                <td><?php echo date('M j, Y H:i', strtotime($product['last_modified_time'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>


