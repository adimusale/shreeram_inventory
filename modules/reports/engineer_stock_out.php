<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/app.php';
$engId = !empty($_GET['engineer_id']) ? '&engineer_id=' . (int)$_GET['engineer_id'] : '';
redirect(BASE_URL . 'modules/reports/view.php?type=engineer_stock_out' . $engId);
