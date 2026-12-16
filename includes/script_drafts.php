<?php
require_once __DIR__ . '/settings.php';

const CAMPAIGN_OBJECTIVE_LIMIT = 2000;

function campaign_objective(string $value): string
{
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > CAMPAIGN_OBJECTIVE_LIMIT
        || strpos($value, "\0") !== false) {
        throw new InvalidArgumentException('Campaign Idea / Objective must contain at most ' . CAMPAIGN_OBJECTIVE_LIMIT . ' characters.');
    }
    return $value;
}

function insert_script_draft(PDO $db, int $adminId, string $title, int $approved): int
{
    $db->prepare('INSERT INTO script_drafts (admin_id,title,approved) VALUES (?,?,?)')
        ->execute([$adminId, $title, $approved]);
    return (int) $db->lastInsertId();
}

function insert_script_version(PDO $db, int $draftId, array $content): int
{
    $db->prepare('INSERT INTO script_versions (draft_id,content) VALUES (?,?)')
        ->execute([$draftId, json_encode($content, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)]);
    return (int) $db->lastInsertId();
}

function draft_client_key($value): string
{
    return is_string($value) && preg_match('/\A[a-f0-9]{32}\z/', $value) ? $value : '';
}
