# APEX Style

Provides region styling features including CSS classes, borders, and rounded
corners for APEX theme.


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

APEX Style is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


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
drush en apex_style
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **94 settings** under `apex_apex_style.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_style.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**A body-class checkbox is ticked and the class is not on the page.** Five of
them were exactly that. `BodyClassBuilderTest` pins the emitted classes now.
**Check the rendered `<body>`, not the saved setting**. This module's whole
output is classes, so a saved-but-unemitted class is the entire failure.

**Sticky nav stops working when another feature is enabled.** The flip-header
feature used to **silently cancel sticky nav**. The two are independent now:
`nav-sticky.css` re-asserts `position: sticky` over the flip rule by
specificity. Two features here can still defeat each other without either
reporting anything; if sticky behavior changes after you enable something
unrelated, suspect interaction before configuration.

**Sticky Header is on and the header still scrolls away.** It works only while
the Primary Navigation region is empty; with a block there, the header scrolls
normally and Sticky Primary Navigation applies instead, so two bars never stack.

**A value is refused and nothing says why.** It used to be refused silently.
**"None" now means none** and a refused value reports itself.

**A CSS file exists in this module and never loads.** Six did: shipped in no
library, downloaded by nothing, styling nothing. If you find a seventh, it is
dead rather than dormant.

**A region is styled in the wrong place.** The **roster** owns which regions
sit where; this module derives from it. It does not hold its own opinion.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
