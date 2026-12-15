# APEX Font

Provides font management services for APEX theme including Google Fonts, Font
Awesome, and custom font imports.


## Table of contents

- Overview
- Requirements
- Installation
- Configuration
- Usage
- Fonts
- Icon libraries
- Troubleshooting
- Changelog
- Maintainers
- License


## Overview

APEX Font is part of the [APEX design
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
drush en apex_font
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **24 settings** under `apex_apex_font.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_font.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Fonts

The module ships 133 font definitions in four lists under `data/fonts/`:
48 text fonts (`global`), 34 heading fonts (`heading`), 26 site name fonts
(`site-name`) and 25 special fonts (`special`). The Heading Fonts tab lists
the 34 heading fonts. To set headings in one of the 48 text fonts instead,
tick "Use a global site font for headings instead" and pick the font from
the second list. A font used for both text and headings loads its file once.

Each definition carries the `family` name and a generic `fallback`. The
module writes them inline as `--apex-font-<slot>` and
`--apex-font-<slot>-fallback`, together with one `.<font-id>` utility class
per selected font. A font used in two slots loads its file once and both
slots apply.


## Icon libraries

**Two icon sets, each offered BOTH ways**: served from this module, or from
its CDN. `font__awesome_local_on` and `font__material_symbols_local_on` choose,
and the two options render the same icons either way.

| | shipped here | from a CDN |
|---|---|---|
| **Font Awesome 7.0.1** | `assets/font-awesome-7.0.1.css` + 4 woff2, **240 KB** | cdnjs, with a Subresource Integrity hash |
| **Material Symbols** | one style sheet + one variable font per style, **~300-360 KB each** | Google Fonts `css2` |

**Why local is worth the tarball weight.** A CDN font is a third-party request
carrying the visitor's IP and Referer to a host the site owner does not
control. Serving locally removes that entirely, which is what a GDPR-conscious
site needs: the same reason the Google font tabs have had a local option for
years.

**The preconnect hint follows the setting.** `getActiveCdnDomains()` advertises
cdnjs only when Font Awesome is actually fetched from there, and the Google
hosts only when Material Symbols is. A preconnect to a host the page never
contacts is a wasted connection and a privacy hint that is untrue, and nothing
on the rendered page would reveal it, so it is pinned by a test.

**Font Awesome ships CSS only, no JS.** Upstream offers `all.min.css` and
`all.min.js` as two complete implementations of the same icon set; loading both
is pure duplication. The local bundle is webfonts + CSS, so the CDN option is
too. Otherwise "local or CDN" would not be the same feature.

**Material Symbols carries no SRI hash, and cannot.** Google's `css2` endpoint
varies its response by User-Agent, so a fixed hash would break the asset for
some browsers rather than protect it. Sites that want the guarantee should
switch the local option on.

**Removed 2026-09-09:** Font Awesome 4.7, 5.9 and 6.7 (the maintainer kept the
latest only), and Bootstrap, Animate.css, AOS and GLightbox. Nothing in the
APEX suite consumed any of them, Animate.css and AOS duplicated
`apex_animation`, and GLightbox duplicated `vvjl`. The generic CDN-library
mechanism went with them, since those four were its only entries.
`https://cdn.jsdelivr.net` is no longer contacted at all.

**An external style sheet cannot join the `@layer apex.*` ladder.** The cascade
compares layer rank before specificity, so an un-layered declaration beats a
layered one at any specificity. A file loaded by URL cannot be layered, so the
bundled copies are deliberately un-layered too. Otherwise the local and CDN
options would behave differently in the cascade.


## Troubleshooting

**The Title Font setting changes the wrong thing.** It used to. It restyled
the **site name** while the **page title never changed at all**. Both halves
were wrong at once, which is why it survived: someone checking "does this
setting do something?" saw that it did. **Check the element you meant, not
whether anything moved.** `FontCssVariableContractDriftTest` pins which
variable feeds which element.

**A font loads slowly, or a preconnect hint points somewhere unused.**
Preconnect hints are now emitted only for CDN domains actually in use.
Speculatively preconnecting to unused domains costs a connection each and buys
nothing.

**Documentation describes a font bug you cannot reproduce.** Four documents
that still described a fixed bug as live were retired for exactly this reason.
If you find another, report it. **A document that outlives its defect is worse
than no document**, because it sends the reader chasing a problem that is gone.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.

**The module's code is GPL-2.0-or-later. The 285 font binaries it bundles are
not**. They are third-party assets under their own licenses, and each one's
license text ships in that family's own directory under `assets/font-files/`.

- **128 families**: SIL Open Font License 1.1 (`OFL.txt`)
- **4 families** (`crushed`, `irish-grover`, `redressed`, `slackey`): Apache
  License 2.0 (`LICENSE-APACHE.txt`)
- **1 family** (`ubuntu`): Ubuntu Font Licence 1.0 (`UFL.txt`)
- **Font Awesome 7.0.1**: CC BY 4.0 for the icons, OFL 1.1 for the fonts,
  MIT for `assets/font-awesome-7.0.1.css` (`LICENSE.txt`)
- **Material Symbols**: Apache 2.0 for the three variable fonts and the
  `assets/material-symbols-*.css` style sheets (`LICENSE-APACHE.txt`)

All of them are GPL-compatible, which is not the same as compliant: OFL 1.1 and
MIT both require the notice and the text to travel with the files. The full
index, with each family's upstream source, is
[LICENSES.md](./LICENSES.md), and `BundledFontLicenceDriftTest` fails if a
bundled family ever arrives without its license.
