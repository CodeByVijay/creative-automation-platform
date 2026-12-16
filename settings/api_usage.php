<?php
require_once __DIR__ . '/../includes/settings.php';
require_admin();
$db = main_database();
$settings = app_settings($db);
$now = new DateTimeImmutable('now', new DateTimeZone($settings['timezone']));
$month = $now->modify('first day of this month')->setTime(0, 0)->setTimezone(new DateTimeZone('UTC'));
$totals = $db->prepare("SELECT COALESCE(SUM(CASE WHEN status <> 'failed' THEN cost_inr ELSE 0 END),0) AS total,
    COALESCE(SUM(CASE WHEN status='measured' THEN cost_inr ELSE 0 END),0) AS measured
    FROM api_usage_logs WHERE created_at >= ?");
$totals->execute([$month->format('Y-m-d H:i:s')]);
$costs = $totals->fetch(PDO::FETCH_ASSOC);
$query = $db->prepare('SELECT u.*, p.name AS provider, COALESCE(v.model_code,m.name) AS model, v.kind, v.character_count, v.diagnostic FROM api_usage_logs u
    JOIN api_providers p ON p.id=u.provider_id LEFT JOIN ai_models m ON m.id=u.model_id
    LEFT JOIN voiceover_generations v ON v.usage_id=u.id ORDER BY u.id DESC LIMIT 100');
$query->execute();
$requests = $query->fetchAll(PDO::FETCH_ASSOC);
$query = $db->prepare('SELECT u.action,u.status,u.bytes,u.diagnostic,u.created_at,p.name AS provider
    FROM media_usage_logs u LEFT JOIN api_providers p ON p.id=u.provider_id ORDER BY u.id DESC LIMIT 100');
$query->execute();
$mediaRequests = $query->fetchAll(PDO::FETCH_ASSOC);
$query = $db->prepare('SELECT action,status,COUNT(*) AS total,SUM(bytes) AS bytes FROM media_usage_logs
    WHERE created_at>=? GROUP BY action,status ORDER BY action,status');
$query->execute([$month->format('Y-m-d H:i:s')]);
$mediaTotals = $query->fetchAll(PDO::FETCH_ASSOC);
$mediaLabels = ['search' => 'Stock search', 'cache_hit' => 'Search cache hit', 'download' => 'Media download', 'reuse' => 'Media reuse'];
$pageTitle = 'API Usage & Costs';
$activePage = 'set_usage';
include __DIR__ . '/../includes/header.php';
?>
<div class="alert alert-light border d-flex flex-wrap gap-3">
    <span>Monthly budget <strong>₹<?= e(number_format((float) $settings['monthly_budget_inr'], 2)) ?></strong></span>
    <span>Provider-reported usage at configured rates <strong>₹<?= e(number_format((float) $costs['measured'], 4)) ?></strong></span>
    <span>Counted against budget <strong>₹<?= e(number_format((float) $costs['total'], 4)) ?></strong></span>
    <a href="<?= e(app_url('settings/general.php')) ?>">Edit Budget</a>
</div>
<div class="co-card">
    <div class="co-card-header"><h2 class="h6 mb-0">Recent Generation Requests</h2></div>
    <div class="co-card-body">
        <?php if (!$requests): ?><p class="mb-0 text-muted">No generation requests recorded.</p><?php endif; ?>
        <?php foreach ($requests as $request): ?>
            <div class="border-bottom py-2">
                <strong class="text-break"><?= e($request['provider'] . ' · ' . $request['model']) ?></strong>
                <div class="small"><?= e($request['created_at']) ?> UTC · <?= e(match ($request['status']) {
                        'estimated' => 'Calculated estimate', 'uncertain' => 'Billing uncertain', 'measured' => 'Provider usage at configured rates',
                        default => ucfirst($request['status']),
                    }) ?>
                    · ₹<?= e(number_format((float) $request['cost_inr'], 6)) ?>
                    <?php if ($request['kind']): ?>
                        · <?= $request['kind'] === 'preview' ? 'Voice preview' : 'Voiceover' ?>
                        · <?= (int) $request['character_count'] ?> characters
                        <?php if ($request['diagnostic']): ?>· <?= e($request['diagnostic']) ?><?php endif; ?>
                    <?php endif; ?>
                    <?php if ($request['prompt_tokens'] !== null): ?>
                        · <?= (int) $request['prompt_tokens'] ?> input / <?= (int) $request['output_tokens'] ?> output tokens
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<div class="co-card mt-3">
    <div class="co-card-header flex-wrap gap-2">
        <h2 class="h6 mb-0">Stock and Media Activity</h2>
        <span class="small text-muted">Requests and transferred bytes</span>
    </div>
    <div class="co-card-body">
        <?php if (!$mediaRequests): ?><p class="mb-0 text-muted">No media activity recorded.</p><?php endif; ?>
        <?php if ($mediaTotals): ?>
            <ul class="list-unstyled d-flex flex-wrap gap-2 small">
                <?php foreach ($mediaTotals as $entry): ?>
                    <li class="border rounded px-2 py-1"><?= e($mediaLabels[$entry['action']] . ' · ' . ucfirst($entry['status'])) ?>
                        <?= (int) $entry['total'] ?><?= $entry['bytes'] ? ' · ' . number_format($entry['bytes'] / 1048576, 2) . ' MiB' : '' ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php foreach ($mediaRequests as $entry): ?>
            <div class="border-bottom py-2 small text-break">
                <strong><?= e($mediaLabels[$entry['action']]) ?></strong>
                · <?= e($entry['provider'] ?? 'Studio media') ?> · <?= e(ucfirst($entry['status'])) ?>
                · <?= e($entry['created_at']) ?> UTC
                <?php if ($entry['bytes']): ?> · <?= number_format($entry['bytes'] / 1024, 0) ?> KiB<?php endif; ?>
                <?php if ($entry['diagnostic']): ?> · <?= e($entry['diagnostic']) ?><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
