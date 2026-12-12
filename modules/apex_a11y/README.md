# APEX Accessibility

Provides accessibility features for APEX theme including ARIA landmarks and skip
links configuration.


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

APEX Accessibility is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system providing
region-aware tokens, runtime color schemes, accessibility, and editorial
controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `drupal:system`
- `apex:apex`
- `apex:apex_theme_settings`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_a11y
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **33 settings** under `apex_apex_a11y.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_a11y.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**The theme settings form suddenly refuses to save, complaining about a field
nobody touched.** Check the ARIA and skip-link label fields for one longer than
128 characters. Core enforces `#maxlength` server-side, so an over-long value (
reachable through `drush cset` or a config import even though the form itself
would not accept it) comes back as the field's default and fails validation on
every subsequent save, **including other modules' settings on the same form**.
Shorten the value. The schema and the form both derive their bound from
`ApexA11yDefaults::TEXT_MAXLENGTH` so the two cannot disagree again.

**"Skip to main content" appears without anyone enabling it.** That is the
default, deliberately. It is the WCAG-recommended primary skip target. The
other three skip links are opt-in. `ApexA11yDefaults::SKIP_LINK_DEFAULTS` is
the one owner of those states.

**The WCAG AAA option is switched on and nothing looks different.** The AAA
bundle overrides `--apex-focus-ring-width` and reads
`--apex-interactive-min-size`, both of which `apex_theme` declares. A CSS
Cascade Level 5 comparison stops at layer rank before it ever reaches
specificity, so if the bundle's declarations land in an earlier layer than the
theme's they lose at any specificity. Silently, with the style sheet still
downloading and still visible in the page. **Check which layer each side writes
into, not whether the file loaded.** `AaaCascadeLayerDriftTest` pins this
because the module's other AAA assertions test presence, not effect, and would
stay green with the feature dead.

**The AAA focus ring is 3px and I want a different width.** Feed the token; do
not restate the rule. The bundle sets `--apex-focus-ring-width: 3px` on `:root`
inside `@layer apex.components`, and every `:focus-visible` rule across APEX
reads that token, so one declaration reaches every consumer. **Layer rank is
compared before specificity**, so a value declared in an earlier layer loses
however specific its selector is. Declare yours from `apex.utilities`, the
last rung of the ladder in `modules/apex/css/base/apex-layers.css`, or from
un-layered CSS, which beats every layer:

```css
@layer apex.utilities {
  :root {
    --apex-focus-ring-width: 0.25rem;
  }
}
```

`--apex-interactive-min-size` works the same way. **Do not raise specificity or
reach for `!important`**: neither can cross a layer boundary, so neither is the
thing that decides this, and both make the next override harder.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
