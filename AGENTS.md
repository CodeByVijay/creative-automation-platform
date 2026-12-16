# AGENTS.md — CreativeOps Studio

Permanent instructions for all coding agents (Antigravity Gemini, Codex, etc.).

## 1. Architecture & Tech Stack
- **Core PHP only**: Direct URLs, simple `includes/` (`header.php`, `sidebar.php`, `mobile_nav.php`, `footer.php`, `functions.php`).
- **No frameworks**: Never introduce Laravel, Symfony, CodeIgniter, React, Vue, Angular, Tailwind CDN, Composer dependencies, Node.js build steps, or MVC/repository/service-layer abstractions.
- **Database**: MySQL via PDO prepared statements only.
- **Local Assets Only**: Bootstrap 5.3.3, Bootstrap Icons 1.11.3, and jQuery 3.7.1 are stored in `assets/vendor/`. Never add external CDN URLs.

## 2. Two-Database Rule
1. **Main DB (`$db`)**: CreativeOps Studio tables (users, settings, projects, scenes, render jobs, API config, usage logs).
2. **Product DB (`$productDb`)**: Strictly **read-only (`SELECT` only)** on existing product tables/views. Never modify, insert, update, delete, or duplicate the product master, and never access customer/order/payment tables.

## 3. Mobile-First UI/UX
- Primary users operate on mobile phones. Verify at 320px, 360px, 375px, 390px, 430px, 768px, 1024px, 1440px, and 1920px.
- Minimum `44px` touch targets, zero horizontal overflow, sticky bottom mobile nav (`< 992px`), collapsible desktop sidebar.

## 4. Security & Storage
- Keep application configuration (`config/private.php`) and operational storage (project-local `storage/` for sessions and logs) blocked from direct HTTP access via `.htaccess` and ignored in `.gitignore`. Store generated audio, downloaded stock assets and uploaded media outside all public document roots using the private `asset_storage_path` setting.
- Never hardcode credentials, API keys, or `localhost`/production URLs. Use `BASE_PATH` / `app_url()`.
- Never deploy, commit, push, or run paid API calls without explicit user approval.

## 5. Multi-Agent Continuity
- Inspect `docs/HANDOVER.md` and `docs/DEVELOPMENT_PROGRESS.md` before starting work.
- Update both files before finishing any phase or task.
- Do not rewrite existing working modules unnecessarily or expand scope (Poster/Caption Studios are future phases).

## 6. Dynamic Configuration
- Keep API providers, URLs, authentication, model and voice settings, prices, budgets, prompts, branding, product sources, media preferences and video/render defaults editable by administrators. Use seeded rows for initial defaults and compatible provider templates.
- Keep provider identity, service, API URL and credential entry on the primary form. Place relevant protocol fields under Advanced Settings. Keep model, voice and prompt editing in their own pages.
- Guard protected reads and POST handlers with `require_admin()`. Require CSRF on every state-changing browser request. Record configuration changes in the same transaction as the write, with field names only.
- Keep bootstrap database configuration and encryption keys in `config/private.php` protected from direct HTTP access (fail closed if `.htaccess` protection files are missing). Rotate encrypted values through approved tools or the admin UI. Never render existing credentials or put them in diagnostics.
- Validate external URLs on save. Before implementing outbound integrations, validate the resolved addresses at connection time, pin a vetted public address while verifying the original TLS hostname, and disable redirects and proxies. Use simple provider-specific adapters.
- Check the actual web PHP version and the hosting database authentication plugin. Reuse the isolated headless Chromium environment. Verify Apache denies sensitive paths over HTTP on the hosting configuration in use.
- Use the existing provider presets and show credential and service fields only when relevant. Keep provider enablement distinct from a live connection test.
- Keep catalog discovery and reads scoped to approved product objects with direct SELECT grants. Keep inspection credentials encrypted, short-lived, and bound to their connection.
- Keep model discovery read-only. Require an explicit, single-use approval for AI generation, and use disposable fixtures for verification without sending credentials or briefs to live providers.

## 7. Self-Explanatory Admin UI & Usability Standards (All Phases)
- Every configuration screen must be self-explanatory for a non-technical administrator with no prior knowledge of AI APIs or technical setup.
- Provide short, plain-language help text for every technical field, including recommended defaults, practical examples, and supported min/max ranges.
- Clearly distinguish required fields (`*`) from optional fields (`(Optional)`).
- Provide provider-specific and model-specific smart presets that populate editable recommended values without overwriting existing saved settings automatically.
- Use searchable dropdowns (bundled local Select2) wherever supported values are known instead of manual text entry.
- Include verified official provider documentation and API key creation links (never invent supported values, voice IDs, pricing, or capabilities).
- Keep Advanced Settings collapsed by default (`<details>`), expanding automatically only when a validation error occurs inside them.
- Provide a **Reset to Recommended Defaults** action with confirmation on configuration forms, without auto-saving or clearing saved credentials.
- Explain pricing units, budget limits, and expected API costs in plain language, and provide step-by-step setup guidance.

## 8. Notification, Alert & Validation Standards (All Phases)
- Use consistent Bootstrap 5 alerts, Bootstrap Icons, and `window.CreativeOps.toast()` / `window.CreativeOps.renderAlert()` across all pages:
  - **Errors**: Red `alert-danger` with `bi-x-circle-fill`, a clear heading, and an actionable message.
  - **Warnings**: Amber `alert-warning` with `bi-exclamation-triangle-fill`.
  - **Success**: Green `alert-success` with `bi-check-circle-fill`.
  - **Information**: Blue `alert-info` with `bi-info-circle-fill`.
  - **Processing**: `spinner-border spinner-border-sm` with clear status text and disabled trigger button.
- Display field validation errors directly below the relevant field (`is-invalid` + `.invalid-feedback`), open collapsed `<details>` when needed, and scroll to or focus the first error.
- Keep important errors visible until resolved or dismissed (never toast-only), keep modal errors visible inside the modal without closing it, and never display success when a backend request fails.

## 7. Simple Deployment
- Support standard cPanel shared hosting (PHP 8.3+, MySQL 8.x, Apache) without custom Apache instances, custom ports, Node.js, Composer, or mandatory SSH/environment variables.
- Use `config/private.php` (with `config/private.sample.php` as template) and project-local `storage/`. Automatically generate and persist `encryption_key` during initial setup if missing (never regenerate an existing key), while preserving optional legacy fallback for existing installations.
- Keep `setup.php` restricted to when no administrator exists and require a private one-time `install_token`; permanently disable web setup once an administrator is created.

## 9. Permanent Creative Workspace UI Standards & Future AI Auto Create Workflow
- All future modules and UI updates must follow the visual-first Creative Studio design system in `assets/css/app.css` and `docs/UI_GUIDELINES.md`: visual choice cards (`.co-choice-card`, `.co-mode-card`), suggestion and product chips (`.co-chip-btn`, `.co-product-chip`), compact storyboard cards (`.co-scene-card`), visual voice cards (`.co-voice-card`), horizontal timeline clips (`.co-timeline-clip`), and progressive disclosure of technical settings under `<details>`.
- Never fabricate AI recommendations, scene purposes, audio waveforms, completed renders, or fake statistics. Unassigned AI slots must clearly state their pending/unassigned status.
- **Future AI Auto Create Workflow**: `Campaign Brief → Generate, Enter or Select Script → Review & Approve Script (Mandatory Human Approval) → Automatic Voiceover Generation → Automatic Scene Planning → Smart Product and Stock Media Selection → Automatic Branding, Subtitles and Timeline Preparation → Final Video Review (Mandatory Human Approval) → Render and Download MP4`.
  - Permanent AI Auto Create UI/UX requirements:
    - **Flexible Script Sources**: Support `Generate Script with AI (Recommended)`, `Use My Own Script` (Hindi/English/Hinglish without automatic rewriting), and `Use Saved Script` (searchable Script Library version selector + preview, editing as a new copy without overwriting the original saved version), preserving all entered campaign fields across switches.
    - **Mandatory Script Review & Approval**: Every script regardless of source must pass through `#autoScriptReviewPanel` before paid voiceover or media automation. Editing an approved script must trigger a `Re-approval Required` state listing affected downstream assets (voiceover, scene timing, subtitles, media planning) without silently deleting assets or triggering paid API calls.
    - **Provider Failure & Manual Fallback**: Never design around a single AI provider or auto-switch paid providers without user approval; preserve brief/script on error and offer `Retry`, `Use My Own Script`, and `Use Saved Script`, with future local rule-based scene planning support.
    - **Dynamic Defaults**: Load default video duration (e.g., `35s`), typical range, brand settings, and active provider/model defaults from the database—never hardcode them.
  - Backend integration points for Codex:
    1. **AI Auto Create Orchestrator (`videos/create.php`, `assets/js/auto-create.js`)**: Consume `#aiAutoCreatePanel` brief inputs, selected script source (`ai` / `manual` / `saved`), and mandatory `#reviewApproveBtn` approval gate to pause before paid voiceover/media steps and then automate Steps 4–7.
    2. **AI Creative Director & Local Rule-Based Fallback**: Populate scene purpose labels (`Hook`, `Problem`, `Product Introduction`, `Product Usage`, `Benefits`, `Emotional Connection`, `Call to Action`), support future quick script improvement chips (`#reviewQuickImproveChips` + `#reviewCustomRewritePrompt`), and provide local rule-based scene planning for manual/saved scripts when AI is unavailable.
    3. **Smart Media Selection**: Populate recommended media source (`Actual Product Gallery`, `Stock Video`, `Stock Image`, `Approved Media Library`, `Uploaded Media`), recommendation reason, and suggested English search keywords per scene, and wire `#autoSelectMediaBtn`.
    4. **Audio Waveform & FFmpeg Rendering (Phase 4.1)**: Preserve measured audio peaks, server-verified Final Video Review, immutable snapshots, CLI-only FFmpeg processing and owner-authorized playback. Future automation must use the same final human approval before enqueueing.
- Keep Phase 4.1 MP4s, thumbnails, music and render working files under private asset storage. Maintain one worker per shared-hosting account by default. Use only validated local sources during rendering, and preserve retained source references and prior completed exports.

- Preserve the licensed static Noto font bundle in `assets/fonts/render/` and pass its private per-job copy to libass with complex shaping. Keep custom FFmpeg, FFprobe and optional QRencode executables within trusted directories registered in the private configuration shared by web PHP and CLI.
