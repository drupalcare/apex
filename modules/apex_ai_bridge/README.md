# APEX AI Bridge

*Optional transport bridge between [APEX](../../README.md) and the contrib
[AI module](https://www.drupal.org/project/ai).*


## Table of contents

- Overview
- The three states
- What the AI can actually do
- What a site gets, depending on what it has installed
- Requirements
- Installation
- Configuration
- Usage
- Architecture
- Troubleshooting
- Changelog
- Maintainers
- License


## Overview

`apex_ai_bridge` does two things, and both are optional. It lets a site answer
APEX's AI features from `drupal/ai` instead of from `apex_ai_gateway`'s own
provider layer, and it exposes the APEX design system to an AI agent as tools.
Install nothing and `apex_ai_gateway` behaves exactly as it always has.

**It changes no file in `apex_ai_gateway`.** It is a Symfony decorator over
`apex_ai_gateway.gateway`: Symfony renames the original service to `.inner` and
hands it to this module, so `apex_ai_gateway`'s providers, its Key-module key
and its model list are all still constructed and still reachable. Nothing is
replaced and nothing is unregistered.


## The three states

| Site has | What answers | Where the key lives |
|---|---|---|
| `apex_ai_gateway` only | `apex_ai_gateway`'s own gateway | `apex_ai_gateway` settings, via `key` |
| `apex_ai_gateway` + `ai` + this module, **no** provider configured in `ai` | `apex_ai_gateway`'s own gateway, through the decorator | `apex_ai_gateway` settings, via `key` |
| `apex_ai_gateway` + `ai` + this module, provider configured in `ai` | `drupal/ai` | `ai` settings, via `key` |

The middle row is the one that matters: a site that enables `drupal/ai` on
Monday and configures a provider on Thursday keeps working throughout. All three
rows are asserted by `ApexAiUntouchedTest` and `ApexAiBridgeStatesTest`.


## What the AI can actually do

Installing this module registers eighteen tools with `drupal/ai`, an agent that
uses them, an assistant, and, where `ai_chatbot` is installed, a chat surface
on every APEX-based theme. There is nothing to configure: the shipped agent and
assistant use `drupal/ai`'s `__default__` provider sentinel, so they run on
whatever provider the site already chose.

**Every tool is a bridge to code that already existed.** None of them contains
design logic of its own: `apex_list_regions` asks the canonical regions
provider, `apex_check_contrast` asks the same checker the color editor uses,
and the write tool below calls `apex_color`'s own writer. A tool that
reimplemented any of that would be a second opinion about a fact APEX already
owns (rule 31).


### Reading

| Tool | Answers with |
|---|---|
| `apex_describe_theme` | The active theme, its base theme, and the color scheme, page mode and ground set in force. |
| `apex_describe_features` | Every APEX module installed here, what each is for, and how many settings it owns. The tool to call first on an unfamiliar site. |
| `apex_list_regions` | The canonical region roster. Region names cannot be guessed. This is how a model learns `nav_primary` exists and `#top-bar` does not. |
| `apex_describe_page_structure` | Each container in page order, the regions inside it, and what each region is for. `apex_list_regions` names them; this one says how they are arranged. |
| `apex_list_schemes` | The installed color schemes, so a model can recommend one that is already contrast-checked instead of inventing hex values. |
| `apex_check_contrast` | A measured contrast ratio and its WCAG verdict. |

**All six refuse without a permission, and it is a VIEW permission on purpose.**
Until 2026-09-22 they had no gate at all: an anonymous caller could read the
active theme, the color scheme, the region roster and the page structure
through them. `apex_list_schemes` and `apex_check_contrast` now require
`view color schemes`; the other four require `view apex theme information`,
declared by this module.

`administer themes` is accepted by all six as well, and that is load-bearing
rather than generous. **Drupal permissions do not nest**, and
`ChatSurface::isAvailable()` gates the chat widget on `administer themes`
alone. Requiring only the view permission would have refused every read tool
for the site administrator inside their own chat window.

The gate is deliberately *not* `administer themes` on its own: the
`apex_developer` agent exists to explain APEX to someone who does **not**
administer the theme, which `ApexDeveloperAgentTest` asserts as a design
property. `ToolRosterDriftTest::testEveryToolDeclaresAPermissionGate` fails by
name if a tool ships with no gate.

**Every gate goes through `PermissionGateTrait`, and no tool checks access
itself**. `ToolRosterDriftTest::testNoToolChecksAccessOutsideTheTrait` fails on
any `hasPermission()`, `->access()` or `createAccess()` in tool code. A tool
that acts on a color scheme or rule asks that entity's own access handler
(`refusedEntityAccess()`, `refusedCreateAccess()`), so apex_schemes' permission
list and any site's `hook_entity_access()` decide, exactly as they do in the
admin UI: `apex_toggle_scheme_rule` needs `update` access to the rule
(`administer color scheme rules` or `edit color scheme rules`), and
`apex_validate_scheme` needs `view` access to the scheme (`view color schemes`
or `administer color schemes`). Both check after the entity loads, so a caller
without access still learns whether an id exists. `apex_create_scheme_rule` and
`apex_generate_scheme` ask the type's create access before doing any work
(`apex_generate_scheme` also keeps `use ai color generation`, and both checks
run before the AI call). `apex_list_scheme_rules` and
`apex_explain_active_scheme` ask `view` access for each rule: a rule the account
may not view is left out, and the answer says how many were left out, never
which. `apex_explain_active_scheme` opens for `view color schemes` or
`administer color schemes`, and `apex_list_scheme_rules` for `view color scheme
rules` or `administer color scheme rules`: the permissions each handler grants
`view` to (`ReadGateHandlerDriftTest` pins both pairs). Tools with no entity to
ask (theme settings) keep a named permission through `refusedFor()` or
`refusedUnlessAnyOf()`.


### Color schemes and rules

Schemes are config entities, not theme settings, so these need no new write
path. `color_scheme` and `color_scheme_rule` are created through entity
storage, exactly as `ColorSchemeRuleTestCommands` has done for its Drush
commands since long before this module existed.

| Tool | Does |
|---|---|
| `apex_generate_scheme` | Turns a description into a saved scheme and generates its CSS. |
| `apex_validate_scheme` | Contrast-checks every region of a scheme against WCAG minimums. |
| `apex_list_scheme_rules` | Every rule, its conditions, order, and whether it is enabled. |
| `apex_explain_active_scheme` | Which scheme is active and what decided it. |
| `apex_create_scheme_rule` | Applies a scheme under conditions. |
| `apex_toggle_scheme_rule` | Enables or disables one rule. Never deletes. |
| `apex_apply_scheme` | Makes a scheme the site-wide default, with optional page mode and ground set. |

**`apex_explain_active_scheme` is the one worth having.** Rules stack by weight
with an AND/OR conjunction each, so a site builder can pick a scheme, save, and
watch nothing change because a rule outranked them. `ColorSchemeNegotiator`
already computes the winner for every request; this exposes it rather than
recomputing it.

**Two behaviors were found by testing and are now reported, not hidden:**

- A condition sent without configuration of its own is **silently dropped** by
  core: `ConditionPluginCollection::getConfiguration()` removes any condition
  matching the plugin defaults. The rule saves, and it is unconditional. The
  tool reads the conditions back after saving and says which ones did not
  persist, because "rule created with conditions" would otherwise be false.
- A condition plugin id the site does not have raises `PluginNotFoundException`
  from inside `save()`. The tool validates ids against the condition plugin
  manager first and catches the exception as a second gate, so an invented
  plugin name is answered rather than thrown.

**Setting the site-wide default scheme used to be out of reach, and no longer
is.** It is the `schemes__active` theme setting, and once `apex_theme_settings`
grew a `ThemeSettingsWriter`, `apex_apply_scheme` could write it
(`ApplyScheme.php:136,152`). The value is deliberately not validated against the
installed schemes: `schemes__active` is a free string in the schema, because a
site may name a scheme the registry has not seen, so the tool checks the id
against `apex_list_schemes` itself and reports what an enabled rule may still
override per page.


### Theme settings

APEX's behavior lives in theme settings, and there are hundreds of them across
the sub-modules. These three reach that surface through
`apex_theme_settings`'s own writer, so a key is validated against the feature
registry and the config schema exactly as the settings form validates it.

| Tool | Does |
|---|---|
| `apex_describe_settings` | The settings one module owns, each with its type, allowed values, default and current value. |
| `apex_set_settings` | Sets one or more keys, then reports each key applied and each refused **with the reason**. |
| `apex_reset_settings` | Puts one module's settings back to their schema defaults. |

**`apex_reset_settings` is not an undo and the tool says so itself.** It
restores *defaults*, not the values that were there a moment ago. Those are
what `apex_undo_last_change` is for. Conflating the two is how someone loses a
configuration they meant to keep.

**Guessing a key name is the failure mode these are shaped around.** There is no
enum of setting keys a model could infer, so `apex_set_settings`'s own
description instructs it to call `apex_describe_settings` first, and any key the
registry does not own is refused with a sentence naming what was expected.


### Writing, and taking it back

| Tool | Does |
|---|---|
| `apex_set_region_colors` | Applies region colors immediately, then reports which keys landed and which were rejected. |
| `apex_undo_last_change` | Reverts the most recent change these tools made. Colors and theme settings share one history. Five steps per theme (`ChangeSnapshotInterface::HISTORY_LIMIT`). |

Both require `administer themes`, the same permission the live color editor
gates on, and both refuse on a theme that is not APEX-based.

**The read-back is the point.** `RegionColorStateWriter::writeState()`
validates every entry and **silently skips** the ones that fail, then returns
TRUE regardless (`RegionColorStateWriter.php:50-88`). That is right for the
service: a hostile request body should not make it throw. It is dangerous for a
tool, because a model told "success" after writing nothing reports success to
the site owner. So the tool reads every requested key back out of config and
says exactly what changed:

```
Applied to apex_theme:
  header.background = #1a4b8c
Not applied — the region or attribute name is unknown, or the color is not a
valid CSS color:
  header.text (chartreuse-ish)
Call apex_list_regions for valid region names.
```

Two tests in `ApexWriteToolsTest` fail if that read-back is ever removed, which
is the only reason it can be trusted to stay.

**Apply-immediately is only defensible because undo exists.** The alternative,
a confirmation step on every color request, is the friction the design set out
to avoid. The snapshot is taken *before* the write, is stored in `State` rather
than config (an undo stack is per-site runtime data and has no business in a
config export), and restores through `apex_color`'s writer so a revert is
validated exactly as the change was. Undoing a change to a key that was unset
**clears** it rather than writing back today's default value. The two are
genuinely different, and one test exists solely to keep them different.


### AI color schemes work too, with no key of their own

`apex_schemes` could already generate a whole color scheme from a description or
an image; it asks `@?apex_ai_gateway.gateway` for a provider. Because this
module decorates that exact service, installing it makes that existing feature
run on `drupal/ai`, on a site with **no APEX API key at all**.

That is easy to get subtly wrong, so it is measured rather than asserted:
`AiColorService` asks the gateway four questions, and a decorator that overrode
only `generate()` would leave `isAvailable()` answering FALSE, the scheme form
would keep hiding its AI option, and the feature would be unreachable while
every unit test still passed. `SchemeGenerationThroughBridgeTest` asserts both
directions: unavailable with no provider configured, available and generating
once one is.


## What a site gets, depending on what it has installed

APEX has never required AI, and this module does not change that. There are
three states a site can be in, and it is worth being explicit about the middle
one because everything here lives in the third.

| Site has | Gets |
|---|---|
| No AI modules | Everything APEX does. Forms, color schemes, compose UI, all of it. |
| `apex_ai_gateway` / `apex_builder_ai` with their own API key | AI **inside the forms**: a color scheme from a description or an image, Assist on content fields, Compose from a brief. |
| The above **plus `drupal/ai` and this module** | All of that, plus the tools, agents and chat assistants described here. |

**The tools are a `drupal/ai` concept.** `FunctionCall` plugins, agents and
assistants all come from it, so a site running on APEX's own API key keeps
every AI feature it had and gains nothing from this module. That is by
construction rather than by oversight: the alternative would be a second tool
system built on APEX's own gateway, which is two implementations of one idea.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3`
- PHP 8.3+
- `apex:apex_ai_gateway`
- `ai:ai`
<!-- /APEX-DERIVED -->

`apex_ai_gateway` is the module this decorates; `ai` is the contrib AI module.

**`ai_agents`, `ai_chatbot` and `apex_color` are deliberately NOT
dependencies**, because each one only adds a surface and none is needed for the
tools themselves:

| Absent | Consequence |
|---|---|
| `ai_agents` | The shipped agent and assistant do not install; the eighteen tools are still registered and usable from any other `drupal/ai` client. **It is a separate project: `composer require drupal/ai_agents` first**, then enabling it installs them, because `config/optional` is re-scanned when a module is enabled. Requiring `drupal/ai` alone does not put it on disk. |
| `ai_chatbot` | No chat surface on the theme. Nothing else changes. |
| `apex_color` | The two color tools remove themselves from the registry (`module_dependencies` on the plugin attribute) and the snapshot service's writer argument resolves to NULL through `@?`. The other sixteen tools are unaffected. |

Forcing any of the three would make a site take a module it did not ask for to
get the ones it did.

**Not `^12`, and that is deliberate.** `apex` and `apex_ai_gateway` both declare
`^11.3 || ^12`. This module cannot, because `drupal/ai` 1.4.7 declares `^10.5 ||
^11.2` (`ai.info.yml:5`). Advertising a core version a hard dependency cannot
run on would offer the module on a Drupal 12 site and fail at install. Because
the bridge is optional, a Drupal 12 site simply runs `apex_ai_gateway` without
it, and the parent loses nothing. Widen the constraint when `drupal/ai` declares
`^12`.


## Installation

```bash
composer require 'drupal/ai:~1.4.0'
drush en apex_ai_bridge
```

That is all the tools need. **For the shipped agent and assistant, and only for
those, you also need a second package:**

```bash
composer require drupal/ai_agents
drush en ai_agents ai_assistant_api ai_chatbot
```

**`ai_agents` is a separate drupal.org project, not a sub-module of
`drupal/ai`.** `ai_assistant_api` and `ai_chatbot` *are* sub-modules and arrive
with the first command; `ai_agents` does not, so on a site that ran only that
command it is not on disk and cannot be enabled at all. Measured 2026-09-04 on
a clean site: `drupal/ai` 1.4.8 ships fourteen sub-modules and `ai_agents` is
not among them.

`drupal/ai` **1.4.x, not `^1.5@RC`**. Measured rather than assumed. On a site
running the RC the lock resolves `drupal/ai` 1.5.0-rc1 → `drupal/ai_search`
1.3.0-alpha4 → `drupal/ai_validations` → `drupal/field_validation` 3.0.0-beta7,
so the RC pulls an alpha and a beta into the tree and a stock site must relax
`minimum-stability` to accept them. The 1.4.x path installs clean: `1.4.8` plus
`ai_agents` 1.3.5 and `modeler_api` 1.1.5, none of them unstable.


## Configuration

<!-- APEX-DERIVED: settings -->
This module declares **no settings of its own**. Its schema file (`config/schema/apex_ai_bridge.schema.yml`) is a documented placeholder, and the module stores nothing under its own keys.
<!-- /APEX-DERIVED -->

Configure the provider and key in `drupal/ai`
(`/admin/config/ai/settings`); `apex_ai_gateway`'s own settings
(`/admin/config/apex/ai-settings`) keep working as the fallback.

Which one answers is decided per call, by asking `drupal/ai` whether it has a
usable chat provider **and** a configured default. Neither → `apex_ai_gateway`
answers.


## Usage

The eighteen tools register with `drupal/ai` as soon as this module is enabled,
so anything that can call AI function-calls can reach them. What differs is the
surface a person uses to talk to them:

- **With `ai_agents` and `ai_chatbot` installed**, the shipped agent and
  assistant install and the chatbot appears on every APEX-based theme. Ask it
  to describe or change the design and it calls the tools.
- **Without them**, there is no chat surface, and the tools remain available to
  any other caller of `drupal/ai`'s function-calling.

Nothing here requires a key of its own. The call is answered by whichever
gateway the table above selects, so a site with no provider configured in
`drupal/ai` still works through `apex_ai_gateway`.


## Architecture

| Service | Decorates | What it does |
|---------|-----------|--------------|
| `apex_ai_bridge.gateway` | `apex_ai_gateway.gateway` | Routes to `ai.provider` when `drupal/ai` can answer; hands the call to `.inner` when it cannot. |
| `apex_ai_bridge.feature_provider` | — | Declares the module to the APEX Feature Registry, so the parent learns about it by query rather than by name (rule 24). |
| `apex_ai_bridge.chat_surface` | — | Puts `drupal/ai`'s chatbot on every APEX-based theme from one `hook_page_bottom`, rather than thirteen block placements that would still miss sub-themes a site builder writes. |
| `apex_ai_bridge.change_snapshot` | — | The undo stack behind `apex_undo_last_change`. ONE history for colors and theme settings both, restoring through whichever service owns that kind of key, so an undo is validated exactly as the change was. Two stacks could not agree about what "the last change" was. |

Consumers are untouched. `apex_schemes.services.yml:126` already injects
`'@?apex_ai_gateway.gateway'` optionally, and Symfony points that alias at the
decorator automatically.

**The fallback delegates rather than re-implements.** When `drupal/ai` cannot
answer, this module does not read the Key module, consult
`apex_ai_gateway.settings`, or know how `ClaudeProvider` authenticates. It calls
`$inner`. A second read of the API key would be a second owner of one fact, and
"the APEX key still works" would hold by luck rather than by construction. The
pattern and that reasoning are borrowed from `apex_width`'s
`CascadingResolvedWidthProvider`, which decorates the parent's resolved-width
provider for the same reason.


## Troubleshooting

**The AI answers, but changes nothing in `drupal/ai`'s logs.** `apex_ai_gateway`
is answering. That is the middle row of the table above and it is correct: the
bridge routes to `drupal/ai` only when it reports both a usable chat provider
and a configured default. Set both at `/admin/config/ai/settings`.

**The two color tools are missing from the registry.** `apex_color` is not
installed. They remove themselves rather than fail at call time.

**No chatbot on the theme.** `ai_chatbot` is not installed. Nothing else
changes. The tools are still registered.

**`composer require` pulls in alpha packages.** Require `drupal/ai:~1.4.0`
rather than `^1.5@RC`; the reasoning is under Installation.

**The module is not offered on a Drupal 12 site.** Deliberate: `drupal/ai`
does not yet declare `^12`, and the reasoning is under Requirements. Run
`apex_ai_gateway` without the bridge until it does.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the free [APEX](https://www.drupal.org/project/apex)
design system.
