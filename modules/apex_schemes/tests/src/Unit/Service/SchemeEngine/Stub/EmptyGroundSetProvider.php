<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine\Stub;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\Service\SchemeEngine\GroundSetProviderInterface;
use Drupal\apex_schemes\Service\SchemeEngine\GroundSurfaces;

/**
 * A ground-set provider that resolves nothing.
 *
 * The Unit tests around the engine exercise the derived grounds (the
 * curated-template path, where `generate()` gets no ground set and the 32
 * backgrounds come from the role/tone ladder and the curator's pins). An empty
 * pair is what the generator sees there, so stubbing it keeps those tests
 * measuring the ladder, not the published catalogue (asserted in the Kernel
 * test with the real provider). It is one named class because four test
 * classes need it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class EmptyGroundSetProvider implements GroundSetProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function groundsFor(
    GroundSet $set,
    string $mode,
    string $primaryHex,
  ): GroundSurfaces {
    return GroundSurfaces::none();
  }

}
