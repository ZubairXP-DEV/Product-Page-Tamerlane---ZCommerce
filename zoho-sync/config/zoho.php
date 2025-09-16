<?php
/**
 * Zoho API Configuration
 */

return [
    'api_url' => 'https://www.zohoapis.com/inventory/v1',
    'organization_id' => '726541446',
    'oauth_token' => '', // Will be refreshed automatically
    'refresh_token' => '1000.1a69836eec6544bee8f60ef5186db2d6.94958535abf5bbfba68d8f82f43964be',
    'client_id' => '1000.F9WBH19ER2DPE5GSM6XGNJLZGJWKWX',
    'client_secret' => '67cfa13bcfe755b188e8a1fac8cb14dfc7003f0d72',
    'batch_size' => 100,
    'max_retries' => 3,
    'timeout' => 30,
    'rate_limit_delay' => 500000, // microseconds
    'webhook_secret' => 'zoho_webhook_secret_2024_tamerlane_sync', // Webhook secret for signature verification
    'endpoints' => [
        'items' => '/items',
        'item' => '/items/{item_id}',
        'webhooks' => '/webhooks',
        'token' => 'https://accounts.zoho.com/oauth/v2/token'
    ]
];
