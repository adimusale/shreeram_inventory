<?php
/**
 * ShreeRamSoft Inventory ERP
 * Automatic Inventory Engine & Auditable Stock Ledger
 * 
 * Guarantees:
 * 1. Strict Stock Accuracy (Single source of truth)
 * 2. Complete Row-Level Locking (SELECT ... FOR UPDATE)
 * 3. Prevention of Negative Stock
 * 4. Multi-Unit Conversion to Base Units
 * 5. Full Attribution (Engineer & User recorded separately)
 * 6. Audit Trail & Reconcilability
 */

declare(strict_types=1);

class StockEngine {
    private PDO $db;

    public function __construct(?PDO $db = null) {
        $this->db = $db ?? getDB();
    }

    /**
     * Resolve base unit quantity and conversion factor for a product & unit
     * 
     * @return array{base_qty: float, factor: float, base_unit_id: int}
     */
    public function resolveBaseQuantity(int $productId, int $unitId, float $unitQty): array {
        // Fetch product base unit
        $stmt = $this->db->prepare("SELECT base_unit_id FROM products WHERE id = ?");
        $stmt->execute([$productId]);
        $baseUnitId = (int)$stmt->fetchColumn();

        if (!$baseUnitId) {
            throw new InvalidArgumentException("Product ID {$productId} does not exist.");
        }

        if ($unitId === $baseUnitId) {
            return [
                'base_qty'     => $unitQty,
                'factor'       => 1.0,
                'base_unit_id' => $baseUnitId
            ];
        }

        // Check conversion factor
        $stmtConv = $this->db->prepare("
            SELECT conversion_factor 
            FROM product_unit_conversions 
            WHERE product_id = ? AND unit_id = ?
        ");
        $stmtConv->execute([$productId, $unitId]);
        $factor = $stmtConv->fetchColumn();

        if ($factor === false || (float)$factor <= 0) {
            throw new InvalidArgumentException(
                "No unit conversion defined for Unit ID {$unitId} on Product ID {$productId}. Please configure unit conversion first."
            );
        }

        $convFactor = (float)$factor;
        $baseQty = round($unitQty * $convFactor, 4);

        return [
            'base_qty'     => $baseQty,
            'factor'       => $convFactor,
            'base_unit_id' => $baseUnitId
        ];
    }

    /**
     * Get or initialize stock balance with exclusive row-level lock
     * MUST be called inside an active transaction.
     * 
     * @return array{current_stock: float, damaged_stock: float, total_in: float, total_out: float}
     */
    public function lockStockBalance(int $productId): array {
        $stmt = $this->db->prepare("
            SELECT current_stock, damaged_stock, total_in, total_out 
            FROM stock_balances 
            WHERE product_id = ? 
            FOR UPDATE
        ");
        $stmt->execute([$productId]);
        $row = $stmt->fetch();

        if (!$row) {
            // Insert initial record if not exists
            $stmtInsert = $this->db->prepare("
                INSERT INTO stock_balances (product_id, current_stock, damaged_stock, total_in, total_out) 
                VALUES (?, 0.00, 0.00, 0.00, 0.00)
            ");
            $stmtInsert->execute([$productId]);

            // Now lock it
            $stmt->execute([$productId]);
            $row = $stmt->fetch();
        }

        return [
            'current_stock' => (float)$row['current_stock'],
            'damaged_stock' => (float)$row['damaged_stock'],
            'total_in'      => (float)$row['total_in'],
            'total_out'     => (float)$row['total_out']
        ];
    }

    /**
     * Record Stock In (e.g. Purchase, Opening Stock, Reusable Returns, Positive Adjustments)
     * 
     * @param array $params [
     *   'product_id'       => int,
     *   'unit_id'          => int,
     *   'quantity'         => float,
     *   'movement_type'    => string,
     *   'reference_type'   => string,
     *   'reference_id'     => ?int,
     *   'reference_no'     => ?string,
     *   'unit_price'       => float,
     *   'total_amount'     => float,
     *   'engineer_id'      => ?int,
     *   'user_id'          => int,
     *   'remarks'          => ?string,
     *   'transaction_date' => ?string (Y-m-d H:i:s)
     * ]
     * @return array{ledger_id: int, previous_stock: float, new_stock: float, base_qty: float}
     */
    public function recordStockIn(array $params): array {
        $ownTx = !$this->db->inTransaction();
        if ($ownTx) {
            $this->db->beginTransaction();
        }

        try {
            $productId = (int)$params['product_id'];
            $unitId = (int)$params['unit_id'];
            $unitQty = (float)$params['quantity'];

            if ($unitQty <= 0) {
                throw new InvalidArgumentException("Stock In quantity must be greater than zero.");
            }

            // Resolve base quantity
            $res = $this->resolveBaseQuantity($productId, $unitId, $unitQty);
            $baseQty = $res['base_qty'];

            // Lock balance
            $balance = $this->lockStockBalance($productId);
            $prevStock = $balance['current_stock'];
            $newStock = round($prevStock + $baseQty, 2);
            $newTotalIn = round($balance['total_in'] + $baseQty, 2);

            $txDate = $params['transaction_date'] ?? date('Y-m-d H:i:s');
            $unitPrice = (float)($params['unit_price'] ?? 0.00);
            $totalAmount = (float)($params['total_amount'] ?? ($unitPrice * $unitQty));

            // Insert into stock_transactions ledger
            $stmtLedger = $this->db->prepare("
                INSERT INTO stock_transactions (
                    product_id, transaction_date, movement_type, reference_type, 
                    reference_id, reference_no, previous_stock, qty_in, qty_out, 
                    new_stock, unit_id, unit_qty, base_qty, unit_price, 
                    total_amount, engineer_id, user_id, remarks
                ) VALUES (
                    ?, ?, ?, ?, 
                    ?, ?, ?, ?, 0.00, 
                    ?, ?, ?, ?, ?, 
                    ?, ?, ?, ?
                )
            ");
            $stmtLedger->execute([
                $productId,
                $txDate,
                $params['movement_type'],
                $params['reference_type'],
                $params['reference_id'] ?? null,
                $params['reference_no'] ?? null,
                $prevStock,
                $baseQty,
                $newStock,
                $unitId,
                $unitQty,
                $baseQty,
                $unitPrice,
                $totalAmount,
                $params['engineer_id'] ?? null,
                $params['user_id'],
                $params['remarks'] ?? null
            ]);
            $ledgerId = (int)$this->db->lastInsertId();

            // Update balance
            $stmtUpdate = $this->db->prepare("
                UPDATE stock_balances 
                SET current_stock = ?, total_in = ?, last_updated = NOW() 
                WHERE product_id = ?
            ");
            $stmtUpdate->execute([$newStock, $newTotalIn, $productId]);

            if ($ownTx) {
                $this->db->commit();
            }

            return [
                'ledger_id'      => $ledgerId,
                'previous_stock' => $prevStock,
                'new_stock'      => $newStock,
                'base_qty'       => $baseQty
            ];
        } catch (Throwable $e) {
            if ($ownTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Record Stock Out (Sales, Office Issues, Repair, Damaged, Lost, Adjustments, etc.)
     * Prevents negative stock.
     * 
     * @param array $params [
     *   'product_id'       => int,
     *   'unit_id'          => int,
     *   'quantity'         => float,
     *   'movement_type'    => string,
     *   'reference_type'   => string,
     *   'reference_id'     => ?int,
     *   'reference_no'     => ?string,
     *   'unit_price'       => float,
     *   'total_amount'     => float,
     *   'engineer_id'      => ?int,
     *   'user_id'          => int,
     *   'remarks'          => ?string,
     *   'transaction_date' => ?string (Y-m-d H:i:s)
     * ]
     * @return array{ledger_id: int, previous_stock: float, new_stock: float, base_qty: float}
     */
    public function recordStockOut(array $params): array {
        $ownTx = !$this->db->inTransaction();
        if ($ownTx) {
            $this->db->beginTransaction();
        }

        try {
            $productId = (int)$params['product_id'];
            $unitId = (int)$params['unit_id'];
            $unitQty = (float)$params['quantity'];

            if ($unitQty <= 0) {
                throw new InvalidArgumentException("Stock Out quantity must be greater than zero.");
            }

            // Resolve base quantity
            $res = $this->resolveBaseQuantity($productId, $unitId, $unitQty);
            $baseQty = $res['base_qty'];

            // Lock balance
            $balance = $this->lockStockBalance($productId);
            $prevStock = $balance['current_stock'];

            // Check for negative stock
            if ($baseQty > $prevStock) {
                // Fetch product name for friendly message
                $stmtName = $this->db->prepare("SELECT name, sku FROM products WHERE id = ?");
                $stmtName->execute([$productId]);
                $prod = $stmtName->fetch();
                $prodName = $prod ? "{$prod['name']} ({$prod['sku']})" : "Product #{$productId}";

                throw new UnderflowException(
                    "Insufficient stock for '{$prodName}'. Available: {$prevStock}, Requested: {$baseQty}. Negative stock is strictly prohibited."
                );
            }

            $newStock = round($prevStock - $baseQty, 2);
            $newTotalOut = round($balance['total_out'] + $baseQty, 2);
            $damagedStock = $balance['damaged_stock'];

            // If movement is DAMAGED, track in damaged_stock bucket
            if ($params['movement_type'] === MOVE_DAMAGED) {
                $damagedStock = round($damagedStock + $baseQty, 2);
            }

            $txDate = $params['transaction_date'] ?? date('Y-m-d H:i:s');
            $unitPrice = (float)($params['unit_price'] ?? 0.00);
            $totalAmount = (float)($params['total_amount'] ?? ($unitPrice * $unitQty));

            // Insert into stock_transactions ledger
            $stmtLedger = $this->db->prepare("
                INSERT INTO stock_transactions (
                    product_id, transaction_date, movement_type, reference_type, 
                    reference_id, reference_no, previous_stock, qty_in, qty_out, 
                    new_stock, unit_id, unit_qty, base_qty, unit_price, 
                    total_amount, engineer_id, user_id, remarks
                ) VALUES (
                    ?, ?, ?, ?, 
                    ?, ?, ?, 0.00, ?, 
                    ?, ?, ?, ?, ?, 
                    ?, ?, ?, ?
                )
            ");
            $stmtLedger->execute([
                $productId,
                $txDate,
                $params['movement_type'],
                $params['reference_type'],
                $params['reference_id'] ?? null,
                $params['reference_no'] ?? null,
                $prevStock,
                $baseQty,
                $newStock,
                $unitId,
                $unitQty,
                $baseQty,
                $unitPrice,
                $totalAmount,
                $params['engineer_id'] ?? null,
                $params['user_id'],
                $params['remarks'] ?? null
            ]);
            $ledgerId = (int)$this->db->lastInsertId();

            // Update balance
            $stmtUpdate = $this->db->prepare("
                UPDATE stock_balances 
                SET current_stock = ?, total_out = ?, damaged_stock = ?, last_updated = NOW() 
                WHERE product_id = ?
            ");
            $stmtUpdate->execute([$newStock, $newTotalOut, $damagedStock, $productId]);

            // Low stock alert check
            $stmtMin = $this->db->prepare("SELECT name, min_stock_level FROM products WHERE id = ?");
            $stmtMin->execute([$productId]);
            $prodRow = $stmtMin->fetch();
            if ($prodRow && $newStock <= (float)$prodRow['min_stock_level']) {
                $statusMsg = ($newStock == 0) ? "is now OUT OF STOCK!" : "is running LOW ({$newStock} remaining, min: {$prodRow['min_stock_level']})";
                createNotification(
                    "Low Stock Alert: " . $prodRow['name'],
                    "Product '{$prodRow['name']}' {$statusMsg}",
                    $newStock == 0 ? 'danger' : 'warning',
                    'modules/products/view.php?id=' . $productId
                );
            }

            if ($ownTx) {
                $this->db->commit();
            }

            return [
                'ledger_id'      => $ledgerId,
                'previous_stock' => $prevStock,
                'new_stock'      => $newStock,
                'base_qty'       => $baseQty
            ];
        } catch (Throwable $e) {
            if ($ownTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Get real-time stock balance for a product
     */
    public function getStock(int $productId): array {
        $stmt = $this->db->prepare("
            SELECT sb.*, p.name as product_name, p.sku, p.min_stock_level, u.name as base_unit_name, u.short_name as base_unit_short
            FROM stock_balances sb
            JOIN products p ON p.id = sb.product_id
            JOIN units u ON u.id = p.base_unit_id
            WHERE sb.product_id = ?
        ");
        $stmt->execute([$productId]);
        $row = $stmt->fetch();

        if (!$row) {
            return [
                'current_stock'   => 0.00,
                'damaged_stock'   => 0.00,
                'total_in'        => 0.00,
                'total_out'       => 0.00,
                'min_stock_level' => 5.00
            ];
        }

        return $row;
    }

    /**
     * Reconcile Stock Balances against the Auditable Ledger
     * Recalculates exact balance from the ledger and identifies any drift.
     * 
     * @param bool $fixDrift If true, updates stock_balances to match ledger exactly
     * @return array List of reconciliation results per product
     */
    public function reconcileStock(?int $productId = null, bool $fixDrift = false): array {
        $sql = "
            SELECT 
                p.id as product_id,
                p.name as product_name,
                p.sku,
                COALESCE(sb.current_stock, 0.00) as recorded_balance,
                COALESCE(SUM(st.qty_in), 0.00) as calculated_total_in,
                COALESCE(SUM(st.qty_out), 0.00) as calculated_total_out,
                (COALESCE(SUM(st.qty_in), 0.00) - COALESCE(SUM(st.qty_out), 0.00)) as ledger_balance
            FROM products p
            LEFT JOIN stock_balances sb ON sb.product_id = p.id
            LEFT JOIN stock_transactions st ON st.product_id = p.id
        ";

        $params = [];
        if ($productId !== null) {
            $sql .= " WHERE p.id = ?";
            $params[] = $productId;
        }

        $sql .= " GROUP BY p.id, p.name, p.sku, sb.current_stock ORDER BY p.name ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll();

        $report = [];
        foreach ($results as $row) {
            $recorded = (float)$row['recorded_balance'];
            $ledger = (float)$row['ledger_balance'];
            $diff = round($recorded - $ledger, 2);
            $hasDiscrepancy = (abs($diff) > 0.001);

            $fixed = false;
            if ($hasDiscrepancy && $fixDrift) {
                // Correct stock_balances
                $stmtFix = $this->db->prepare("
                    INSERT INTO stock_balances (product_id, current_stock, total_in, total_out)
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                        current_stock = VALUES(current_stock),
                        total_in = VALUES(total_in),
                        total_out = VALUES(total_out)
                ");
                $stmtFix->execute([
                    $row['product_id'],
                    $ledger,
                    $row['calculated_total_in'],
                    $row['calculated_total_out']
                ]);
                $fixed = true;
            }

            $report[] = [
                'product_id'       => (int)$row['product_id'],
                'product_name'     => $row['product_name'],
                'sku'              => $row['sku'],
                'recorded_balance' => $recorded,
                'ledger_balance'   => $ledger,
                'difference'       => $diff,
                'is_reconciled'    => !$hasDiscrepancy,
                'drift_fixed'      => $fixed
            ];
        }

        return $report;
    }
}
