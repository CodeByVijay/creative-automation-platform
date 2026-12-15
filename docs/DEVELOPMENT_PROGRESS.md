# Development Progress

**Current phase** Phase 3.1 AI Script and Storyboard Generation (plus Simplified Project-Local Configuration & Deployment), updated 15 December 2026.

## Script Generation Diagnostics & Usage Status Reconciliation

- **Root Cause**:
  1. `videos/generate_script.php` caught `ChatProviderError` / `Throwable` after `reserve_script_usage()` without updating the `api_usage_logs` row, leaving failed or timed-out requests permanently in `status = 'reserved'` with `NULL` tokens.
  2. `integrations/openai_chat.php` (`chat_request()`) discarded HTTP status codes and provider error messages on `>= 500` responses (always throwing `"The provider is temporarily unavailable."`) and logged neither HTTP errors, cURL errors, nor JSON decode errors.
  3. `read_generated_storyboard()` in `includes/script_generation.php` rejected `finish_reason: "end_turn"` returned by Claude-compatible gateways.
- **Fixes (`integrations/openai_chat.php`, `includes/script_generation.php`, `videos/generate_script.php`, `settings/api_usage.php`)**:
  - Added `ChatProviderError::$httpStatus` and `$uncertain`, `chat_sanitize_provider_message()`, and `chat_extract_error_message()` to log safe diagnostics (`provider_id`, `path`, `status`/`errno`, sanitized message) to `error_log()` without exposing secrets, and surface meaningful sanitized errors (HTTP status + provider error message) to the UI.
  - Added `fail_script_usage()` in `includes/script_generation.php` and wrapped `chat_request()` in `videos/generate_script.php` so confirmed failures record `status = 'failed'` (`cost_inr = 0`, `tokens = NULL`), timeouts/unreadable responses record `status = 'uncertain'` (`tokens = NULL`), and successful responses record `measured` or `estimated` (never recording unknown tokens as `0`). Excluded `status = 'failed'` from budget sums.
  - Accepted `end_turn` in `read_generated_storyboard()`.
- **Verification**: PHP 8.3 lint passed on all 4 modified files. Disposable MySQL 8.0.46 tests verified `measured`, `estimated`, `failed`, and `uncertain` status transitions with zero-priced models, secret redaction in `chat_sanitize_provider_message()`, `end_turn` storyboard parsing, and malformed storyboard rejection. Live Auvryn gateway POST `/chat/completions` remains to be verified in production.

## Global Select2, Product Library & Product Source UI/UX

- **Product Card Badge Root Cause & Fix (`libraries/products.php`, `assets/css/app.css`)**: Bootstrap's `.ratio > *` rule forces `width: 100%; height: 100%; left: 0; top: 0;` on every direct child, stretching the top-right flex badge container and its `.badge` children into full-height vertical strips. Replaced `.ratio` on product media with `.co-product-media` (`aspect-ratio: 1 / 1`, `object-fit: contain`) and `.co-product-badges` (`height: auto`, `align-items: flex-start`), keeping badges compact in the top-right corner.
- **Product Library Pagination & Modals (`config/product_database.php`, `libraries/products.php`)**: Added `product_catalog_count()` and `$offset` pagination (`24` products/page) so catalogs are no longer capped at 50 products. Upgraded cards with `₹` price formatting, readable status labels, and truncated descriptions. Redesigned `#productDetailModal` (`modal-fullscreen-sm-down`, `modal-dialog-scrollable`, body-appended to avoid scroll-container stacking issues, resetting `scrollTop(0)` on open, label-value `<dl>` attributes, and 7-column variant table: `Variant Name`, `SKU`, `Price`, `Weight`, `Min Order Qty`, `Available Stock`, `Status`). Opening `#imagePreviewModal` from `#productDetailModal` temporarily hides the detail modal and restores it on close so Bootstrap never stacks duplicate backdrops.
- **Product Source UI (`settings/product_source.php`)**: Added collapsible step cards (`#step1Body`–`#step4Body`) with completion badges, and replaced the long related-table checkbox grid with a compact, searchable, scrollable `.co-table-picker-list` with selected count, selected-only filter, and clear button.
- **Global Select2 Integration (`assets/vendor/select2/`, `includes/header.php`, `includes/footer.php`, `assets/js/app.js`, `assets/css/app.css`)**: Bundled Select2 4.0.13 locally, themed it for Bootstrap 5, and auto-initialized searchable dropdowns via `CreativeOps.initSelect2()` (supporting single/multi-select, clearable options, modal `dropdownParent`, dynamic rows in `product_source.php`, and dependent dropdown syncing in `videos/create.php` and `settings/api_provider.php`, while keeping simple `<= 2`-option controls native).
- **Verification**: Tested in headless Chromium against disposable MySQL 8.0.46 (28 products, 2 variants/product, 4 gallery images/product) across 90 views spanning all 9 required widths (`320`, `360`, `375`, `390`, `414`, `768`, `1024`, `1440`, `1920`px) with 0 horizontal overflows, 0 console errors, and 0 failed local asset requests. PHP syntax lint passed on all modified files.

## Product Library Image & Dynamic Media Mapping Fix

- **Root Cause**: `libraries/products.php` never rendered an `<img>` element or read `$product['image']` / `$product['media']`, and `config/product_database.php` (`product_catalog()` / `product_catalog_multi()`) returned raw relative `file_path` values without resolving them against `product_source_config.image_base_url` or ordering by primary flag / sort order.
- **Dynamic Media Mapping (`config/product_database.php`, `settings/product_source.php`)**: Added optional media mapping fields (`media_id`, `media_url`, `media_is_primary`, `media_sort_order`, `media_alt`, `media_type`) in a dedicated **Media / Image Fields (Optional)** section alongside legacy `image` (preserving existing saved mappings).
- **URL Resolution & Gallery Sequencing (`config/product_database.php`)**: Added `product_resolve_image_url()` and `product_is_truthy_flag()` to preserve absolute HTTP(S) URLs, resolve relative paths against `image_base_url` without duplicate slashes or duplicate base URLs, prioritize `media_is_primary` then `media_sort_order`, fall back to the first valid image, and return structured `gallery` + `media` arrays for both multi-table and single-table catalogs.
- **Product Library UI & Wizard (`libraries/products.php`, `videos/create.php`)**: Upgraded Product Library cards with lazy-loaded primary images, graceful missing/broken image fallbacks, image & variant count badges, truncated descriptions, client-side search & category filtering, a **View Details** modal (full description, interactive thumbnail gallery, variants table, attributes), and click-to-zoom image preview. Exposed `data-image` and `data-media` on `#productSelection` options in `videos/create.php`.
- **Verification**: Tested against disposable MySQL 8.0.46 (`ecommerce_test` with `SELECT`-only `catalog_ro` grant, 4 products, 2 variants/product, 4 gallery images/product, mixed relative/absolute/duplicate-prefix URLs, and legacy `image` mapping) and headless Chromium across 1440px, 768px, and 375px with zero console errors and zero horizontal overflow. PHP lint passed on all modified files. No Studio database schema upgrade is required.

## Bulk Model Import and Product Source Drafts

- Reproduced the original MariaDB browser submission. One model saved, and two returned HTTP 503 with `PDOException`, SQLSTATE `42000` and driver error `1064`. The native PDO failure occurred on the provider lookup's `FOR SHARE` before the model insert was prepared. Replaced it with `LOCK IN SHARE MODE` and added per-model savepoints covering the insert and audit entry.
- Patched Chromium runs on MySQL 8.0.46 and MariaDB 10.11.14 submitted 1, 2, 5 and 17 models through the actual form. Both runs covered manual save and edit, shared settings and nullable prices, a duplicate introduced after model discovery, and injected insert and audit failures. Counts and committed rows matched, and the audit failure rolled back its model.
- Reproduced Product Source connection loss across login with the original form. The current workflow saves verified connection details and encrypted credentials, records table selection and mapping progress in the Studio database, and promotes the draft only after current grant checks and sample reads. Both database engines passed initial connection, passwordless retest, per-step saves, refresh, logout/login, a new browser, preview, failed verification against an existing active source, stale-tab handling, promotion and draft discard.
- Imported the fresh schema on both engines and reran the upgrade with saved draft and active rows. A legacy MariaDB single-table source created by the original form remained available after the upgrade and accepted a connection test with the existing encrypted password.
- An isolated Apache 2.4.58 instance served PHP 8.3.37 over HTTPS. Chromium passed 27 page checks across 320, 360, 375, 390, 430, 768, 1024, 1440 and 1920px. Verified simulated catalog outage recovery, offline draft edits, password masking, rejection of write grants and sensitive objects, CSRF, and HTTP 403 on sampled protected paths. PHP 8.3 and 8.5 lint passed for 40 files.
- Verification used disposable databases and a model-list fixture. Production PHP, database engine and authentication plugin, actual provider catalog, product grants, and Apache rules require hosting verification.

## JavaScript, jQuery & Conditional UI Audit

- **General Settings (`settings/general.php`)**: Fixed missing conditional visibility for `Nighttime Window Start` (`render_start`) and `Nighttime Window End` (`render_end`). Wrapped both in `#nighttimeWindowFields` and added jQuery `syncNighttimeWindow()` on `DOMContentLoaded`, `pageshow`, and `#render_schedule` `change` so the fields show only when `nighttime` is selected, hide and become non-required/disabled for `anytime`/`manual`, and preserve previously saved nighttime values server-side on POST when `render_schedule !== 'nighttime'`.
- **API Provider (`settings/api_provider.php`)**: Reset `#presetHint` to its default instructional text when deselecting a preset (`value=""`).
- **Product Source (`settings/product_source.php`)**: Added `#source_name` `change` handler to sync `#primary_key` `<select>` options from `columnsMap` when metadata is loaded, and added `.flt-op` `change` + initial sync to hide `.flt-val-wrap` (without disabling `flt_value[]` so POST array indices remain aligned) when `IS NULL` or `IS NOT NULL` is selected.
- **Create Video Wizard (`videos/create.php`)**: Added initial-load calls to `updateModels()` and `updateVoices()`, guarded `selectedOptions[0]` accesses in `aspectRatio`, `promptTemplate`, and `voiceChoice` handlers, and validated `scene.duration_seconds` before `window.confirm()` when regenerating a single scene.
- **Setup (`setup.php`)**: Added `aria-label` toggling (`Show password` / `Hide password`) to `.co-pw-toggle` for consistency with `index.php` and `profile.php`.
- **Browser Verification**: Audited in isolated headless Chromium (`headless_shell`) against PHP 8.3.37 and disposable MySQL 8.0.46 across 60 page/viewport views (20 authenticated pages × desktop 1440px, tablet 768px, mobile 375px), plus login, General Settings save/refresh/preservation, API Provider conditional fields, Video Wizard steps/controls, Profile password toggles, desktop sidebar collapse, and mobile offcanvas drawer. Zero console errors, zero failed asset/network requests, and zero horizontal overflow. PHP syntax lint passed on all modified files.

## API Configuration and AI Models

- Moved provider and model forms to dedicated pages with Back and Cancel links and save confirmation on the listings.
- Reused the read-only model endpoint for connection status, model count and searchable discovery. Added single-model field autofill, manual entry and transactional multi-model import. Existing provider/model pairs are skipped during import. Model pricing and generation parameters remain editable, and blank prices are stored as unknown.
- Added administrator and CSRF checks to the discovery request and kept credential decryption server-side. The session catalog expires after five minutes and is invalidated by provider configuration changes.
- Verified provider saves, encrypted credentials, connection status, catalog search and autofill, multi-model imports, duplicate and stale-catalog handling, manual configuration, nullable prices, and editable generation settings. The provider fixture exercised missing endpoints, authentication errors, malformed and empty lists, redirects, timeouts, credential reflection and private DNS. Its transport recorded only GET requests.
- Isolated HTTPS Apache 2.4.66 served the app under PHP 8.5 with MySQL 8.4.13 and `caching_sha2_password`. Chromium passed 54 views across the nine required widths. Apache returned HTTP 403 for the sampled sensitive paths. Verification used synthetic accounts and model responses.

## Simplified Project-Local Configuration & Deployment

- Fixed cPanel escaped-underscore `SCHEMA_PRIVILEGES` matching (`manconne\_apnitokri\_live` vs `manconne_apnitokri_live`) in `config/product_database.php` (`product_schema_pattern_matches()`, `product_account_grant_mode()`), added safe `error_log()` diagnostics for rejected privileges and `settings_error()` PDO `SQLSTATE`/driver codes in `includes/settings.php` (surfacing missing-column schema upgrade errors such as `42S22`/`1054` when `upgrade_3_1.sql` is pending). Verified single-model save, 17-model bulk import with duplicate handling, `42S22` diagnostic message, cPanel escaped-underscore `SELECT` discovery, `%` wildcard rejection, and read/write account rejection on disposable MySQL 8.4.13.
- Consolidated required configuration and storage into the project directory (`config/private.php` via `config/private.sample.php`, and `storage/` with `storage/logs/` and `storage/sessions/`). Added `config/private.php` and `storage/*` (keeping `!storage/.htaccess`) to `.gitignore`.
- Added `load_raw_private_config()` and `ensure_private_encryption_key()` in `config/database.php` so `setup.php` automatically generates and persists `encryption_key` when missing on fresh installs without ever regenerating an existing key. Preserved optional fallback to `CREATIVEOPS_CONFIG_FILE` / external `creativeops-storage/secrets/config.php` when `config/private.php` is absent.
- Hardened root `.htaccess` and added directory-level `.htaccess` files in `config/`, `storage/`, `database/`, `includes/`, `docs/`, and `integrations/`. Added server-side fail-closed `.htaccess` presence checks in `config/database.php` and browser-side HTTP probe checks in `setup.php`.
- Updated `README.md`, `AGENTS.md`, and `docs/DATABASE.md` for simplified deployment and single-directory server migration.
- Verified with PHP lint (`php -l`) across all PHP files and an end-to-end disposable Apache 2.4.66 (`mod_php8.5`, `AllowOverride All`) + MySQL 8.4.13 test covering: fresh install key auto-generation, key preservation on repeat loads, `install_token` admin setup, permanent `setup.php` disablement, admin login/dashboard, HTTP `403` on all sensitive paths (`/config/private.php`, `/config/private.sample.php`, `/config/database.php`, `/storage/.htaccess`, `/database/schema.sql`, `/database/create_admin.php`, `/includes/auth.php`, `/docs/DATABASE.md`, `/.htaccess`, `/.gitignore`, `/.git/HEAD`), `503` fail-closed behavior when `.htaccess` is missing, and existing credential decryption across directory migration and `CREATIVEOPS_CONFIG_FILE` fallback.

## Phase 3.1 local readiness follow-up

- Provisioned a dedicated loopback HTTPS Apache instance, PHP 8.5.4, MySQL 8.4.13, private storage, and a local administrator through the secure CLI. Verified actual login, logout, dashboard, draft save, refresh, approval, historical version opening and reopening after login.
- Added individual scene regeneration, versioned draft storage, API usage history and pre-request budget reservations. Tested synthetic usage reconciliation, daily and monthly budget blocking and single-scene response validation. The live Auvryn request was left to the administrator.
- Chromium passed 27 local page checks across the nine required widths. PHP 8.5 lint passed for 35 files. The PHP 7.3 shared Apache configuration was untouched.

## Phase 3.1

- Added the OpenAI-compatible chat adapter, Auvryn preset, editable protocol paths and model parameters, read-only connection test, and authenticated generation endpoint. Confirming generation consumes a one-time token. The adapter revalidates DNS, pins a vetted address, verifies TLS and disables redirects and proxies.
- Extended the video campaign brief and connected its active prompt template, configured model, saved branding and optional read-only catalog selections. Generated copy and timed scenes remain editable in the current wizard draft.
- Tested fresh schema import and a Phase 2.2 upgrade on disposable MySQL 8.4.13. Reran the upgrade and confirmed it retained the existing model and preserved inactive provider protocol defaults.
- Headless Chromium with an isolated cURL fixture verified presets, encrypted credential persistence, read-only connection checks, provider and model replacement, campaign and template data, optional products, generated draft editing, confirmation cancellation and duplicate-request handling. Verified error messages for authentication, rate limiting, timeout, outage, redirect, missing and invalid models, echoed secrets, malformed responses and mismatched scene timing. Verified fallback to provider-side model validation when the GET endpoint is unsupported.
- Passed 72 wizard and settings views across the nine required widths with no horizontal overflow, JavaScript errors, asset load failures or external browser requests. PHP lint passed for all 34 PHP files under 7.3.33, 8.3.36 and 8.5.4.
- The unmodified adapter rejected loopback before cURL. The Apache checks returned 403 for the adapter, generation helper and upgrade SQL, and redirected unauthenticated generation access to sign-in. Live gateway compatibility and production hosting remain unverified. Verification used synthetic data. No provider generation or discovery requests went to a real provider.

## Phase 2.2

Completed 15 December 2026.

- Reviewed the interrupted provider, product source and prompt forms, the model and voice form changes, and the existing test script. Preserved the valid UI work. Stopped only the previous Studio test MySQL and PHP processes.
- Completed presets on add and edit, conditional inputs, validation feedback, and credential handling. Existing preset records can be opened from the add form. Credentials are kept blank after validation or on edit, and switching the configured API host requires replacing or clearing saved secrets.
- Completed catalog connection, source selection, column mapping, save and preview. Short-lived encrypted session drafts carry a new connection password through inspection. Catalog discovery and queries use direct, scoped SELECT grants.
- Made prompt status changes repeat-safe. Active templates are selectable by campaign in the wizard and display instructions beside manual script writing. Saved media preferences choose the initial tab, and the wizard and queue display saved render preferences.
- Verified provider, catalog, prompt, consumption and HTTPS security flows in separate Chromium batches using disposable MySQL 8.4.13. The product test exercised two approved views, rejected a broad grant and a bad mapping, and verified isolation during an outage. The security test covered authentication, CSRF, cookies, logout, idle expiry, rate limiting, credential masking and audit records.
- The three responsive batches passed 216 views across 320, 360, 375, 390, 430, 768, 1024, 1440 and 1920px. The run reported no overflow, browser console errors, asset failures or external page requests. PHP syntax passed for all 31 files under 7.3.33, 8.3.36 and 8.5.4.
- Checked sensitive paths on the existing Apache vhost and isolated Apache 2.4.66 over HTTPS. Restricted the local Git directory to its owner after the existing vhost served `.git/HEAD`. Subsequent requests returned 403. PHP 8.3 and 8.5 connected with default MySQL authentication. The locally installed PHP 7.3 driver returned MySQL error 2054.
- Phase 3.1 can begin with the outbound adapter and connection-time URL checks. Live provider testing, API usage enforcement, media workers and render workers remain pending. Production grants, credentials and hosting configuration still require operational verification.

## Phase 2.1 Backend Foundation

Completed 15 December 2026.

## Completed

- Added the MySQL schema, separate Studio and product PDO connections, private bootstrap loading, and CLI administrator provisioning.
- Replaced preview sign-in with administrator authentication, CSRF, login throttling, session expiry and regeneration, POST logout, profile editing and password change with session revocation.
- Connected the existing administration and library pages to provider, model, voice, template, brand, product, media, budget, video and rendering settings. Added configuration history.
- Verified mapped read-only catalog entries and connected saved defaults, models, voices, branding and available catalog products to the video wizard. Preserved the existing desktop workspace and mobile navigation with local frontend assets.
- Added save-time validation for public HTTPS provider URLs and paths. Stored API keys, extra headers and product passwords encrypted. Settings forms display a saved-state marker for credentials.

## Verified

- Imported the schema into a disposable MySQL 8.4.13 instance and created fixture users with the CLI. Verified native PDO, a dedicated Studio account and a catalog account granted SELECT on the synthetic source.
- PHP syntax passed for all 31 PHP files under 7.3.33, 8.3.36 and 8.5.4. The PHP 8.3 and 8.5 drivers connected with MySQL 8.4's default authentication. The installed PHP 7.3 driver required the legacy MySQL authentication plugin, enabled only in the disposable instance.
- Ran the isolated headless Chromium audit against PHP 8.5 and against isolated Apache 2.4.66 over HTTPS with PHP 7.3. The final audits each passed 9 login views and 207 authenticated page/form views across 320, 360, 375, 390, 430, 768, 1024, 1440 and 1920px. No browser console errors, failed asset responses, external page requests or horizontal overflow were reported in either final run.
- Verified successful and rejected login, session ID change, cookie attributes on HTTPS, unauthorized direct access, CSRF rejection, idle and absolute expiry, POST logout, password hashing and rotation, session revocation, and the account and client IP throttle limits. Checked that an email containing an apostrophe stayed a literal login value, and that catalog metadata rejected a nonexistent mapped column.
- Verified configuration persistence, credential masking and encryption, activity history, actual catalog reads and handling of an unavailable catalog. Verified HTTP 403 for schema, CLI, documentation and internal PHP files on the local vhost and the isolated HTTPS vhost.
- Production and cPanel were untouched. Verification used synthetic data and DNS lookups for configured HTTPS URLs. No provider API requests or render jobs ran.

## Pending after Phase 2.1

Provider HTTP adapters, generation, synthesis, stock downloads and caching, private logo or media uploads, persisted projects, measured usage and budget enforcement, rendering and scheduled workers are future work. The product catalog currently displays up to 50 entries. The production PHP version, host permissions, session path and HTTPS/Apache rules require verification during deployment.
