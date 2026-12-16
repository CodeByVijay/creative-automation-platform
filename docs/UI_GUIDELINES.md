# UI Guidelines — CreativeOps Studio

## Design Tokens (`assets/css/app.css`)
- **Primary Navy**: `--co-primary: #1E3A8A`
- **Indigo Accent**: `--co-indigo: #4F46E5` (`--co-indigo-soft: #EEF2FF`)
- **Background / Surface**: `--co-bg: #F8FAFC`, `--co-surface: #FFFFFF`, `--co-border: #E2E8F0`
- **Typography**: System font stack (`-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, ...`)
- **Radius**: `--co-radius-sm: 8px`, `--co-radius-md: 12px`, `--co-radius-lg: 16px`

## Layout & Navigation
- **Desktop (`>= 992px`)**: Full-height fixed shell (`height: 100vh; overflow: hidden`) with fixed topbar, collapsible dark slate-navy sidebar (`248px` expanded, `72px` collapsed, state persisted in `localStorage`, Bootstrap tooltips on collapsed icons), independently scrollable `.co-sidebar-nav`, anchored `.co-sidebar-footer` (`My Profile`, `Logout`), and independently scrollable `.co-main-scroll`.
- **Mobile (`< 992px`)**: Sticky mobile header + Bootstrap Offcanvas drawer + fixed bottom navigation (`Dashboard`, `Create`, `Projects`, `Libraries`, `More`) with `env(safe-area-inset-bottom)` support.
- **Touch Targets**: Minimum `44px` height on mobile buttons, inputs, selects, and navigation items.

## Reusable Components
- `render_empty_state()` in `includes/functions.php` for compact, action-oriented zero-data states.
- `window.CreativeOps.toast(message, type)` in `assets/js/app.js` for non-blocking feedback.
- `.co-phone-preview` for `9:16` (`1080×1920`) vertical video frame preview (persistent on desktop, collapsible on mobile).

## Configuration Forms

- Keep provider name, service, API URL and key visible when applicable. Group endpoint paths, headers, request behavior and optional cost controls under Advanced Settings.
- Show whether a credential is stored with a generic mask. Leave sensitive inputs blank during editing. Keep the save and logout controls at least 44px tall on mobile.
- Use inline validation feedback and saved-change notifications. Keep model, voice, brand, product and prompt forms in their existing library or administration context.
- Show catalog connection, approved source, column mapping, and saved preview in workflow order. Preserve the connection during mapping without refilling the password field.
- Presets populate editable common fields and compatible technical defaults. Keep security-sensitive input fields blank on validation errors.
- **Self-Explanatory Configuration Rules**:
  - Every technical field must include concise help text with recommended defaults, practical examples, and supported min/max limits.
  - Clearly label required (`*`) vs. `(Optional)` fields and collapse Advanced Settings by default (`<details>`).
  - Provide searchable dropdowns (local Select2) wherever supported values are known, plus verified official documentation and API key creation links.
  - Provide smart presets and a **Reset to Recommended Defaults** button (with confirmation) that never overwrites saved settings without user action.
  - Explain pricing units (per 1M tokens, per 1K characters, per request), budget limits, and expected API costs in plain language, with step-by-step setup guidance.

## Notification, Alert & Validation Standards
- **Consistent Alert Hierarchy**: Use `settings_alert()` in PHP and `window.CreativeOps.renderAlert()` in JS so every error (`alert-danger` + `bi-x-circle-fill`), warning (`alert-warning` + `bi-exclamation-triangle-fill`), success (`alert-success` + `bi-check-circle-fill`), info (`alert-info` + `bi-info-circle-fill`), and processing state (`spinner-border spinner-border-sm`) has an icon, clear heading, and actionable guidance.
- **Inline Validation & Focus**: Show field errors directly below invalid inputs, expand collapsed `<details>` containing errors, and scroll to/focus the active error.
- **Persistence & Modal Safety**: Keep important errors visible until resolved or dismissed (do not rely solely on auto-hiding toasts), keep modal errors inside the modal without closing it, and only show success after confirmed backend completion.


## Creative Studio Workspace Standards (v0.3+)
- **Visual-First Creation**: Prefer visual selection cards (`.co-mode-card`, `.co-choice-card`, `.co-voice-card`), clickable suggestion chips (`.co-chip-btn`), and thumbnail pickers (`.co-product-pick-row`, `.co-product-chip`) over dense form tables.
- **Two Creation Modes**: `videos/create.php` offers **AI Auto Create (Recommended)** for non-technical users and **Manual Studio** for step-by-step control.
- **Compact Storyboard & Timeline**: Step 2 uses `.co-scene-card` with expandable `<details>` for visual direction and keywords; Step 4 uses `.co-timeline-shell` / `.co-timeline-track` with proportional `.co-timeline-clip` thumbnails and collapsible scene details.
- **Honest State Representation**: Never display fake waveforms, fake AI recommendations, fake render progress, fake AI rewriting, or hardcoded brand data. Wizard step completion (`.co-step-pill.is-done`) and AI Auto Create workflow progress (`#autoWorkflowList`) must reflect actual saved/entered completion state (`Pending`, `Processing`, `Awaiting Approval`, `Completed`, `Failed`, `Action Required`).
- **AI Auto Create Standards (v0.3.1+)**:
  - **Flexible Script Sources**: Provide `Generate with AI`, `Use My Own Script` (supporting Hindi, English, Hinglish without auto-rewriting), and `Use Saved Script` (searchable Select2 version picker + preview, editing as a new working copy). Preserve all campaign brief values across switches.
  - **Mandatory Human Gates**: Enforce `#autoScriptReviewPanel` (Script Review & Approval) before paid voiceover/media steps, and Final Video Review before rendering.
  - **Safe Revisions & Provider Fallback**: Editing an approved script must show `Re-approval Required` and affected downstream assets without deleting assets or triggering paid calls. Provider errors must preserve brief/script and offer Retry, Manual, and Saved fallbacks.
- **Future AI Auto Create Pipeline**: `Campaign Brief → Generate, Enter or Select Script → Review & Approve Script (Human Gate) → Automatic Voiceover → Automatic Scene Planning → Smart Media Selection → Branding & Subtitles → Final Video Review (Human Gate) → Render & Download MP4`.

## Phase 4.1 Render Review

- The Step 5 browser preview displays basic composition. Save branding and audio before final approval. Timing adjustments and the final resolution appear in the server-verified dialog.
- Keep server validation failures visible in the scheduling dialog with a link to the affected step. Render Now, Render Overnight and Choose Date and Time share the explicit approval checkbox.
- Treat queued, scheduled and active jobs as separate states. Show percentage only from worker progress or completed processing milestones. Stop polling at terminal states. Use real thumbnails and authenticated playback and download links for available videos.
- The waveform displays peaks measured from the selected audio file. Sources without samples retain the voiceover label.
