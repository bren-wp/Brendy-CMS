# Mandatory repository instructions — Brendy:CMS

Read and follow the root [AGENTS.md](../AGENTS.md), especially **OBVEZNO PRAVILO — isključivo prezentacijski white-label razvoj**. This rule takes precedence over earlier native-replacement requests.

- Work on branding, Croatian UI labels, design, layout, navigation, responsive/accessibility improvements, and the bundled default theme only. Tests and documentation may support those changes.
- Preserve WordPress theme/plugin compatibility and all underlying execution contracts, including API, hooks, database, permissions, updates, installer, editor, recovery, selectors and third-party package source.
- Remove only unnecessary visual/promotional elements. Preserve essential settings, security notices, legal credits and compatible advanced workflows.
- Do not implement new functional engines or change business logic without separate explicit owner approval.
- Review every diff for this scope, test actual classic/block/child themes and plugins, preserve all user data and GPL notices, and require successful latest-head CI. Maintain the single active PR policy.
- All 24 production criteria remain acceptance gates; they do not authorize changes outside this scope. Report blockers rather than claiming unsupported compatibility or publishing an unverified stable release.
