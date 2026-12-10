-- ShreeRamSoft Inventory ERP
-- Initial Seed Data

USE `shreeram_inventory`;

SET FOREIGN_KEY_CHECKS = 0;

-- 1. Users
INSERT INTO `users` (`id`, `username`, `password_hash`, `full_name`, `email`, `phone`, `role`, `status`) VALUES
(1, 'admin', '$2y$10$SwKEBkTGWWmoVGJsWNEeOO1EcVpK9POu1HQIAm7t99l2XsMLvW7QO', 'System Administrator', 'admin@shreeramsoft.com', '9876543210', 'admin', 'active'),
(2, 'rahul', '$2y$10$58jWgh6oGM.b81YybJUDVOhhGscMa7nsQHMSCR/43cd0bw3hXg9J.', 'Rahul Sharma', 'rahul@shreeramsoft.com', '9876543211', 'engineer', 'active'),
(3, 'amit', '$2y$10$c55FZIANSWgIcdSFq3czlO5EpKwb.18mSBC7EtKg2YT2cRXYmWdJy', 'Amit Verma', 'amit@shreeramsoft.com', '9876543212', 'engineer', 'active'),
(4, 'staff', '$2y$10$YucqUpYeFzoPyEEUftAqbOpdJWaYzgVnED0A8vpWEdLSXBTLWjcW6', 'Shop Staff Member', 'staff@shreeramsoft.com', '9876543213', 'staff', 'active')
ON DUPLICATE KEY UPDATE `username` = VALUES(`username`);

-- 2. Engineers
INSERT INTO `engineers` (`id`, `user_id`, `engineer_code`, `name`, `phone`, `email`, `address`, `joining_date`, `status`) VALUES
(1, 2, 'ENG-001', 'Rahul Sharma', '9876543211', 'rahul@shreeramsoft.com', 'Tech Park Road, Sector 4', '2024-01-15', 'active'),
(2, 3, 'ENG-002', 'Amit Verma', '9876543212', 'amit@shreeramsoft.com', 'Station Road, Cyber Lane', '2024-03-01', 'active')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 3. Units
INSERT INTO `units` (`id`, `name`, `short_name`, `is_base_unit`) VALUES
(1, 'Piece', 'pcs', 1),
(2, 'Box', 'box', 0),
(3, 'Packet', 'pkt', 0),
(4, 'Set', 'set', 0),
(5, 'Meter', 'mtr', 1)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 4. Categories
INSERT INTO `categories` (`id`, `name`, `code`, `description`, `status`) VALUES
(1, 'Processor', 'CPU', 'Intel and AMD Desktop and Server Processors', 'active'),
(2, 'Motherboard', 'MB', 'ATX, Micro-ATX, Mini-ITX Motherboards', 'active'),
(3, 'RAM', 'RAM', 'DDR3, DDR4, DDR5 Desktop and Laptop Memory', 'active'),
(4, 'SSD', 'SSD', 'SATA and NVMe M.2 Solid State Drives', 'active'),
(5, 'HDD', 'HDD', 'Internal and External Hard Disk Drives', 'active'),
(6, 'Graphics Card', 'GPU', 'NVIDIA GeForce and AMD Radeon Graphics Cards', 'active'),
(7, 'SMPS', 'PSU', 'Power Supply Units 450W - 1000W', 'active'),
(8, 'Cabinet', 'CAB', 'PC Cabinets and Cases', 'active'),
(9, 'Cooling Fan', 'COOL', 'CPU Coolers and Cabinet Fans', 'active'),
(10, 'Laptop Display', 'L-DISP', 'Laptop Replacement Screens 14", 15.6", etc.', 'active'),
(11, 'Laptop Battery', 'L-BATT', 'OEM and Compatible Laptop Batteries', 'active'),
(12, 'Laptop Keyboard', 'L-KB', 'Internal Replacement Laptop Keyboards', 'active'),
(13, 'Laptop Charger', 'L-CHG', 'Laptop Power Adapters and Type-C Chargers', 'active'),
(14, 'Keyboard', 'KB', 'USB and Wireless Keyboards', 'active'),
(15, 'Mouse', 'MS', 'Optical and Gaming Mice', 'active'),
(16, 'Monitor', 'MON', 'LED and IPS Computer Monitors 19" - 32"', 'active'),
(17, 'Networking', 'NET', 'Routers, Switches, Wi-Fi Adapters, Cables', 'active'),
(18, 'Storage & Media', 'STOR', 'Pendrives, SD Cards, External Storage', 'active'),
(19, 'Printers & Cartridges', 'PRN', 'Printers, Toners, Inks', 'active'),
(20, 'Cables & Adapters', 'CBL', 'HDMI, VGA, LAN, Power, Converter Cables', 'active')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 5. Brands
INSERT INTO `brands` (`id`, `name`, `status`) VALUES
(1, 'Intel', 'active'),
(2, 'AMD', 'active'),
(3, 'Logitech', 'active'),
(4, 'Kingston', 'active'),
(5, 'Crucial', 'active'),
(6, 'Western Digital', 'active'),
(7, 'Seagate', 'active'),
(8, 'ASUS', 'active'),
(9, 'Gigabyte', 'active'),
(10, 'Dell', 'active'),
(11, 'HP', 'active'),
(12, 'Lenovo', 'active'),
(13, 'TP-Link', 'active'),
(14, 'Zebronics', 'active'),
(15, 'Samsung', 'active')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 6. Suppliers
INSERT INTO `suppliers` (`id`, `supplier_code`, `name`, `company_name`, `contact_person`, `phone`, `email`, `address`, `gst_number`, `opening_balance`, `current_balance`, `status`) VALUES
(1, 'SUP-001', 'ABC Computers Wholesale', 'ABC Infotech Pvt Ltd', 'Ramesh Gupta', '9820012345', 'sales@abccomputers.com', 'Lamington Road, Electronic Market, Mumbai', '27AAACA1234F1Z1', 0.00, 0.00, 'active'),
(2, 'SUP-002', 'National Hardware Distributors', 'National Tech Dist Ltd', 'Suresh Patel', '9820054321', 'orders@nationalhardware.com', 'Tech Park Warehouse Complex, Pune', '27AABCN5678G1Z2', 0.00, 0.00, 'active'),
(3, 'SUP-003', 'Prime Peripherals Supply', 'Prime Components LLP', 'Vikram Singh', '9820098765', 'contact@primeperipherals.com', 'Computer Market, Ring Road, Ahmedabad', '24AACCP9988H1Z3', 0.00, 0.00, 'active')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 7. Customers
INSERT INTO `customers` (`id`, `customer_code`, `name`, `phone`, `email`, `address`, `gst_number`, `opening_balance`, `current_balance`) VALUES
(1, 'CUST-001', 'Pooja Electricals & Retail', '9811122233', 'pooja@gmail.com', 'Shop 4, Gandhi Chowk', '27AAAFP1111A1Z5', 0.00, 0.00),
(2, 'CUST-002', 'Mahesh Kumar', '9822233344', 'mahesh.k@gmail.com', 'Flat 302, Green View Apartments', NULL, 0.00, 0.00),
(3, 'CUST-003', 'Apex Design Studio', '9833344455', 'studio@apexdesign.com', '4th Floor, Platinum Plaza', '27AAACA3333C1Z8', 0.00, 0.00)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 8. Offices / Clients
INSERT INTO `offices` (`id`, `office_code`, `name`, `contact_person`, `phone`, `email`, `address`, `contract_details`, `remarks`, `status`) VALUES
(1, 'OFF-001', 'Apex Corporate Services', 'Mr. Vivek Deshmukh', '9844455566', 'it@apexcorp.in', 'Building B, Technopolis SEZ', 'Annual AMC Contract #AMC-2026-09', 'Branch office 45 workstations', 'active'),
(2, 'OFF-002', 'City Care Diagnostic Center', 'Dr. Radhika Sen', '9855566677', 'admin@citycarelab.com', '12 Medical Square', 'Quarterly Hardware Maintenance Contract', 'Includes reception, lab counters, and doctor cabins', 'active'),
(3, 'OFF-003', 'Sunshine Public High School', 'Principal Joshi', '9866677788', 'contact@sunshineschool.edu', 'Vidya Nagar, Campus Road', 'School Computer Lab AMC 60 PCs', 'Lab 1 & Lab 2 systems', 'active')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 9. Settings
INSERT INTO `settings` (`setting_key`, `setting_value`, `description`) VALUES
('company_name', 'ShreeRamSoft Inventory ERP', 'Business Name'),
('company_tagline', 'Computer, Laptop Sales, Accessories & Repair', 'Business Tagline'),
('company_phone', '+91 98765 43210', 'Primary Contact Number'),
('company_email', 'contact@shreeramsoft.com', 'Primary Contact Email'),
('company_address', 'Shop No. 12, Tech Commercial Hub, Main Road, City - 400001', 'Shop Physical Address'),
('company_gst', '27AABCS1429B1Z8', 'GSTIN Number'),
('currency_symbol', '₹', 'Currency Symbol'),
('timezone', 'Asia/Kolkata', 'System Default Timezone'),
('date_format', 'd-m-Y', 'Display Date Format'),
('low_stock_threshold', '5', 'Global Default Low Stock Threshold'),
('invoice_prefix', 'INV-', 'Sales Invoice Prefix'),
('purchase_prefix', 'PUR-', 'Purchase Order Prefix'),
('stockout_prefix', 'SO-', 'Stock Out Prefix'),
('return_prefix', 'RET-', 'Return Record Prefix'),
('adjustment_prefix', 'ADJ-', 'Stock Adjustment Prefix')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);

-- 10. Sample Starter Product: Logitech K120 Keyboard
INSERT INTO `products` (`id`, `product_code`, `name`, `sku`, `barcode`, `category_id`, `brand_id`, `model_number`, `description`, `base_unit_id`, `purchase_price`, `selling_price`, `min_stock_level`, `status`) VALUES
(1, 'PRD-001', 'Logitech K120 USB Keyboard', 'LOG-K120-BLK', '890123456701', 14, 3, 'K120', 'Durable standard USB keyboard for desktop computers', 1, 350.00, 450.00, 5.00, 'active'),
(2, 'PRD-002', 'Logitech B100 USB Optical Mouse', 'LOG-B100-BLK', '890123456702', 15, 3, 'B100', 'Corded optical USB mouse 800 DPI', 1, 180.00, 250.00, 5.00, 'active'),
(3, 'PRD-003', 'Crucial 8GB DDR4 3200MHz RAM', 'CRU-8GB-DDR4', '890123456703', 3, 5, 'CT8G4DFRA32A', '8GB DDR4 Desktop Memory Module', 1, 1400.00, 1850.00, 3.00, 'active'),
(4, 'PRD-004', 'Kingston NV2 512GB M.2 NVMe SSD', 'KNG-NV2-512G', '890123456704', 4, 4, 'SNV2S/500G', 'PCIe 4.0 NVMe M.2 Solid State Drive', 1, 2600.00, 3200.00, 3.00, 'active')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- Unit conversion for Keyboard (1 Box = 10 Pieces)
INSERT INTO `product_unit_conversions` (`product_id`, `unit_id`, `conversion_factor`) VALUES
(1, 2, 10.0000), -- 1 Box of Keyboard = 10 Pieces
(2, 2, 20.0000)  -- 1 Box of Mouse = 20 Pieces
ON DUPLICATE KEY UPDATE `conversion_factor` = VALUES(`conversion_factor`);

-- Initialize stock balances for starter products (Opening Stock 0.00)
INSERT INTO `stock_balances` (`product_id`, `current_stock`, `damaged_stock`, `total_in`, `total_out`) VALUES
(1, 0.00, 0.00, 0.00, 0.00),
(2, 0.00, 0.00, 0.00, 0.00),
(3, 0.00, 0.00, 0.00, 0.00),
(4, 0.00, 0.00, 0.00, 0.00)
ON DUPLICATE KEY UPDATE `product_id` = VALUES(`product_id`);

-- Initial Notification
INSERT INTO `notifications` (`title`, `message`, `type`, `is_read`, `link`) VALUES
('System Initialized', 'Welcome to ShreeRamSoft Inventory ERP. All initial configurations and master tables have been created.', 'success', 0, 'dashboard.php');

SET FOREIGN_KEY_CHECKS = 1;
