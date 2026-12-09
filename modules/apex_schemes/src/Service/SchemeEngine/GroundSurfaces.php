<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

/**
 * One resolved ground set: 32 backgrounds and the 32 borders that go with it.
 *
 * The pair travels together because a border is not a free choice. Across
 * the reference's 64 neutral surfaces the okL delta between surface and
 * border varies (-0.100..-0.111 light, +0.081..+0.118 dark) while the
 * contrast ratio does not (1.385..1.415): the border keeps the ground's hue
 * and chroma with lightness solved to 1.40:1, which a fixed okL step cannot
 * do. Returning grounds alone would invite a second, drifting rule for
 * borders.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class GroundSurfaces {

  /**
   * Constructs a GroundSurfaces.
   *
   * @param array<string, string> $backgrounds
   *   Region id => hex. Empty when the ground set could not be resolved,
   *   which a caller should treat as "keep the derived grounds" rather than
   *   as "paint nothing".
   * @param array<string, string> $borders
   *   Region id => hex, keyed the same way.
   */
  public function __construct(
    public readonly array $backgrounds,
    public readonly array $borders,
  ) {}

  /**
   * An empty pair, for the failure path.
   *
   * @return self
   *   A ground set with no surfaces in it.
   */
  public static function none(): self {
    return new self([], []);
  }

  /**
   * Whether anything was resolved.
   *
   * @return bool
   *   TRUE when at least one surface has a color.
   */
  public function isEmpty(): bool {
    return $this->backgrounds === [] && $this->borders === [];
  }

}
