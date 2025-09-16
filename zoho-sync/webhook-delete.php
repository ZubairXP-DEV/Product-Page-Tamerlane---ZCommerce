<?php
/**
 * Zoho Inventory Delete Webhook Handler
 * This specifically handles product deletion webhooks from Zoho Inventory
 */

require_once __DIR__ . '/vendor/autoload.php';

use ZohoSync\Database\Connection;
use ZohoSync\Database\ProductRepository;
use ZohoSync\Services\ProductSyncService;
use ZohoSync\Api\ZohoApiClient;
use ZohoSync\Logger\Logger;

// Load configuration
$dbConfig = require __DIR__ . '/config/database.php';
$zohoConfig = require __DIR__ . '/config/zoho.php';
$appConfig = require __DIR__ . '/config/app.php';

// Create logs directory if it doesn't exist
if (!is_dir('logs')) {
    mkdir('logs', 0755, true);
}

// Set content type
header('Content-Type: application/json');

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

    // Initialize Zoho API client (not needed for delete but keeping for consistency)
    $zohoApi = new ZohoApiClient($zohoConfig, $logger, $appConfig);

    // Initialize sync service
    $syncService = new ProductSyncService($productRepo, $zohoApi, $logger);

    // Handle different request methods
    $method = $_SERVER['REQUEST_METHOD'] ?? 'unknown';
    
    // Log the request
    $logger->info("Delete webhook received", [
        'method' => $method,
        'get_params' => $_GET,
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]);

    if ($method === 'GET') {
        // Return webhook status for GET requests
        echo json_encode([
            'status' => 'ready',
            'message' => 'Zoho Inventory Delete Webhook Handler is ready',
            'method' => 'GET',
            'timestamp' => date('Y-m-d H:i:s'),
            'purpose' => 'This endpoint handles DELETE webhooks from Zoho Inventory workflow rules',
            'usage' => 'Send POST requests with item data to delete products from local database'
        ], JSON_PRETTY_PRINT);
        
    } elseif ($method === 'POST') {
        // Process POST requests (delete webhook from Zoho workflow)
        $rawInput = file_get_contents('php://input');
        
        if (empty($rawInput)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Empty payload received',
                'method' => 'POST',
                'timestamp' => date('Y-m-d H:i:s')
            ], JSON_PRETTY_PRINT);
            exit;
        }
        
        // Try to parse JSON
        $data = json_decode($rawInput, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid JSON payload',
                'error' => json_last_error_msg(),
                'timestamp' => date('Y-m-d H:i:s')
            ], JSON_PRETTY_PRINT);
            exit;
        }

        // Log the webhook request
        $logger->info("Delete webhook payload received", [
            'data' => $data
        ]);

        // Extract item_id from the nested data structure
        $itemId = null;
        
        // Try different possible locations for item_id
        if (isset($data['item']['item_id'])) {
            $itemId = $data['item']['item_id'];
        } elseif (isset($data['item_id'])) {
            $itemId = $data['item_id'];
        } elseif (isset($data['data']['item']['item_id'])) {
            $itemId = $data['data']['item']['item_id'];
        } elseif (isset($data['data']['item_id'])) {
            $itemId = $data['data']['item_id'];
        }

        $response = [
            'status' => 'success',
            'message' => 'Delete webhook processed successfully',
            'method' => 'POST',
            'action' => 'delete',
            'timestamp' => date('Y-m-d H:i:s'),
            'extracted_item_id' => $itemId
        ];

        if ($itemId) {
            $logger->info("Processing product deletion", ['item_id' => $itemId]);
            
            try {
                // Use the sync service to delete the product
                $deleteResult = $syncService->deleteProduct($itemId);
                
                if ($deleteResult) {
                    $response['delete_result'] = 'Product deleted successfully from database';
                    $response['deleted'] = true;
                    $logger->info("Product deleted successfully from database", ['item_id' => $itemId]);
                } else {
                    $response['delete_result'] = 'Product not found in database (may have been already deleted)';
                    $response['deleted'] = false;
                    $response['status'] = 'warning';
                    $logger->warning("Product not found in database for deletion", ['item_id' => $itemId]);
                }
                
            } catch (Exception $e) {
                http_response_code(500);
                $response['status'] = 'error';
                $response['error'] = 'Failed to delete product from database: ' . $e->getMessage();
                $response['deleted'] = false;
                $logger->error("Failed to delete product from database", [
                    'item_id' => $itemId, 
                    'error' => $e->getMessage()
                ]);
            }
            
        } else {
            http_response_code(400);
            $response['status'] = 'error';
            $response['error'] = 'No item_id found in webhook data';
            $response['data_structure'] = 'Available keys: ' . implode(', ', array_keys($data));
            $response['deleted'] = false;
            $logger->error("No item_id found in webhook data for delete", [
                'data_keys' => array_keys($data),
                'raw_data' => $data
            ]);
        }

        echo json_encode($response, JSON_PRETTY_PRINT);
        
    } else {
        // Unsupported method
        http_response_code(405);
        echo json_encode([
            'status' => 'error',
            'message' => 'Method not allowed',
            'method' => $method,
            'supported_methods' => ['GET', 'POST'],
            'timestamp' => date('Y-m-d H:i:s')
        ], JSON_PRETTY_PRINT);
    }

} catch (Exception $e) {
    if (isset($logger)) {
        $logger->error("Delete webhook processing failed", ['error' => $e->getMessage()]);
    }
    
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Delete webhook processing failed',
        'error' => $e->getMessage(),
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_PRETTY_PRINT);
}
