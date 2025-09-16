<?php
/**
 * Webhook Handler Class
 */

namespace ZohoSync\Webhooks;

use ZohoSync\Services\ProductSyncService;
use Exception;

class WebhookHandler
{
    private $syncService;
    private $logger;
    private $webhookSecret;
    private $verifySignature;

    public function __construct(ProductSyncService $syncService, $logger, $webhookSecret, $verifySignature = true)
    {
        $this->syncService = $syncService;
        $this->logger = $logger;
        $this->webhookSecret = $webhookSecret;
        $this->verifySignature = $verifySignature;
    }

    public function handleWebhook($payload, $signature = null)
    {
        $this->logger->info("Webhook received", ['signature' => $signature ? 'present' : 'missing']);

        // Verify signature if enabled
        if ($this->verifySignature && !$this->verifySignature($payload, $signature)) {
            $this->logger->error("Invalid webhook signature");
            throw new Exception("Invalid webhook signature");
        }

        // Parse payload
        $data = json_decode($payload, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->logger->error("Invalid JSON payload", ['error' => json_last_error_msg()]);
            throw new Exception("Invalid JSON payload");
        }

        $this->logger->info("Webhook payload parsed", ['event' => $data['event'] ?? 'unknown']);

        // Process webhook based on event type
        return $this->processWebhook($data);
    }

    private function processWebhook($data)
    {
        $event = $data['event'] ?? '';
        $itemId = $data['item_id'] ?? null;

        if (!$itemId) {
            $this->logger->error("No item_id in webhook payload");
            throw new Exception("No item_id in webhook payload");
        }

        try {
            switch ($event) {
                case 'items.create':
                    return $this->handleProductCreate($itemId, $data);
                
                case 'items.update':
                    return $this->handleProductUpdate($itemId, $data);
                
                case 'items.delete':
                    return $this->handleProductDelete($itemId, $data);
                
                default:
                    $this->logger->warning("Unknown webhook event", ['event' => $event]);
                    return ['status' => 'ignored', 'message' => 'Unknown event type'];
            }
        } catch (Exception $e) {
            $this->logger->error("Webhook processing failed", [
                'event' => $event,
                'item_id' => $itemId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    private function handleProductCreate($itemId, $data)
    {
        $this->logger->info("Handling product create", ['item_id' => $itemId]);
        
        $result = $this->syncService->syncProduct($itemId);
        
        return [
            'status' => 'success',
            'action' => 'created',
            'item_id' => $itemId,
            'result' => $result
        ];
    }

    private function handleProductUpdate($itemId, $data)
    {
        $this->logger->info("Handling product update", ['item_id' => $itemId]);
        
        $result = $this->syncService->syncProduct($itemId);
        
        return [
            'status' => 'success',
            'action' => 'updated',
            'item_id' => $itemId,
            'result' => $result
        ];
    }

    private function handleProductDelete($itemId, $data)
    {
        $this->logger->info("Handling product delete", ['item_id' => $itemId]);
        
        $deleted = $this->syncService->deleteProduct($itemId);
        
        return [
            'status' => 'success',
            'action' => 'deleted',
            'item_id' => $itemId,
            'deleted' => $deleted
        ];
    }

    private function verifySignature($payload, $signature)
    {
        if (!$signature || !$this->webhookSecret) {
            return false;
        }

        $expectedSignature = 'sha256=' . hash_hmac('sha256', $payload, $this->webhookSecret);
        
        return hash_equals($expectedSignature, $signature);
    }

    public function setWebhookSecret($secret)
    {
        $this->webhookSecret = $secret;
    }

    public function setVerifySignature($verify)
    {
        $this->verifySignature = $verify;
    }
}


