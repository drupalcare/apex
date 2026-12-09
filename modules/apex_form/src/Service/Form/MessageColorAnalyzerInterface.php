<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Form;

/**
 * Interface for message color analyzer service.
 *
 * Outputs one base custom property per message type; the CSS derives the
 * variants with color-mix().
 *
 * @package Drupal\apex_form\Service\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface MessageColorAnalyzerInterface {

  /**
   * Default color for error messages.
   */
  public const DEFAULT_ERROR = '#dc3545';

  /**
   * Default color for warning messages.
   */
  public const DEFAULT_WARNING = '#ffc107';

  /**
   * Default color for status (success) messages.
   */
  public const DEFAULT_STATUS = '#198754';

  /**
   * Default color for info messages.
   */
  public const DEFAULT_INFO = '#0d6efd';

  /**
   * Message type key for error.
   */
  public const TYPE_ERROR = 'error';

  /**
   * Message type key for warning.
   */
  public const TYPE_WARNING = 'warning';

  /**
   * Message type key for status.
   */
  public const TYPE_STATUS = 'status';

  /**
   * Message type key for info.
   */
  public const TYPE_INFO = 'info';

  /**
   * Generates CSS variable declarations for all 4 message types.
   *
   * Outputs one --apex-msg-{type} variable per type, scoped to .apex-page.
   *
   * @param string $themeName
   *   The theme machine name for retrieving saved settings.
   *
   * @return string
   *   CSS string with 4 base color declarations scoped to .apex-page.
   */
  public function buildCss(string $themeName): string;

  /**
   * Gets the default colors for all message types.
   *
   * @return array<string, string>
   *   Associative array keyed by message type with default hex colors.
   */
  public function getDefaults(): array;

}
