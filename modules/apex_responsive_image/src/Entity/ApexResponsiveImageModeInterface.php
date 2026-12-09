<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Entity;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Interface for APEX Responsive Image Mode config entity.
 *
 * Defines a reusable responsive image profile that maps image styles
 * to minimum slot widths. Used by the field formatter to generate
 * srcset and sizes attributes.
 *
 * @package Drupal\apex_responsive_image\Entity
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ApexResponsiveImageModeInterface extends ConfigEntityInterface {

  /**
   * Maximum number of image style mappings allowed.
   */
  public const MAX_MAPPINGS = 5;

  /**
   * Gets the image style mappings.
   *
   * @return array<array{image_style: string}>
   *   Mappings in the order the site builder arranged them. Order is not
   *   significant: each becomes a srcset candidate carrying its own `w`
   *   descriptor, and the browser selects on the descriptor, not position.
   */
  public function getMappings(): array;

  /**
   * Sets the image style mappings.
   *
   * @param array<array{image_style: string}> $mappings
   *   Array of mappings to set.
   *
   * @return $this
   */
  public function setMappings(array $mappings): self;

  /**
   * Gets the fallback image style machine name.
   *
   * @return string
   *   The fallback image style ID.
   */
  public function getFallbackImageStyle(): string;

  /**
   * Sets the fallback image style.
   *
   * @param string $imageStyle
   *   The fallback image style machine name.
   *
   * @return $this
   */
  public function setFallbackImageStyle(string $imageStyle): self;

}
