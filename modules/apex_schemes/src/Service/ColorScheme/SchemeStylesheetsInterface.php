<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

/**
 * The style sheet behind each scheme selection, generated only when used.
 *
 * One concern: turning a selection (scheme, page mode, region backgrounds)
 * into the file a page links. Predefined and custom style sheets are written
 * on demand for the selections in use and no others; a signature scheme's
 * file ships with the module.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemeStylesheetsInterface {

  /**
   * The style sheet a selection renders with, generating it when missing.
   *
   * @param \Drupal\apex_schemes\Service\ColorScheme\SchemeSelection $selection
   *   The selection.
   * @param bool $regenerate
   *   Rewrite a generated file even when it exists.
   *
   * @return string|null
   *   A `public://` URI (predefined, custom) or a module-relative path
   *   (signature), or NULL when there is none.
   */
  public function uriFor(SchemeSelection $selection, bool $regenerate = FALSE): ?string;

  /**
   * The style sheets of every selection in use, generated when missing.
   *
   * The selections are ColorSchemeNegotiatorInterface::usedSelections(), the
   * one "used" list; garbage collection keeps exactly these files.
   *
   * @param bool $regenerate
   *   Rewrite each generated file even when it exists.
   *
   * @return array<string, string>
   *   Style sheet URI or path, keyed by SchemeSelection::key().
   */
  public function usedUris(bool $regenerate = FALSE): array;

}
