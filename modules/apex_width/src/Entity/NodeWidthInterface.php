<?php

declare(strict_types=1);

namespace Drupal\apex_width\Entity;

use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Interface for Node Width entity.
 *
 * Stores custom width settings for individual nodes, allowing per-node
 * width overrides that take precedence over bundle and site-wide settings.
 *
 * @package Drupal\apex_width\Entity
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface NodeWidthInterface extends ContentEntityInterface {

  /**
   * Gets the node ID associated with this width setting.
   *
   * @return int
   *   The node ID.
   */
  public function getNodeId(): int;

  /**
   * Sets the node ID.
   *
   * @param int $node_id
   *   The node ID.
   *
   * @return $this
   */
  public function setNodeId(int $node_id): self;

  /**
   * Gets the width value.
   *
   * @return float
   *   The width value (e.g., 1600, 100, 1.5).
   */
  public function getWidthValue(): float;

  /**
   * Sets the width value.
   *
   * @param float $value
   *   The width value (supports decimals like 1.5rem).
   *
   * @return $this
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
   * @param string $unit
   *   The width unit ('px' or 'rem').
   *
   * @return $this
   */
  public function setWidthUnit(string $unit): self;

  /**
   * Gets the formatted width string.
   *
   * @return string
   *   The formatted width (e.g., '1600px', '100rem').
   */
  public function getFormattedWidth(): string;

}
