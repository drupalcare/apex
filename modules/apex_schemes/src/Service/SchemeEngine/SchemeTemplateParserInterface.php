<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

/**
 * Interface for parsing and validating scheme YAML templates.
 *
 * Two-pass validation: structural (required sections, unknown keys, types),
 * then semantic (hex colors, categories, palette distinctness). Schema v3
 * only.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemeTemplateParserInterface {

  /**
   * Parses and validates a scheme template array.
   *
   * Accepts a decoded YAML array (not raw YAML string) and
   * returns a validated, normalized template structure.
   *
   * @param array<int|string, mixed> $template
   *   The decoded YAML template data.
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\SchemeTemplateResult
   *   The parse result containing the normalized template
   *   and any validation errors.
   */
  public function parse(array $template): SchemeTemplateResult;

}
