# Mandatory repository instructions — Brendy:CMS

Read and follow the root [AGENTS.md](../AGENTS.md), especially **OBVEZNO PRAVILO — isključivo prezentacijski white-label razvoj**. This rule takes precedence over earlier native-replacement requests.

- Work on branding, Croatian UI labels, design, layout, navigation, responsive/accessibility improvements, and the bundled default theme only. Tests and documentation may support those changes.
- Preserve WordPress theme/plugin compatibility and all underlying execution contracts, including API, hooks, database, permissions, updates, installer, editor, recovery, selectors and third-party package source.
- Remove only unnecessary visual/promotional elements. Preserve essential settings, security notices, legal credits and compatible advanced workflows.
- Do not implement new functional engines or change business logic. The owner explicitly authorizes restoration of modified core files to official upstream bytes and relocation of branding to standard extension points.
- Review every diff for this scope, test actual classic/block/child themes and plugins, preserve all user data and GPL notices, and require successful latest-head CI. Maintain the single active PR policy.
- All 27 production criteria remain acceptance gates; they do not authorize changes outside this scope. Report blockers rather than claiming unsupported compatibility or publishing an unverified stable release.

- Official WordPress core must remain byte-identical to the matching official version and locale; verify against an independently obtained official distribution, not solely the internal manifest. Preserve standard activation, multisite, authentication and update paths.
- Every completed verified development cycle must publish a new SemVer GitHub release with installation ZIP, SHA-256, changelog, release notes and checked assets. Prerelease until all 27 criteria pass; never overwrite tags or publish failing builds. Verify latest-head CI and post-merge main CI before publishing. Release write permissions are restricted to the release job.

- Follow the latest owner mandate in AGENTS.md: full original Brendy design system, optional unmodified WooCommerce as Brendy:Shop, Brendy:Starter as the sole default theme, no mandatory private Sibeling distribution or CI dependency, optional local verification using an owner-supplied ZIP without extra CI credentials, compatible aliases, root layout migration, verified package provenance, archive cleanup, real theme/plugin acceptance, marketing screenshots and mandatory verified releases. This explicitly permits compatible distribution integration, but never changes upstream core or vendor code for branding.
