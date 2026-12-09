# APEX Color

Region color engine for the APEX theme: generation, optimization and the CSS
pipeline.


## Table of contents

- Overview
- Requirements
- Installation
- Configuration
- Usage
- Troubleshooting
- Changelog
- Maintainers
- License


## Overview

APEX Color turns the per-region colors an editor chooses into a generated
style sheet, and supplies the color-theory helpers behind scheme seeds.

- **Region color style sheet.** `RegionColorCssService` reads the stored
  `color__*` theme settings for the active APEX theme, renders them with the
  shared `RegionVariableCssRenderer`, and writes
  `public://apex/region-colors.css`. The rules sit in
  `@layer apex.region-colors`. Where a region has a stored background, an
  override block also emits real `background-color` and
  `background-image: none` so the chosen color shows through a gradient scheme.
- **Color generation.** `ColorGenerator` builds hue-harmony palettes in HSL.
  apex_schemes uses it to pick seed hues for its OKLCH scheme engine.
- **Color utilities.** `ColorUtility`, `ColorAttributeProvider` and
  `ColorFieldDefinitionProvider` hold the color math, the attribute list and
  the field definitions.

The editing UI, route and permission live in `apex_color_editor`, not here.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_color
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **3 settings** under `apex_color.fields`. The full list with types, labels and defaults is `config/schema/apex_color.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage


### Stylesheet lifecycle

From `RegionColorCssService`:

- **Written** when colors are saved, reset or wiped (the editor's controller
  calls `regenerate()`), on cache flush (`apex_color_cache_flush()`), and by
  `attach()` as a fallback when the file is missing or was written by an older
  renderer.
- **Not deleted** by `regenerate()`. If no colors are set, no file is created
  and an existing file is kept.
- **Deleted** only by an explicit `delete()`, which `apex_color_uninstall()`
  calls.
- **Skipped** when the same inputs already rendered to nothing and there is no
  file. The input hash (colors plus renderer fingerprint) is kept in State.
- **Attached** as the `apex_color/region-colors` library on APEX themes only,
  with the `config:<theme>.settings` cache tag and the `theme` context.


### Sanitizer boundary

The generated file is served to every anonymous visitor, and `color__*` keys can
be written by Drush, config import or migrations without going through the
editor's write check. `ColorOptimizer::collectColors()` therefore runs each
value through `CssColorSanitizerInterface::sanitize()` (gradients not allowed)
on the read path and drops any value that fails. `RegionColorStateWriter`
checks the same values on write as a second line of defense.

For end-to-end usage and screenshots see the
[APEX documentation hub](https://apex.flashwebcenter.com).


## Troubleshooting

**A named harmony produces angles that are not that harmony.** That was real:
several harmonies returned geometry their label did not describe.
`ColorGeneratorPaletteTest` and `ColorGeneratorVocabularyDriftTest` pin the
vocabulary and the maths now. **If a harmony looks wrong, check the generated
angles rather than the swatches**. The swatches are downstream of the bug.

**The generated style sheet 404s on a site with CSS aggregation on.** Fixed.
The persisted file is addressable under aggregation, but it is the shape to
suspect first if region colors stop applying only on production.

**A setting's label and its behavior disagree.** One field's label was once
stated twice in the same file, and **the copy nobody reads was the correct
one**. `FieldLabelDriftTest` pins labels to their single owner. When a control
does not do what its label says, check whether the label has two declarations
before assuming the behavior is wrong.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
