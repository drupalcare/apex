<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

/**
 * Value object for scheme template parse results.
 *
 * Carries the normalized template data and any validation
 * errors from parsing.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final readonly class SchemeTemplateResult {

  /**
   * Constructs a SchemeTemplateResult.
   *
   * @param bool $valid
   *   Whether the template passed validation.
   * @param array<int|string, mixed> $template
   *   The normalized template data. Empty if invalid.
   * @param array<int, string> $errors
   *   Validation error messages.
   */
  public function __construct(
    public bool $valid,
    public array $template,
    public array $errors,
  ) {}

  /**
   * Creates a successful result.
   *
   * @param array<int|string, mixed> $template
   *   The normalized template data.
   *
   * @return self
   *   A valid result.
   */
  public static function success(array $template): self {
    return new self(TRUE, $template, []);
  }

  /**
   * Creates a failed result.
   *
   * @param array<int, string> $errors
   *   Validation error messages.
   *
   * @return self
   *   An invalid result.
   */
  public static function failure(array $errors): self {
    return new self(FALSE, [], $errors);
  }

}
