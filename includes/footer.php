<?php
/**
 * ShreeRamSoft Inventory ERP
 * Footer Partial
 */

declare(strict_types=1);
?>
    </main>

    <!-- Footer -->
    <footer class="bg-white border-top py-3 px-4 text-center text-muted small mt-auto">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
            <div>
                &copy; <?= date('Y') ?> <strong><?= e(APP_NAME) ?></strong> — Version <?= APP_VERSION ?>
            </div>
            <div>
                Computer &amp; Laptop Shop Inventory &amp; Service Management System
            </div>
        </div>
    </footer>
</div> <!-- /#erp-main-content -->
</div> <!-- /#app-wrapper -->

<!-- Bootstrap 5 Bundle JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- ERP Core Application JS -->
<script src="<?= BASE_URL ?>assets/js/erp.js"></script>

</body>
</html>
