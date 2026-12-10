<?php
/**
 * ShreeRamSoft Inventory ERP
 * Safe Archive & Delete Product Guard
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();
require_role([ROLE_ADMIN]);

$productId = (int)($_GET['id'] ?? 0);
if ($productId <= 0) {
    setFlashMessage('danger', 'Invalid product ID.');
    redirect(BASE_URL . 'modules/products/index.php');
}

$db = getDB();

$stmt = $db->prepare("SELECT id, name, sku FROM products WHERE id = ?");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    setFlashMessage('danger', 'Product not found.');
    redirect(BASE_URL . 'modules/products/index.php');
}

// Check if transactions exist in stock_transactions ledger
$stmtTx = $db->prepare("SELECT COUNT(*) FROM stock_transactions WHERE product_id = ?");
$stmtTx->execute([$productId]);
$txCount = (int)$stmtTx->fetchColumn();

if ($txCount > 0) {
    // Has transaction history! Cannot permanently delete. Archive instead.
    $stmtArchive = $db->prepare("UPDATE products SET status = 'archived' WHERE id = ?");
    $stmtArchive->execute([$productId]);
    logAudit('ARCHIVE_PRODUCT', 'products', $productId, "Archived product '{$product['name']}' ({$txCount} historical transactions preserved).");
    setFlashMessage('warning', "Product '{$product['name']}' has {$txCount} historical transactions and cannot be deleted. It has been safely archived instead.");
} else {
    // No transaction history ever recorded. Safe to delete.
    $db->beginTransaction();
    try {
        $db->prepare("DELETE FROM product_unit_conversions WHERE product_id = ?")->execute([$productId]);
        $db->prepare("DELETE FROM stock_balances WHERE product_id = ?")->execute([$productId]);
        $db->prepare("DELETE FROM products WHERE id = ?")->execute([$productId]);
        $db->commit();
        logAudit('DELETE_PRODUCT', 'products', $productId, "Permanently deleted unused product '{$product['name']}'.");
        setFlashMessage('success', "Product '{$product['name']}' was removed successfully.");
    } catch (Exception $e) {
        $db->rollBack();
        setFlashMessage('danger', "Could not remove product: " . $e->getMessage());
    }
}

redirect(BASE_URL . 'modules/products/index.php');
