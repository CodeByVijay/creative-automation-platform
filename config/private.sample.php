<?php
/**
 * CreativeOps Studio — Private Configuration Sample
 *
 * Copy this file to:
 *   config/private.php
 * inside the project directory, set permissions to 0600 (or 0640),
 * and never commit config/private.php to Git.
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

return [
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => '',
        'username' => '',
        'password' => '',
    ],
    // Leave empty for automatic generation during initial setup (setup.php),
    // or paste an existing base64-encoded 32-byte key when migrating.
    // Never change this key after encrypted credentials are stored.
    'encryption_key' => '',
    // One-time token required for web-based First-Time Administrator Setup (at least 16 chars).
    'install_token' => '',
    // Absolute path to an existing directory outside every public document root.
    // Store voiceovers/ and media/ here. See the Phase 3.3 rollout instructions.
    'asset_storage_path' => '',
    // (Optional) Additional trusted binary directories shared by web PHP and the CLI worker.
    // For a custom QRencode installation, register the directory containing the executable.
    // 'render_binary_dirs' => ['/path/to/host-managed/bin'],
    // (Optional) Register other domain document roots for the CLI privacy check.
    // 'public_document_roots' => ['/path/to/another/domain/document-root'],
    // Required when the product database account uses a database-level SELECT grant (e.g., cPanel).
    // List only approved catalog tables or views so sensitive tables remain inaccessible.
    'product_allowed_tables' => [],
];
