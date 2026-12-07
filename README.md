# CubeReader — shared engine for Moodle

CubeReader is a self-hosted interactive language-reading toolkit developed for Cube.bg. This repository provides `local_cubereader`, the shared vocabulary, audio and authoring engine. The companion [`mod_cubereader`](https://github.com/basethic/moodle-mod_cubereader) provides a dedicated activity. Install the local engine first. Neither repository grants access to the private Cube.bg Moodle or TTS service.

## Status and scope

**0.5.0 alpha — private Community source review.** Imported from build 2026101603 with source-distribution changes. Declared minimum Moodle 4.5; a clean real-Moodle integration matrix is still required. Do not deploy this review over a production installation. The public release must receive its own tested release/build number. The current implementation supports English to Bulgarian and British English, CEFR A1–B2, not arbitrary languages.

- Context-bound vocabulary cards with IPA, translation, examples and optional phrase selection.
- Manual editorial review, cached results and preparation of missing vocabulary.
- Teacher-authorised JSON batch creation of up to 25 hidden activities and bounded optional background preparation (disabled by default).
- Export/import of pronunciation manifests and 24 kHz mono PCM16 WAV files, with versioned audio maps and manual listening QA.
- Independent AI configuration; optional inheritance from existing CubeAI settings for legacy installations.
- Native Page integration and the companion activity, with learner saved words and practice.

## Install on your own Moodle (staging)

1. Check your Moodle version and PHP requirements (including DOM, mbstring, cURL and ZIP). Clone/install this repository as `local/cubereader` under the Moodle web root (under `public/` for the split layout where applicable).
2. Install the companion activity under `mod/cubereader`. Complete Site administration > Notifications, purge caches, and verify permissions. Use a fresh test database. Do not overwrite or uninstall existing CubeReader content.
3. In Site administration > Plugins > Local plugins > CubeReader, select **Custom** (default for fresh installations). Supply your own HTTPS OpenAI-compatible chat-completions endpoint, API key and model. The adapter is currently designed for DeepSeek-style JSON responses. Set quotas and review Moodle's HTTP security policy. No AI calls are necessary for the text-only demo. Do not enable live lookup for learners until your privacy and cost policies are ready.
4. Add a CubeReader activity, paste your own English text and optionally upload narration/cover media. Prepare the cards, review language accuracy and optionally export TTS manifests. Activities start hidden; visibility is an explicit teacher decision.
5. For pronunciation generation, use your own instance of [Cube TTS MCP](https://github.com/basethic/cube-tts-mcp) or a compatible generator. Generate each manifest part separately and import the corresponding WAV ZIP. The published TTS source supports Emma, Isabella, George and Lewis. Additional legacy voice IDs in CubeReader require a compatible engine; select one of the four supported voices when using the public TTS server. No audio is sent to or produced by the Cube.bg server on behalf of external users.

The original synthetic "Library visit" Page demo contains five curated vocabulary cards and no bundled cover, narration or TTS files. Teachers may add their own media and prepare remaining cards. The old commercial pilot assets are excluded entirely.

## Privacy and safety

AI calls send selected words/phrases, nearby sentence context, CEFR and accent to the configured provider, not to Cube.bg by default. Keep keys server-side. Local data includes dictionary content, editorial user IDs, quota counters, batch status, pronunciation files and learner saved-word preferences. The privacy review adds context-scoped discovery, export, erasure and activity-deletion cleanup of saved vocabulary, including legacy orphaned preferences. These changes retain the existing preference storage and require real-Moodle integration validation before Marketplace submission. Do not claim production privacy certification. See SECURITY.md and PUBLICATION-CHECKLIST.md.

## Development

This repository includes PHP and browser regression fixtures. The initial CI checks syntax, XML and isolated PHP contracts; the browser suites require Playwright/RequireJS and additional fixtures. Full Moodle PHPUnit, database compatibility, backup/restore, roles and mobile/theme tests are separate release gates. Synthetic tones in the audio import tests are byte-level fixtures, not speech.

## License

GNU GPL v3 or later (see LICENSE). The shared engine and activity are open-source code; commercial course material, private credentials, user data and hosted services are not included. No paid upgrade or subscription is required by this source review; external AI services may charge the operator separately. Future paid services/add-ons are not part of this release.
