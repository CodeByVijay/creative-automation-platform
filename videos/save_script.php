<?php
require_once __DIR__ . '/../includes/script_drafts.php';
$admin = require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
require_csrf();
header('Content-Type: application/json');
$db = main_database();
try {
    $id = setting_integer('draft_id', 'Draft', 1, 4294967295, true);
    $title = setting_text('title', 'Campaign name', 120, false) ?: 'Untitled campaign';
    $raw = post_value('content');
    $content = strlen($raw) <= 100000 ? json_decode($raw, true, 12) : null;
    if (!is_array($content) || !isset($content['script'], $content['scenes'], $content['fields'])
        || !is_string($content['script']) || !is_array($content['scenes']) || !is_array($content['fields'])) {
        throw new InvalidArgumentException('The draft could not be read.');
    }
    if (array_key_exists('campaign_objective', $content['fields'])) {
        if (!is_string($content['fields']['campaign_objective'])) {
            throw new InvalidArgumentException('Enter a valid Campaign Idea / Objective.');
        }
        $content['fields']['campaign_objective'] = campaign_objective($content['fields']['campaign_objective']);
    }
    $approved = checked_setting('approved');
    if ($approved && trim($content['script']) === '') {
        throw new InvalidArgumentException('Write a script before approving it.');
    }
    $content['approved'] = $approved;
    $db->beginTransaction();
    if ($id !== null) {
        $check = $db->prepare('SELECT id FROM script_drafts WHERE id=? AND admin_id=? FOR UPDATE');
        $check->execute([$id,$admin['id']]);
        if (!$check->fetchColumn()) throw new InvalidArgumentException('Draft not found.');
        $db->prepare('UPDATE script_drafts SET title=?, approved=?, updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$title,$approved,$id]);
    } else {
        $id = insert_script_draft($db, (int) $admin['id'], $title, $approved);
    }
    $versionId = insert_script_version($db, $id, $content);
    $db->commit();
    echo json_encode(['id' => $id, 'version_id' => $versionId, 'approved' => (bool) $approved]);
} catch (Throwable $error) {
    if ($db->inTransaction()) $db->rollBack();
    http_response_code($error instanceof InvalidArgumentException ? 422 : 503);
    echo json_encode(['error'=>settings_error($error)]);
}
