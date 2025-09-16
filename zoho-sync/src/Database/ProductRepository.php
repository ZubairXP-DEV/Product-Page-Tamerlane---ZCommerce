<?php
/**
 * Product Repository Class
 */

namespace ZohoSync\Database;

use Exception;
use PDO;

class ProductRepository
{
    private $db;
    private $logger;

    public function __construct(Connection $db, $logger)
    {
        $this->db = $db;
        $this->logger = $logger;
    }

    public function getConnection()
    {
        return $this->db->getConnection();
    }

    public function createTable()
    {
        $sql = "
        CREATE TABLE IF NOT EXISTS zoho_products (
            id BIGINT PRIMARY KEY AUTO_INCREMENT,
            item_id VARCHAR(50) UNIQUE NOT NULL,
            name VARCHAR(255) NOT NULL,
            item_name VARCHAR(255),
            unit VARCHAR(50),
            status VARCHAR(20),
            source VARCHAR(50),
            is_combo_product BOOLEAN DEFAULT FALSE,
            is_linked_with_zohocrm BOOLEAN DEFAULT FALSE,
            zcrm_product_id VARCHAR(50),
            description TEXT,
            brand VARCHAR(255),
            manufacturer VARCHAR(255),
            rate DECIMAL(10,2) DEFAULT 0.00,
            tax_id VARCHAR(50),
            tax_name VARCHAR(255),
            tax_percentage DECIMAL(5,2) DEFAULT 0.00,
            purchase_account_id VARCHAR(50),
            purchase_account_name VARCHAR(255),
            account_id VARCHAR(50),
            account_name VARCHAR(255),
            purchase_description TEXT,
            purchase_rate DECIMAL(10,2) DEFAULT 0.00,
            can_be_sold BOOLEAN DEFAULT TRUE,
            can_be_purchased BOOLEAN DEFAULT TRUE,
            track_inventory BOOLEAN DEFAULT TRUE,
            item_type VARCHAR(50),
            product_type VARCHAR(50),
            stock_on_hand DECIMAL(15,6) DEFAULT 0.000000,
            has_attachment BOOLEAN DEFAULT FALSE,
            is_returnable BOOLEAN DEFAULT FALSE,
            available_stock DECIMAL(15,6) DEFAULT 0.000000,
            actual_available_stock DECIMAL(15,6) DEFAULT 0.000000,
            sku VARCHAR(100),
            upc VARCHAR(50),
            ean VARCHAR(50),
            isbn VARCHAR(50),
            part_number VARCHAR(100),
            is_storage_location_enabled BOOLEAN DEFAULT FALSE,
            reorder_level VARCHAR(50),
            image_name VARCHAR(255),
            image_type VARCHAR(50),
            image_document_id VARCHAR(50),
            created_time DATETIME,
            last_modified_time DATETIME,
            show_in_storefront BOOLEAN DEFAULT TRUE,
            cf_environment VARCHAR(255),
            cf_environment_unformatted VARCHAR(255),
            cf_product VARCHAR(255),
            cf_product_unformatted VARCHAR(255),
            cf_process VARCHAR(255),
            cf_process_unformatted VARCHAR(255),
            cf_lot VARCHAR(255),
            cf_lot_unformatted VARCHAR(255),
            cf_cultivar VARCHAR(255),
            cf_cultivar_unformatted VARCHAR(255),
            cf_country_market VARCHAR(255),
            cf_country_market_unformatted VARCHAR(255),
            cf_state_market VARCHAR(255),
            cf_state_market_unformatted VARCHAR(255),
            cf_total_value DECIMAL(10,2),
            cf_total_value_unformatted DECIMAL(10,2),
            cf_grading_status VARCHAR(255),
            cf_grading_status_unformatted VARCHAR(255),
            cf_lab_heavy_metals_test VARCHAR(255),
            cf_lab_heavy_metals_test_unformatted VARCHAR(255),
            cf_lab_pesticide_test VARCHAR(255),
            cf_lab_pesticide_test_unformatted VARCHAR(255),
            cf_supplier VARCHAR(255),
            cf_supplier_unformatted VARCHAR(255),
            length VARCHAR(50),
            width VARCHAR(50),
            height VARCHAR(50),
            weight VARCHAR(50),
            weight_unit VARCHAR(10),
            dimension_unit VARCHAR(10),
            dimensions_with_unit VARCHAR(255),
            weight_with_unit VARCHAR(255),
            tags JSON,
            sync_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            sync_updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_item_id (item_id),
            INDEX idx_sku (sku),
            INDEX idx_status (status),
            INDEX idx_product_type (product_type),
            INDEX idx_cf_environment (cf_environment),
            INDEX idx_cf_product (cf_product),
            INDEX idx_created_time (created_time),
            INDEX idx_last_modified_time (last_modified_time)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ";

        try {
            $this->db->exec($sql);
            $this->logger->info("Products table created/verified successfully");
        } catch (Exception $e) {
            $this->logger->error("Error creating table: " . $e->getMessage());
            throw $e;
        }
    }

    public function upsertProduct($product)
    {
        // Check if product exists
        $stmt = $this->db->prepare("SELECT item_id FROM zoho_products WHERE item_id = ?");
        $stmt->execute([$product['item_id']]);
        $exists = $stmt->fetch();

        if ($exists) {
            return $this->updateProduct($product);
        } else {
            return $this->insertProduct($product);
        }
    }

    public function insertProduct($product)
    {
        $sql = "
        INSERT INTO zoho_products (
            item_id, name, item_name, unit, status, source, is_combo_product, is_linked_with_zohocrm,
            zcrm_product_id, description, brand, manufacturer, rate, tax_id, tax_name, tax_percentage,
            purchase_account_id, purchase_account_name, account_id, account_name, purchase_description,
            purchase_rate, can_be_sold, can_be_purchased, track_inventory, item_type, product_type,
            stock_on_hand, has_attachment, is_returnable, available_stock, actual_available_stock,
            sku, upc, ean, isbn, part_number, is_storage_location_enabled, reorder_level,
            image_name, image_type, image_document_id, created_time, last_modified_time,
            show_in_storefront, cf_environment, cf_environment_unformatted, cf_product, cf_product_unformatted,
            cf_process, cf_process_unformatted, cf_lot, cf_lot_unformatted, cf_cultivar, cf_cultivar_unformatted,
            cf_country_market, cf_country_market_unformatted, cf_state_market, cf_state_market_unformatted,
            cf_total_value, cf_total_value_unformatted, cf_grading_status, cf_grading_status_unformatted,
            cf_lab_heavy_metals_test, cf_lab_heavy_metals_test_unformatted, cf_lab_pesticide_test,
            cf_lab_pesticide_test_unformatted, cf_supplier, cf_supplier_unformatted, length, width, height,
            weight, weight_unit, dimension_unit, dimensions_with_unit, weight_with_unit, tags
        ) VALUES (
            :item_id, :name, :item_name, :unit, :status, :source, :is_combo_product, :is_linked_with_zohocrm,
            :zcrm_product_id, :description, :brand, :manufacturer, :rate, :tax_id, :tax_name, :tax_percentage,
            :purchase_account_id, :purchase_account_name, :account_id, :account_name, :purchase_description,
            :purchase_rate, :can_be_sold, :can_be_purchased, :track_inventory, :item_type, :product_type,
            :stock_on_hand, :has_attachment, :is_returnable, :available_stock, :actual_available_stock,
            :sku, :upc, :ean, :isbn, :part_number, :is_storage_location_enabled, :reorder_level,
            :image_name, :image_type, :image_document_id, :created_time, :last_modified_time,
            :show_in_storefront, :cf_environment, :cf_environment_unformatted, :cf_product, :cf_product_unformatted,
            :cf_process, :cf_process_unformatted, :cf_lot, :cf_lot_unformatted, :cf_cultivar, :cf_cultivar_unformatted,
            :cf_country_market, :cf_country_market_unformatted, :cf_state_market, :cf_state_market_unformatted,
            :cf_total_value, :cf_total_value_unformatted, :cf_grading_status, :cf_grading_status_unformatted,
            :cf_lab_heavy_metals_test, :cf_lab_heavy_metals_test_unformatted, :cf_lab_pesticide_test,
            :cf_lab_pesticide_test_unformatted, :cf_supplier, :cf_supplier_unformatted, :length, :width, :height,
            :weight, :weight_unit, :dimension_unit, :dimensions_with_unit, :weight_with_unit, :tags
        )";

        $stmt = $this->db->prepare($sql);
        $this->bindProductData($stmt, $product);
        $stmt->execute();

        return 'inserted';
    }

    public function updateProduct($product)
    {
        $sql = "
        UPDATE zoho_products SET
            name = :name, item_name = :item_name, unit = :unit, status = :status, source = :source,
            is_combo_product = :is_combo_product, is_linked_with_zohocrm = :is_linked_with_zohocrm,
            zcrm_product_id = :zcrm_product_id, description = :description, brand = :brand, manufacturer = :manufacturer,
            rate = :rate, tax_id = :tax_id, tax_name = :tax_name, tax_percentage = :tax_percentage,
            purchase_account_id = :purchase_account_id, purchase_account_name = :purchase_account_name,
            account_id = :account_id, account_name = :account_name, purchase_description = :purchase_description,
            purchase_rate = :purchase_rate, can_be_sold = :can_be_sold, can_be_purchased = :can_be_purchased,
            track_inventory = :track_inventory, item_type = :item_type, product_type = :product_type,
            stock_on_hand = :stock_on_hand, has_attachment = :has_attachment, is_returnable = :is_returnable,
            available_stock = :available_stock, actual_available_stock = :actual_available_stock,
            sku = :sku, upc = :upc, ean = :ean, isbn = :isbn, part_number = :part_number,
            is_storage_location_enabled = :is_storage_location_enabled, reorder_level = :reorder_level,
            image_name = :image_name, image_type = :image_type, image_document_id = :image_document_id,
            created_time = :created_time, last_modified_time = :last_modified_time,
            show_in_storefront = :show_in_storefront, cf_environment = :cf_environment,
            cf_environment_unformatted = :cf_environment_unformatted, cf_product = :cf_product,
            cf_product_unformatted = :cf_product_unformatted, cf_process = :cf_process,
            cf_process_unformatted = :cf_process_unformatted, cf_lot = :cf_lot, cf_lot_unformatted = :cf_lot_unformatted,
            cf_cultivar = :cf_cultivar, cf_cultivar_unformatted = :cf_cultivar_unformatted,
            cf_country_market = :cf_country_market, cf_country_market_unformatted = :cf_country_market_unformatted,
            cf_state_market = :cf_state_market, cf_state_market_unformatted = :cf_state_market_unformatted,
            cf_total_value = :cf_total_value, cf_total_value_unformatted = :cf_total_value_unformatted,
            cf_grading_status = :cf_grading_status, cf_grading_status_unformatted = :cf_grading_status_unformatted,
            cf_lab_heavy_metals_test = :cf_lab_heavy_metals_test, cf_lab_heavy_metals_test_unformatted = :cf_lab_heavy_metals_test_unformatted,
            cf_lab_pesticide_test = :cf_lab_pesticide_test, cf_lab_pesticide_test_unformatted = :cf_lab_pesticide_test_unformatted,
            cf_supplier = :cf_supplier, cf_supplier_unformatted = :cf_supplier_unformatted,
            length = :length, width = :width, height = :height, weight = :weight, weight_unit = :weight_unit,
            dimension_unit = :dimension_unit, dimensions_with_unit = :dimensions_with_unit, weight_with_unit = :weight_with_unit,
            tags = :tags, sync_updated_at = CURRENT_TIMESTAMP
        WHERE item_id = :item_id
        ";

        $stmt = $this->db->prepare($sql);
        $this->bindProductData($stmt, $product);
        $stmt->execute();

        return 'updated';
    }

    public function deleteProduct($itemId)
    {
        $sql = "DELETE FROM zoho_products WHERE item_id = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$itemId]);
        
        return $stmt->rowCount() > 0;
    }

    public function getProduct($itemId)
    {
        $sql = "SELECT * FROM zoho_products WHERE item_id = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$itemId]);
        
        return $stmt->fetch();
    }

    public function getAllProducts($limit = null, $offset = 0)
    {
        $sql = "SELECT * FROM zoho_products ORDER BY sync_created_at DESC";
        if ($limit) {
            $sql .= " LIMIT $limit OFFSET $offset";
        }
        
        $stmt = $this->db->query($sql);
        return $stmt->fetchAll();
    }

    public function getProductsCount()
    {
        $sql = "SELECT COUNT(*) as count FROM zoho_products";
        $stmt = $this->db->query($sql);
        $result = $stmt->fetch();
        
        return $result['count'];
    }

    private function bindProductData($stmt, $product)
    {
        // Helper function to safely get array values
        $getValue = function($key, $default = null) use ($product) {
            return isset($product[$key]) ? $product[$key] : $default;
        };

        // Helper function to convert boolean strings to actual booleans
        $getBoolean = function($key, $default = false) use ($product, $getValue) {
            $value = $getValue($key, $default);
            if (is_string($value)) {
                return strtolower($value) === 'true';
            }
            return (bool)$value;
        };

        // Helper function to safely handle boolean/integer fields with proper empty data handling
        $getSafeBoolean = function($key, $default = 0) use ($product, $getValue) {
            $value = $getValue($key);
            if ($value === '' || $value === null || $value === 'null') {
                return $default;
            }
            if (is_string($value)) {
                $lowerValue = strtolower($value);
                if ($lowerValue === 'true' || $lowerValue === '1') {
                    return 1;
                } elseif ($lowerValue === 'false' || $lowerValue === '0') {
                    return 0;
                }
            }
            return (int)$value;
        };

        // Helper function to safely handle numeric fields
        $getSafeNumeric = function($key, $default = 0.00) use ($product, $getValue) {
            $value = $getValue($key);
            if ($value === '' || $value === null || $value === 'null') {
                return $default;
            }
            return is_numeric($value) ? (float)$value : $default;
        };

        // Helper function to convert date strings
        $getDateTime = function($key) use ($product, $getValue) {
            $value = $getValue($key);
            if ($value) {
                try {
                    return date('Y-m-d H:i:s', strtotime($value));
                } catch (Exception $e) {
                    return null;
                }
            }
            return null;
        };

        $stmt->bindValue(':item_id', $getValue('item_id'));
        $stmt->bindValue(':name', $getValue('name'));
        $stmt->bindValue(':item_name', $getValue('item_name'));
        $stmt->bindValue(':unit', $getValue('unit'));
        $stmt->bindValue(':status', $getValue('status'));
        $stmt->bindValue(':source', $getValue('source'));
        
        $stmt->bindValue(':is_combo_product', $getSafeBoolean('is_combo_product', 0), PDO::PARAM_INT);
        $stmt->bindValue(':is_linked_with_zohocrm', $getSafeBoolean('is_linked_with_zohocrm', 0), PDO::PARAM_INT);
        $stmt->bindValue(':zcrm_product_id', $getValue('zcrm_product_id'));
        $stmt->bindValue(':description', $getValue('description'));
        $stmt->bindValue(':brand', $getValue('brand'));
        $stmt->bindValue(':manufacturer', $getValue('manufacturer'));
        $stmt->bindValue(':rate', $getSafeNumeric('rate', 0.00));
        $stmt->bindValue(':tax_id', $getValue('tax_id'));
        $stmt->bindValue(':tax_name', $getValue('tax_name'));
        $stmt->bindValue(':tax_percentage', $getSafeNumeric('tax_percentage', 0.00));
        $stmt->bindValue(':purchase_account_id', $getValue('purchase_account_id'));
        $stmt->bindValue(':purchase_account_name', $getValue('purchase_account_name'));
        $stmt->bindValue(':account_id', $getValue('account_id'));
        $stmt->bindValue(':account_name', $getValue('account_name'));
        $stmt->bindValue(':purchase_description', $getValue('purchase_description'));
        $stmt->bindValue(':purchase_rate', $getSafeNumeric('purchase_rate', 0.00));
        $stmt->bindValue(':can_be_sold', $getSafeBoolean('can_be_sold', 1), PDO::PARAM_INT);
        $stmt->bindValue(':can_be_purchased', $getSafeBoolean('can_be_purchased', 1), PDO::PARAM_INT);
        $stmt->bindValue(':track_inventory', $getSafeBoolean('track_inventory', 1), PDO::PARAM_INT);
        $stmt->bindValue(':item_type', $getValue('item_type'));
        $stmt->bindValue(':product_type', $getValue('product_type'));
        $stmt->bindValue(':stock_on_hand', $getSafeNumeric('stock_on_hand', 0.000000));
        $stmt->bindValue(':has_attachment', $getSafeBoolean('has_attachment', 0), PDO::PARAM_INT);
        $stmt->bindValue(':is_returnable', $getSafeBoolean('is_returnable', 0), PDO::PARAM_INT);
        $stmt->bindValue(':available_stock', $getSafeNumeric('available_stock', 0.000000));
        $stmt->bindValue(':actual_available_stock', $getSafeNumeric('actual_available_stock', 0.000000));
        $stmt->bindValue(':sku', $getValue('sku'));
        $stmt->bindValue(':upc', $getValue('upc'));
        $stmt->bindValue(':ean', $getValue('ean'));
        $stmt->bindValue(':isbn', $getValue('isbn'));
        $stmt->bindValue(':part_number', $getValue('part_number'));
        $stmt->bindValue(':is_storage_location_enabled', $getSafeBoolean('is_storage_location_enabled', 0), PDO::PARAM_INT);
        $stmt->bindValue(':reorder_level', $getValue('reorder_level'));
        $stmt->bindValue(':image_name', $getValue('image_name'));
        $stmt->bindValue(':image_type', $getValue('image_type'));
        $stmt->bindValue(':image_document_id', $getValue('image_document_id'));
        $stmt->bindValue(':created_time', $getDateTime('created_time'));
        $stmt->bindValue(':last_modified_time', $getDateTime('last_modified_time'));
        $stmt->bindValue(':show_in_storefront', $getSafeBoolean('show_in_storefront', 1), PDO::PARAM_INT);
        $stmt->bindValue(':cf_environment', $getValue('cf_environment'));
        $stmt->bindValue(':cf_environment_unformatted', $getValue('cf_environment_unformatted'));
        $stmt->bindValue(':cf_product', $getValue('cf_product'));
        $stmt->bindValue(':cf_product_unformatted', $getValue('cf_product_unformatted'));
        $stmt->bindValue(':cf_process', $getValue('cf_process'));
        $stmt->bindValue(':cf_process_unformatted', $getValue('cf_process_unformatted'));
        $stmt->bindValue(':cf_lot', $getValue('cf_lot'));
        $stmt->bindValue(':cf_lot_unformatted', $getValue('cf_lot_unformatted'));
        $stmt->bindValue(':cf_cultivar', $getValue('cf_cultivar'));
        $stmt->bindValue(':cf_cultivar_unformatted', $getValue('cf_cultivar_unformatted'));
        $stmt->bindValue(':cf_country_market', $getValue('cf_country_market'));
        $stmt->bindValue(':cf_country_market_unformatted', $getValue('cf_country_market_unformatted'));
        $stmt->bindValue(':cf_state_market', $getValue('cf_state_market'));
        $stmt->bindValue(':cf_state_market_unformatted', $getValue('cf_state_market_unformatted'));
        $stmt->bindValue(':cf_total_value', $getSafeNumeric('cf_total_value'));
        $stmt->bindValue(':cf_total_value_unformatted', $getSafeNumeric('cf_total_value_unformatted'));
        $stmt->bindValue(':cf_grading_status', $getValue('cf_grading_status'));
        $stmt->bindValue(':cf_grading_status_unformatted', $getValue('cf_grading_status_unformatted'));
        $stmt->bindValue(':cf_lab_heavy_metals_test', $getValue('cf_lab_heavy_metals_test'));
        $stmt->bindValue(':cf_lab_heavy_metals_test_unformatted', $getValue('cf_lab_heavy_metals_test_unformatted'));
        $stmt->bindValue(':cf_lab_pesticide_test', $getValue('cf_lab_pesticide_test'));
        $stmt->bindValue(':cf_lab_pesticide_test_unformatted', $getValue('cf_lab_pesticide_test_unformatted'));
        $stmt->bindValue(':cf_supplier', $getValue('cf_supplier'));
        $stmt->bindValue(':cf_supplier_unformatted', $getValue('cf_supplier_unformatted'));
        $stmt->bindValue(':length', $getValue('length'));
        $stmt->bindValue(':width', $getValue('width'));
        $stmt->bindValue(':height', $getValue('height'));
        $stmt->bindValue(':weight', $getValue('weight'));
        $stmt->bindValue(':weight_unit', $getValue('weight_unit'));
        $stmt->bindValue(':dimension_unit', $getValue('dimension_unit'));
        $stmt->bindValue(':dimensions_with_unit', $getValue('dimensions_with_unit'));
        $stmt->bindValue(':weight_with_unit', $getValue('weight_with_unit'));
        $stmt->bindValue(':tags', json_encode($getValue('tags', [])));
    }
}
