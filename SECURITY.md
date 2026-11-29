# Security policy

FileWarden 1.0.0-rc.2 is a Release Candidate, with GitHub publication approved by the maintainer. The project has no stable release yet. No stable version, independent security certification or universal hosting acceptance is claimed.

## Report a vulnerability privately

Use [GitHub private vulnerability reporting](https://github.com/MikaPST/filewarden/security/advisories/new), or open the repository's Security → Advisories page and choose Report a vulnerability. This feature was enabled and verified on 29 November 2026 at the owner's request. No test report was submitted.

Provide the affected version, environment, steps to reproduce, expected/observed behavior and impact, using synthetic files and minimal redacted evidence. Do not publish exploit details in public issues or include live credentials, session cookies, nonces, encryption keys, passwords or personal documents.

Maintainer: Michaël PASTOR (GitHub MikaPST). The maintainer will review and coordinate remediation/disclosure through the private report. No response-time or long-term-support SLA is promised at this stage. If the private form becomes unavailable, do not post a sensitive proof publicly; the reporting channel must be restored before a stable launch.

## Supported scope

Security reports are accepted for the latest public prerelease and the RC under preparation. Older development snapshots are historical and have no separate maintenance commitment. Recheck the supported-version policy when publishing a stable release.

Private storage is fail closed, but a server or administrative account compromise can expose files and keys. A preview is not DRM. An operator must validate HTTPS/storage isolation, backups and recovery on the deployment host. See [the security model](docs/security.md), [backup procedure](docs/backup.md) and [stable validation gates](docs/checklist-stable.md).
