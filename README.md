# CreativeOps Studio

CreativeOps Studio is a private, mobile-first Core PHP workspace for marketing videos. Phase 3.1 adds AI scripts and editable storyboards to the campaign wizard. The workspace also includes administrator authentication, a read-only catalog, and saved provider, model and prompt configuration.

## Requirements

- Apache over HTTPS and an actively supported PHP 8.x hosting runtime with PDO MySQL, cURL, Sodium, mbstring, sessions and DNS functions. The application also retains PHP 7.3 syntax compatibility for the existing local Apache runtime.
- MySQL 8.x. Use a dedicated Studio database and a separate read-only product account.
- Bootstrap 5.3.3, Bootstrap Icons 1.11.3 and jQuery 3.7.1 are bundled locally.
- Local CLI versions and database authentication compatibility are recorded in the handover. PHP 7.3's installed driver requires the legacy authentication plugin with MySQL 8.4. Use a current PHP driver on hosting with the default MySQL authentication plugin.

## Setup

1. Create an empty Studio database and grant the dedicated application account table-data permissions. Import `database/schema.sql` using an installation account with schema permissions. See [Database setup](docs/DATABASE.md).
2. Create a private `creativeops-storage/secrets/` directory outside every document root. Store the main database credentials and a generated encryption key in an external configuration file. Set `CREATIVEOPS_CONFIG_FILE` to its absolute path in both the web PHP environment and your provisioning shell.
3. Create the first administrator from a trusted shell with `php database/create_admin.php ADMIN_EMAIL "Administrator Name"`. The tool prompts for the password and confirmation without echoing either.
4. Verify HTTPS, session cookies and sensitive-path restrictions on the actual virtual host. Confirm the schema, administrative CLI script, internal PHP and project documentation all return HTTP 403 or 404 before allowing external access. The shared layout detects the base URL for both root and subdirectory installations.
5. Sign in and configure providers under **API Configuration**. Presets set editable endpoints and authentication defaults. Manage models and voices in **AI Models** and the **Voice Library**.
6. Use **Product Source** to load approved tables and columns with a dedicated catalog account, map the fields, then verify and save. Use **Prompt Templates** to manage instructions available in the video wizard. **General Settings** holds budgets, media, video and render preferences, and **Configuration History** records changes.

## Script and Storyboard Generation

For a Phase 2.2 database, apply [the Phase 3.1 upgrade](database/upgrade_3_1.sql) with the schema installer account before using the new PHP files. Fresh databases use the full schema. Then apply [the history and usage upgrade](database/upgrade_3_1_history.sql). The upgrades keep existing keys, URLs, model IDs and templates. Open the saved script provider and select its compatible preset or configure its chat protocol in Advanced Settings.

1. Open **API Configuration**, review the Auvryn or custom compatible preset, and save the API URL, credentials and generation path. Add the model ID under **AI Models**. Review the provider's model documentation before changing its generation parameters.
2. **Test Connection** checks the saved model-list path with a GET request. It displays how many active Studio models were found. Providers without model discovery can validate model IDs when they receive a generation request.
3. In **Create Video**, enter the campaign objective and any audience, product, tone or message details. In Step 2, pick the provider, model and optional active template. Confirm **Generate** to send the brief. The provider may charge for generation.
4. Review the script and timed scenes. Edit, approve or regenerate the current draft in the wizard. Save or approve a draft to create a version in **Script History**. Reopen an earlier version there.


[Project requirements](docs/PROJECT_REQUIREMENTS.md) · [Development progress](docs/DEVELOPMENT_PROGRESS.md) · [Handover](docs/HANDOVER.md)

## Local workstation

Open [the local HTTPS portal](https://127.0.0.1:8463/). This installation uses a loopback-only Apache PHP 8.5 instance with a locally generated certificate. The owner can verify or trust the certificate at `~/creativeops-storage/https.crt`. The MySQL data directory is `/var/tmp/creativeops-studio-db-1000/mysql`. Preserve and back it up with the private configuration during operating-system cleanup.

Manage the local database and HTTPS server with a single script (existing data persists across restarts):

- Start: `~/creativeops-storage/start-local.sh` (or `~/creativeops-storage/start-local.sh start`)
- Status: `~/creativeops-storage/start-local.sh status`
- Stop: `~/creativeops-storage/start-local.sh stop`

Before generating, set both model token prices in INR per million tokens and a positive monthly budget. The app reserves an estimate before generation, checks any configured provider daily budget, and reconciles the estimate when the provider reports token usage. Requests with unavailable usage retain the reservation. Provider invoices can differ from these local estimates.
