# Contributing to FileWarden

The project is publishing the owner-approved 1.0.0-rc.2 prerelease after local validation. This phase freezes features and focuses on validation, documentation and justified fixes. Start with the [documentation index](docs/README.md), [scope](docs/specifications/requirements.md) and [stable gates](docs/checklist-stable.md).

## Before making a change

Read AGENTS.md and the maintainer's SUIVI.md in the source repository, then the architecture, permissions, security and approved branding references. Discuss functional changes before implementation. Each release publication requires explicit maintainer approval; rewriting tags or submitting to WordPress.org needs separate approval.

Keep patches focused. Never replace documents, reset keys, silently relax rights or convert shared tables as cleanup. Do not commit credentials, real user documents, database dumps, local tools, node_modules or build artifacts. Do not stage unrelated work, including a separate `site/` directory.

## Verification

Use the [testing guide](docs/testing.md). Run relevant syntax, PHPCS, unit/JS, catalog, documentation and installed-ZIP checks. Security-sensitive changes need negative authorization/CSRF, rollback and recovery scenarios as applicable. A reversible label/documentation change does not need artificial tests mirroring its text.

Record the version, exact archive and actual environment. Distinguish inherited Beta evidence from RC results, unexecuted checks and failures. Do not silence PCP security findings to obtain a clean report. The known remote PCP Performance interruption is indeterminate, not a pass.

## Translations and assets

Use literal gettext strings and the filewarden domain; follow [catalog maintenance](docs/languages.md). Preserve placeholders, plurals and French/English coverage. Official branding and supplied file icons must not be recreated, recolored or substituted without approval. Unknown extensions use the existing FILE fallback; artwork availability does not expand the strict upload allowlist.

Use public GitHub issues for ordinary bugs and proposed improvements, with synthetic examples. Suspected vulnerabilities must use [the private reporting policy](SECURITY.md).

## Review and provenance

Identify third-party code or artwork and include its redistribution notice in the patch. Submit only material you are entitled to contribute under the relevant terms. The maintainer reviews contributions and approves releases as described in [project governance](docs/GOVERNANCE.md).
