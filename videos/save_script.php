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
    $content = strlen($raw) <= 512000 ? json_decode($raw, true, 12) : null;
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
    $workingOnly = post_value('working_only') === '1';
    $revision = setting_integer('working_revision', 'Draft revision', 0, 4294967294, true) ?? 0;
    $key = draft_client_key(post_value('client_key'));
    $requestId = draft_client_key(post_value('write_id'));
    if ($workingOnly && (!$requestId || (!$id && !$key))) {
        throw new InvalidArgumentException('Reload the wizard before saving this draft.');
    }
    $approved = !$workingOnly && checked_setting('approved');
    if ($approved && trim($content['script']) === '') {
        throw new InvalidArgumentException('Write a script before approving it.');
    }
    unset($content['approved'], $content['_write']);
    $db->beginTransaction();
    if ($id === null && $key) {
        $db->prepare('INSERT INTO script_drafts (admin_id,title,client_key) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)')
            ->execute([$admin['id'], $title, $key]);
        $id = (int) $db->lastInsertId();
    } elseif ($id === null) {
        $id = insert_script_draft($db, (int) $admin['id'], $title, 0);
    }
    $check = $db->prepare('SELECT working_revision,working_content FROM script_drafts WHERE id=? AND admin_id=? FOR UPDATE');
    $check->execute([$id, $admin['id']]);
    $draft = $check->fetch(PDO::FETCH_ASSOC);
    if (!$draft) {
        throw new InvalidArgumentException('Draft not found.');
    }
    $working = json_decode($draft['working_content'] ?? 'null', true);
    $latest = $db->prepare('SELECT id FROM script_versions WHERE draft_id=? ORDER BY id DESC LIMIT 1');
    $latest->execute([$id]);
    $versionId = (int) $latest->fetchColumn();
    $currentRevision = (int) $draft['working_revision'];
    if (!$requestId || ($working['_write'] ?? '') !== $requestId) {
        if ($revision !== $currentRevision) {
            $db->rollBack();
            http_response_code(409);
            echo json_encode(['error' => 'A newer draft was saved in another tab. Save your changes as a new campaign to keep both.']);
            exit;
        }
        if (!$workingOnly) {
            $versionId = insert_script_version($db, $id, $content + ['approved' => $approved]);
            $db->prepare('UPDATE script_drafts SET approved=? WHERE id=?')->execute([(int) $approved, $id]);
        }
        $currentRevision++;
        $content['_write'] = $requestId;
        $db->prepare('UPDATE script_drafts SET title=?, working_revision=?, working_content=?, updated_at=CURRENT_TIMESTAMP WHERE id=?')
            ->execute([$title, $currentRevision, json_encode($content, JSON_THROW_ON_ERROR), $id]);
    }
    $db->commit();
    echo json_encode(['id' => $id, 'version_id' => $versionId, 'working_revision' => $currentRevision, 'approved' => $approved]);
} catch (Throwable $error) {
    if ($db->inTransaction()) $db->rollBack();
    http_response_code($error instanceof InvalidArgumentException ? 422 : 503);
    echo json_encode(['error'=>settings_error($error)]);
}
