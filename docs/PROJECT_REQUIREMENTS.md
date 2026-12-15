# Project Requirements

CreativeOps Studio is a private Core PHP workspace for AI-assisted marketing videos, with a vertical default for Reels and Shorts. Business branding is configurable independently of the Studio interface. Source databases and private media storage stay within their respective access boundaries.

## Phase 2.1 Foundation

- Administrator sign-in, session expiry, logout, profile changes and password changes. Initial administrator setup is a CLI operation.
- Administrator-managed provider URLs, keys, authentication methods, extra headers, model IDs, voices, pricing, budgets, prompts, branding, product portals, media preferences and video/render defaults.
- Editable starter rows for Auvryn Claude, Sarvam AI and Pixabay. Use the Auvryn URL and authentication instructions supplied for the account. Sarvam and Pixabay use their documented endpoints as prefilled defaults. [Sarvam text-to-speech REST API](https://docs.sarvam.ai/api/api-guides-tutorials/text-to-speech/rest-api) · [Pixabay API documentation](https://pixabay.com/api/docs/)
- Keep common fields visible, technical parameters under Advanced Settings, and model, voice and prompt configuration in their own sections. Compatible services can switch provider and product catalog through the UI. Maintain the existing mobile navigation, sidebar, sticky header and local assets.
- Campaign template types cover customer acquisition, partner recruitment, product promotion, brand awareness, problem and solution, festival campaigns and custom campaigns. Store writing instructions in the editable template records.
- The product account is SELECT-only and scoped to the approved product source. The Studio continues to work while that source is unavailable.

## Later Phases

- Add small provider-specific adapters as protocols require. When sending future HTTP requests, resolve and validate every A and AAAA address, pin a vetted public address for each request with TLS verification of the original hostname, and disable redirects and proxy use. Apply the same checks to any retrieved media URLs. The current foundation validates saved HTTPS configuration and performs no provider HTTP requests. [OWASP SSRF Prevention Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html)
- Implement AI script and storyboard generation, voice synthesis, authorized stock downloads, private media storage operations, persisted video projects and budget enforcement.
- Implement FFmpeg queue workers, cleanup and scheduled rendering appropriate for cPanel hosting with approximately 1 GB RAM and 1 CPU. Poster Studio, standalone Caption Studio and social publishing are outside Phase 2.1.
