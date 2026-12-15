# Database Architecture

## Install the main database

1. Have the database administrator create an empty MySQL database using `utf8mb4`. Import [database/schema.sql](../database/schema.sql) into that empty database using a schema-installation account. For example, run `mysql -u INSTALLER -p STUDIO_DATABASE < database/schema.sql` and enter the password at the prompt.
2. Grant the web account `SELECT`, `INSERT` and `UPDATE` on Studio tables, with `DELETE` on `login_attempts` for expiry cleanup. Keep schema and administrative grants on the separate installer account. Use the installed PHP driver's supported authentication plugin.
3. Put the private PHP file outside the application and all web document roots. Use a directory and file ownership policy that limits reads to the web PHP account and authorized operators. Use `0700` and `0600` where the web process and operator share the hosting account. Point both the Apache or PHP-FPM environment and the provisioning shell at the file with `CREATIVEOPS_CONFIG_FILE`.

The private file returns this shape.

```php
<?php
return [
    'database' => [
        'socket' => '/absolute/path/to/mysql.sock',
        'name' => 'STUDIO_DATABASE',
        'username' => 'STUDIO_APP_USER',
        'password' => 'STUDIO_APP_PASSWORD',
    ],
    'encryption_key' => 'BASE64_ENCODED_RANDOM_32_BYTE_KEY',
    // Optional for remote product sources using verified MySQL TLS.
    // 'product_tls_ca' => '/absolute/path/to/trusted-ca-bundle.pem',
];
```

Generate the key in a trusted shell with `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'`. Keep the key out of repositories, shell arguments and shared logs. Save it in the protected file and back it up with appropriate access controls. Use `host` and `port` in place of `socket` for TCP. For remote main database hosts, provide a trusted CA bundle with `database.tls_ca`. Local TCP can use the IPv4 loopback address.

Run `php database/create_admin.php ADMIN_EMAIL "Administrator Name"` from the application directory with the private file path exported. Use a unique password of at least 14 characters and at most 72 bytes. The CLI uses bcrypt via `password_hash()`, with no seeded account. Sign-in uses the administrator email. Existing administrators can change their password or update their name and email from **My Profile**.

## Main database tables

| Tables | Purpose |
| --- | --- |
| `admin_users`, `login_attempts` | Accounts, session revocation version and rate-limit buckets |
| `app_settings` | Workspace defaults, media sources, limits and preferences |
| `api_providers`, `ai_models`, `voice_configurations` | Provider options, encrypted credentials, model and voice IDs, supported parameters and INR rates |
| `prompt_templates`, `brand_settings` | Reusable campaign instructions and video branding |
| `product_source_config` | Catalog connection settings and product field mapping |
| `activity_logs` | Administrator, action, affected record, UTC time and changed field names |

Configuration changes and their audit records commit together. Provider keys, extra headers and product database passwords use authenticated Sodium encryption with a random nonce and purpose-specific keys. Replace credentials from the admin panel. Key rotation requires decrypting with the old key and re-encrypting with the new key before switching, or re-entering all affected credentials after switching. Preserve the original key with encrypted database backups.

Defaults include 35 seconds, a typical range of 30–40 seconds, 2 videos per day, INR 100 per month, 9:16 at 1080 × 1920, Asia/Kolkata, 1 simultaneous render and a nighttime window. General Settings can change these values. The video wizard uses saved defaults. Media and rendering workers will consume the saved preferences when implemented.

## Product database

Give the product account `SELECT` only on one approved product table or view for the configured portal. Keep customer, order and payment data outside the account's grants and outside any approved view. A view exposing only the required product columns is preferable. Use separate credentials from the Studio account. Remote product hosts require the configured trusted TLS CA bundle and server certificate verification.

At **Product Source**, enter the host, port, database, account, password, exact catalog table or view, and field mapping. ID and name are required. Use exact column names containing letters, numbers, underscores, dollar signs or hyphens, starting with a letter, number or underscore. Optional fields cover description, category, SKU, price, image, weight and quantity. Image base and business website URLs are optional. The save operation checks visible column metadata and verifies that a fixed prepared catalog query can run. When a valid configuration is active the library and video wizard can read up to 50 products. A catalog outage leaves the Studio and its administrator settings available.

## Web access and sessions

Use an HTTPS virtual host and set `HTTPS` correctly for PHP if TLS terminates at a trusted proxy. The application issues HttpOnly and SameSite=Lax cookies, with Secure on HTTPS. Configure a private application-specific PHP session save directory outside the document root. An idle session expires after 30 minutes and an active session expires after 8 hours. Password changes revoke other sessions. Rate limiting reserves at most 8 authentication attempts per normalized email and 25 per client IP in 15 minutes. Configure the trusted proxy layer to provide the actual client address through the server's `REMOTE_ADDR` where applicable.

Apache must deny serving `database/`, `config/`, `includes/`, documentation and any private files. Enable the supplied `.htaccess` directives where supported or apply equivalent hosting rules. Verify actual responses from the intended host. The current local vhost ignores `.htaccess`; source SQL, CLI tools and documentation use owner-only filesystem permissions locally, and internal PHP files reject direct requests. Keep schema files and CLI tools outside the served tree on deployments where effective server denial cannot be verified. Never place private configuration or storage in a served directory. [Apache AllowOverride documentation](https://httpd.apache.org/docs/2.4/mod/core.html#allowoverride)

## Future tables

Plan `video_projects` and `video_scenes` for drafts, approvals and timelines, `media_library`, `music_library` and `script_library` for private assets and saved creative work, `render_jobs` for queue state and locking, and `api_usage_logs` for measured cost and budget enforcement. Phase 2.1 stores configuration only for these future workers.
