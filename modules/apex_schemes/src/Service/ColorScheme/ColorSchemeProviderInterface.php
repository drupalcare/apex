<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

/**
 * Interface for color scheme providers.
 *
 * Implementations supply schemes from different sources
 * (YAML files, custom entities, etc.) to the central
 * ColorSchemeRegistry via tagged service collection.
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorSchemeProviderInterface {

  /**
   * Returns all schemes from this provider.
   *
   * Each scheme array must contain at minimum:
   *   - id: (string) Unique scheme identifier.
   *   - label: (string) Human-readable label.
   *   - category: (string) Category machine name.
   *   - css_uri: (string) Signature schemes only: the style sheet shipped
   *     inside the module, as a path relative to the module root. Generated
   *     schemes (predefined, custom) carry none: their style sheets are
   *     written on demand per selection in use (SchemeStylesheetsInterface),
   *     since registry shape :3.
   *   - type: (string) 'predefined', 'custom' or 'signature'.
   *
   * A provider MAY also supply:
   *   - palette: (array) The five PaletteRole values the picker draws its
   *     swatches from. A provider that knows its own colors wins over the
   *     scheme_templates scan; one that omits this renders the neutral
   *     fallback — five identical grays, whatever the scheme looks like.
   *
   * @return array<string, array<string, mixed>>
   *   Scheme data keyed by scheme ID.
   */
  public function getSchemes(): array;

  /**
   * Clears any cached scheme data held by this provider.
   */
  public function clearCache(): void;

}
