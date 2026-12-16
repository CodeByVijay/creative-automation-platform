<?php
require_once __DIR__ . '/settings.php';

// Both script and voice requests use this row to serialize budget reservations.
function lock_api_budget(PDO $db): float
{
    $lock = $db->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'monthly_budget_inr' FOR UPDATE");
    $lock->execute();
    return (float) $lock->fetchColumn();
}

function check_api_budget(PDO $db, int $providerId, float $estimate, float $monthlyBudget, $dailyBudget): void
{
    $settings = app_settings($db);
    $now = new DateTimeImmutable('now', new DateTimeZone($settings['timezone']));
    $utc = new DateTimeZone('UTC');
    $query = $db->prepare("SELECT COALESCE(SUM(cost_inr),0) FROM api_usage_logs WHERE created_at >= ? AND status <> 'failed'");
    $query->execute([$now->modify('first day of this month')->setTime(0,0)->setTimezone($utc)->format('Y-m-d H:i:s')]);
    if ((float) $monthlyBudget <= 0 || round((float) $query->fetchColumn() + $estimate, 8) > $monthlyBudget) {
        throw new InvalidArgumentException('The estimated request would exceed the monthly API budget.');
    }
    if ($dailyBudget !== null) {
        $query = $db->prepare("SELECT COALESCE(SUM(cost_inr),0) FROM api_usage_logs WHERE created_at >= ? AND provider_id = ? AND status <> 'failed'");
        $query->execute([$now->setTime(0,0)->setTimezone($utc)->format('Y-m-d H:i:s'), $providerId]);
        if ((float) $dailyBudget <= 0 || round((float) $query->fetchColumn() + $estimate, 8) > (float) $dailyBudget) {
            throw new InvalidArgumentException('The estimated request would exceed this provider’s daily budget.');
        }
    }
}
