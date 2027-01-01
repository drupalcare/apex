# APEX Schemes

Runtime color schemes for the APEX design system: predefined YAML templates,
36 hand-authored signature style sheets, an active scheme and mode in
theme settings, generated CSS under `public://apex/schemes/`, and the v3
scheme generation engine.


## Table of contents

- Overview
- Requirements
- Installation
- Configuration
- Usage
- Creating a scheme
- Scheme engine (v3 only)
- Signature schemes
- Service IDs (reference)
- Documentation
- Troubleshooting
- Changelog
- Maintainers
- License


## Overview

APEX Schemes is part of the
[APEX design system](https://www.drupal.org/project/apex), a Drupal 11.3+
design system providing region-aware tokens, runtime color schemes,
accessibility and editorial controls.

A **generated** scheme is five colors. Everything a visitor sees (32
regions, 15 fields each) is derived from those five by the engine described
below, so a site owner picks or types five values and the rest follows. That
covers the predefined templates and the custom schemes a site builder
creates.

**A signature scheme is the exception, and the sentence above does not
describe it.** It is a finished style sheet shipped with the module rather
than anything the engine derives. See *Signature schemes* below. The
distinction matters because the two controls that shape a generated scheme,
Page mode and Region backgrounds, have nothing to act on in a signature one.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_color`
- `apex:apex_theme_settings`
- `drupal:file`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_schemes
```


## Configuration

The active scheme and page mode are theme settings, at
`/admin/appearance/settings/<theme>`. Schemes themselves are managed at
`/admin/config/apex/color-schemes`.

<!-- APEX-DERIVED: settings -->
This module declares **4 settings** under `apex_apex_schemes.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_schemes.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

Pick a predefined scheme in theme settings and the site repaints. To build
your own, see **Creating a scheme**.


## Creating a scheme

`/admin/config/apex/color-schemes/add`. Two ways to supply the five colors:

| Method | Needs | Notes |
|---|---|---|
| APEX scheme engine | nothing | The five colors. Type them, or set **Primary**, pick a **Harmony** and press *Derive the other four from Primary*, then adjust any of them. |
| AI | `apex_ai_gateway` + an API key | A description or an image; the model proposes all five. The option is not offered when no provider is keyed. |

Both answer the same two questions first: **Page mode** (light / dark / mixed)
and **Region backgrounds** (Neutral / Tinted / Saturated / Random), which is why
those two sit in Basic information above the method rather than inside a
method's panel.

**Color harmony used to be a third method and is not one any more.** It showed
the same five colors, ran the same engine and produced the same 32 regions; the
only thing it added was a button that filled four of the five fields in. That is
a way of *choosing colors*, not a way of generating a scheme, so the button
belongs to the engine method and is available however the five were arrived at.


### Optional AI integration

`apex_ai_gateway` is **not** a dependency. `AiColorService` takes
`@?apex_ai_gateway.gateway`, so with the module absent the argument is NULL, the
service reports unavailable, and the form omits its AI option, the same
branch that covers "AI module installed, no key". `SchemePromptBuilder` and
`SchemeResponseParser` live here because building a color prompt and reading
a reply back as 32 regions are scheme work; only the transport is
`apex_ai_gateway`'s.

Do not add `apex:apex_ai_gateway` to `info.yml`: Drupal has no
optional-dependency key, and a hard one would make this module uninstallable
without that one.


## Scheme engine (v3 only)

A template splits into **infrastructure** at the top level (identity, read-only
for curators) and the **`curator:` block** (the only section a curator edits).
The palette lives at **`curator.palette`**, never at the top level: a top-level
`palette:` key is rejected by `SchemeTemplateParser` as an unknown top-level
key.

Minimal template: identity plus the five palette seeds is a complete scheme,
because the engine derives every region from them:

```yaml
schema_version: 3
id: federal-standard
name: 'Federal Standard'
category: government
description: 'Deep indigo headings, teal links and a terracotta button.'

curator:
  palette:
    primary: '#112e51'
    secondary: '#007a7c'
    accent: '#d83933'
    ink_light: '#e8eff8'
    ink_dark: '#151b23'

  tags:
    mood: ['authoritative', 'stable']
    style: ['institutional']
    saturation: ['muted']
    use_case: ['government', 'federal']
```

A template carries **nothing else**. It used to be able to declare
`curator.regions`: per-region pinned backgrounds and foregrounds, gradients
included, which the engine then never touched, and `curator.ground_set`, which
chose its own background treatment. Both are gone, and both are now *rejected*
rather than ignored, so a curator finds out immediately instead of wondering why
a pin does nothing.

The reason is one sentence: **adding a predefined scheme and typing five colors
into the engine form are the same act.** The only difference is who supplies the
colors: a curator or the site builder. Everything after that point is identical,
which means the backgrounds come from the **Region backgrounds** dropdown on
both pages and from nowhere else. A template that could also pin a background
would be a second owner of that fact, and two owners disagree the first time
either is edited.

Six of the fifty templates used to pin, for ~326 values; the cost of removing
them is named in each of those files. See § 6 C of the scheme creation contract,
`docs/color-scheme-system/scheme-creation-contract.html` in the APEX git
repository (not in the release package).


### Key reference

Pinned by `SchemeReadmeContractTest`. These lists are compared against
`SchemeTemplateParser`'s constants, and the YAML examples above are parsed by
the real parser, so this section cannot drift from the engine.

<!-- APEX-DRIFT: top_level -->
- **Top-level keys:** `schema_version`, `id`, `name`, `category`, `description`,
  `curator`. All are required except the description.
<!-- APEX-DRIFT: curator -->
- **Curator keys:** `palette`, `tags`. Only the palette is required.

<!-- APEX-DRIFT: palette -->
- **Palette keys (all required, all distinct):** `primary`, `secondary`,
  `accent`, `ink_light`, `ink_dark`.
<!-- APEX-DRIFT: tag_dimensions -->
- **Tag dimensions:** `mood`, `style`, `saturation`, `use_case`: values are
  free-form.
<!-- APEX-DRIFT: categories -->
- **Categories:** `government`, `enterprise`, `healthcare`, `technology`,
  `creative`, `nonprofit`, `media`, `ecommerce`, `higher-education`, `neutral`,
  `events`.

Pipeline:

1. **Parse**: validate the v3 template (`SchemeTemplateParser`).
1. **Ramps**: build five **22-step OKLCH tonal ramps** from those hexes
   (`OklchTonalRampBuilder` + `OklchConverter`).
1. **Mode**: map **light / dark / mixed** to per-`ui_group` area tones
   (`SchemeColorGenerator`).
1. **Map**: `RoleToneMapper` applies `data/role_tone_mappings.yml`: `default` →
   `role` → `region_overrides` against the ramps.
1. **WCAG**: contrast checks and automatic foreground adjustment
   (`ColorUtility`).
1. **Rules**: `SchemeStyleRulesValidator` reports the 16 APEX style rules as
   non-fatal warnings when needed (rule 16: form control borders; the rules are
   worded in `data/style_rules.yml`).
1. **CSS**: `apex.css.region_variable_renderer` (parent module) emits region CSS
   for the file pipeline. Shared with apex_color for per-region overrides,
   guaranteeing identical selectors and format.

Mono vs Duo painting is **not** part of generation; it is controlled by theme
CSS and `style__duo_mode`.


## Signature schemes

This module ships 36 finished style sheets at
`signature_schemes/<solo-category>/<id>.css`, each beside a small `.yml`
carrying its name, its Solo category, the description the picker shows, and
the five-role palette its swatches are drawn from.

**They are not generated, and that is the point.** The engine reproduces a
palette faithfully and an art direction only approximately: where a gradient
runs, which corner it starts from, which single band carries the accent.
Those decisions cannot be derived from five seed colors, so these files
carry them verbatim.

Three consequences follow, each deliberate:

- **Page mode and Region backgrounds do not apply.** Both controls describe
  how the engine renders five colors. While a signature scheme is active
  they are disabled server-side, and the answers already given are kept —
  Drupal restores a disabled element's `#default_value` on submit, so they
  pause and return the moment a generated scheme is chosen again. Nothing is
  reset.
- **A region's own color or background still wins.** These files sit in
  `@layer apex.schemes` and paint their fades through
  `--r-bg-<region>-image`, the same channel `apex_region_backgrounds`
  writes, so `apex.region-colors` and `apex.region-backgrounds` outrank them
  by plain cascade, with no precedence code.
- **Colors are fitted for contrast against the background each file actually
  paints**: 4.5:1 for text and links, 3:1 for headings as large text, by
  moving a color along its own hue rather than swapping in another role's,
  which collapses links into the body text. Each adjustment is recorded in
  the file where it was made.

They are offered in a single **Signature** group at the top of the picker
rather than scattered through the generated categories: sitting them beside
Page mode and Region backgrounds implies those controls apply to them.


## Service IDs (reference)

See `apex_schemes.services.yml` for constructor wiring. Engine-related IDs
include:

- `apex_schemes.scheme_generator`: v3 color generation
- `apex_schemes.template_parser`: v3 template validation
- `apex_schemes.oklch_tonal_ramp_builder`: hex → OKLCH ramp
- `apex_schemes.role_tone_mapper`: YAML role/tone → 15 fields per region
- `apex_schemes.style_rules_validator`: 16 style rules (16: form control border
  3:1)
- `apex.css.region_variable_renderer` (parent module): resolved scheme → CSS
  string; shared with apex_color
- `apex_schemes.yaml_provider`: template discovery and generated CSS lifecycle

Registry, loader, negotiator, form builder, and accessibility validator services
support admin UI and runtime scheme selection.

Custom (entity-backed) schemes:

- `apex_schemes.color_harmony_generator`: color-theory palettes, no network
- `apex_schemes.custom_scheme_css_generator`: a scheme entity → its style sheet
- `apex_schemes.custom_scheme_provider`: exposes them to the registry
- `apex_schemes.region_color_form_builder`: the 32-region x 15-field grid
- `apex_schemes.selectify_bridge_css`: Selectify's color variables, fed from
  the region variables, written into every **generated** scheme's style sheet
  (predefined templates and custom schemes) when `selectify` is installed **and
  the site owner has chosen no Selectify accent** (`accent_color_mode` or
  `accent_color` set to `none`), and an empty string otherwise, so an owner
  who picks an accent keeps it. Signature schemes carry their own hand-picked
  block and never reach a generator. Its output is folded into the generated
  filename's fingerprint, so installing or uninstalling Selectify rebuilds the
  style sheets instead of silently reusing the old ones.


## Documentation

- **Full architecture:** `docs/architecture/scheme-generation-engine.md` in the
  APEX git repository (not in the release package).


## Troubleshooting

**The scheme form will not save and objects to a value I did not type.** This
module held **487 instances** of the lockout: form bounds stricter than the
schema's, so a value set legally through `drush cset` or a config import came
back as the field's default and failed the form's own validation. The schema
owns the bound now. **If a form here rejects a stored value, compare the two
bounds before changing the value.**

**A scheme rule stops matching when one context is missing.** It used to void
the whole OR rule. A single absent context defeated every alternative in it.
Rules are also no longer pinned to a single theme.

**The AI option is missing from the scheme form.** It should never be missing:
it is **always offered, with a statement of what it needs**. Hiding it silently
left a site owner unable to tell "not available" from "not a feature".

**The generated scheme changed my page mode.** It should not. **The model
proposes colors, not the page mode.** Page mode is the site owner's choice and
the AI path was overwriting it.

**A template is rejected on discovery.** The parser refuses unknown top-level
keys deliberately. The two that catch people: a top-level `palette:`, which
belongs at `curator.palette`; and `curator.regions` / `curator.ground_set`,
removed on purpose and **rejected rather than ignored**, so a pin that would do
nothing is reported instead of silently dropped.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the
[APEX design system](https://www.drupal.org/project/apex).
