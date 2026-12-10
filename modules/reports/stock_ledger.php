<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/app.php';
$prodId = !empty($_GET['product_id']) ? '&product_id=' . (int)$_GET['product_id'] : '';
redirect(BASE_URL . 'modules/reports/view.php?type=stock_ledger' . $prodId);
