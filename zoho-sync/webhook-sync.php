<?php
/**
 * Zoho Inventory Workflow Webhook with MySQL Sync
 * This handles webhooks and syncs data to MySQL database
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

    // Initialize Zoho API client
    $zohoApi = new ZohoApiClient($zohoConfig, $logger, $appConfig);

    // Initialize sync service
    $syncService = new ProductSyncService($productRepo, $zohoApi, $logger);

    // Handle different request methods
    $method = $_SERVER['REQUEST_METHOD'] ?? 'unknown';
    $trigger = $_GET['trigger'] ?? 'unknown';
    
    // Log the request
    $logger->info("Webhook received", [
        'method' => $method,
        'trigger' => $trigger,
        'get_params' => $_GET
    ]);

    if ($method === 'GET') {
        // Return webhook status for GET requests
        echo json_encode([
            'status' => 'ready',
            'message' => 'Zoho Inventory Workflow Webhook with MySQL Sync is ready',
            'method' => 'GET',
            'timestamp' => date('Y-m-d H:i:s'),
            'note' => 'This endpoint accepts POST requests from Zoho Inventory workflow rules'
        ], JSON_PRETTY_PRINT);
    } elseif ($method === 'POST') {
        // Process POST requests (webhook from Zoho workflow)
        $rawInput = file_get_contents('php://input');
        
        if (empty($rawInput)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Empty payload received',
                'method' => 'POST',
                'trigger' => $trigger
            ], JSON_PRETTY_PRINT);
            exit;
        }
        
        // Try to parse JSON
        $data = json_decode($rawInput, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid JSON payload',
                'error' => json_last_error_msg(),
                'raw_input' => $rawInput,
                'trigger' => $trigger
            ], JSON_PRETTY_PRINT);
            exit;
        }

        // Log the webhook request
        $logger->info("Webhook received", [
            'trigger' => $trigger,
            'data' => $data
        ]);

        // Process the webhook based on trigger
        $response = [
            'status' => 'success',
            'message' => 'Webhook processed successfully',
            'method' => 'POST',
            'trigger' => $trigger,
            'timestamp' => date('Y-m-d H:i:s')
        ];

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

        // Auto-detect trigger type if not provided in URL
        if ($trigger === 'unknown') {
            // Since Zoho sends the same data structure for all operations,
            // we'll default to sync (create/update) and handle delete separately
            
            if (isset($data['item']) && $itemId) {
                // Check if this is a new item (recently created)
                if (isset($data['item']['created_time'])) {
                    $createdTime = strtotime($data['item']['created_time']);
                    $modifiedTime = strtotime($data['item']['last_modified_time']);
                    
                    // If created and modified times are very close, it's likely a create
                    if (abs($createdTime - $modifiedTime) < 60) { // Within 1 minute
                        $trigger = 'create';
                    } else {
                        $trigger = 'edit';
                    }
                } else {
                    $trigger = 'edit'; // Default to edit if no created_time
                }
            } else {
                $trigger = 'unknown';
            }
        }

        $response['extracted_item_id'] = $itemId;
        $response['detected_trigger'] = $trigger;

        // Handle different triggers
        switch ($trigger) {
            case 'create':
                $response['action'] = 'Item created - syncing to database';
                if ($itemId) {
                    $logger->info("Syncing product for create", ['item_id' => $itemId]);
                    $syncResult = $syncService->syncProduct($itemId);
                    $response['sync_result'] = $syncResult;
                    $logger->info("Product sync completed for create", ['item_id' => $itemId, 'result' => $syncResult]);
                } else {
                    $response['error'] = 'No item_id found in webhook data';
                    $response['data_structure'] = 'Available keys: ' . implode(', ', array_keys($data));
                    $logger->error("No item_id found in webhook data for create", ['data_keys' => array_keys($data)]);
                }
                break;
                
            case 'edit':
                $response['action'] = 'Item updated - syncing to database';
                if ($itemId) {
                    $logger->info("Syncing product for edit", ['item_id' => $itemId]);
                    $syncResult = $syncService->syncProduct($itemId);
                    $response['sync_result'] = $syncResult;
                    $logger->info("Product sync completed for edit", ['item_id' => $itemId, 'result' => $syncResult]);
                } else {
                    $response['error'] = 'No item_id found in webhook data';
                    $response['data_structure'] = 'Available keys: ' . implode(', ', array_keys($data));
                    $logger->error("No item_id found in webhook data for edit", ['data_keys' => array_keys($data)]);
                }
                break;
                
            case 'delete':
                $response['action'] = 'Item deleted - removing from database';
                if ($itemId) {
                    $logger->info("Deleting product from database", ['item_id' => $itemId]);
                    
                    // For delete operations, we don't need to fetch from Zoho API
                    // since the product is already deleted there
                    try {
                        $db = Connection::getInstance($dbConfig);
                        $productRepo = new ProductRepository($db, $logger);
                        $deleteResult = $productRepo->deleteProduct($itemId);
                        
                        if ($deleteResult) {
                            $response['delete_result'] = 'Product deleted successfully from database';
                            $logger->info("Product deleted successfully from database", ['item_id' => $itemId]);
                        } else {
                            $response['delete_result'] = 'Product not found in database';
                            $logger->warning("Product not found in database for deletion", ['item_id' => $itemId]);
                        }
                    } catch (Exception $e) {
                        $response['error'] = 'Failed to delete product from database: ' . $e->getMessage();
                        $logger->error("Failed to delete product from database", ['item_id' => $itemId, 'error' => $e->getMessage()]);
                    }
                } else {
                    $response['error'] = 'No item_id found in webhook data';
                    $response['data_structure'] = 'Available keys: ' . implode(', ', array_keys($data));
                    $logger->error("No item_id found in webhook data for delete", ['data_keys' => array_keys($data)]);
                }
                break;
                
            default:
                $response['action'] = 'Unknown action - no sync performed';
                $response['warning'] = 'Unknown trigger type: ' . $trigger;
                $logger->warning("Unknown trigger type", ['trigger' => $trigger, 'item_id' => $itemId]);
        }

        echo json_encode($response, JSON_PRETTY_PRINT);
        
    } else {
        // Unsupported method
        http_response_code(405);
        echo json_encode([
            'status' => 'error',
            'message' => 'Method not allowed',
            'method' => $method,
            'supported_methods' => ['GET', 'POST']
        ], JSON_PRETTY_PRINT);
    }

} catch (Exception $e) {
    $logger->error("Webhook processing failed", ['error' => $e->getMessage()]);
    
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Webhook processing failed',
        'error' => $e->getMessage(),
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_PRETTY_PRINT);
}
