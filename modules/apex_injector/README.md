# APEX Injector

Provides custom CSS and JavaScript injection services for APEX theme including
inline CSS, dynamic CSS files, and dynamic JS files.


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

APEX Injector is part of the [APEX design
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
drush en apex_injector
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **3 settings** under `apex_apex_injector.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_injector.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**Enabling the JS toggle takes the site down.** It used to: a 500 on **every
page**. If a toggle here causes a white screen, disable it via `drush cset`
rather than the UI, because the admin pages are equally affected.

**Order of operations in the sanitizer is the security property.** Null bytes
are stripped **before** pattern matching, not after. Stripping afterwards lets
a null byte split a forbidden token so the pattern never matches it, and the
cleaned string is then what ships. `InjectorSanitizerTest` pins this. **If you
touch the sanitizer, the sequence is the thing to preserve, not just the
patterns.**

**Who may inject is a permission question.** This module puts author-supplied
CSS and JS on every page of the site, so it is gated behind its own permission
rather than "administer themes". Granting it is equivalent to granting script
execution on every page; treat it that way.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
