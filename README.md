# CreativeOps Studio

CreativeOps Studio is a private, mobile-first Core PHP workspace for marketing videos. The campaign wizard supports AI scripts, editable storyboards, independent voiceover generation, and Phase 3.3 scene media planning. The workspace also includes administrator authentication, a read-only catalog, and saved provider, model and prompt configuration.

## Requirements

- Apache over HTTPS (with `AllowOverride All` / `.htaccess` enabled) and an actively supported PHP 8.x (8.3+) hosting runtime with PDO MySQL, cURL, Sodium, mbstring, sessions and OpenSSL/DNS functions. The application also retains PHP 7.3 syntax compatibility.
- MySQL 8.x or MariaDB 10.11. Use a dedicated Studio database and a separate read-only product account.
- Bootstrap 5.3.3, Bootstrap Icons 1.11.3 and jQuery 3.7.1 are bundled locally.

## Phase 3.3 scene media

### Prepare private storage and upgrade

1. Back up the Studio database, `config/private.php` and existing `storage/voiceovers/`. Keep the current encryption key. Pause new voice generation while you make the final audio copy.
2. In cPanel File Manager, create a private directory in your account’s home directory outside `public_html` and all subdomain document roots. Give the PHP account read/write access. Use a private directory such as `/home/CPANEL_USER/creativeops-assets` with owner-only access and set `'asset_storage_path' => '/home/CPANEL_USER/creativeops-assets'` in `config/private.php`. The application creates `media/` and `voiceovers/` there as needed. Project-local `storage/` still holds sessions and logs under the existing Apache rules.
3. **Existing voiceovers.** Copy the contents of the old `storage/voiceovers/` into `voiceovers/` within the configured private directory. Preserve the existing filenames and keep the originals during verification. If CLI is available, `php database/copy_voiceover_files.php --copy` copies only ready records, verifies size and SHA-256, and leaves existing files and database references in place. Run the command again without `--copy` to check the copied files. Without CLI, compare file counts and sizes and play representative clips after publishing. Keep the old copy for rollback until the operator separately archives it outside the document root.
4. In phpMyAdmin, import [database/upgrade_3_3.sql](database/upgrade_3_3.sql) into the Studio database after the 3.2 upgrade and before publishing the updated app. For fresh installs import [database/schema.sql](database/schema.sql) only. Give the Studio web account read/write access to the five new tables. The web account needs DELETE on `media_assets`, `campaign_media_scenes`, and `stock_search_cache`.
5. Verify the actual HTTPS site uses PHP 8.3 or later with Fileinfo. Confirm old voiceovers still play and download, direct requests into project storage return HTTP 403, and the external directory has no URL or Apache alias. Test a seek in a private MP4 and a signed-out request to its playback URL. Configure FFprobe on the PHP account’s executable path to enable H.264 MP4 uploads and downloads.

### Configure and test Pixabay

1. Open **Settings → API Configuration → Pixabay → Configure**, or add a provider and apply the **Pixabay** preset. On upgraded rows, the preset enables **Pixabay-compatible REST**. Keep the official HTTPS base URL, image path `/api/`, video path `/api/videos/`, and query parameter `key` for Pixabay. Enter an authorized key and enable the provider.
2. In **Advanced Settings**, review the default language, Safe Search, stock media type, sort order, category, orientation, minimum image and video dimensions, results per page, download timeout, result caching, request rate, and per-provider storage and download limits. Set the general request timeout for search. Keep Pixabay’s 24-hour cache default when search results contain time-limited preview URLs. For compatible gateways, configure the exact allowed preview and download hosts. [Pixabay API reference](https://pixabay.com/api/docs/)
3. In **General Settings**, review the workspace file and storage quotas, preferred media source, and whether to de-prioritize recent or already used assets. In **Create Video**, enter manual narration or open a saved campaign. If a generated voiceover exists, select it in Step 3 so the media timeline can show its actual duration.
4. Open **Step 4 → Scene Media**. Review the initial scenes, enter narration and visual details, add keywords, and choose related catalog products. **Find Media** opens one scene’s picker. **Find Media for All Scenes** requests suggestions within the provider’s batch and rate limits. Open each scene to review the results.
5. Inspect **Product Media**, **Stock Videos**, **Stock Images**, or **My Media**. Try previewing a video, selecting a product photo, explicitly saving a stock result, and uploading an image. Set crop or fit and any video trim points, approve the scene assignment if ready, and choose **Save Media Plan**. Refresh the campaign to confirm the saved order and selections. Reuse a stored asset in a second campaign, and verify the library blocks deletion while any saved scene references it.
6. Check **API Usage & Costs → Stock and Media Activity** for search outcomes, cache hits, downloads, and reuse. Stock operations are tracked separately from billable generation. Inspect source credits and applicable license before using stock in a campaign. [Pixabay Content License](https://pixabay.com/service/license-summary/) · [Terms of Service](https://pixabay.com/service/terms/)

Product media uses the configured read-only gallery mapping. A selected product image is copied from its public HTTPS URL. The stock picker uses temporary search previews and stores final selections privately. JPEG, PNG and WebP uploads use content, size and dimension checks. MP4 requires FFprobe and H.264 for browser playback. Scene timing is editable and compared with the selected audio and video duration. Saved trim and fit settings provide instructions for the rendering phase.

## Phase 3.2 voiceover

### Upgrade an existing installation

1. Back up the Studio database, `config/private.php`, and private `storage/`. Keep the existing encryption key with the backup.
2. Select the **Studio database** in phpMyAdmin and import [database/upgrade_3_2.sql](database/upgrade_3_2.sql) before publishing the PHP files. Older installs need the [Phase 3.1 configuration](database/upgrade_3_1.sql) and [script history](database/upgrade_3_1_history.sql) upgrades first. Fresh installs use `database/schema.sql`.
3. If you grant table-level permissions, give the Studio web account `SELECT`, `INSERT`, and `UPDATE` on `voiceover_generations`. Ensure the PHP account can write project-local `storage/`.
4. Verify PHP 8.3+ and database connectivity through the deployed HTTPS site. Verify Apache returns HTTP 403 for `/storage/.htaccess`, `/config/private.php`, and `/database/upgrade_3_2.sql` relative to the application URL. Follow the Phase 3.3 storage instructions above for the external voiceover directory.

### Configure and test Sarvam

1. Open **Settings → API Configuration → Sarvam AI → Configure**, or use **Add Provider → Sarvam AI** if you need a new account. Apply the Sarvam preset on the edit page to set the protocol on an upgraded installation. Enter your subscription key and enable the provider. Review **Advanced Settings** for the `/text-to-speech` path, the Sarvam-compatible REST protocol, the `api-subscription-key` header, and an optional daily budget.
2. Open **Voice Library → Add Voice** and choose the enabled provider. Use **Shubh · Hinglish Ads** for code-mixed narration, **Ritu · Hindi Customer Care** for Hindi, or **Simran · English Sales** for English. The library also includes a female Hinglish preset. Save one row per model, speaker and language combination. To use Bulbul v3, select that model and copy a short speaker ID such as `ritu` from its catalog.
3. In **Advanced Settings**, review the preset rate of ₹2 per 1,000 characters for Bulbul v4 Flash pay-as-you-go, WAV at 44.1 kHz, character limit, and preview sample. Adjust pricing to the actual account tier and model. An explicit voice price takes priority over a provider fallback priced in `per 1K chars`. Configure both pitch or temperature limits to offer that control in the wizard. Choose **Use this provider, model and voice as the wizard default** on the preferred profile. [Sarvam REST reference](https://docs.sarvam.ai/api-reference/text-to-speech/convert) · [Voice selection guide](https://docs.sarvam.ai/api/api-guides-tutorials/text-to-speech/how-to/change-the-speaker-voice) · [Sarvam pricing](https://docs.sarvam.ai/api/getting-started/pricing)
4. In **Settings → General Settings**, confirm the monthly API budget and default video duration. Open **Create Video → Voiceover**. Enter manual text, or select **Saved script**, choose a version, and press **Load**. You can also open a campaign directly from **Script History → Voiceover**. Edit the narration as needed.
5. Choose **Preview Voice**, review the displayed character count and calculated estimate, and confirm the request once. Play the short clip. Choose **Generate Voiceover**, review and confirm its separate estimate, then play or download the full clip. **Select Voiceover** makes the clip available to the campaign’s next step. **Regenerate** loads a previous attempt’s text and controls so you can make a new version.
6. Open **Settings → API Usage & Costs** to check the separate preview and voiceover entries. A 525-character request at ₹2 per 1,000 characters estimates ₹1.05. Studio calculates these amounts from submitted Unicode characters. Use the provider account to verify invoiced charges.

WAV works on shared hosts with PHP alone. Studio uses FFprobe when available and requires it for MP3 duration verification. The adapter sends one REST request per approval, up to the configured character limit and Sarvam’s 2,500-character REST ceiling. Current versions store voiceovers under the configured external asset directory. The authenticated audio endpoint serves playable ranges and downloads to the owning administrator.

## Fresh Installation (cPanel / Standard Shared Hosting)

1. **Deploy code**: Upload the project directory to your subdomain root (e.g. `~/studio.example.com/`) or a subdirectory (e.g. `~/public_html/creativeops-studio/`).
2. **Create database & user**: In cPanel MySQL Databases, create a `utf8mb4` database and a dedicated database user with `SELECT`, `INSERT`, `UPDATE`, and `DELETE` on `login_attempts` (or standard table data privileges).
3. **Import schema**: Import `database/schema.sql` into the empty database via phpMyAdmin or MySQL CLI. No upgrade scripts are needed for fresh installations.
4. **Create `config/private.php`**: Copy `config/private.sample.php` to `config/private.php` (permissions `0600`) inside the project directory:
   ```php
   <?php
   if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
       http_response_code(403);
       exit('Forbidden');
   }

   return [
       'database' => [
           'host' => '127.0.0.1',
           'port' => 3306,
           'name' => 'your_db_name',
           'username' => 'your_db_user',
           'password' => 'your_db_password',
       ],
       'asset_storage_path' => '/home/CPANEL_USER/creativeops-assets',
       // Leave empty for automatic generation during initial setup (setup.php).
       'encryption_key' => '',
       // One-time token for web-based first-time admin setup (at least 16 chars).
       'install_token' => 'YOUR_ONE_TIME_INSTALL_TOKEN',
   ];
   ```
5. **First-time administrator setup**: Create the [external asset directory](#prepare-private-storage-and-upgrade) and make it writable by PHP. Open your application URL in a browser. If no administrator exists, `setup.php` validates PHP, extensions, `.htaccess` HTTP protection, database connectivity, tables, and the external asset directory, automatically generates and persists `encryption_key` if missing, and lets you create the first administrator using your `install_token`. Web setup is permanently disabled once an administrator exists. (CLI provisioning via `php database/create_admin.php ADMIN_EMAIL "Administrator Name"` is also supported.)
6. **Verify security & configure**: Confirm sensitive paths (`config/`, `storage/`, `database/`, `includes/`, `docs/`, `integrations/`) return HTTP `403`/`404`, sign in over HTTPS, and configure providers, models, voices, branding, and product sources from the admin panel.

## Server Migration

Back up and move the project, database and private assets together.

1. Copy the project directory with `config/private.php` and `storage/`, and copy the external assets to a directory outside the new host’s document roots.
2. **Import the database backup** into the target MySQL database.
3. Update database credentials and `asset_storage_path` in `config/private.php` for the new host. **Keep `encryption_key` unchanged** so all existing encrypted provider keys and product credentials remain readable.
4. **Verify HTTP access restrictions** on the new host (`config/`, `storage/`, `database/`, `includes/`, `docs/` must return `403`/`404`).

## Migrating from Legacy External Configuration

If an existing installation previously stored configuration outside the project directory (e.g. `~/creativeops-storage/secrets/config.php` or `CREATIVEOPS_CONFIG_FILE`), copy that file to `config/private.php` inside the project directory **keeping the exact same `encryption_key`**. All existing encrypted credentials in the database will continue to decrypt without modification.

## Product Source upgrade

Back up the Studio database and preserve the existing `config/private.php` and encryption key. Before uploading the updated PHP files, import [database/upgrade_product_source_drafts.sql](database/upgrade_product_source_drafts.sql) into the **Studio database**. If `product_source_config.relation_config` is absent, first apply [database/upgrade_product_relations.sql](database/upgrade_product_relations.sql). The web account needs `SELECT`, `INSERT` and `UPDATE` on the new Studio table. Continue using the scoped read-only product account.

In **Product Source**, test a saved connection with the password field blank or connect a new read-only account. Save table selections, relationships and mappings as you work. Sign in again to resume the draft, preview the product rows, and use **Verify and Save** to activate the source. The Product Library uses the last verified configuration while you edit a draft.

## Script and Storyboard Generation

For a Phase 2.2 database, apply [the Phase 3.1 upgrade](database/upgrade_3_1.sql) with the schema installer account before using the new PHP files. Fresh databases use the full schema. Then apply [the history and usage upgrade](database/upgrade_3_1_history.sql). The upgrades keep existing keys, URLs, model IDs and templates. Open the saved script provider and select its compatible preset or configure its chat protocol in Advanced Settings.

1. Open **API Configuration**, review the Auvryn or custom compatible preset, and save the API URL, credentials and generation path. If the script provider offers an OpenAI-compatible model list, save its **Model List Path** in **Advanced Settings**.
2. Open **Configure** and select **Test Connection**. Studio checks the saved model-list path with a read-only GET and shows the available model count or a connection error. Follow **View Available Models** or open **AI Models → Add Model**, select the provider, and use **Fetch Models** to refresh the catalog. Search by name or ID. One selection fills in the editable model ID and display name. Select several models to import them with the same form settings. The list reports imported, skipped and failed counts. You can also enter the model ID and display name manually.
3. In **Create Video**, enter the campaign objective and any audience, product, tone or message details. In Step 2, pick the provider, model and optional active template. Confirm **Generate** to send the brief. The provider may charge for generation.
4. Review the script and timed scenes. Edit, approve or regenerate the current draft in the wizard. Save or approve a draft to create a version in **Script History**. Reopen an earlier version there.

Before generating, set both model token prices in INR per million tokens and a positive monthly budget. The app reserves an estimate before generation, checks any configured provider daily budget, and reconciles the estimate when the provider reports token usage. Requests with unavailable usage retain the reservation. Provider invoices can differ from these local estimates.

[Project requirements](docs/PROJECT_REQUIREMENTS.md) · [Development progress](docs/DEVELOPMENT_PROGRESS.md) · [Handover](docs/HANDOVER.md)
