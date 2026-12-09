<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;

/**
 * One scheme as a page uses it: the scheme, its page mode and backgrounds.
 *
 * A predefined scheme is generated per mode and ground set, so the three
 * together name one style sheet. A custom or signature scheme owns both
 * answers: mode and ground set are NULL.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final readonly class SchemeSelection {

  /**
   * Constructs a SchemeSelection.
   *
   * @param string $schemeId
   *   The scheme id, bare or `custom:`-prefixed.
   * @param \Drupal\apex_schemes\SchemeMode|null $mode
   *   The page mode, or NULL when the scheme owns it.
   * @param \Drupal\apex_schemes\GroundSet|null $groundSet
   *   The region backgrounds, or NULL when the scheme owns them.
   */
  public function __construct(
    public string $schemeId,
    public ?SchemeMode $mode,
    public ?GroundSet $groundSet,
  ) {}

  /**
   * A string that is equal for equal selections, for de-duplication.
   *
   * @return string
   *   The scheme id, mode and ground set joined.
   */
  public function key(): string {
    return $this->schemeId
      . '|' . ($this->mode->value ?? '')
      . '|' . ($this->groundSet->value ?? '');
  }

}
