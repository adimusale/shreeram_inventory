<?php
/**
 * ShreeRamSoft Inventory ERP
 * Real-time Product Stock & Unit Details API
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    jsonResponse(['error' => 'Unauthorized'], 401);
}

$productId = (int)($_GET['product_id'] ?? 0);
if ($productId <= 0) {
    jsonResponse(['error' => 'Invalid product ID'], 400);
}

$db = getDB();

$stmt = $db->prepare("
    SELECT 
        p.id, 
        p.name, 
        p.sku, 
        p.barcode, 
        p.purchase_price, 
        p.selling_price, 
        p.base_unit_id,
        u.name as base_unit_name, 
        u.short_name as base_unit_short,
        COALESCE(sb.current_stock, 0.00) as current_stock,
        p.min_stock_level
    FROM products p
    JOIN units u ON u.id = p.base_unit_id
    LEFT JOIN stock_balances sb ON sb.product_id = p.id
    WHERE p.id = ?
");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    jsonResponse(['error' => 'Product not found'], 404);
}

// Fetch conversions for this product
$stmtConv = $db->prepare("
    SELECT puc.unit_id, puc.conversion_factor, u.name as unit_name, u.short_name as unit_short
    FROM product_unit_conversions puc
    JOIN units u ON u.id = puc.unit_id
    WHERE puc.product_id = ?
");
$stmtConv->execute([$productId]);
$conversions = $stmtConv->fetchAll();

jsonResponse([
    'success' => true,
    'product' => [
        'id'               => (int)$product['id'],
        'name'             => $product['name'],
        'sku'              => $product['sku'],
        'selling_price'    => (float)$product['selling_price'],
        'purchase_price'   => (float)$product['purchase_price'],
        'current_stock'    => (float)$product['current_stock'],
        'base_unit_id'     => (int)$product['base_unit_id'],
        'base_unit_name'   => $product['base_unit_name'],
        'base_unit_short'  => $product['base_unit_short'],
        'conversions'      => $conversions
    ]
]);
