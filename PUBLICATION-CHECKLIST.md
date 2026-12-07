# Community source publication gates

Source: supplied CubeReader 0.5.0 alpha / build 2026101603 archives. The production plugins and data are unchanged. This branch is private until final review.

- [x] Retain the supplied GPL-3.0-or-later source license and both plugin component names/dependency.
- [x] Exclude historical private QA records and the embedded commercial story, cover, narration and pronunciation recordings. Replace the demo with original text/cards, and use generated synthetic WAVs only in tests.
- [x] Fresh settings use a custom provider; legacy explicit CubeAI inheritance is preserved. No API credentials, course DB or access to private services included.
- [x] Add source-only English/Bulgarian documentation, security policy and contribution guide.
- [ ] Verify CI results and inspect the complete imported tree/history; review third-party and generated AMD sources for provenance.
- [ ] Validate the new contextual saved-word Privacy API in real Moodle PHPUnit: metadata, user/context discovery, export, selective and all-user erasure, legacy orphan handling, and activity-deletion cleanup. Review external-provider disclosure and other privacy coverage. Source changes are in the private review branch; no production data migration.
- [ ] Test real installation/upgrade of both components on clean Moodle versions; confirm database compatibility and required PHP versions. Run Moodle PHPUnit, coding standards, PHP/JS checks and browser regression suites. Validate teacher/student/guest restrictions, backup/restore, activity deletion, task/cron limits, audio import security, mobile/theme/accessibility.
- [ ] Confirm compatibility of real export/import with the public four-voice TTS source. Other legacy voice IDs are not supplied by that edition.
- [ ] Set final release/build numbers and generate installable ZIPs after verification; publish both repos and submit dependency first as appropriate under current Moodle Marketplace requirements.
- [ ] Confirm owner approval of the public distribution and future commercial boundary. Keep optional paid services separate and compatible with the GPL rights of recipients.

No Moodle Marketplace approval or external adoption is claimed. This checklist is not a legal opinion, penetration test or a compatibility certification.
