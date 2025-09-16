<?php
/**
 * Batch Image Sync Utility
 * Downloads images for all products in the database
 */

require_once 'vendor/autoload.php';

use ZohoSync\Database\Connection;
use ZohoSync\Database\ProductRepository;
use ZohoSync\Api\ZohoApiClient;

// Load configuration
$zohoConfig = require 'config/zoho.php';
$dbConfig = require 'config/database.php';
$appConfig = require 'config/app.php';

echo "Starting batch image sync...\n";

try {
    // Initialize database connection using singleton pattern
    $connection = Connection::getInstance($dbConfig);
    
    // Create a simple logger replacement
    $logger = new class {
        public function info($message, $context = []) {
            echo "[INFO] $message\n";
        }
        public function warning($message, $context = []) {
            echo "[WARNING] $message\n";
        }
        public function error($message, $context = []) {
            echo "[ERROR] $message\n";
        }
    };
    
    $productRepo = new ProductRepository($connection, $logger);
    
    // Initialize Zoho API client
    $zohoApi = new ZohoApiClient($zohoConfig, $logger, $appConfig);
    
    // Get all products from database
    $products = $productRepo->getAllProducts();
    $totalProducts = count($products);
    
    if ($totalProducts === 0) {
        echo "No products found in database\n";
        exit(0);
    }
    
    echo "Found $totalProducts products. Starting image sync...\n";
    
    $successCount = 0;
    $failureCount = 0;
    $skippedCount = 0;
    
    foreach ($products as $index => $product) {
        $itemId = $product['item_id'];
        $progress = $index + 1;
        
        echo "Processing product $progress/$totalProducts (ID: $itemId)...\n";
        
        // Check if image already exists
        $imageExists = false;
        $extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];
        
        foreach ($extensions as $ext) {
            if (file_exists("../assets/images/{$itemId}.{$ext}")) {
                $imageExists = true;
                break;
            }
        }
        
        if ($imageExists) {
            echo "  Image already exists, skipping...\n";
            $skippedCount++;
            continue;
        }
        
        try {
            $filename = $zohoApi->downloadProductImage($itemId, '../assets/images/');
            
            if ($filename) {
                echo "  ✓ Downloaded: $filename\n";
                $successCount++;
            } else {
                echo "  ⚠ No image available for this product\n";
                $failureCount++;
            }
            
            // Small delay to avoid rate limiting
            usleep(100000); // 100ms delay
            
        } catch (Exception $e) {
            echo "  ✗ Failed: " . $e->getMessage() . "\n";
            $failureCount++;
        }
        
        // Progress update every 10 products
        if ($progress % 10 === 0) {
            $percentage = round(($progress / $totalProducts) * 100, 1);
            echo "\nProgress: $percentage% ($progress/$totalProducts)\n";
            echo "Success: $successCount, Failed: $failureCount, Skipped: $skippedCount\n\n";
        }
    }
    
    // Final summary
    echo "\n" . str_repeat("=", 50) . "\n";
    echo "BATCH IMAGE SYNC COMPLETED\n";
    echo str_repeat("=", 50) . "\n";
    echo "Total products processed: $totalProducts\n";
    echo "Images downloaded: $successCount\n";
    echo "Images skipped (already exist): $skippedCount\n";
    echo "Failed downloads: $failureCount\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
