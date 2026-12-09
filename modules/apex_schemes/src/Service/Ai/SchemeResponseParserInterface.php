<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\Ai;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;

/**
 * Interface for AI response parsing.
 *
 * Parses and validates AI responses into structured color schemes.
 *
 * @package Drupal\apex_ai_gateway\Service\Response
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemeResponseParserInterface {

  /**
   * Parses an AI response into a structured color scheme.
   *
   * Extracts JSON from the response and, when it is v3 engine intent
   * (palette + mode), runs SchemeColorGenerator to produce the regions.
   * Anything else is refused — the engine is the only way a scheme gets
   * built, which is the one-owner requirement in
   * docs/architecture/LIGHT-DARK-MIXED.md § 7.
   *
   * @param string $response
   *   The raw AI response text.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   The ground set the engine applies. The editor answers this, not the
   *   model: the model proposes five colors, and never backgrounds.
   * @param \Drupal\apex_schemes\SchemeMode $mode
   *   The page mode the engine builds in — the editor's answer to the Page
   *   mode dropdown. REQUIRED, and deliberately not defaulted: the model
   *   echoes a `mode` back in its reply and this used to be read from there,
   *   so a model that disagreed with the dropdown silently won. A default
   *   here is how the editor's answer got lost the first time.
   *
   * @return array<string, array<string, string>>|null
   *   The parsed color scheme array with all regions and fields,
   *   or NULL if parsing failed.
   */
  public function parse(
    string $response,
    GroundSet $groundSet,
    SchemeMode $mode,
  ): ?array;

  /**
   * Reads the five colors from an AI response.
   *
   * The same reading ::parse() expands into regions, returned so a caller can
   * keep the colors the regions came from. A saved AI scheme then
   * re-generates through the engine alone, with no second AI call.
   *
   * @param string $response
   *   The raw AI response text.
   *
   * @return array<string, string>|null
   *   Role => lowercase hex, in canonical role order, or NULL when the reply
   *   is not a usable engine intent.
   */
  public function parsePalette(string $response): ?array;

  /**
   * Validates a color scheme for WCAG compliance.
   *
   * Checks all text/background combinations for contrast ratios.
   *
   * @param array<string, array<string, string>> $scheme
   *   The color scheme to validate.
   *
   * @return array{valid: bool, errors: list<string>, warnings: array<int, array{region: string, pair: string, ratio: float, required: float, color1: string, color2: string}>}
   *   An array with keys:
   *   - 'valid': (bool) Whether the scheme is valid.
   *   - 'errors': (array) List of validation errors.
   *   - 'warnings': (array) List of WCAG contrast warnings.
   */
  public function validate(array $scheme): array;

  /**
   * Checks if a color value is valid.
   *
   * Accepts hex colors, CSS color functions, and gradients.
   *
   * @param mixed $color
   *   The color value to check.
   *
   * @return bool
   *   TRUE if valid, FALSE otherwise.
   */
  public function isValidColor(mixed $color): bool;

}
