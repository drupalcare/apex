# Changelog

All notable changes to APEX AI Bridge are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Security

- **Two scheme tools checked a bare permission instead of entity access.**
  `apex_toggle_scheme_rule` required `edit color scheme rules` and
  `apex_validate_scheme` required `view color schemes`, so an account holding
  only the administer permission (`administer color scheme rules`,
  `administer color schemes`) was refused, and a site's `hook_entity_access()`
  was never consulted. Both now ask the entity's own access handler after the
  entity loads, through `PermissionGateTrait::refusedEntityAccess()`; the trait
  also gained `refusedCreateAccess()`. Access now matches the entity access
  handler exactly; the admin UI's APEX-theme route gate is deliberately not
  applied to the tools (owner decision, 2026-10-10).
- **The rule and scheme creation and listing tools now ask entity access.**
  `apex_create_scheme_rule` and `apex_generate_scheme` required a bare
  permission (`create color scheme rules`, `create color schemes`); they now
  ask the type's create access through `refusedCreateAccess()`, so a site's
  `hook_ENTITY_TYPE_create_access()` applies. `apex_generate_scheme` still
  requires `use ai color generation`, and both checks run before the AI call.
  `apex_list_scheme_rules` and `apex_explain_active_scheme` ask `view` access
  per rule through the new `PermissionGateTrait::mayAccess()`: a rule the
  account may not view is left out and counted ("N color scheme rules are
  hidden because you are not allowed to view them"), never named.
  `apex_explain_active_scheme` now opens for `view color schemes` or
  `administer color schemes`, as `ColorSchemeAccessControlHandler` does for
  `view`; `ReadGateHandlerDriftTest` fails when the two disagree.
  `apex_list_scheme_rules` gets the same widening: it opens for
  `view color scheme rules` or `administer color scheme rules`, as
  `ColorSchemeRuleAccessControlHandler` grants `view`, and the drift test now
  checks both tool and handler pairs. Explain's hidden-rule note reads "N color
  scheme rules you cannot view may affect this result" and does not claim the
  hidden rules are enabled.
- `apex_create_scheme_rule` returned the text of a `PluginException` to the
  model, which can carry class names and paths. It now answers with a fixed
  sentence and writes the message to the `apex_ai_bridge` log channel.
- `apex_set_region_colors` and `apex_undo_last_change` checked
  `administer themes` inline; they now refuse through
  `PermissionGateTrait::refusedFor()`, and
  `ToolRosterDriftTest::testNoToolChecksAccessOutsideTheTrait` fails on any
  direct `hasPermission()`, `->access()` or `createAccess()` call in tool code,
  with a positive control.
- **Six read-only tools ran with no permission check.** `apex_describe_theme`,
  `apex_describe_features`, `apex_describe_page_structure`,
  `apex_list_regions`, `apex_list_schemes` and `apex_check_contrast` extend
  `FunctionCallBase` directly, so they never inherited the gate that lives on
  `SchemeToolBase`: an omission by inheritance rather than by decision. An
  anonymous caller could read the active theme, the color scheme, the whole
  region roster and the page structure through them.
  They now require `view color schemes` (the two scheme tools) or
  `view apex theme information` (the other four), and `administer themes` opens
  all six as well because Drupal permissions do not nest and the chat surface
  is gated on that alone.
- The permission check moved from `SchemeToolBase` into
  `PermissionGateTrait`, so it has one home rather than one per base class, and
  the six tools that are not scheme tools no longer have to inherit scheme
  wiring to get a gate.
- `ToolRosterDriftTest::testEveryToolDeclaresAPermissionGate` fails by name
  when a tool ships ungated, with a positive control proving the detector can
  distinguish gated from ungated source.

### Added

- Initial release. Routes APEX's AI features through the contrib
  [AI](https://www.drupal.org/project/ai) module when a chat provider is
  configured there, and hands back to `apex_ai`'s own key when it is not.
- `DrupalAiGateway`, a decorator on `apex_ai.gateway`. It wraps rather than
  replaces: `apex_ai`'s own gateway is still built, still wired to its
  providers, and still holds the site's Key-module key.
- Kernel coverage for all three states, plus `ApexAiUntouchedTest`, which
  installs the dependencies *without* the bridge as a control.
- **Eighteen `FunctionCall` tools** exposing the APEX design system to an AI
  agent, in four groups: four that describe the site (`apex_describe_theme`,
  `apex_describe_features`, `apex_list_regions`,
  `apex_describe_page_structure`), seven for color schemes and their rules,
  three for theme settings (`apex_describe_settings`, `apex_set_settings`,
  `apex_reset_settings`), and the two color write tools. Every tool delegates
  to the service that already owns the fact. None carries design logic of its
  own (rule 31).
- `apex_apply_scheme`, which sets the site-wide default scheme through
  `apex_theme_settings`'s `ThemeSettingsWriter`. This was the one thing the
  tools could not do until that writer existed.
- `ChangeSnapshot`, one undo history covering color and theme-setting changes
  alike, five deep per theme (`ChangeSnapshotInterface::HISTORY_LIMIT`). Stored
  in `State` rather than config, because an undo stack is per-site runtime data
  and has no business in a config export.
- An `apex_designer` and an `apex_developer` agent and assistant in
  `config/optional`, running on `drupal/ai`'s `__default__` provider sentinel,
  plus a chat surface on every APEX-based theme where `ai_chatbot` is installed.
- `ToolRosterDriftTest`, which pins every tool's id to its group so tools stay
  movable between modules without invalidating saved assistant configuration.

### Fixed

- **A refused write no longer banks an undo step, and the undo no longer lies.**
  Measured on `dd.local` 2026-09-04 by driving the real tools: `apex_set_settings`
  recorded the current values BEFORE attempting the write and recorded them
  whether or not the write was accepted. A refused value therefore stored a
  restore point holding the values already in place, so the next
  `apex_undo_last_change` wrote them over themselves and reported *"Reverted 1
  theme setting(s)"* having reverted nothing. The caller had to undo twice to
  get one revert. Worse, since a refusal is the common case rather than an
  exotic one, a run of them pushed the real change off the five-deep history
  entirely. `captureSettings()`/`captureColors()` now return the previous
  values without recording, and `commitSettings()`/`commitColors()` re-read
  after the write and record only keys that genuinely changed, so a caller
  that commits unconditionally is still correct.
- **`apex_apply_scheme` and `apex_reset_settings` are now undoable.** Neither
  took a snapshot at all, so the two most far-reaching writes in the module —
  changing the scheme the whole site renders in, and resetting every setting a
  module owns, were the only ones that could not be reversed.
  `apex_reset_settings` offers itself as the way to "recover from changes that
  went wrong", so being irreversible was exactly backwards.
- Documentation only, 2026-09-03: the README said "six tools" in three places
  while eighteen were registered, named the undo tool
  `apex_undo_last_color_change` rather than `apex_undo_last_change`, named the
  snapshot service `apex_ai_bridge.color_snapshot` rather than
  `.change_snapshot`, and stated that setting the site-wide default scheme was
  impossible, which `apex_apply_scheme` had already made possible. No runtime
  code changed.
