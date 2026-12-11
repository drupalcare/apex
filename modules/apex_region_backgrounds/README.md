# APEX Region Backgrounds

Per-region background image, color, and gradient overrides for APEX theme. Adds
a "Backgrounds" vertical tab to each region accordion in theme settings;
generates CSS that composes over apex_schemes via source-order cascade.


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

APEX Region Backgrounds is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
- `apex:apex_schemes`
- `drupal:image`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_region_backgrounds
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module builds its config schema in PHP rather than YAML — see `src/Hook/ApexRegionBackgroundsConfigSchema.php`, which declares it dynamically. The key count is therefore a runtime fact and is deliberately not restated here.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**A region goes blank instead of showing its background.** A **half-finished
gradient** used to do exactly that. An incomplete configuration produced an
empty background rather than falling back to something. If a region is blank,
check whether a gradient is partially configured before checking the image.

**The setting saves correctly and the page is still wrong.** That was this
module's Stage 1 finding in one line: **the controls worked and the machinery
around them did not.** Storage, form and read-back were all correct while the
CSS pipeline was defective. **A round-trip through the form proves the form,
not the feature**. `RegionBackgroundsCssFileTest` asserts the generated file.

**A bound differs between two of the 126 keys.** It cannot: they all take their
bound from one constant, and `GeneratedSchemaBoundDriftTest` pins that. A
disagreement is a bug.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
