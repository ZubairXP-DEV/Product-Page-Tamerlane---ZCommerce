<?php
/**
 * Single Product API Endpoint
 * Fetches individual product by item_id
 */

require_once __DIR__ . '/../vendor/autoload.php';

use ZohoSync\Database\Connection;
use ZohoSync\Database\ProductRepository;
use ZohoSync\Logger\Logger;

// Load configuration
$dbConfig = require __DIR__ . '/../config/database.php';
$appConfig = require __DIR__ . '/../config/app.php';

// Set JSON content type
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Only allow GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => [
            'message' => 'Method not allowed',
            'code' => 'METHOD_NOT_ALLOWED'
        ]
    ]);
    exit;
}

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

    // Get item_id from URL parameter
    $itemId = isset($_GET['item_id']) ? $_GET['item_id'] : '';

    if (empty($itemId)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => [
                'message' => 'item_id parameter is required',
                'code' => 'MISSING_PARAMETER'
            ]
        ]);
        exit;
    }

    // Get product from database
    $product = $productRepo->getProduct($itemId);

    if (!$product) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'error' => [
                'message' => 'Product not found',
                'code' => 'PRODUCT_NOT_FOUND'
            ]
        ]);
        exit;
    }

    // Prepare response
    $response = [
        'success' => true,
        'data' => [
            'product' => $product
        ],
        'meta' => [
            'timestamp' => date('c'),
            'version' => '1.0.0'
        ]
    ];

    // Log API access
    $logger->info("Product API accessed", ['item_id' => $itemId]);

    echo json_encode($response, JSON_PRETTY_PRINT);

} catch (Exception $e) {
    $logger->error("Product API error", ['error' => $e->getMessage()]);
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => [
            'message' => 'Internal server error',
            'code' => 'INTERNAL_ERROR'
        ],
        'meta' => [
            'timestamp' => date('c'),
            'version' => '1.0.0'
        ]
    ], JSON_PRETTY_PRINT);
}


