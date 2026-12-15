# Agent Handover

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

Start with a provider-specific adapter and a safe outbound HTTP path. Revalidate DNS when connecting, vet all returned addresses, pin a public address while preserving TLS hostname checks, and disable redirects and proxies. Never send credentials during settings validation. Work from the persisted provider, model, voice, prompt and budget configuration. Add measured usage, persisted video and media, and rendering tables only when their modules are implemented. The logo is configured by URL and media preference records can be read by future media workers.
