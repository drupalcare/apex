<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Editor;

/**
 * The icons an author may place in text: whatever the theme folders hold.
 *
 * Each theme in a chain may ship `wysiwyg-icons/<name>.svg`. The set for a
 * theme is the union of its base themes' folders and its own, a child's file
 * replacing a parent's of the same name (as templates do). There is no list
 * in code: the folders are the one source of the icon set.
 *
 * Read by the `apex_form_icon` filter (renders `<apex-icon name>`), the
 * `apex_form_icon` CKEditor 5 plugin (the picker and the editing preview),
 * and ApexFormIconHooks (no icons, no Icon button).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface WysiwygIconDiscoveryInterface {

  /**
   * The folder, relative to a theme, that holds its icons.
   */
  public const DIRECTORY = 'wysiwyg-icons';

  /**
   * The shape of an icon name: the file name without `.svg`.
   */
  public const NAME_PATTERN = '/^[a-z][a-z0-9_-]*$/';

  /**
   * The largest icon file read, in bytes (20 KB).
   *
   * The 24 starter icons are under 1 KB each; a file this large is not a
   * cleaned icon, and every icon travels to the editor in drupalSettings.
   */
  public const MAX_FILE_BYTES = 20480;

  /**
   * Above this many icons the picker shows a text filter.
   */
  public const FILTER_THRESHOLD = 24;

  /**
   * Icons that point along the reading direction, so mirror in RTL.
   *
   * Matched by name, so a theme's own `arrow_forward.svg` mirrors too.
   * Material's bidirectionality guidance mirrors arrows that mean
   * forward/back. `open_in_new` is left unmirrored: its arrow points out of
   * the box, not along the line (needs checking against Material's RTL list).
   *
   * @var list<string>
   */
  public const FLIP_IN_RTL = ['arrow_forward', 'arrow_back'];

  /**
   * The class on every icon's root svg element.
   *
   * Its own class, not rule 39's shared `apex-icon` (owner, 2026-10-08), so
   * editor icons are styled apart from menu and theme icons. Painted by
   * css/components/apex-form-content.css, which the apex_form_icon filter
   * attaches wherever it renders an icon.
   */
  public const ICON_CLASS = 'apex-wysiwyg-icon';

  /**
   * The class that mirrors a directional icon under `:dir(rtl)`.
   *
   * Declared next to ::ICON_CLASS in css/components/apex-form-content.css.
   */
  public const FLIP_CLASS = 'apex-wysiwyg-icon--flip-rtl';

  /**
   * The cache ID prefix; the theme machine name follows it.
   */
  public const CACHE_ID_PREFIX = 'apex_form.wysiwyg_icons:';

  /**
   * The icons a theme offers.
   *
   * @param string $theme
   *   An installed theme's machine name. Any other name has no icons.
   *
   * @return array<string, array{label: string, svg: string}>
   *   Keyed by icon name, in name order. `label` is the humanized name as
   *   plain text ("shopping_cart" is "Shopping cart"): a name a theme
   *   invents has no source string to translate. `svg` is the sanitized,
   *   normalized markup.
   */
  public function getIcons(string $theme): array;

  /**
   * The markup for an icon as placed in text, or NULL when there is none.
   *
   * The name must be an offered name exactly as written; nothing derived from
   * it reaches the filesystem, so `../x` or `home.svg` resolve to NULL.
   *
   * @param string $theme
   *   The theme whose icons are used.
   * @param string $name
   *   The name an author wrote.
   *
   * @return string|null
   *   The SVG, with ::FLIP_CLASS added for a directional icon, or NULL.
   */
  public function render(string $theme, string $name): ?string;

  /**
   * The theme whose icons the editor offers on this request.
   *
   * The active theme when it is APEX (front-end editing, where the filter
   * renders with the same theme); otherwise the default theme, where the
   * text will be shown, since an admin theme such as Gin or Claro is not
   * where the content is read.
   *
   * @return string
   *   A theme machine name.
   */
  public function getEditorTheme(): string;

  /**
   * The cache tags a discovered set carries.
   *
   * @return list<string>
   *   The tags.
   */
  public function getCacheTags(): array;

}
