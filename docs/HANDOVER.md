# Agent Handover

## Phase 3.2 — AI Voiceover and Sarvam AI

- Apply [database/upgrade_3_2.sql](../database/upgrade_3_2.sql) to an existing Phase 3.1 Studio database before publishing the files. Use [database/schema.sql](../database/schema.sql) on fresh installs. `setup.php` checks for the new history table. Keep the private key, provider records and voiceover storage with backups. The [README configuration and test steps](../README.md#phase-32-voiceover) cover both paths.
- `videos/create.php`, `includes/voiceover_panel.php`, `assets/js/voiceover.js` and `libraries/scripts.php` integrate the wizard and script history. The campaign is the existing script draft. Voiceover edits and regenerated versions are saved with the audio record.
- `videos/voiceover.php` validates and binds a server-side quote to a single-use approval, reserves budget, calls the configured provider once, and settles the attempt. `includes/voiceover.php`, `includes/api_budget.php` and `includes/script_drafts.php` share the data-handling logic. `includes/script_generation.php` and `videos/save_script.php` reuse that logic in their existing flows.
- `integrations/sarvam_tts.php` handles the verified Sarvam-compatible REST contract. `includes/sarvam_config.php`, `settings/api_provider.php` and `libraries/voices.php` configure supported profiles and options. Enablement only saves configuration. `settings/api_usage.php` shows cost status and sanitized diagnostic codes.
- `includes/voiceover_audio.php` validates and writes audio under `storage/voiceovers/`. `videos/voiceover_audio.php` authorizes each playback, seek and download. The physical storage is project-local per the hosting architecture. Apache denies its direct URL. Each successful full clip can be selected for the existing campaign’s next step.
- The adapter supports the documented Bulbul v3 and v4 Flash REST models and one request per clip. WAV supports verification without FFprobe, and MP3 requires FFprobe. Successful audio and previews are retained in private storage. Sarvam’s response provides audio and request ID, so per-request invoiced cost requires a provider account check.
- Mock verification covered both installation paths, PHP 8.3.36, budget and storage failure handling, and browser workflows at all required widths. The Auvryn adapter stayed intact. See [Development Progress](DEVELOPMENT_PROGRESS.md) for results. The next phase can persist media selections and align them to the approved storyboard and selected voiceover before FFmpeg rendering.

## Script Generation Diagnostics & Usage Reconciliation

- `videos/generate_script.php` now reconciles `api_usage_logs` on failures via `fail_script_usage()`: confirmed HTTP/network rejections become `status = 'failed'` (`cost_inr = 0`, `tokens = NULL`), and timeouts/unreadable responses become `status = 'uncertain'` (`tokens = NULL`). Budget queries in `includes/script_generation.php` and `settings/api_usage.php` exclude `status = 'failed'`.
- `integrations/openai_chat.php` logs sanitized HTTP status, cURL error, and JSON parse errors to `error_log()` (never logging keys/headers/briefs) and surfaces sanitized HTTP status + provider error messages instead of a generic unavailable message.
- `read_generated_storyboard()` accepts both `stop` and `end_turn` `finish_reason` values.

## Global Select2, Product Library & Product Source UI/UX

- **Local Select2 4.0.13**: Bundled in `assets/vendor/select2/` and initialized globally via `CreativeOps.initSelect2(container)` in `assets/js/app.js`. Controls with `<= 2` options remain native unless `data-select2="true"` is set; use `.no-select2` or `data-select2="false"` to opt out. Call `CreativeOps.initSelect2($row)` after adding dynamic rows and `.trigger('change.select2')` after programmatic `.val()` or `<option>` updates.
- **Product Library (`libraries/products.php`)**: Uses server-side pagination (`24` per page via `product_catalog_count()` and `product_catalog(..., $offset)`), `.co-product-media` (`object-fit: contain`) + `.co-product-badges` (no Bootstrap `.ratio` child stretching), 7-column variant table, `<dl>` attributes, and single-backdrop modal-to-lightbox switching.
- **Product Source (`settings/product_source.php`)**: Steps 1–4 are collapsible with completion badges, and Related Tables uses a searchable, scrollable `.co-table-picker-list` with selected-only and clear controls.

## Product Library Images & Dynamic Media Mapping

- `config/product_database.php` resolves all product, gallery, and variant image paths via `product_resolve_image_url()` using `image_base_url`, orders galleries by `media_is_primary` then `media_sort_order`, and returns `image`, `media[]`, and `gallery[]` on each product (supporting both legacy `image` mappings and new `media_*` mappings without requiring a Studio DB schema upgrade).
- `settings/product_source.php` includes a **Media / Image Fields (Optional)** section for mapping `image`, `media_id`, `media_url`, `media_is_primary`, `media_sort_order`, `media_alt`, and `media_type`.
- `libraries/products.php` renders primary images with lazy loading and error fallback, image/variant badges, search & category filtering, a **View Details** modal with gallery/variants/attributes, and a click-to-preview lightbox. `videos/create.php` exposes `data-image` and `data-media` on `#productSelection` options.

## Bulk Model Import and Product Source Drafts

- The bulk-only provider locking read used `FOR SHARE`, which MariaDB 10.11 rejected during native PDO preparation with SQLSTATE `42000` and driver error `1064` near `SHARE`. The original one-model form saved successfully because it bypassed that read. `LOCK IN SHARE MODE` preserves the provider lock on MySQL and MariaDB. Each bulk insert and its audit entry share a savepoint. A duplicate provider/model pair is skipped, and the listing reports imported, skipped and failed counts.
- Install [database/upgrade_product_source_drafts.sql](../database/upgrade_product_source_drafts.sql) in the Studio database before updating PHP. Use [the product relations upgrade](../database/upgrade_product_relations.sql) first if `relation_config` is absent. Fresh installations get the draft table from `schema.sql`. Preserve `config/private.php` and the existing encryption key.
- Product Source previously kept an inspected connection in `$_SESSION['product_source_draft']`, cleared it on GET, and wrote only final configurations to the Studio database. Successful connection tests now store the encrypted password and metadata in the Studio draft. Table, relationship and mapping saves survive session changes, and preview uses the saved draft. The active source continues to serve the library until verified promotion. A draft revision rejects stale form submissions.
- Production database engine, PHP runtime, product grants and provider catalog remain to be checked by the operator. See [Development Progress](DEVELOPMENT_PROGRESS.md) for the disposable verification and [README](../README.md) for rollout steps.

## JavaScript, jQuery & Conditional UI Audit

- `settings/general.php` now conditionally shows `#nighttimeWindowFields` (`render_start`, `render_end`) only when `render_schedule === 'nighttime'`, disables/unrequires them when hidden, and preserves previously saved `render_start` and `render_end` values on POST when saving `anytime` or `manual`.
- `settings/product_source.php` dynamically updates `#primary_key` on `#source_name` change when `columnsMap` is loaded and hides `.flt-val-wrap` for `IS NULL` / `IS NOT NULL` filter operators while keeping `flt_value[]` enabled for server-side index alignment.
- `videos/create.php` filters models and voices on initial page load and guards `selectedOptions[0]` lookups. `settings/api_provider.php` resets `#presetHint` when clearing the preset dropdown, and `setup.php` updates `aria-label` on password visibility toggles.

## API Configuration and AI Models

- The listings link to dedicated add and edit pages. Successful saves return to the respective listing. Existing add and edit links to the listings redirect to the new pages.
- Script provider discovery reads the configured OpenAI-compatible `data[]` model list using the saved credentials and the existing HTTPS adapter. **Test Connection** shows the count or error. **View Available Models** opens **Add Model** with the provider selected. Discovery also works for inactive providers and when the generation protocol is disabled.
- The catalog is available in the administrator session for five minutes and is refreshed by **Fetch Models**. The picker uses the provider's ID and optional display name. Bulk imports use the selected form settings and skip existing provider/model IDs. Manual IDs remain available. Pricing fields start blank because providers do not share a standard INR pricing field in the model list. Enter rates before generating.
- The existing Phase 3.1 schema supports this workflow. Saves and imports continue to record changed field names in the configuration audit log.

## Simplified Project-Local Configuration & Deployment

- **cPanel Escaped Schema Grants & Settings Diagnostics**: `product_account_grant_mode()` in `config/product_database.php` now normalizes cPanel's escaped underscore/percent patterns (`\_` / `\%`) in `INFORMATION_SCHEMA.SCHEMA_PRIVILEGES.TABLE_SCHEMA` while still rejecting unescaped `%` wildcards, non-`SELECT` privileges, active roles, and `IS_GRANTABLE = 'YES'`, and logs the exact rejected privilege metadata without exposing credentials. `settings_error()` in `includes/settings.php` now logs `SQLSTATE` and MySQL driver error codes and surfaces a clear message when `upgrade_3_1.sql` or `upgrade_product_relations.sql` columns are missing (`42S22` / `1054`).
- **Multi-Table Product Source & cPanel Compatibility**: `config/product_database.php` and `settings/product_source.php` now support both legacy single-table catalogs and multi-table e-commerce catalogs (direct and nested `one_to_one`, `one_to_many`, and `many_to_one` relationships, mapping tables, FK auto-suggestion from `KEY_COLUMN_USAGE`, dynamic mapping of product/category/variant/media/attribute/pricing/availability/status fields, and safe parameterized filters) stored in `product_source_config.relation_config` (added via `database/schema.sql` and idempotent `database/upgrade_product_relations.sql`). Batched `IN (...)` queries avoid N+1 queries and duplicate products. `product_account_grant_mode()` normalizes cPanel-escaped underscores (`\_`) in `INFORMATION_SCHEMA.SCHEMA_PRIVILEGES.TABLE_SCHEMA` (while still rejecting unescaped `%` wildcards and any write/admin/role/grantable privileges) and logs the exact rejected privilege source/schema/privilege on failure. `includes/settings.php` (`settings_error()`) logs PDO `SQLSTATE` and driver error codes safely and surfaces missing-column/table schema upgrade errors (`42S22`/`1054`).
- Application configuration and storage now live inside the project directory (`config/private.php` from `config/private.sample.php`, and `storage/` including `storage/logs/` and `storage/sessions/`). Both `config/private.php` and `storage/*` (except `storage/.htaccess`) are ignored in `.gitignore`.
- During initial setup (`setup.php`), if `encryption_key` in `config/private.php` is empty and no administrator exists yet, `ensure_private_encryption_key()` automatically generates and persists a 32-byte base64 key with `0600` permissions. Existing keys are never regenerated.
- Optional legacy fallback to `CREATIVEOPS_CONFIG_FILE` or external `creativeops-storage/secrets/config.php` remains only when `config/private.php` is absent, so existing installations can migrate by copying their config into `config/private.php` with the same `encryption_key` to preserve all encrypted credentials.
- Direct HTTP access to `config/`, `storage/`, `database/`, `includes/`, `docs/`, `integrations/`, logs, and dotfiles is blocked via root `.htaccess` and per-directory `.htaccess` files. Non-CLI requests fail closed (`503`) if required `.htaccess` files are missing, and `setup.php` probes sensitive paths in the browser to block setup if `.htaccess` is not enforced by the host.

## Local readiness and Phase 3.1 follow-up

- The loopback portal is `https://127.0.0.1:8463/`. Dedicated Apache PHP 8.5.4 serves Studio and connects to MySQL 8.4.13 on the private socket at `/var/tmp/creativeops-studio-db-1000/mysql.sock`. The shared Apache PHP 7.3 configuration was left alone. Start the dedicated services with `~/creativeops-storage/start-local.sh` after reboot. Application secrets, HTTPS material and sessions are in the owner-only storage directory.
- Fresh schema includes script drafts, immutable saved versions, and usage records. Apply `database/upgrade_3_1_history.sql` after the Phase 3.1 configuration migration for an existing database.
- Save Draft and Approve Script persist versions. Script History reopens them across sessions. Generated scenes support individually confirmed replacement. API Usage shows measured token-based cost and reservations. Missing prices block generation, and budgets are checked before a paid request. Estimates are not provider invoices. Failed or unmetered calls retain their reservations.
- The local browser verified real authentication, draft persistence, approval, and reopening an earlier version. Synthetic checks verified usage reconciliation, daily and monthly budget blocking, and single-scene response validation. Live generation awaits operator configuration and initiation.

## Phase 3.1 Script and Storyboard Generation

- Apply [database/upgrade_3_1.sql](../database/upgrade_3_1.sql) to an existing Studio database before using this version. Review the existing Auvryn or compatible provider in **API Configuration**, select the editable preset, and save the provider protocol and credentials. The upgrade preserves existing settings, and script providers need deliberate opt-in to the new protocol. A fresh schema includes the inactive chat preset.
- **Test Connection** queries the saved model list over HTTPS. The wizard asks separately for each generation or regeneration and consumes a one-time token before sending the request. A provider without model discovery can validate the model when it accepts the authorized generation.
- The generation endpoint uses `integrations/openai_chat.php` for secure HTTPS and `includes/script_generation.php` for campaign data and response validation. Prompts come from the active matching template, with documented placeholders. Selectively read catalog data through its existing scoped account and use the current brand and campaign settings.
- The initial Phase 3.1 verification used an in-page draft. The local-readiness follow-up added script persistence and API usage records. Full video projects, voice synthesis, media downloads and rendering are later work. For production enablement, verify the provider's account-specific base URL, API key, model ID and discovery support with an authorized account.
- Verification used disposable MySQL, isolated Chromium and a cURL fixture. See [Development Progress](DEVELOPMENT_PROGRESS.md) for coverage and [Database Architecture](DATABASE.md) for the migration.

## Phase 2.2 Admin Workflows

The interrupted preset, catalog and prompt UI was completed in the existing workspace. The first local commit already contained the interrupted code. Use `git diff` against that baseline for the continuation changes.

- **API Configuration** supports editable Auvryn Claude, Sarvam AI, Pixabay and custom presets on add and edit. Existing saved values load first. Review the Auvryn account's expected gateway before entering a key. Provider enablement is a saved setting, and live connection tests belong to the provider adapters.
- Phase 2.2 used a ten-minute encrypted PHP session draft for **Product Source**. The current workflow persists drafts in the Studio database. Mapping and reads use approved catalog objects.
- **Prompt Templates** supports creation, editing, category filtering, enabling and disabling. The video wizard loads active instructions by campaign category. Saved general settings drive the initial media tab and render preference displays. Usage enforcement, media downloads and queue execution require their later modules.
- Phase 2.2 passed functional batches and 216 responsive views on isolated MySQL and headless Chromium. The local Apache vhost serves PHP 7.3 and ignores `.htaccess`. Owner-only access now covers the local Git directory, and HTTP checks returned 403 for restricted files on both Apache configurations. The PHP 7.3 driver rejected default MySQL 8.4 authentication. PHP 8.3 and 8.5 connected successfully. Use an actively supported PHP runtime and current MySQL authentication for hosting.
- The two abandoned test services on ports 8099 and 33071 were stopped. The existing Playwright installation in `/tmp/co-ui-test` was reused with temporary fixtures. See [Development Progress](DEVELOPMENT_PROGRESS.md) for results.

## Phase 2.1 Backend Foundation

The workspace now uses administrator sign-in. [README](../README.md) covers first-time setup. [Database Architecture](DATABASE.md) explains schema import, grants, private configuration, credential handling and sensitive-path checks.

- `includes/auth.php` centralizes sessions, CSRF, login throttling and audit writes. Protected handlers that read or mutate data call `require_admin()` before doing work. Read-only UI pages inherit the guard from the shared header. Profile and logout use POST with CSRF.
- The main connection uses the private file path supplied in `CREATIVEOPS_CONFIG_FILE`. Web PHP refuses a configuration file within the application or document root. Use an isolated session save path and the same master encryption key for the lifetime of encrypted values.
- API Configuration, General Settings, Brand Settings, Product Source, AI Models, Voice Library and Prompt Templates persist operational configuration. Configuration History lists the latest 100 changes by administrator, record and changed fields. Models, voices and providers can be deactivated.
- Use the dedicated product account with only SELECT on the approved catalog. The app validates the selected fields against that account's MySQL metadata and issues fixed prepared SELECT queries. Catalog errors are isolated from Studio authentication and settings.
- Seeded provider rows start inactive. Sarvam and Pixabay have documented defaults. Auvryn needs the URL and authentication details issued for the operator's account. API keys and custom header values remain blank in edit forms and are stored encrypted.
- The existing local Apache uses PHP 7.3 and ignores `.htaccess`. Local file permissions and direct-entry guards protect internals. An isolated HTTPS Apache test also verified the supplied rules with overrides enabled. Check the actual production host; its exact PHP configuration and overrides are unverified.
- The local PHP 7.3 PDO driver does not support MySQL 8.4's default authentication plugin. End-to-end Apache tests used dedicated legacy-plugin accounts in a disposable instance. Use a supported PHP 8.x hosting runtime with MySQL's current driver and default authentication.

## Verification

See [Development Progress](DEVELOPMENT_PROGRESS.md) for the versions and executed test coverage. Both browser runs used the isolated headless Chromium setup. The test fixtures did not touch production or the existing product database.

## Next Phase

Use the generated script and scene narration for the next workflow when its requirements are approved. Reuse the outbound HTTPS protections for future adapters. Add usage accounting and persisted project, media and rendering tables as their modules are implemented.
