<?php
/**
 * Products API Endpoint
 * Fetches all products from MySQL database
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
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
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
        if (!$db) {
            throw new Exception("Failed to establish database connection");
        }
        $productRepo = new ProductRepository($db, $logger);

    // Get query parameters
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
    $search = isset($_GET['search']) ? $_GET['search'] : '';
    $status = isset($_GET['status']) ? $_GET['status'] : '';
    $productType = isset($_GET['product_type']) ? $_GET['product_type'] : '';
    $environment = isset($_GET['environment']) ? $_GET['environment'] : '';
    $process = isset($_GET['process']) ? $_GET['process'] : '';
    $grade = isset($_GET['grade']) ? $_GET['grade'] : '';
    $defect = isset($_GET['defect']) ? $_GET['defect'] : '';
    $thc = isset($_GET['thc']) ? $_GET['thc'] : '';
    $potency = isset($_GET['potency']) ? $_GET['potency'] : '';
    $pesticide = isset($_GET['pesticide']) ? $_GET['pesticide'] : '';
    $heavyMetals = isset($_GET['heavy_metals']) ? $_GET['heavy_metals'] : '';
    $microbial = isset($_GET['microbial']) ? $_GET['microbial'] : '';
    $priceMin = isset($_GET['price_min']) ? (float)$_GET['price_min'] : null;
    $priceMax = isset($_GET['price_max']) ? (float)$_GET['price_max'] : null;
    $quantityMin = isset($_GET['quantity_min']) ? (float)$_GET['quantity_min'] : null;
    $quantityMax = isset($_GET['quantity_max']) ? (float)$_GET['quantity_max'] : null;
    $sortBy = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'sync_created_at';
    $sortOrder = isset($_GET['sort_order']) ? $_GET['sort_order'] : 'DESC';
    
    // Handle special sorting cases from frontend dropdown
    $sortValue = isset($_GET['sort']) ? $_GET['sort'] : '';
    if (!empty($sortValue)) {
        switch ($sortValue) {
            case 'price-high-low':
                $sortBy = 'rate';
                $sortOrder = 'DESC';
                break;
            case 'price-low-high':
                $sortBy = 'rate';
                $sortOrder = 'ASC';
                break;
            case 'grade-high-low':
                $sortBy = 'cf_grading_status';
                $sortOrder = 'DESC';
                break;
            case 'grade-low-high':
                $sortBy = 'cf_grading_status';
                $sortOrder = 'ASC';
                break;
            default:
                // Keep default values
                break;
        }
    }
    
    // Validate sort parameters to prevent SQL injection
    $allowedSortFields = [
        'rate', 'cf_grading_status', 'name', 'item_name', 'sku', 
        'available_stock', 'stock_on_hand', 'created_time', 
        'last_modified_time', 'sync_created_at', 'sync_updated_at'
    ];
    
    if (!in_array($sortBy, $allowedSortFields)) {
        $sortBy = 'sync_created_at';
    }
    
    $sortOrder = strtoupper($sortOrder);
    if (!in_array($sortOrder, ['ASC', 'DESC'])) {
        $sortOrder = 'DESC';
    }

    // Validate parameters
    $page = max(1, $page);
    $limit = min(100, max(1, $limit)); // Max 100 records per page
    $offset = ($page - 1) * $limit;

    // Build query
    $whereConditions = [];
    $params = [];

    if (!empty($search)) {
        $whereConditions[] = "(name LIKE ? OR sku LIKE ? OR item_id LIKE ?)";
        $searchTerm = "%{$search}%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }

    if (!empty($status)) {
        $whereConditions[] = "status = ?";
        $params[] = $status;
    }

    // Handle multiple product types (comma-separated)
    if (!empty($productType)) {
        $types = explode(',', $productType);
        $typePlaceholders = str_repeat('?,', count($types) - 1) . '?';
        $whereConditions[] = "cf_product IN ($typePlaceholders)";
        foreach ($types as $type) {
            $params[] = trim($type);
        }
    }

    // Handle multiple environments (comma-separated)
    if (!empty($environment)) {
        $environments = explode(',', $environment);
        $envPlaceholders = str_repeat('?,', count($environments) - 1) . '?';
        $whereConditions[] = "cf_environment IN ($envPlaceholders)";
        foreach ($environments as $env) {
            $params[] = trim($env);
        }
    }

    // Handle multiple processes (comma-separated)
    if (!empty($process)) {
        $processes = explode(',', $process);
        $processPlaceholders = str_repeat('?,', count($processes) - 1) . '?';
        $whereConditions[] = "cf_process IN ($processPlaceholders)";
        foreach ($processes as $proc) {
            $params[] = trim($proc);
        }
    }

    // Handle grade filtering - based on cf_grading_status
    if (!empty($grade)) {
        $grades = explode(',', $grade);
        $gradeConditions = [];
        foreach ($grades as $gradeRange) {
            $gradeRange = trim($gradeRange);
            if ($gradeRange === '0-80') {
                // For grades B+, B, A- (assuming numeric conversion: B=0-40, B+=40-60, A-=60-80)
                $gradeConditions[] = "(cf_grading_status IN ('B', 'B+', 'A-'))";
            } elseif ($gradeRange === '80+') {
                // For grades A, A+ (assuming numeric conversion: A=80-90, A+=90+)
                $gradeConditions[] = "(cf_grading_status IN ('A', 'A+'))";
            }
        }
        if (!empty($gradeConditions)) {
            $whereConditions[] = '(' . implode(' OR ', $gradeConditions) . ')';
        }
    }

    // Handle defect filtering - assuming there's a defect field or we derive it from other fields
    if (!empty($defect)) {
        $defects = explode(',', $defect);
        if (in_array('no', $defects) && !in_array('yes', $defects)) {
            // Only "no" defect selected - would need actual defect field in DB
            // For now, we'll assume all products are "no defect" unless specified
            $whereConditions[] = "(1 = 1)"; // Placeholder - modify when defect field exists
        } elseif (in_array('yes', $defects) && !in_array('no', $defects)) {
            // Only "yes" defect selected
            $whereConditions[] = "(1 = 0)"; // Placeholder - modify when defect field exists
        }
    }

    // Handle price range filtering
    if ($priceMin !== null || $priceMax !== null) {
        if ($priceMin !== null && $priceMax !== null) {
            $whereConditions[] = "rate BETWEEN ? AND ?";
            $params[] = $priceMin;
            $params[] = $priceMax;
        } elseif ($priceMin !== null) {
            $whereConditions[] = "rate >= ?";
            $params[] = $priceMin;
        } elseif ($priceMax !== null) {
            $whereConditions[] = "rate <= ?";
            $params[] = $priceMax;
        }
    }

    // Handle quantity range filtering
    if ($quantityMin !== null || $quantityMax !== null) {
        if ($quantityMin !== null && $quantityMax !== null) {
            $whereConditions[] = "available_stock BETWEEN ? AND ?";
            $params[] = $quantityMin;
            $params[] = $quantityMax;
        } elseif ($quantityMin !== null) {
            $whereConditions[] = "available_stock >= ?";
            $params[] = $quantityMin;
        } elseif ($quantityMax !== null) {
            $whereConditions[] = "available_stock <= ?";
            $params[] = $quantityMax;
        }
    }

    // Handle THC filtering - currently disabled until cf_thc field is added to database
    if (!empty($thc)) {
        // THC field not yet available in database schema
        // For now, we'll log the filter request but not apply any SQL conditions
        // This prevents SQL errors while maintaining filter functionality
        error_log("THC filter requested: " . $thc . " - Field not yet implemented in database");
        
        // Uncomment and modify when cf_thc field is added to the database:
        // $thcValues = explode(',', $thc);
        // foreach ($thcValues as $thcValue) {
        //     $thcValue = trim($thcValue);
        //     if ($thcValue === '10+') {
        //         $whereConditions[] = "cf_thc >= 10.0";
        //         break;
        //     }
        // }
    }

    // Handle other test filters (potency, pesticide, heavy metals, microbial)
    // These would require additional fields in the database
    if (!empty($potency)) {
        // Placeholder for potency test filtering
        $whereConditions[] = "(1 = 1)"; // Modify when potency field exists
    }

    if (!empty($pesticide)) {
        // Placeholder for pesticide test filtering
        $whereConditions[] = "(1 = 1)"; // Modify when pesticide field exists
    }

    if (!empty($heavyMetals)) {
        // Placeholder for heavy metals test filtering
        $whereConditions[] = "(1 = 1)"; // Modify when heavy metals field exists
    }

    if (!empty($microbial)) {
        // Placeholder for microbial test filtering
        $whereConditions[] = "(1 = 1)"; // Modify when microbial field exists
    }

    $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

    // Get total count
    $countSql = "SELECT COUNT(*) as total FROM zoho_products $whereClause";
    $countStmt = $db->prepare($countSql);
    $countStmt->execute($params);
    $totalRecords = $countStmt->fetch()['total'];

    // Get products
    $sql = "SELECT 
                item_id,
                name,
                item_name,
                sku,
                status,
                product_type,
                cf_environment,
                cf_product,
                cf_process,
                cf_cultivar,
                cf_grading_status,
                rate,
                stock_on_hand,
                available_stock,
                created_time,
                last_modified_time,
                sync_created_at,
                sync_updated_at
            FROM zoho_products 
            $whereClause 
            ORDER BY $sortBy $sortOrder 
            LIMIT $limit OFFSET $offset";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll();
    // $products = "Hello";

    // Calculate pagination
    $totalPages = ceil($totalRecords / $limit);
    $hasNext = $page < $totalPages;
    $hasPrev = $page > 1;

    // Get unique values for filters
    $filterStmt = $db->query("
        SELECT 
            COUNT(DISTINCT status) as status_count,
            COUNT(DISTINCT product_type) as product_type_count,
            COUNT(DISTINCT cf_environment) as environment_count
        FROM zoho_products
    ");
    $filterStats = $filterStmt->fetch();

    // Prepare response
    $response = [
        'success' => true,
        'data' => [
            'products' => $products,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total_records' => $totalRecords,
                'total_pages' => $totalPages,
                'has_next' => $hasNext,
                'has_prev' => $hasPrev
            ],
            'filters' => [
                'search' => $search,
                'status' => $status,
                'product_type' => $productType,
                'environment' => $environment
            ],
            'sort' => [
                'by' => $sortBy,
                'order' => $sortOrder
            ],
            'stats' => [
                'total_products' => $totalRecords,
                'unique_statuses' => $filterStats['status_count'],
                'unique_types' => $filterStats['product_type_count'],
                'unique_environments' => $filterStats['environment_count']
            ]
        ],
        'meta' => [
            'timestamp' => date('c'),
            'version' => '1.0.0'
        ]
    ];

    // Log API access
    // $logger->info("Products API accessed", [
    //     'page' => $page,
    //     'limit' => $limit,
    //     'search' => $search,
    //     'total_results' => $totalRecords
    // ]);

    echo json_encode($response, JSON_PRETTY_PRINT);

} catch (Exception $e) {
    $logger->error("Products API error", ['error' => $e->getMessage()]);
    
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


