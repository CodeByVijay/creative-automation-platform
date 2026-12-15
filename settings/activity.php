<?php
require_once __DIR__ . '/../includes/settings.php';
require_admin();
$db = main_database();
$query = $db->prepare('SELECT a.created_at, a.event_name, a.record_type, a.record_id, a.changed_fields, u.name
    FROM activity_logs a LEFT JOIN admin_users u ON u.id = a.admin_id ORDER BY a.id DESC LIMIT 100');
$query->execute();
$history = $query->fetchAll(PDO::FETCH_ASSOC);
$pageTitle = 'Configuration History';
$pageSubtitle = 'The latest 100 recorded changes';
$activePage = 'set_general';
include __DIR__ . '/../includes/header.php';
?>
<div class="co-card">
    <div class="co-card-header"><h2 class="h6 fw-bold mb-0">Recent Changes</h2></div>
    <div class="co-card-body">
        <div class="table-responsive">
            <table class="table small align-middle mb-0">
                <thead><tr><th scope="col">Time (UTC)</th><th scope="col">Administrator</th><th scope="col">Change</th><th scope="col">Fields</th></tr></thead>
                <tbody>
                    <?php foreach ($history as $event): ?>
                        <tr>
                            <td><?= e($event['created_at']) ?></td><td><?= e($event['name'] ?? 'Former administrator') ?></td>
                            <td><?= e(ucfirst($event['event_name']) . ' ' . str_replace('_', ' ', $event['record_type'])) ?><?= $event['record_id'] === null ? '' : ' #' . (int) $event['record_id'] ?></td>
                            <td><?= e(str_replace('_', ' ', implode(', ', json_decode($event['changed_fields'], true)))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
