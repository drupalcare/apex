# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Ten runtime commits landed between the alpha tag and
2026-08-23 without being logged; the notable ones are reconstructed here from
the module's own git history._

### Added

- **A CSS classes field on every block.** It sits right under Title on the
  block place and edit forms, in every theme. Several class names are
  separated by spaces; names that are not valid CSS class names fail
  validation, and spaces are trimmed and collapsed before saving. An empty
  field stores nothing and adds no class. The value is the block's third-party
  setting `block__classes` (config schema with a Regex constraint), so it
  exports with the block, and uninstalling the module removes it. It is
  printed on the block's outer wrapper through `hook_preprocess_block()`,
  validated by the parent's `CssClassValidator`. Pinned by
  `BlockCssClassesSchemaDriftTest` and `BlockSettingsSchemaNotReplacedTest`.
- **APEX Theme now requires this module**, so installing the theme installs
  it.

### Fixed

- **No TypeError before a default theme exists.**
  `BlockTitleVisibilityMigrator::isFeatureEnabled()` passed a NULL
  `system.theme:default` to `isApexBasedTheme()`, which takes a string; it
  now answers FALSE when no default theme is set (site install, Kernel tests).
- **The module replaced core's `block.settings.*` config schema.** Schema
  discovery overwrites a top-level key instead of merging it, so core's
  `block_settings` mapping (`id`, `label`, `label_display`, `provider`) was
  lost for every block plugin without its own schema, such as the page title
  and branding blocks. The two per-block values now live in the block's
  third-party settings, `third_party_settings.apex_block`, under a schema of
  their own with `Choice` constraints. No update hook ships (pre-release, see
  `NoUpdateHooksBeforeReleaseTest`): values stored under the old keys are not
  read any more, and an export that still carries `settings.block__title_*`
  brings back keys that nothing reads.
  Moving existing sites: `docs/planning/handoffs/HANDOFF-APEX-BLOCK-THIRD-PARTY-2026-10-16.md`.
- **A tag stayed stored after its title was switched off.** With the
  visibility set to "Do not render at all" the tag select is hidden, but it
  still posts. The tag is now reset to the default (`h2`) on save.

- **An untouched save of the theme settings stored every default.** The
  form's defaults are now dropped before core's save, so a later change to a
  default reaches the site. A real choice is still stored.
- **Saving any block form silently deleted core's `label_display`.** This was
  data loss on a core field, triggered by an ordinary save of an unrelated
  block setting, with nothing reported to the person who did it.
- **The reverse mapping (`label_display` -> visibility mode) existed in three
  places and the three disagreed on NULL**, so the block form could offer a
  mode the page had never rendered. It now has one owner and both directions
  are pinned.
- **The tag select was pinned on one form when there are two.** The test
  covered the form the author happened to be looking at; the other went
  unchecked.

### Changed

- Uninstall cleanup is core's: a block that carries apex_block's third-party
  settings depends on the module, and core strips those settings on uninstall.
  `apex_block_uninstall()` and
  `BlockTitleVisibilityMigratorInterface::cleanupBlockSettings()` are removed.
  The old cleanup skipped blocks of non-APEX themes; core's path covers every
  block.
- Defaults are single-sourced rather than restated per consumer.
- Settings reads moved from `theme_get_setting()` to `ThemeSettingsProvider`.
- The theme-settings schema is assembled from per-module fragments.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.
- `version:` removed from `info.yml`: drupal.org supplies it at packaging.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
