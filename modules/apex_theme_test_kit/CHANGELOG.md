# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_This module has never been released. It was written outside the APEX
repository and moved into `modules/apex/modules/` on 2026-09-13, so its history
starts here rather than at a tag._

### Added

- **A theme sweep you can actually run.** `tk:build` creates a site that
  deliberately contains the rendering situations a theme has to handle: a
  content type with every field type, a three-level taxonomy, views with a
  table, a no-results area and exposed filters, a menu, a comment thread, and
  pages for Drupal's three message types and for a form carrying every element
  type. `tk:verify` grades what is there; `tk:reset` removes it.
- **`docs/SCENARIO-MAP.md`** lists every scenario, *why* it is on the list, and its
  pass condition. It is the reason the module exists; the README is only how to
  drive it.
- **`docs/FINDINGS/`**, starting with a real one the kit caught on its first
  run against `apex_theme`.
- **Development-only by construction, and pinned.** The module sits in its own
  `APEX Development` package, is a dependency of nothing, and appears in no
  recipe or install profile.
  `modules/apex/tests/src/Unit/TestKitIsNeverAutoInstalledDriftTest.php` fails
  if any of that changes, including if the module is ever made `hidden`, which
  would stop a developer finding it deliberately.

### Changed: at intake, to match the other 39 sub-modules

- **Dropped its own `phpcs.xml` and `phpstan.neon`.** They described themselves
  as matching the APEX bar and did not: the ruleset registered no APEX sniff,
  so the module scored clean under it while the project's real gate found five
  errors. No other sub-module ships either file. The rules live in
  `modules/apex/phpcs.xml` and the root `phpstan.neon`, and a second, weaker
  copy is precisely what hid those five.
- **Dropped its own `composer.json`.** It declared a second package name
  (`drupal/apex_theme_test_kit`) inside `drupal/apex`, and a core range
  (`^10.3 || ^11 || ^12`) that disagreed with this module's own `info.yml`
  (`^11.3 || ^12`). `info.yml` is the owner. Its two `suggest` entries
  (`drupal/styleguide` and `drupal/better_exposed_filters`) moved to the parent
  `modules/apex/composer.json`, which is the package that actually ships.
- **README rebuilt to the canonical APEX template**, with the derived
  Requirements and Settings blocks the suite's drift tests grade.

### Fixed: found by the gate the module had been scoring clean against

- **Markup removed from a translatable string.** The third status message on
  `/tk/messages` wrote an `<a href>` inside `t()`. It now builds the link with
  core's `Link` service and passes it as an `@link` placeholder, so a
  translator receives a whole sentence and the anchor still renders, which
  matters, because "a message with a link in it" is one of the scenarios this
  module exists to produce.
- **Four recursive-domain-guard findings** in `FixtureBuilder` and
  `ViewsBuilder`. Each traverses a literal the module wrote itself, so a scalar
  gate would be dead code that PHPStan then flags as always-true; each now
  carries `phpcs:ignore` with the reason, which is the idiom `apex_table`
  already established.
- **`ViewsBuilderTest` no longer takes its whole class down when Better Exposed
  Filters is absent.** BEF was named in `$modules`, which is a hard requirement.
  `KernelTestBase` threw *"Unavailable module"* and errored all six tests,
  including the five that never needed it. BEF is now enabled per-test where
  the site has it, and skipped with a message naming what stopped being graded
  where it does not.
