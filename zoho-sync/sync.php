<?php
/**
 * Full Sync Script for Zoho Inventory
 * One-time sync of all products from Zoho Inventory to MySQL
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

    $logger->info("Starting Zoho Inventory sync process");

    // Initialize database connection
    $db = Connection::getInstance($dbConfig);
    $logger->info("Database connection established");

    // Initialize product repository
    $productRepo = new ProductRepository($db, $logger);

    // Initialize Zoho API client
    $zohoApi = new ZohoApiClient($zohoConfig, $logger);

    // Initialize sync service
    $syncService = new ProductSyncService($productRepo, $zohoApi, $logger);

    // Create/verify products table
    $productRepo->createTable();

    // Perform full sync
    $logger->info("Starting full product sync...");
    $result = $syncService->syncAllProducts($zohoConfig['batch_size']);

    // Display results
    echo "=== ZOHO INVENTORY SYNC COMPLETED ===\n";
    echo "Total products processed: " . $result['total'] . "\n";
    echo "New products inserted: " . $result['inserted'] . "\n";
    echo "Existing products updated: " . $result['updated'] . "\n";
    echo "Errors encountered: " . $result['errors'] . "\n";
    echo "Check log file for detailed information: " . $appConfig['logging']['file'] . "\n";

    $logger->info("Sync process completed successfully", $result);

} catch (Exception $e) {
    $errorMsg = "Fatal error: " . $e->getMessage();
    echo $errorMsg . "\n";

    if (isset($logger)) {
        $logger->error($errorMsg);
    }

    exit(1);
}


