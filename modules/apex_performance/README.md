# APEX Performance

Centralized performance optimization: content visibility, speculation rules,
bfcache, resource hints, font metrics, embed facades, and more.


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

APEX Performance is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_font`
- `apex:apex_theme_settings`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_performance
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **15 settings** under `apex_apex_performance.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_performance.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**Turning something on here makes the site feel slower, not faster.** Check
what else is enabled before changing this module's settings. **Five features
across three APEX modules answer the same question: "what happens between the
click and the next page"**, and all of them ship enabled: speculation-rules
prefetch (here), the preloader overlay, view transitions, the page-load fade
and the scroll fade.

They interfere. **Prefetch removes the wait the preloader exists to cover**,
and the preloader's capture-phase click handler paints an opaque full-viewport
overlay *before* navigation, so view transitions photograph that overlay at
both ends and do nothing at all. The net effect for an anonymous visitor can be
**four sequential reveal animations on a page that was already in cache**. Each
feature is individually reasonable and nothing in the UI says any of this.
The feature register in the APEX git repository
(`docs/architecture/APEX-FEATURE-REGISTER.md`, not in the release package)
lists them by job.

**Speculation rules are a security surface, not just a performance one.** They
tell the browser to fetch URLs ahead of a click, so anything interpolated into
them is attacker-influenced if it comes from content. That is why the
speculation-rules builder is sanitized core-first and has its own test.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
