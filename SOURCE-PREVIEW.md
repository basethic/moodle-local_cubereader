# CubeReader Community — source preview, 2026-12-07

Based on the original 0.5.0 alpha (build 2026101603). The two cooperating GPL-3.0-or-later Moodle plugins provide contextual English-to-Bulgarian vocabulary, IPA, examples, saved words, practice, teacher review and optional imported pronunciation audio. Install both on your own staging Moodle; no Cube.bg hosted service, credentials, learner data or commercial lessons are supplied.

## Verified evidence

- The private source import excluded the commercial pilot story, cover and narration and embedded pronunciation recordings. A synthetic text-only example and test fixtures were retained or substituted.
- Paired Moodle 4.5.17 and 5.3.2 environments initialized successfully on PHP 8.3 and PostgreSQL 17. Each passed six tests and 35 assertions, covering the scoped activity lifecycle, permissions, source and saved-vocabulary privacy behavior. Moodle 5.3 reported two PHPUnit deprecations and two notices; no failures.
- Integration run: https://github.com/basethic/moodle-local_cubereader/actions/runs/47895625176
- The tested saved-word privacy fix was merged in https://github.com/basethic/moodle-local_cubereader/pull/1. Relevant runtime and test blob hashes matched the successful paired integration snapshot.
- Isolated PHP and source contracts passed. Four isolated Chromium practice fixtures passed previously (desktop and mobile; source and compiled AMD). These fixtures simulate Moodle/AJAX/audio.
- External AI provider configuration is operator-managed. Optional legacy CubeAI inheritance is not required for fresh installations. Generated language and audio require human review.

## Limitations and future release gates

This is an experimental source preview, not a separately versioned stable installation release, production-upgrade recommendation, security certification or Marketplace approval. The production Cube.bg plugins were not changed. The full backup/restore round-trip, comprehensive security and privacy review, third-party notices and generated AMD provenance, other database/platform combinations, real Moodle theme/accessibility/mobile-app behavior, cron/load testing and real TTS export-to-synthesis-to-import remain unverified. Use synthetic data and separate staging credentials; keep automatic generation disabled until appropriate checks and policies are in place. Course text sent to an AI provider may itself contain sensitive information.

The GPL code is independently installable in the sense that it does not grant or require access to the private Cube.bg service. Each operator uses their own infrastructure and credentials. Future paid offerings are not included. Commercial distribution must respect recipients' GPL rights. No claims of external adoption or approval from any sponsorship program are made.

The integration-only branch contains the companion fixture snapshot and is not intended for deployment or merging.
