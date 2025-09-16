<?php
/**
 * Zoho API Client Class
 */

namespace ZohoSync\Api;

use ZohoSync\Auth\TokenManager;
use Exception;

class ZohoApiClient
{
    private $apiUrl;
    private $organizationId;
    private $logger;
    private $maxRetries;
    private $timeout;
    private $rateLimitDelay;
    private $tokenManager;
    private $appConfig;

    public function __construct($config, $logger, $appConfig = null)
    {
        $this->apiUrl = $config['api_url'];
        $this->organizationId = $config['organization_id'];
        $this->logger = $logger;
        $this->maxRetries = $config['max_retries'];
        $this->timeout = $config['timeout'];
        $this->rateLimitDelay = $config['rate_limit_delay'];
        $this->tokenManager = new TokenManager($config, $logger);
        $this->appConfig = $appConfig;
    }

    public function getAllProducts()
    {
        $allProducts = [];
        $page = 1;
        $perPage = 200; // Zoho's max per page

        do {
            $this->logger->info("Fetching page $page from Zoho API...");

            $products = $this->fetchProductsPage($page, $perPage);

            if (empty($products)) {
                break;
            }

            $allProducts = array_merge($allProducts, $products);
            $this->logger->info("Fetched " . count($products) . " products from page $page");

            $page++;

            // Add small delay to avoid rate limiting
            usleep($this->rateLimitDelay);

        } while (count($products) == $perPage);

        $this->logger->info("Total products fetched: " . count($allProducts));
        return $allProducts;
    }

    public function getProduct($itemId)
    {
        $url = $this->apiUrl . "/items/{$itemId}?organization_id=" . $this->organizationId;
        
        $response = $this->makeRequest($url);
        
        if (isset($response['item'])) {
            return $response['item'];
        }
        
        throw new Exception("Product not found: $itemId");
    }

    public function createWebhook($webhookUrl, $events = ['items.create', 'items.update', 'items.delete'])
    {
        $url = $this->apiUrl . "/webhooks?organization_id=" . $this->organizationId;
        
        $data = [
            'webhook_url' => $webhookUrl,
            'events' => $events,
            'is_active' => true
        ];

        $response = $this->makeRequest($url, 'POST', $data);
        
        if (isset($response['webhook'])) {
            $this->logger->info("Webhook created successfully", ['webhook_id' => $response['webhook']['webhook_id']]);
            return $response['webhook'];
        }
        
        throw new Exception("Failed to create webhook");
    }

    public function deleteWebhook($webhookId)
    {
        $url = $this->apiUrl . "/webhooks/{$webhookId}?organization_id=" . $this->organizationId;
        
        $response = $this->makeRequest($url, 'DELETE');
        
        $this->logger->info("Webhook deleted successfully", ['webhook_id' => $webhookId]);
        return true;
    }

    public function getWebhooks()
    {
        $url = $this->apiUrl . "/webhooks?organization_id=" . $this->organizationId;
        
        $response = $this->makeRequest($url);
        
        if (isset($response['webhooks'])) {
            return $response['webhooks'];
        }
        
        return [];
    }

    public function getWebhookUrl($endpoint = 'sync')
    {
        if ($this->appConfig && isset($this->appConfig['webhook'])) {
            return $this->appConfig['webhook']['base_url'] . $this->appConfig['webhook']['endpoints'][$endpoint];
        }
        
        // Fallback to auto-detection
        return 'https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/zoho-sync/webhook-' . $endpoint . '.php';
    }

    public function downloadProductImage($itemId, $assetsPath = null)
    {
        try {
            // Determine the correct assets path if not provided
            if ($assetsPath === null) {
                // Get the project root directory (go up from zoho-sync/src/Api/ to root)
                $projectRoot = dirname(dirname(dirname(__DIR__)));
                $assetsPath = $projectRoot . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR;
            }
            
            $this->logger->info("Downloading image for product: $itemId", ['assets_path' => $assetsPath]);
            
            // First, try to get product details to see if it has image information
            $product = $this->getProduct($itemId);
            
            // Always try to get the image, regardless of product fields
            // Some products might have images even if not indicated in the product data
            $imageUrl = $this->apiUrl . "/items/{$itemId}/image?organization_id=" . $this->organizationId;
            
            // Make request to get the image
            $ch = curl_init();
            $oauthToken = $this->tokenManager->getValidToken();
            $headers = [
                'Authorization: Zoho-oauthtoken ' . $oauthToken
            ];

            curl_setopt_array($ch, [
                CURLOPT_URL => $imageUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
            ]);

            $imageData = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($error) {
                throw new Exception("cURL error downloading image: $error");
            }

            if ($httpCode !== 200) {
                $this->logger->warning("Image not found or error downloading", [
                    'item_id' => $itemId,
                    'http_code' => $httpCode,
                    'url' => $imageUrl,
                    'content_type' => $contentType,
                    'response' => substr($imageData, 0, 500) // First 500 chars of response for debugging
                ]);
                return null;
            }

            // Check if response is JSON (Zoho might return JSON with image URL or base64 data)
            if (strpos($contentType, 'application/json') !== false) {
                $jsonResponse = json_decode($imageData, true);
                if ($jsonResponse && isset($jsonResponse['image'])) {
                    // Handle case where API returns image URL or base64 data
                    $this->logger->info("Received JSON response with image data", [
                        'item_id' => $itemId,
                        'response_keys' => array_keys($jsonResponse)
                    ]);
                    // For now, log this case and return null - we'd need to handle it differently
                    return null;
                } else {
                    $this->logger->warning("Received JSON response but no image data", [
                        'item_id' => $itemId,
                        'response' => $imageData
                    ]);
                    return null;
                }
            }

            // Determine file extension from content type or data
            $extension = $this->getImageExtension($contentType);
            if (!$extension) {
                // Try to detect from data if content type is unknown
                $extension = $this->detectImageExtensionFromData($imageData);
                if (!$extension) {
                    $this->logger->warning("Could not determine image type", [
                        'item_id' => $itemId,
                        'content_type' => $contentType,
                        'data_length' => strlen($imageData)
                    ]);
                    return null;
                }
            }

            // Create filename and path
            $filename = $itemId . '.' . $extension;
            $fullPath = $assetsPath . $filename;

            // Create directory if it doesn't exist
            $dir = dirname($fullPath);
            if (!file_exists($dir)) {
                mkdir($dir, 0755, true);
            }

            // Save the image
            if (file_put_contents($fullPath, $imageData) === false) {
                throw new Exception("Failed to save image to: $fullPath");
            }

            $this->logger->info("Image downloaded successfully", [
                'item_id' => $itemId,
                'filename' => $filename,
                'path' => $fullPath,
                'size' => strlen($imageData)
            ]);

            return $filename;

        } catch (Exception $e) {
            $this->logger->error("Failed to download image", [
                'item_id' => $itemId,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    private function getImageExtension($contentType)
    {
        // Clean up content type (remove charset, etc.)
        $contentType = strtolower(trim(explode(';', $contentType)[0]));
        
        $extensions = [
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/pjpeg' => 'jpg', // Progressive JPEG
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/bmp' => 'bmp',
            'image/svg+xml' => 'svg',
            'application/octet-stream' => null // Will be detected from data
        ];

        return $extensions[$contentType] ?? null;
    }

    private function detectImageExtensionFromData($imageData)
    {
        if (strlen($imageData) < 4) {
            return null;
        }

        // Check magic bytes
        $header = substr($imageData, 0, 4);
        
        // JPEG
        if (substr($header, 0, 2) === "\xFF\xD8") {
            return 'jpg';
        }
        
        // PNG
        if (substr($header, 0, 4) === "\x89PNG") {
            return 'png';
        }
        
        // GIF
        if (substr($header, 0, 3) === "GIF") {
            return 'gif';
        }
        
        // WebP
        if (substr($imageData, 8, 4) === "WEBP") {
            return 'webp';
        }
        
        // BMP
        if (substr($header, 0, 2) === "BM") {
            return 'bmp';
        }
        
        return null;
    }

    private function fetchProductsPage($page, $perPage)
    {
        $url = $this->apiUrl . "/items?organization_id=" . $this->organizationId . "&page=" . $page . "&per_page=" . $perPage;
        
        $response = $this->makeRequest($url);
        
        if (isset($response['items'])) {
            return $response['items'];
        }
        
        return [];
    }

    private function makeRequest($url, $method = 'GET', $data = null)
    {
        $retryCount = 0;

        while ($retryCount < $this->maxRetries) {
            try {
                $ch = curl_init();
                
                $oauthToken = $this->tokenManager->getValidToken();
                $headers = [
                    'Authorization: Zoho-oauthtoken ' . $oauthToken,
                    'Content-Type: application/json',
                    'Cookie: BuildCookie_' . $this->organizationId . '=1; JSESSIONID=9E82BC9ACE5556C3AF1CA14E066D2A7E; _zcsr_tmp=e317184c-b2e8-4775-a083-26486097679f; zalb_f73898f234=59bbd1f9684018937e0c29ff89d52317; zomcscook=e317184c-b2e8-4775-a083-26486097679f'
                ];

                curl_setopt_array($ch, [
                    CURLOPT_URL => $url,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER => $headers,
                    CURLOPT_TIMEOUT => $this->timeout,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_CUSTOMREQUEST => $method
                ]);

                if ($data && in_array($method, ['POST', 'PUT', 'PATCH'])) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                }

                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $error = curl_error($ch);
                curl_close($ch);

                if ($error) {
                    throw new Exception("cURL error: $error");
                }

                if ($httpCode !== 200) {
                    throw new Exception("HTTP error: $httpCode - $response");
                }

                $decodedResponse = json_decode($response, true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new Exception("JSON decode error: " . json_last_error_msg());
                }

                return $decodedResponse;

            } catch (Exception $e) {
                $retryCount++;
                $this->logger->warning("API request attempt $retryCount failed: " . $e->getMessage());

                if ($retryCount < $this->maxRetries) {
                    $delay = pow(2, $retryCount); // Exponential backoff
                    $this->logger->info("Retrying in $delay seconds...");
                    sleep($delay);
                } else {
                    $this->logger->error("Max retries reached. Giving up.");
                    throw $e;
                }
            }
        }

        throw new Exception("All retry attempts failed");
    }
}
