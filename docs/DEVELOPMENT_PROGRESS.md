# Development Progress

**Current phase** Phase 2.1 Backend Foundation, completed 15 December 2026.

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

## Pending

Provider HTTP adapters, generation, synthesis, stock downloads and caching, private logo or media uploads, persisted projects, measured usage and budget enforcement, rendering and scheduled workers are future work. The product catalog currently displays up to 50 entries. The production PHP version, host permissions, session path and HTTPS/Apache rules require verification during deployment.
