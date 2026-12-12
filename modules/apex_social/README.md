# APEX Social Icons

Configurable social media icon blocks with support for custom platforms and
SVG icons.


## Table of contents

- Overview
- Features
- Requirements
- Installation
- Configuration
- Usage
- Adding custom icons
- CSS Customization
- Accessibility
- Troubleshooting
- Changelog
- Maintainers
- License


## Overview

APEX Social Icons is part of the
[APEX design system](https://www.drupal.org/project/apex), a Drupal 11.3+
design system providing region-aware tokens, runtime color schemes,
accessibility and editorial controls.

Icons are placed as ordinary Drupal blocks, so a site can have several
independent sets in different regions with different platforms, sizes and
color modes.


## Features

- **Block-based**: Place social icons anywhere using Drupal's Block Layout
- **Multiple instances**: Add different social icon blocks to different regions
- **17 built-in platforms**: Facebook, X (Twitter), Instagram, LinkedIn,
  YouTube, Pinterest, Bluesky, Mastodon, Reddit, WhatsApp, Telegram, Snapchat,
  Threads, TikTok, Drupal, RSS, Email
- **Custom platforms**: Add any platform with your own SVG icon
- **Drag-and-drop ordering**: Reorder icons easily in the block configuration
- **Size options**: Small, Medium, Large
- **Color modes**: Brand colors or single custom color
- **Accessible**: WCAG 2.1 AA compliant with ARIA labels and keyboard support
- **RTL/LTR support**: Full bidirectional support using CSS logical properties


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `drupal:block`
- `apex:apex`
- `apex:apex_theme_settings`
<!-- /APEX-DERIVED -->


## Installation

1. Enable the module:

   ```bash
   drush en apex_social
   ```

1. Clear caches:
   ```bash
   drush cr
   ```


## Configuration

All configuration is per block, in the block's own configuration form under
**Structure > Block Layout**. There is no site-wide settings page. See
**Usage** for the sequence.

<!-- APEX-DERIVED: settings -->
This module declares **10 settings** under `block.settings.apex_social_icons`. The full list with types, labels and defaults is `config/schema/apex_social.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

1. Go to **Structure > Block Layout**
1. Click **Place block** in your desired region
1. Search for "Social Icons" and click **Place block**
1. Configure your social links:
   - Add links by selecting a platform and entering the URL
   - For custom platforms, provide a label, SVG icon, and brand color
   - Drag to reorder icons
   - Enable/disable individual icons
1. Configure display settings:
   - Choose icon size (Small, Medium, Large)
   - Select color mode (Brand colors or Custom)
1. Save the block


## Adding custom icons

When adding a custom platform, you need to provide an SVG icon. For best
results, follow these guidelines:


### SVG Requirements

1. **Use `fill="currentColor"`** on path elements for color inheritance
1. **Include a `viewBox` attribute** for proper scaling
1. **Keep the SVG simple** - avoid embedded styles or scripts
1. **Recommended viewBox**: `0 0 24 24` or `0 0 30 30`


### Example custom SVG

```svg
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
<path fill="currentColor" d="M12 0C5.373 0 0 5.373 0 12s5.373 12 12 12 12-5.373
12-12S18.627 0 12 0zm..."/>
</svg>
```


### Tips for custom icons

- **Find SVG icons**: Sites like [Simple Icons](https://simpleicons.org/)
  provide brand SVGs that work well
- **Convert to single path**: If your SVG has multiple paths, they should all
  use `fill="currentColor"`
- **Test colors**: Ensure the icon looks good in both brand color and monochrome
  modes
- **Check sizing**: The icon should scale properly at all three sizes


## CSS Customization

The module uses CSS custom properties that can be overridden in your theme:

```css
:root {
  /* Size customization */
  --apex-social-size-small: 1.875rem;
  --apex-social-size-medium: 2.5rem;
  --apex-social-size-large: 4rem;

  /* Spacing */
  --apex-social-gap: 0.5rem;
  --apex-social-gap-medium: 0.75rem;
  --apex-social-gap-large: 1rem;

  /* Animation */
  --apex-social-transition: 0.3s ease;

  /* Override brand colors */
  --apex-social-facebook: #1877f2;
  --apex-social-twitter: #000000;
  /* ... etc */
}
```


## Accessibility

This module follows WCAG 2.1 AA guidelines:

- **Semantic HTML**: Uses `<nav>` with proper `role` and `aria-label`
- **Screen reader support**: Each link has `aria-label` describing the
  destination
- **Keyboard navigation**: Full keyboard support with visible focus states
- **Reduced motion**: Respects `prefers-reduced-motion` preference
- **High contrast**: Works in forced-colors mode


## Troubleshooting

**A custom icon renders as a blank space.** The SVG is sanitized before storage
and anything outside the allowed attribute set is dropped. A `viewBox` is
required. Without one the icon has no intrinsic size to scale from.

**A custom icon ignores the color mode.** Color inheritance needs
`fill="currentColor"` on every path; a literal `fill="#1877f2"` keeps that
color in both modes.

**A per-link color does something strange to the markup.** It used to do
something worse: **a stored color could inject two CSS declarations into the
`style` attribute**, escaping its own declaration. Values are sanitized through
the shared sanitizer now. **A color field is a CSS sink, not a string field.**

**Turning off Custom color mode leaves the old color behind.** It should not
— switching it off **deletes** the color it gated, so re-enabling starts from
the brand color. A value that outlives its own toggle silently reappears.

**An email link opens with a doubled `mailto:`.** Fixed: one prefix, not two.
If you see it again, the URL is being prefixed twice.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the
[APEX design system](https://www.drupal.org/project/apex).
