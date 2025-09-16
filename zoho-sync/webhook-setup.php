<?php
/**
 * Webhook Setup Helper
 * Use this script to get the correct webhook URLs for your Zoho configuration
 */

require_once __DIR__ . '/vendor/autoload.php';

use ZohoSync\Api\ZohoApiClient;
use ZohoSync\Logger\Logger;

// Load configuration
$zohoConfig = require __DIR__ . '/config/zoho.php';
$appConfig = require __DIR__ . '/config/app.php';

// Initialize logger
$logger = new Logger(
    $appConfig['logging']['file'],
    $appConfig['logging']['level'],
    $appConfig['logging']['max_size'],
    $appConfig['logging']['max_files']
);

// Initialize Zoho API client
$zohoApi = new ZohoApiClient($zohoConfig, $logger, $appConfig);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Webhook Setup - Zoho Inventory Sync</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f5f5f5;
            color: #333;
            margin: 0;
            padding: 20px;
        }
        
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        h1 {
            color: #2c3e50;
            margin-bottom: 20px;
        }
        
        .webhook-section {
            background: #e8f4fd;
            border: 1px solid #3498db;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .webhook-section h3 {
            color: #2980b9;
            margin-top: 0;
        }
        
        .webhook-url {
            font-family: monospace;
            background: #2c3e50;
            color: #ecf0f1;
            padding: 15px;
            border-radius: 4px;
            word-break: break-all;
            font-size: 14px;
            margin: 10px 0;
        }
        
        .copy-btn {
            background: #3498db;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 4px;
            cursor: pointer;
            margin-left: 10px;
        }
        
        .copy-btn:hover {
            background: #2980b9;
        }
        
        .instructions {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
        }
        
        .instructions h3 {
            color: #856404;
            margin-top: 0;
        }
        
        .instructions ol {
            margin-left: 20px;
        }
        
        .instructions li {
            margin-bottom: 8px;
        }
        
        .config-info {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            padding: 15px;
            border-radius: 4px;
            margin-top: 15px;
        }
        
        .config-info code {
            background: #e9ecef;
            padding: 2px 4px;
            border-radius: 2px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Webhook Setup Configuration</h1>
        
        <div class="webhook-section">
            <h3>📥 Sync Webhook URL (Create/Update)</h3>
            <p>Use this URL for product creation and update events:</p>
            <div class="webhook-url" id="syncUrl"><?php echo $zohoApi->getWebhookUrl('sync'); ?></div>
            <button class="copy-btn" onclick="copyToClipboard('syncUrl')">Copy URL</button>
        </div>
        
        <div class="webhook-section">
            <h3>🗑️ Delete Webhook URL</h3>
            <p>Use this URL for product deletion events:</p>
            <div class="webhook-url" id="deleteUrl"><?php echo $zohoApi->getWebhookUrl('delete'); ?></div>
            <button class="copy-btn" onclick="copyToClipboard('deleteUrl')">Copy URL</button>
        </div>
        
        <div class="instructions">
            <h3>🔧 Setup Instructions</h3>
            <ol>
                <li>Log in to your <strong>Zoho Inventory</strong> account</li>
                <li>Go to <strong>Settings → Integrations → Webhooks</strong></li>
                <li>Click <strong>"Create Webhook"</strong></li>
                <li>For <strong>Create/Update events</strong>:
                    <ul>
                        <li>Name: "Product Sync Webhook"</li>
                        <li>URL: Copy the sync webhook URL above</li>
                        <li>Events: Select "items.create" and "items.update"</li>
                    </ul>
                </li>
                <li>For <strong>Delete events</strong> (create a second webhook):
                    <ul>
                        <li>Name: "Product Delete Webhook"</li>
                        <li>URL: Copy the delete webhook URL above</li>
                        <li>Events: Select "items.delete"</li>
                    </ul>
                </li>
                <li>Save both webhooks and test them</li>
            </ol>
        </div>
        
        <div class="config-info">
            <h4>⚙️ Configuration</h4>
            <p>To change the base URL, edit the webhook configuration in:</p>
            <code>zoho-sync/config/app.php</code>
            <p>Update the <code>base_url</code> value in the webhook section:</p>
            <pre><code>'webhook' => [
    'base_url' => 'https://yourdomain.com', // Change this
    'endpoints' => [
        'sync' => '/zoho-sync/webhook-sync.php',
        'delete' => '/zoho-sync/webhook-delete.php'
    ]
]</code></pre>
        </div>
        
        <p><a href="index.php">← Back to Dashboard</a></p>
    </div>
    
    <script>
        function copyToClipboard(elementId) {
            const element = document.getElementById(elementId);
            const text = element.textContent;
            
            navigator.clipboard.writeText(text).then(function() {
                // Show feedback
                const btn = event.target;
                const originalText = btn.textContent;
                btn.textContent = 'Copied!';
                btn.style.background = '#27ae60';
                
                setTimeout(() => {
                    btn.textContent = originalText;
                    btn.style.background = '#3498db';
                }, 2000);
            }).catch(function(err) {
                console.error('Could not copy text: ', err);
                // Fallback for older browsers
                const textArea = document.createElement('textarea');
                textArea.value = text;
                document.body.appendChild(textArea);
                textArea.select();
                document.execCommand('copy');
                document.body.removeChild(textArea);
                
                const btn = event.target;
                const originalText = btn.textContent;
                btn.textContent = 'Copied!';
                btn.style.background = '#27ae60';
                
                setTimeout(() => {
                    btn.textContent = originalText;
                    btn.style.background = '#3498db';
                }, 2000);
            });
        }
    </script>
</body>
</html>
