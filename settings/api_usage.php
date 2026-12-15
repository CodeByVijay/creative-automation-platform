<?php
require_once __DIR__ . '/../includes/settings.php';
require_admin();
$db = main_database();
$settings = app_settings($db);
$pageTitle = 'API Usage & Costs';
$pageSubtitle = 'Track estimated vs. actual API expenditure and enforce budget limits';
$activePage = 'set_usage';
include __DIR__ . '/../includes/header.php';
?>

<div class="alert alert-light border small mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2">
    <div><i class="bi bi-info-circle text-primary me-1"></i>Monthly API Budget <strong>&#8377;<?= e(number_format((float) $settings['monthly_budget_inr'], 2)) ?></strong></div>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(app_url('settings/general.php')) ?>">Edit Budget</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="co-card co-kpi-card">
            <div>
                <div class="co-kpi-label">Actual Spend (Month)</div>
                <div class="co-kpi-value">&#8377;0.00</div>
                <div class="co-kpi-meta">Recorded provider usage</div>
            </div>
            <div class="co-kpi-icon co-icon-indigo"><i class="bi bi-currency-rupee"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="co-card co-kpi-card">
            <div>
                <div class="co-kpi-label">Estimated (Pending)</div>
                <div class="co-kpi-value">&#8377;0.00</div>
                <div class="co-kpi-meta">Pre-flight estimate</div>
            </div>
            <div class="co-kpi-icon co-icon-sky"><i class="bi bi-calculator"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="co-card co-kpi-card">
            <div>
                <div class="co-kpi-label">Successful Requests</div>
                <div class="co-kpi-value">0</div>
                <div class="co-kpi-meta">Today: 0</div>
            </div>
            <div class="co-kpi-icon co-icon-success"><i class="bi bi-check2-circle"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="co-card co-kpi-card">
            <div>
                <div class="co-kpi-label">Failed Requests</div>
                <div class="co-kpi-value">0</div>
                <div class="co-kpi-meta">Budget blocks &amp; errors</div>
            </div>
            <div class="co-kpi-icon co-icon-danger"><i class="bi bi-exclamation-triangle"></i></div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-6">
        <div class="co-card h-100">
            <div class="co-card-header">
                <h2 class="h6 fw-bold mb-0">Provider-wise &amp; Model-wise Usage</h2>
            </div>
            <div class="co-card-body">
                <?php render_empty_state(
                    'bi-bar-chart',
                    'No API usage recorded',
                    'Once API requests are executed, per-provider and per-model breakdowns will appear here.'
                ); ?>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-6">
        <div class="co-card h-100">
            <div class="co-card-header">
                <h2 class="h6 fw-bold mb-0">Usage History Log</h2>
            </div>
            <div class="co-card-body">
                <?php render_empty_state(
                    'bi-receipt',
                    'No request logs yet',
                    'Project-wise expenditure, request timestamps, and actual vs. estimated costs will be listed here.'
                ); ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
