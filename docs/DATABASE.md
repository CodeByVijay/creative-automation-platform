# Database Architecture

## Install the main database

1. Have the database administrator create an empty MySQL database using `utf8mb4`. Import [database/schema.sql](../database/schema.sql) into that empty database using a schema-installation account. For example, run `mysql -u INSTALLER -p STUDIO_DATABASE < database/schema.sql` and enter the password at the prompt.
2. Grant the web account `SELECT`, `INSERT` and `UPDATE` on Studio tables, with `DELETE` on `login_attempts` for expiry cleanup. Keep schema and administrative grants on the separate installer account. Use the installed PHP driver's supported authentication plugin.
3. Copy `config/private.sample.php` to `config/private.php` inside the project directory with permissions `0600` (protected from direct HTTP access via `.htaccess`). Leave `'encryption_key'` empty for automatic generation during initial setup (`setup.php`), or paste an existing key when migrating.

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

Run `php database/create_admin.php ADMIN_EMAIL "Administrator Name"` from the application directory with the private file path exported. Use a unique password of at least 8 characters and at most 72 bytes. The CLI uses bcrypt via `password_hash()`, with no seeded account. Sign-in uses the administrator email. Existing administrators can change their password or update their name and email from **My Profile**.

## Main database tables

| Tables | Purpose |
| --- | --- |
| `admin_users`, `login_attempts` | Accounts, session revocation version and rate-limit buckets |
| `app_settings` | Workspace defaults, media sources, limits and preferences |
| `api_providers`, `ai_models`, `voice_configurations` | Provider protocols, paths, encrypted credentials, model and voice IDs, generation parameters and INR rates |
| `prompt_templates`, `brand_settings` | Reusable campaign instructions and video branding |
| `product_source_config` | Last verified catalog connection settings, table relationships, field mappings and filters |
| `product_source_drafts` | Saved connection and in-progress catalog settings, discovery metadata and edit revision |
| `activity_logs` | Administrator, action, affected record, UTC time and changed field names |
| `script_drafts`, `script_versions` | Campaign drafts, script and storyboard revisions |
| `api_usage_logs` | API reservations, calculated cost, provider-reported token usage and billing outcome |
| `voiceover_generations` | Preview and full audio attempts, script version, request metadata, private file reference and selection |

Configuration changes and their audit records commit together. Provider keys, extra headers and product database passwords use authenticated Sodium encryption with a random nonce and purpose-specific keys. Replace credentials from the admin panel. Key rotation requires decrypting with the old key and re-encrypting with the new key before switching, or re-entering all affected credentials after switching. Preserve the original key with encrypted database backups.

Defaults include 35 seconds, a typical range of 30–40 seconds, 2 videos per day, INR 100 per month, 9:16 at 1080 × 1920, Asia/Kolkata, 1 simultaneous render and a nighttime window. General Settings can change these values. The video wizard uses saved defaults. Media and rendering workers will consume the saved preferences when implemented.

## Upgrade an existing Phase 2.2 database

Apply [database/upgrade_3_1.sql](../database/upgrade_3_1.sql) to the Studio database as the schema installer before using the Phase 3.1 files. The script can be rerun. It adds the chat protocol and model list path to provider records, and optional temperature, output token cap and token-cap field to models. Existing compatible models can use the initial cap of 2,500 tokens with `max_tokens`. Change the fields from **AI Models** when a provider requires another setting.

The upgrade preserves old provider URLs, keys, and model IDs. Existing script providers start with the new protocol field blank. Review and select an editable preset to opt in to OpenAI-compatible generation, then confirm its base URL, completion path and authentication settings. Fresh installs seed the Auvryn preset as inactive.

The wizard reads the selected catalog product IDs and includes only the mapped name, description, category, price, weight and quantity in the request. Database credentials stay on the server. Saved scripts and storyboard versions live in `script_drafts` and `script_versions`. Apply `database/upgrade_3_1_history.sql` to an existing installation. The `api_usage_logs` table stores reservations and provider-reported usage without storing API keys or campaign text.


## Upgrade for Phase 3.2

Import [database/upgrade_3_2.sql](../database/upgrade_3_2.sql) in the Studio database after the Phase 3.1 history upgrade. The statement checks allow reimport after a partial or completed run. Existing provider and voice rows retain their settings. Review the Sarvam preset and save each voice profile to opt in.

`api_providers.tts_protocol` selects the REST adapter. `voice_configurations.tts_settings` stores character limit, preview text, and optional parameters. Each voice profile also holds the model, speaker, configured language, rate and format. `app_settings.default_tts_voice` determines the default provider and model through that profile. The Studio product account and catalog schema require no changes.

A `script_drafts` row identifies the campaign. A full voiceover links to that draft and to its source `script_versions` row when available. An approved request from a new manual campaign creates its initial draft and script version. Each attempt has a unique usage record and snapshots the text, effective parameters, labels, character count, estimate and target duration. Audio duration, size and request ID are recorded when available. A transaction locks the campaign draft when selecting one successful full clip.

The voiceover usage row keeps `model_id` empty because its model is attached to the voice profile. It uses the same monthly budget lock and provider daily limit as script generation. A successful Sarvam response with usable, saved audio records a calculated estimate. Confirmed rejections release the amount and record zero cost. Timeout, ambiguous server failure and unusable successful responses retain the reservation as uncertain. Interrupted attempts older than 15 minutes are reconciled on the administrator’s next approved generation or when they choose Refresh History in the wizard. Uncertain amounts count toward budget limits pending account-level billing review.

## Upgrade for Phase 3.3

Run [database/upgrade_3_3.sql](../database/upgrade_3_3.sql) on the Studio database after Phase 3.2. The upgrade adds the nullable `api_providers.stock_options`, seeds workspace media preferences, and creates the five media tables. Running it again preserves existing settings and records. The catalog database requires no changes.

| Table | Purpose |
| --- | --- |
| `media_assets` | Administrator-owned reusable binary files, source identity and attribution, license, dimensions, duration, file size and review state |
| `campaign_media_plans` | Campaign, script version, selected voiceover, target aspect/duration and revision for concurrent edits |
| `campaign_media_scenes` | Stable scene keys and order, start/end times, narration, subtitle, visual, keywords, product IDs, media reference, trim, fit and scene approval |
| `stock_search_cache` | Expiring, normalized credential-free Pixabay responses keyed on the provider and API request |
| `media_usage_logs` | Stock searches and cooldowns, cache hits, downloads, transferred bytes and library reuse |

Media saves lock the campaign draft and compare the saved revision. They keep the script version and selected voiceover as references. Asset dimensions, original duration and source sit on the referenced media row. A foreign key protects assigned assets from deletion. File copies use a workspace lock and a bounded stream. Source identities prevent repeat stock and product downloads for an administrator. Uploads use a content hash.

The authoritative binary storage is the absolute `asset_storage_path` in protected `config/private.php`. It has `voiceovers/` and `media/` subdirectories. Existing Phase 3.2 audio retains its database filenames. Follow the [copy-first migration](../README.md#prepare-private-storage-and-upgrade) before the new audio endpoint is published. Sessions, logs and the private configuration still use the existing project paths.

## Product database

Studio supports both **single-table** and **multi-table** read-only product catalogs under two strict `SELECT`-only permission models:

1. **Table/View-level `SELECT` grants (recommended when available):** Grant `SELECT` only on the intended product tables or approved views (for example, `GRANT SELECT ON shop_db.v_public_products TO 'catalog_ro'@'localhost';`).
2. **cPanel shared hosting (database-level `SELECT`):** In **cPanel -> MySQL Databases -> Add User to Database**, assign a dedicated MySQL user with **only `SELECT`** checked. Studio dynamically discovers non-sensitive tables/views in the admin panel without requiring manual `config/private.php` edits, and restricts runtime queries strictly to the tables explicitly approved in **Product Source**. Note that application-level table filtering is **not** equivalent to database-level isolation: if the same database also holds `customers`, `orders`, or `payments`, use a dedicated catalog database or table-level grants for true MySQL-level isolation. Optional `product_allowed_tables` in `config/private.php` remains available as an extra server-side ceiling.

The catalog picker and reads reject global privileges, active roles, write grants (`INSERT`, `UPDATE`, `DELETE`, `ALTER`, etc.), administrative privileges, and `GRANT OPTION` on the account. Sensitive table names are excluded under both permission models. Remote product hosts require the configured trusted TLS CA bundle and server certificate verification.

At **Product Source**, administrators configure catalogs in 6 steps:
1. **Connect and Load Tables** verifies access and saves the connection immediately in the Studio database. **Test Connection** uses the encrypted saved password for the same connection when the field is blank.
2. **Save Tables and Load Columns** saves the primary table and related tables in the draft and discovers their columns and foreign keys.
3. **Save Relationships** saves direct and nested links. Studio suggests links from foreign keys when you select the tables.
4. **Save Draft** stores field mappings and filters, including incomplete entries. Reopen **Product Source** after signing in to continue.
5. **Preview Products** (up to 5 sample rows).
6. **Verify and Save** checks current grants, mappings and sample reads before promoting the draft to `product_source_config`. The last verified source serves the Product Library and wizard until promotion succeeds. **Discard Draft** restores the editor to the last verified configuration.

**Not Configured** means there is no active source or connected draft. **Connected** means a verified connection has been saved and is ready for table selection. **Draft** indicates that table selection or later progress has been saved. **Configured** indicates a verified active source. **Connection Failed** shows a failed connection or grant check while retaining any saved configuration.

Before updating PHP on an existing installation, apply [database/upgrade_product_source_drafts.sql](../database/upgrade_product_source_drafts.sql) to the **Studio database** as the schema installer. Apply [database/upgrade_product_relations.sql](../database/upgrade_product_relations.sql) first if `relation_config` is absent. These upgrades are idempotent. Grant the Studio web account `SELECT`, `INSERT` and `UPDATE` on `product_source_drafts` if you manage grants per table. Preserve the existing encryption key and product account grants. Existing single-table configurations and credentials load from `product_source_config`. The Product Library and video wizard can read up to 50 entries.

## Web access and sessions

Use an HTTPS virtual host and set `HTTPS` correctly for PHP if TLS terminates at a trusted proxy. The application issues HttpOnly and SameSite=Lax cookies, with Secure on HTTPS. Configure a private application-specific PHP session save directory outside the document root. An idle session expires after 30 minutes and an active session expires after 8 hours. Password changes revoke other sessions. Rate limiting reserves at most 8 authentication attempts per normalized email and 25 per client IP in 15 minutes. Configure the trusted proxy layer to provide the actual client address through the server's `REMOTE_ADDR` where applicable.

Apache must deny serving `database/`, `config/`, `includes/`, documentation and any private files. Enable the supplied `.htaccess` directives where supported or apply equivalent hosting rules. Verify actual responses from the intended host. The current local vhost ignores `.htaccess`; source SQL, CLI tools and documentation use owner-only filesystem permissions locally, and internal PHP files reject direct requests. Keep schema files, CLI tools and Git metadata out of the served tree where effective server denial cannot be verified. The local Git directory uses owner-only access. Never place private configuration or storage in a served directory. [Apache AllowOverride documentation](https://httpd.apache.org/docs/2.4/mod/core.html#allowoverride)

## Future tables

Future tables can cover scene timelines, private media and music assets, and render queue jobs. Campaign drafts, scripts, voiceover versions and API usage already have persisted records.

## Phase 4.1 render schema

Apply [upgrade_4_1.sql](../database/upgrade_4_1.sql) after the Phase 3.3 upgrades on the **Studio** database. A fresh schema already includes the render tables. The migration adds four InnoDB tables and seeds missing `app_settings` keys. It preserves saved scripts, media, encrypted provider settings and existing render data on repeat import.

| Table | Data and lifecycle |
| --- | --- |
| `campaign_render_preferences` | Campaign branding, subtitle, transition and music choices saved in Step 5 |
| `render_music` | Owner, license note, private file reference, duration and byte count for uploaded WAV/MP3 tracks |
| `render_jobs` | Approved immutable snapshot, administrator, campaign, script, narration, scheduling state, worker state, output metadata, and available recorded voiceover costs |
| `render_job_media` | References that keep scene media and logos available while render jobs are retained |

Give the Studio account `SELECT`, `INSERT` and `UPDATE` on the new configuration and queue tables, and `SELECT` and `INSERT` on the media reference table. Migration privileges are only needed by the installer. No product database schema change is required. Its product connection continues to use scoped `SELECT` grants.

The snapshot stores asset basenames and private subfolder names. The worker resolves them under `asset_storage_path`. Each attempt has distinct private working and output directories. Completed jobs retain their original MP4 and thumbnail. The application cleans temporary files and incomplete output and retains completed videos. The Studio connection uses UTC. The original schedule is included in the snapshot, and rescheduling updates the job's current eligible time and window separately.

Voiceover API cost records already link to a campaign. Historical AI script generation logs lack a campaign link, so video cards show the recorded voiceover amount where available. Rendering and retries reuse existing assets without calling a provider.
