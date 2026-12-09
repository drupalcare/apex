<?php

declare(strict_types=1);

namespace Drupal\apex_width\Entity;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Provides an interface for the Type Width config entity.
 *
 * Stores a custom width for a single content-type bundle, keyed by the
 * bundle machine name, giving per-bundle widths an exportable config
 * contract with schema.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface TypeWidthInterface extends ConfigEntityInterface {

  /**
   * Gets the numeric width value.
   *
   * @return float
   *   The width value (supports decimals, e.g. 1.5).
   */
  public function getWidthValue(): float;

  /**
   * Sets the numeric width value.
   *
   * @param float $value
   *   The width value.
   *
   * @return $this
   *   The called entity, for chaining.
   */
  public function setWidthValue(float $value): self;

  /**
   * Gets the width unit.
   *
   * @return string
   *   The width unit ('px' or 'rem').
   */
  public function getWidthUnit(): string;

  /**
   * Sets the width unit.
   *
   * Invalid units fall back to the default ('rem').
   *
   * @param string $unit
   *   The width unit ('px' or 'rem').
   *
   * @return $this
   *   The called entity, for chaining.
   */
  public function setWidthUnit(string $unit): self;

  /**
   * Gets the width as a CSS length string.
   *
   * @return string
   *   The value and unit joined, e.g. '1200px' or '80rem'.
   */
  public function getFormattedWidth(): string;

}
