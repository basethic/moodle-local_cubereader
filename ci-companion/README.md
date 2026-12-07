# CubeReader — interactive reading activity for Moodle

`mod_cubereader` is the activity module for the CubeReader interactive reading toolkit developed for Cube.bg. It depends on [`local_cubereader`](https://github.com/basethic/moodle-local_cubereader) build 2026101603 or later, which must be installed first.

**0.5.0 alpha — private Community source review.** Declared minimum Moodle 4.5; the source import is not a verified production or Moodle Marketplace release. Test a new installation before upgrading any existing site.

## Features

- A native Moodle activity with teacher-provided English story text, optional cover and original narration.
- Click/tap words and phrases for contextual IPA, Bulgarian meanings, example sentences and optional pronunciation audio supplied by the local engine.
- Teacher review, saved words, practice and Moodle completion-on-view.
- Moodle File API, access capabilities and backup/restore implementations; real Moodle compatibility and privacy/backup testing remain release gates.

## Installation and use

1. On a staging Moodle, install the shared engine under `local/cubereader` (see its README for configuration and own-provider requirements).
2. Install this repository under `mod/cubereader`, relative to the Moodle web root (under `public/` for the split layout where applicable). Complete notifications and purge caches.
3. In a course, add a CubeReader activity. Enter your own text, choose A1–B2, English→Bulgarian and British English, and optionally upload your own narration/cover. Newly created activities start hidden.
4. Prepare/review the cards with the engine, generate/import audio using your own compatible TTS instance, then test as a learner and publish manually.

The activity does not offer access to the private Cube.bg Moodle or TTS service. It does not generate or transcribe the whole narration automatically. No proprietary course content, user records or credentials are included.

## License and development

GNU GPL v3 or later (LICENSE). See the shared engine repository for the complete QA, privacy and publication checklist. Future paid services are outside the scope of this source review. Report issues with synthetic reproductions; see SECURITY.md.
