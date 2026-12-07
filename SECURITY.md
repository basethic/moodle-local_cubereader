# Security and deployment scope

CubeReader is self-hosted Moodle software, not a hosted API. Use your own Moodle installation, AI provider credentials and optional TTS generator. No Cube.bg credentials, course database, learner data or hosted compute are included or offered.

This is an alpha source review based on the 0.5.0 baseline. Test installation, roles, Privacy API, file access, backup/restore and mobile accessibility on staging before production. Configure HTTPS and Moodle's HTTP security/blocked-host settings. Keep API keys server-side; never include keys in issue reports. AI processing can send the selected word or phrase and nearby story sentences to the configured external provider; do not enable processing of personal or confidential text unless you have an appropriate policy and lawful basis. Generated cards and speech need human review. Keep background preparation disabled until cron and resource limits have been validated.

Report security issues privately to the maintainer; omit keys, learner details, and production URLs. For ordinary bugs use GitHub Issues with a synthetic reproduction.
