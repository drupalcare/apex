<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_schemes\ColorSchemeInterface;

/**
 * Interface for generating CSS from custom color schemes.
 *
 * This service converts custom color scheme entities into CSS files
 * that can be attached to the page to override default colors.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface CustomSchemeCssGeneratorInterface {

  /**
   * Generates CSS for a custom color scheme and saves it to a file.
   *
   * @param \Drupal\apex_schemes\ColorSchemeInterface $scheme
   *   The custom color scheme entity.
   *
   * @return bool
   *   TRUE if the CSS was successfully generated and saved, FALSE otherwise.
   */
  public function generate(ColorSchemeInterface $scheme): bool;

  /**
   * Generates the CSS string for a custom color scheme.
   *
   * @param \Drupal\apex_schemes\ColorSchemeInterface $scheme
   *   The custom color scheme entity.
   *
   * @return string
   *   The generated CSS string.
   */
  public function generateCss(ColorSchemeInterface $scheme): string;

  /**
   * Gets the registrable stream URI of a scheme's generated CSS file.
   *
   * A `public://` URI, not a URL — the content hash lives in the
   * filename and core resolves the URI to a URL exactly once. See
   * `\Drupal\apex\Service\Css\ApexCssFileManagerInterface`.
   *
   * @param \Drupal\apex_schemes\ColorSchemeInterface $scheme
   *   The custom color scheme entity.
   *
   * @return string|null
   *   The stream URI of the current generation, or NULL if the scheme
   *   has no generated CSS.
   */
  public function getCssAssetUri(ColorSchemeInterface $scheme): ?string;

  /**
   * Checks if a custom color scheme's CSS file exists.
   *
   * @param \Drupal\apex_schemes\ColorSchemeInterface $scheme
   *   The custom color scheme entity.
   *
   * @return bool
   *   TRUE if the CSS file exists, FALSE otherwise.
   */
  public function cssFileExists(ColorSchemeInterface $scheme): bool;

  /**
   * Gets the currently active custom color scheme.
   *
   * @return \Drupal\apex_schemes\ColorSchemeInterface|null
   *   The active custom scheme, or NULL if none is selected.
   */
  public function getActiveScheme(): ?ColorSchemeInterface;

}
