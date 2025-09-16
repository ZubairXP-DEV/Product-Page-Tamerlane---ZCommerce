<?php
/**
 * Application Configuration
 */

return [
    'name' => 'Zoho Inventory Sync',
    'version' => '1.0.0',
    'environment' => 'production', // development, staging, production
    'debug' => false,
    'timezone' => 'UTC',
    'logging' => [
        'enabled' => true,
        'level' => 'INFO', // DEBUG, INFO, WARNING, ERROR
        'file' => 'logs/zoho_sync.log',
        'max_size' => '10MB',
        'max_files' => 5
    ],
    'webhook' => [
        'enabled' => true,
        'verify_signature' => true,
        'allowed_ips' => [], 
        'timeout' => 30,
        'base_url' => 'https://1f8b666a1c76.ngrok-free.app', 
        'endpoints' => [
            'sync' => '/zoho-sync/webhook-sync.php',
            'delete' => '/zoho-sync/webhook-delete.php'
        ]
    ],
    'sync' => [
        'batch_size' => 100,
        'max_retries' => 3,
        'retry_delay' => 5, // seconds
        'cleanup_old_logs' => true,
        'log_retention_days' => 30
    ]
];


