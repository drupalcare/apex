# APEX sub-theme helper

Holds the theme code that the APEX sub-themes may not hold themselves, because
no APEX theme carries a `.theme` file. A sub-theme's code runs only while that
sub-theme is in use: it is the active theme or a base theme of the active
theme, and APEX reports the active theme as APEX-based. So a theme built on
`apex_saas` also gets the `apex_saas` code.

This module ships as part of the
[APEX design system](https://www.drupal.org/project/apex). Report problems in
the [APEX issue queue](https://www.drupal.org/project/issues/apex).


## Requirements

- Drupal core `^11.3 || ^12`
- `apex:apex`


## Installation

Enable the module together with an APEX sub-theme:

```bash
drush en apex_subtheme_helper
```


## Configuration

This module has no settings form.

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


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)
