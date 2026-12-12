# APEX Blueprint

Provides visual blueprint of page HTML structure for APEX theme settings.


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

APEX Blueprint is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system providing
region-aware tokens, runtime color schemes, accessibility, and editorial
controls.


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
drush en apex_blueprint
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **no settings of its own**. Its schema file (`config/schema/apex_blueprint.schema.yml`) is a documented placeholder, and the module stores nothing under its own keys.
<!-- /APEX-DERIVED -->


## Usage

**Public blueprint page.** `/apex/blueprint` is a standalone, indexable HTML
page showing how the site's pages are built: the active APEX theme's regions
in page order, with each region's purpose, examples and what it can do, each
container stacking into one column at its own breakpoint. It carries no theme,
toolbar or script, and wears the site's active color scheme. It needs the
`view apex blueprint` permission, which nothing grants by default: give it to
the roles that should see it (for example anonymous, to link it from a menu,
opening in a new tab). It shows no block placement, and it answers 404 when the
active theme is not APEX-based.

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**A selector this view taught me does not match anything.** That was a real
defect and it is the one worth knowing about: **every selector the layout view
taught once matched nothing at all**, and the four container banners taught
half a set. The module's whole job is telling a builder what to target, so a
wrong selector here is the feature being confidently wrong rather than
missing. `BlueprintRosterDriftTest` and `RegionRosterThemeContractDriftTest`
pin the roster against the theme now.

**Report a selector that does not match.** That is a bug in this module, not
in your CSS.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
