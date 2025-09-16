# Zoho Inventory Sync System

A comprehensive PHP application for syncing Zoho Inventory products to MySQL with real-time webhook support.

## Features

- **Full Product Sync**: One-time sync of all products from Zoho Inventory
- **Real-time Webhooks**: Automatic sync when products are created, updated, or deleted
- **Batch Processing**: Efficient handling of large product catalogs
- **Error Handling**: Comprehensive error handling and logging
- **Web Dashboard**: Easy-to-use dashboard for monitoring and management
- **Security**: Webhook signature verification and IP filtering
- **Logging**: Detailed logging with rotation and retention

## Folder Structure

```
zoho-sync/
├── config/                 # Configuration files
│   ├── app.php            # Application settings
│   ├── database.php       # Database configuration
│   └── zoho.php          # Zoho API configuration
├── src/                   # Source code
│   ├── Api/              # API client classes
│   ├── Database/         # Database layer
│   ├── Logger/           # Logging system
│   ├── Services/         # Business logic
│   └── Webhooks/         # Webhook handling
├── logs/                  # Log files (auto-created)
├── vendor/               # Composer dependencies
├── webhook.php           # Webhook endpoint
├── sync.php             # Full sync script
├── webhook-setup.php    # Webhook configuration
├── index.php            # Dashboard
├── composer.json        # Composer configuration
└── .htaccess           # Apache configuration
```

## Installation

### 1. Clone/Download the Project

```bash
git clone <repository-url>
cd zoho-sync
```

### 2. Install Dependencies

```bash
composer install
```

### 3. Configure Database

Edit `config/database.php`:

```php
return [
    'host' => 'localhost',
    'dbname' => 'your_database_name',
    'username' => 'your_username',
    'password' => 'your_password',
    'charset' => 'utf8mb4'
];
```

### 4. Configure Zoho API

Edit `config/zoho.php`:

```php
return [
    'api_url' => 'https://www.zohoapis.com/inventory/v1',
    'organization_id' => 'your_organization_id',
    'oauth_token' => 'your_oauth_token',
    'webhook_secret' => 'your_secure_webhook_secret'
];
```

### 5. Set Up Database

Run the full sync to create the products table:

```bash
php sync.php
```

## Usage

### Full Sync

Run a complete sync of all products:

```bash
php sync.php
```

Or use Composer:

```bash
composer run sync
```

### Webhook Setup

Configure webhooks in Zoho Inventory:

```bash
php webhook-setup.php
```

Or use Composer:

```bash
composer run webhook-setup
```

### Web Dashboard

Access the dashboard at: `https://yourdomain.com/zoho-sync/`

## Webhook Configuration

### 1. Set Up Webhook in Zoho

1. Go to Zoho Inventory Settings
2. Navigate to Webhooks
3. Add new webhook with URL: `https://yourdomain.com/zoho-sync/webhook.php`
4. Select events: `items.create`, `items.update`, `items.delete`

### 2. Configure Webhook Secret

Update `config/zoho.php` with a secure webhook secret:

```php
'webhook_secret' => 'your_secure_random_string_here'
```

### 3. Test Webhook

The webhook endpoint will automatically:
- Verify the signature
- Process the event
- Sync the product to MySQL
- Log all activities

## API Endpoints

### Webhook Endpoint
- **URL**: `/webhook.php`
- **Method**: POST
- **Purpose**: Handle real-time sync events

### Sync Endpoint
- **URL**: `/sync.php`
- **Method**: GET
- **Purpose**: Run full product sync

### Dashboard
- **URL**: `/index.php`
- **Method**: GET
- **Purpose**: View sync status and recent products

## Configuration Options

### Application Settings (`config/app.php`)

```php
return [
    'environment' => 'production',
    'debug' => false,
    'logging' => [
        'enabled' => true,
        'level' => 'INFO',
        'file' => 'logs/zoho_sync.log',
        'max_size' => '10MB',
        'max_files' => 5
    ],
    'webhook' => [
        'enabled' => true,
        'verify_signature' => true,
        'timeout' => 30
    ]
];
```

### Database Settings (`config/database.php`)

```php
return [
    'host' => 'localhost',
    'dbname' => 'your_database',
    'username' => 'your_username',
    'password' => 'your_password',
    'charset' => 'utf8mb4'
];
```

## Logging

Logs are stored in the `logs/` directory with automatic rotation:

- **File**: `logs/zoho_sync.log`
- **Rotation**: When file exceeds 10MB
- **Retention**: 5 files maximum
- **Levels**: DEBUG, INFO, WARNING, ERROR

## Security Features

- **Webhook Signature Verification**: Prevents unauthorized webhook calls
- **IP Filtering**: Restrict webhook access to specific IPs
- **Input Validation**: Sanitize all webhook payloads
- **Error Handling**: Secure error messages without sensitive data
- **File Protection**: Hide sensitive files via .htaccess

## Monitoring

### Dashboard Features

- Total product count
- Recent products table
- Sync status
- Webhook configuration
- Log access

### Log Monitoring

```bash
# View real-time logs
tail -f logs/zoho_sync.log

# Search for errors
grep "ERROR" logs/zoho_sync.log

# View webhook activity
grep "webhook" logs/zoho_sync.log
```

## Troubleshooting

### Common Issues

1. **Database Connection Failed**
   - Verify database credentials
   - Check MySQL server status
   - Ensure database exists

2. **Webhook Not Working**
   - Verify webhook URL is accessible
   - Check webhook secret configuration
   - Review webhook logs

3. **API Authentication Failed**
   - Verify OAuth token is valid
   - Check organization ID
   - Ensure API access is enabled

4. **Sync Errors**
   - Check product data format
   - Review error logs
   - Verify database permissions

### Debug Mode

Enable debug logging in `config/app.php`:

```php
'logging' => [
    'level' => 'DEBUG'
]
```

## Development

### Adding New Features

1. Create classes in appropriate `src/` subdirectories
2. Follow PSR-4 autoloading standards
3. Add configuration options to `config/` files
4. Update documentation

### Testing

```bash
# Test webhook locally
curl -X POST http://localhost/zoho-sync/webhook.php \
  -H "Content-Type: application/json" \
  -d '{"event":"items.create","item_id":"test123"}'
```

## License

This project is licensed under the MIT License.

## Support

For issues and questions:
1. Check the logs for error details
2. Verify configuration settings
3. Test database connectivity
4. Validate API credentials


