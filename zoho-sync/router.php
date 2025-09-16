<?php
/**
 * PHP Built-in Server Router
 * Handles URL rewriting for the Zoho Sync application
 */

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Remove leading slash
$uri = ltrim($uri, '/');

// Route API endpoints
if (preg_match('#^api/products#', $uri)) {
    // Handle /api/products and /api/products?params
    $_SERVER['REQUEST_URI'] = '/api/products.php' . (isset($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
    include __DIR__ . '/api/products.php';
    return true;
}

if (preg_match('#^api/product#', $uri)) {
    // Handle /api/product and /api/product?params
    $_SERVER['REQUEST_URI'] = '/api/product.php' . (isset($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
    include __DIR__ . '/api/product.php';
    return true;
}

if (preg_match('#^webhook-sync#', $uri)) {
    // Handle /webhook-sync and /webhook-sync?params
    $_SERVER['REQUEST_URI'] = '/webhook-sync.php' . (isset($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
    include __DIR__ . '/webhook-sync.php';
    return true;
}

if (preg_match('#^webhook-delete#', $uri)) {
    // Handle /webhook-delete and /webhook-delete?params
    $_SERVER['REQUEST_URI'] = '/webhook-delete.php' . (isset($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
    include __DIR__ . '/webhook-delete.php';
    return true;
}

// Default to index.php
if ($uri === '' || $uri === 'index.php') {
    include __DIR__ . '/index.php';
    return true;
}

// If no route matches, return 404
http_response_code(404);
echo json_encode([
    'error' => 'Not Found',
    'message' => 'The requested resource was not found on this server.',
    'path' => $uri
]);
return false;
