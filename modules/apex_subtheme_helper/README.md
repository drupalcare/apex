# APEX sub-theme helper

Holds the theme code that APEX sub-themes may not hold themselves, because they
carry no `.theme` file.


## Table of contents

- Overview
- Requirements
- Installation
- Configuration
- Search engine hints
- Usage
- Troubleshooting
- Changelog
- Maintainers
- License


## Overview

Holds the theme code that the APEX sub-themes may not hold themselves, because
no APEX theme carries a `.theme` file. A sub-theme's code runs only while that
sub-theme is in use: it is the active theme or a base theme of the active
theme, and APEX reports the active theme as APEX-based. So a theme built on
`apex_saas` also gets the `apex_saas` code.

This module ships as part of the
[APEX design system](https://www.drupal.org/project/apex). Report problems in
the [APEX issue queue](https://www.drupal.org/project/issues/apex).


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- `apex:apex`
<!-- /APEX-DERIVED -->


## Installation

Enable the module together with an APEX sub-theme:

```bash
drush en apex_subtheme_helper
```


## Configuration

This module has no settings form.

<!-- APEX-DERIVED: settings -->
This module declares **1 setting** under `apex_subtheme_helper.recipe_pages`. The full list with types, labels and defaults is `config/schema/apex_subtheme_helper.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->

The service `apex_subtheme_helper.subtheme_detection`
(`src/SubthemeDetection.php`) is the one place that answers which sub-themes
are in use. It is built on `apex.theme_detection`.

Each sub-theme that has code has one class in `src/Subtheme/` (government,
healthcare, publication, studio, university), registered as the service
`apex_subtheme_helper.subtheme.<theme>` and tagged
`apex_subtheme_helper.subtheme`. `src/Hook/SubthemePreprocessHooks.php` runs
the page preprocess of every in-use sub-theme after the base theme's own
preprocess. A sub-theme is served by this module when its `info.yml` lists
`apex:apex_subtheme_helper` as a dependency. To give another sub-theme code,
add one class and one service entry.

A sub-theme's demo recipe may ship the config object
`apex_subtheme_helper.recipe_pages`, which names the front page, the access
denied (403) page and the not found (404) page by node UUID. When that recipe
has been applied, `src/EventSubscriber/RecipePagesSubscriber.php` sets the
site's front, 403 and 404 pages (Configuration > System > Basic site settings)
to those nodes. A UUID with no matching node is logged and skipped. Pages you
change afterwards stay as you set them: the subscriber acts only when a recipe
that ships this config object is applied.


## Search engine hints

While a sub-theme this module serves is in use, `src/Hook/RobotsHooks.php`
does two things:

- With Robots.txt and Simple XML Sitemap enabled, `robots.txt` gets a
  `Sitemap:` line with the default sitemap's full address on the current
  host. It is left out when the stored robots.txt text already has one.
- With Metatag enabled, the login page (`user.login`) and the sitemap page
  (`sitemap.page`) get `noindex, follow`, unless a robots value is already
  set for them.

Neither is added when Hatchout's `hatchout_site` module (or `fw_site`, its
former name) is enabled, because it prints the same line and tag. The Sitemap line is also left to `apex_author`
or `fwc_docs` when either is enabled.


## Usage

There is nothing to run. Enable the module together with an APEX sub-theme and
make that sub-theme the active theme, or a base theme of the active theme. The
module then runs that sub-theme's page preprocess after the base theme's own,
and applies the search engine hints below.

A sub-theme is served only when its `info.yml` lists
`apex:apex_subtheme_helper` as a dependency. To check which sub-themes the
module treats as in use, ask the service `apex_subtheme_helper.subtheme_detection`.


## Troubleshooting

**A sub-theme's code does not run.** Check that the sub-theme is the active
theme or a base theme of it, and that its `info.yml` lists
`apex:apex_subtheme_helper` as a dependency. Then rebuild the caches.

**The `Sitemap:` line is missing from `robots.txt`.** It needs Robots.txt and
Simple XML Sitemap enabled. It is left out when the stored robots.txt text
already has one, and when `hatchout_site`, `fw_site`, `apex_author` or
`fwc_docs` is enabled, because those print it themselves.

**The login or sitemap page is not marked `noindex, follow`.** It needs Metatag
enabled. A robots value already set for the page is left alone, and the tag is
not added when `hatchout_site` or `fw_site` is enabled.


## Changelog

This module keeps no changelog file of its own. Changes ship with the release
notes of the [APEX design system](https://www.drupal.org/project/apex).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
