# Project Requirements

CreativeOps Studio is a private Core PHP workspace for AI-assisted marketing videos, with a vertical default for Reels and Shorts. Business branding is configurable independently of the Studio interface. Source databases and private media storage stay within their respective access boundaries.

## Phase 2.1 Foundation

- Administrator sign-in, session expiry, logout, profile changes and password changes. Initial administrator setup is a CLI operation.
- Administrator-managed provider URLs, keys, authentication methods, extra headers, model IDs, voices, pricing, budgets, prompts, branding, product portals, media preferences and video/render defaults.
- Editable starter rows for Auvryn Claude, Sarvam AI and Pixabay. Use the Auvryn URL and authentication instructions supplied for the account. Sarvam and Pixabay use their documented endpoints as prefilled defaults. [Sarvam text-to-speech REST API](https://docs.sarvam.ai/api/api-guides-tutorials/text-to-speech/rest-api) · [Pixabay API documentation](https://pixabay.com/api/docs/)
- Keep common fields visible, technical parameters under Advanced Settings, and model, voice and prompt configuration in their own sections. Compatible services can switch provider and product catalog through the UI. Maintain the existing mobile navigation, sidebar, sticky header and local assets.
- Campaign template types cover customer acquisition, partner recruitment, product promotion, brand awareness, problem and solution, festival campaigns and custom campaigns. Store writing instructions in the editable template records.
- The product account is SELECT-only and scoped to the approved product source. The Studio continues to work while that source is unavailable.

## Phase 2.2 Admin Workflows

- Use editable Auvryn Claude, Sarvam AI, Pixabay and custom provider presets. The Auvryn preset uses the published gateway origin and Messages path. Verify the account-supplied URL before entering credentials. [Auvryn gateway documentation](https://www.auvryn.online/) · [Sarvam text-to-speech REST API](https://docs.sarvam.ai/api/api-guides-tutorials/text-to-speech/rest-api) · [Pixabay API documentation](https://pixabay.com/api/docs/)
- Show stock video paths only for stock providers, and authentication names only for header or query authentication. Provide model and voice settings separately. Provider status reflects saved configuration and enabled state.
- Guide administrators through catalog connection, approved source, column mapping and a read-only preview. List objects based on direct, scoped SELECT grants.
- Create, edit, enable, disable and filter prompt templates. The video wizard offers active templates for its selected campaign and previews their instructions alongside manual script writing.
- Consume available configuration in the workspace now. Apply saved video defaults, branding, model and voice choices, product source, preferred media tab, budget display and render preference display. Provider transactions, API cost tracking and rendering are later phases.

## Phase 3.1 Script and Storyboard Generation

- Load the configured script provider, endpoint, authentication, timeout, model and token parameters before generating. The editable Auvryn preset uses the supplied gateway URL `https://auvryn.online/api/v1`, `/chat/completions` and Bearer authentication. The adapter also accepts compatible providers. [OpenAI chat completion protocol](https://developers.openai.com/api/reference/resources/chat/subresources/completions/methods/create)
- Require administrator sign-in, CSRF and explicit confirmation for generation. Each approval token can be used once. The connection test reads the provider model list using GET. Studio validates the selected model through that list when supported. If the list is unavailable because the provider lacks discovery, the explicitly authorized generation request lets the provider validate the model. [OpenAI models list protocol](https://developers.openai.com/api/reference/resources/models/methods/list)
- Check HTTPS and all returned IPs on every request, pin a public address with TLS hostname verification, disable redirects and proxies, and cap time and response size. Return sanitized failure messages to the wizard. [OWASP SSRF Prevention Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html)
- Generate an editable voiceover and timed scenes. The administrator controls the campaign type, objective, audience, language, tone, duration, optional catalog products, key message, benefits, call to action and additional instructions. Hindi, English and natural Hinglish are available. The duration and call to action initially come from saved defaults.
- Optional active templates must match the campaign category. Use `{{business_name}}`, `{{campaign_objective}}`, `{{target_audience}}`, `{{products}}`, `{{language}}`, `{{duration}}`, `{{benefits}}` and `{{call_to_action}}` in template instructions. Studio substitutes the campaign values before the request. The template editor lists every placeholder.

## Phases 3.2–3.3 Voiceover and Scene Media

- Turn a saved script version or manual narration into an explicitly approved voiceover. Keep previous audio and budget history when generating a new version.
- Build editable scenes from a storyboard or manual narration. Keep scene order, timing, related product references, selected voiceover, media choices, trim, fit and approvals available when the campaign is reopened.
- Offer product galleries, uploaded assets, approved reusable media, and Pixabay search from the scene picker. Use simple keyword and orientation preferences to guide manual selection. Preserve source and license information and keep stock distinct from real product photographs. [Pixabay API](https://pixabay.com/api/docs/) · [Content License](https://pixabay.com/service/license-summary/)
- Store binary assets outside public document roots. Stream selected files to validated private storage, enforce byte and disk quotas, and serve files through owner-authorized endpoints. Keep the product catalog SELECT-only.

## Later Phases

- Reuse the same DNS, public-address and TLS protections for future provider and media adapters. [OWASP SSRF Prevention Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html)
- Build an FFmpeg render manifest from the saved scene order, selected voiceover, media references, trims and crop or fit preferences.
- Implement FFmpeg queue workers, cleanup and scheduled rendering appropriate for cPanel hosting with approximately 1 GB RAM and 1 CPU. Poster Studio, standalone Caption Studio and social publishing are outside Phase 2.1.
