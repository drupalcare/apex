# APEX Responsive Image

Layout-aware responsive image sizing. Calculates accurate sizes attributes based
on actual region slot widths instead of viewport breakpoints.


## Table of contents

- Overview
- Requirements
- Installation
- Configuration
- Usage
- Troubleshooting
- Debug
- Changelog
- Maintainers
- License


## Overview

APEX Responsive Image is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_layout`
- `apex:apex_width`
- `drupal:image`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_responsive_image
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **7 settings** under `apex_responsive_image.responsive_image_mode.*`. The full list with types, labels and defaults is `config/schema/apex_responsive_image.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**The `sizes` attribute is wrong for a region.** The honest answer is that this
module **cannot always know which region it is rendering in**, and it used to
guess. It stopped guessing. An incorrect `sizes` is now a fallback rather than
a confident wrong answer. **If you need region-accurate sizes, the region has
to be supplied, not inferred.**

**The largest image on the page loads late.** The LCP image is deliberately
kept **out** of lazy loading. Lazy-loading the one image that decides the
metric delays exactly the thing being measured.

**The 768 and 992 breakpoint fallbacks do not match each other, and that is
deliberate.** It is documented rather than left to be discovered, because it
looks exactly like drift. **Do not "fix" them into agreement**. Read the note
first.

**A width setting disagrees with the image style.** `min_width` was retired for
being a second copy of the image style's own width. If you find another
duplicate of that fact, it is a bug rather than a convenience.


## Debug

A debug overlay shows each image's active image style, the viewport width
and every `srcset` entry. It is a per-environment flag in `state`, never
exported, and it is not cache-aware: pages cached before a toggle keep the old
answer until the caches are rebuilt. So every toggle is two commands:

```bash
drush state:set apex_responsive_image.debug 1
drush cr
```

```bash
drush state:del apex_responsive_image.debug
drush cr
```


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
