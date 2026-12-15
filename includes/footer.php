<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}
/**
 * CreativeOps Studio — Shared Page Footer
 */
$isAuthPage = $isAuthPage ?? false;
?>
<?php if (!$isAuthPage): ?>
            </main>
            <footer class="co-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?>. All rights reserved.</div>
                <div class="text-muted"><?= e(APP_TAGLINE) ?></div>
            </footer>
        </div><!-- /.co-main-scroll -->
    </div><!-- /.co-main-wrapper -->
</div><!-- /.co-shell -->
<?php endif; ?>

<!-- Toast Notification Container -->
<div class="toast-container position-fixed bottom-0 end-0 p-3 co-toast-container" id="coToastContainer" aria-live="polite" aria-atomic="true"></div>

<script src="<?= e(asset_url('vendor/jquery/jquery-3.7.1.min.js')) ?>"></script>
<script src="<?= e(asset_url('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset_url('vendor/select2/js/select2.full.min.js')) ?>"></script>
<script src="<?= e(asset_url('js/app.js')) ?>"></script>
</body>
</html>
