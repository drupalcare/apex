<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderBase;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the default method contract of the @api feature provider base.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexFeatureProviderBase::class)]
#[Group('apex')]
final class ApexFeatureProviderBaseTest extends UnitTestCase {

  /**
   * The base supplies empty deps/libraries and a weight of 50 by default.
   */
  public function testDefaults(): void {
    $provider = new ConcreteFeatureProvider();

    $this->assertSame([], $provider->getDependencies());
    $this->assertSame([], $provider->getLibraries());
    $this->assertSame(50, $provider->getFormWeight());
  }

  /**
   * Subclass-provided identity methods are returned unchanged.
   */
  public function testSubclassValues(): void {
    $provider = new ConcreteFeatureProvider();

    $this->assertSame('apex_example', $provider->getModuleName());
    $this->assertSame('Example', $provider->getLabel());
    $this->assertSame(['example__on'], $provider->getSettingsKeys());
  }

}
