# CreativeOps Studio

CreativeOps Studio is a private, mobile-first Core PHP workspace for marketing videos. Phase 2.1 includes administrator authentication, a read-only product catalog, and database-backed configuration. AI generation, media downloads and rendering are future phases.

## Requirements

- Apache over HTTPS and an actively supported PHP 8.x hosting runtime with PDO MySQL, Sodium, mbstring, sessions and DNS functions. The application also retains PHP 7.3 syntax compatibility for the existing local Apache runtime.
- MySQL 8.x. Use a dedicated Studio database and a separate read-only product account.
- Bootstrap 5.3.3, Bootstrap Icons 1.11.3 and jQuery 3.7.1 are bundled locally.
- Local CLI versions and database authentication compatibility are recorded in the handover. PHP 7.3's installed driver requires the legacy authentication plugin with MySQL 8.4. Use a current PHP driver on hosting with the default MySQL authentication plugin.

## Setup

1. Create an empty Studio database and grant the dedicated application account table-data permissions. Import `database/schema.sql` using an installation account with schema permissions. See [Database setup](docs/DATABASE.md).
2. Create a private `creativeops-storage/secrets/` directory outside every document root. Store the main database credentials and a generated encryption key in an external configuration file. Set `CREATIVEOPS_CONFIG_FILE` to its absolute path in both the web PHP environment and your provisioning shell.
3. Create the first administrator from a trusted shell with `php database/create_admin.php ADMIN_EMAIL "Administrator Name"`. The tool prompts for the password and confirmation without echoing either.
4. Verify HTTPS, session cookies and sensitive-path restrictions on the actual virtual host. Confirm the schema, administrative CLI script, internal PHP and project documentation all return HTTP 403 or 404 before allowing external access. The shared layout detects the base URL for both root and subdirectory installations.
5. Sign in and configure providers under **API Configuration**, models under **AI Models**, voices in the **Voice Library**, and catalogs under **Product Source**. General Settings holds budget, media, video and render preferences. Configuration History records administrator changes.

[Project requirements](docs/PROJECT_REQUIREMENTS.md) · [Development progress](docs/DEVELOPMENT_PROGRESS.md) · [Handover](docs/HANDOVER.md)
