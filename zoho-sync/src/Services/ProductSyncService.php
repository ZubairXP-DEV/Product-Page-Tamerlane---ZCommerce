<?php
/**
 * Product Sync Service Class
 */

namespace ZohoSync\Services;

use ZohoSync\Database\ProductRepository;
use ZohoSync\Api\ZohoApiClient;
use Exception;

class ProductSyncService
{
    private $productRepo;
    private $zohoApi;
    private $logger;

    public function __construct(ProductRepository $productRepo, ZohoApiClient $zohoApi, $logger)
    {
        $this->productRepo = $productRepo;
        $this->zohoApi = $zohoApi;
        $this->logger = $logger;
    }

    public function syncAllProducts($batchSize = 100)
    {
        $this->logger->info("Starting full product sync...");
        
        // Ensure table exists
        $this->productRepo->createTable();
        
        // Fetch all products from Zoho
        $products = $this->zohoApi->getAllProducts();
        
        if (empty($products)) {
            $this->logger->warning("No products found in Zoho Inventory");
            return [
                'total' => 0,
                'inserted' => 0,
                'updated' => 0,
                'errors' => 0
            ];
        }

        return $this->processProducts($products, $batchSize);
    }

    public function syncProduct($itemId)
    {
        $this->logger->info("Syncing single product", ['item_id' => $itemId]);
        
        try {
            $product = $this->zohoApi->getProduct($itemId);
            $result = $this->productRepo->upsertProduct($product);
            
            // Download and sync product image
            $this->syncProductImage($itemId);
            
            $this->logger->info("Product synced successfully", [
                'item_id' => $itemId,
                'action' => $result
            ]);
            
            return $result;
            
        } catch (Exception $e) {
            $this->logger->error("Failed to sync product", [
                'item_id' => $itemId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    public function deleteProduct($itemId)
    {
        $this->logger->info("Deleting product", ['item_id' => $itemId]);
        
        try {
            $deleted = $this->productRepo->deleteProduct($itemId);
            
            if ($deleted) {
                // Also delete the associated image file
                $this->deleteProductImage($itemId);
                $this->logger->info("Product deleted successfully", ['item_id' => $itemId]);
            } else {
                $this->logger->warning("Product not found for deletion", ['item_id' => $itemId]);
            }
            
            return $deleted;
            
        } catch (Exception $e) {
            $this->logger->error("Failed to delete product", [
                'item_id' => $itemId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    public function getProductStats()
    {
        $total = $this->productRepo->getProductsCount();
        $recent = $this->productRepo->getAllProducts(10);
        
        return [
            'total_products' => $total,
            'recent_products' => $recent
        ];
    }

    private function processProducts($products, $batchSize)
    {
        $totalProducts = count($products);
        $this->logger->info("Processing $totalProducts products in batches of $batchSize");

        $batches = array_chunk($products, $batchSize);
        $totalBatches = count($batches);
        $syncedCount = 0;
        $updatedCount = 0;
        $errorCount = 0;

        foreach ($batches as $batchIndex => $batch) {
            $this->logger->info("Processing batch " . ($batchIndex + 1) . "/$totalBatches");

            try {
                $this->productRepo->getConnection()->beginTransaction();

                foreach ($batch as $product) {
                    try {
                        $result = $this->productRepo->upsertProduct($product);
                        if ($result === 'inserted') {
                            $syncedCount++;
                        } elseif ($result === 'updated') {
                            $updatedCount++;
                        }
                        
                        // Download and sync product image
                        $this->syncProductImage($product['item_id']);
                        
                    } catch (Exception $e) {
                        $errorCount++;
                        $this->logger->error("Error processing product", [
                            'item_id' => $product['item_id'] ?? 'unknown',
                            'error' => $e->getMessage()
                        ]);
                    }
                }

                $this->productRepo->getConnection()->commit();
                $this->logger->info("Batch " . ($batchIndex + 1) . " completed successfully");

            } catch (Exception $e) {
                $this->productRepo->getConnection()->rollBack();
                $this->logger->error("Batch " . ($batchIndex + 1) . " failed", ['error' => $e->getMessage()]);
                $errorCount += count($batch);
            }

            // Progress update
            $processed = ($batchIndex + 1) * $batchSize;
            $progress = min(100, ($processed / $totalProducts) * 100);
            $this->logger->info("Progress: " . number_format($progress, 2) . "% ($processed/$totalProducts)");
        }

        $this->logger->info("Sync completed", [
            'inserted' => $syncedCount,
            'updated' => $updatedCount,
            'errors' => $errorCount
        ]);

        return [
            'total' => $totalProducts,
            'inserted' => $syncedCount,
            'updated' => $updatedCount,
            'errors' => $errorCount
        ];
    }

    private function syncProductImage($itemId)
    {
        try {
            $filename = $this->zohoApi->downloadProductImage($itemId);
            if ($filename) {
                $this->logger->info("Product image synced successfully", [
                    'item_id' => $itemId,
                    'filename' => $filename
                ]);
            }
        } catch (Exception $e) {
            $this->logger->warning("Failed to sync product image", [
                'item_id' => $itemId,
                'error' => $e->getMessage()
            ]);
            // Don't throw exception for image sync failures as it shouldn't stop product sync
        }
    }

    private function deleteProductImage($itemId, $assetsPath = null)
    {
        try {
            // Determine the correct assets path if not provided
            if ($assetsPath === null) {
                // Get the project root directory (go up from zoho-sync/src/Services/ to root)
                $projectRoot = dirname(dirname(dirname(__DIR__)));
                $assetsPath = $projectRoot . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR;
            }
            
            // Look for image files with different extensions
            $extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];
            $deleted = false;
            
            foreach ($extensions as $ext) {
                $imagePath = $assetsPath . $itemId . '.' . $ext;
                if (file_exists($imagePath)) {
                    if (unlink($imagePath)) {
                        $this->logger->info("Product image deleted successfully", [
                            'item_id' => $itemId,
                            'filename' => $itemId . '.' . $ext
                        ]);
                        $deleted = true;
                    }
                }
            }
            
            if (!$deleted) {
                $this->logger->info("No image found to delete for product", ['item_id' => $itemId]);
            }
            
        } catch (Exception $e) {
            $this->logger->warning("Failed to delete product image", [
                'item_id' => $itemId,
                'error' => $e->getMessage()
            ]);
        }
    }
}


