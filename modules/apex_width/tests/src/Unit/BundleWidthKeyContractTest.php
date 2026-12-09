<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Unit;

use Drupal\apex_width\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Locks the per-content-type width form-field key contract.
 *
 * The theme-settings form builds the per-bundle width field under the exact
 * key shape width__type_{bundle}_value / _unit (buildDimensionField appends
 * _value / _unit to the base name). The submit handler reads those same
 * submitted keys to persist the apex_type_width entity, so the base name must
 * not drift. A previous defect pre-filled the form from a misordered key
 * (width__type_value_{bundle}) that is never written — exactly the kind of
 * drift that reappears silently. This source-level guard fails if the base key
 * drifts off the canonical shape or the misordered key returns.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ThemeSettingsSubscriber::class)]
#[Group('apex_width')]
final class BundleWidthKeyContractTest extends UnitTestCase {

  /**
   * The form-builder base key must use the canonical width__type_{bundle} shape.
   */
  public function testFormBuilderUsesCanonicalBundlePrefix(): void {
    $subscriber = $this->classSource(ThemeSettingsSubscriber::class);

    // Form builder: the dimension field base name (buildDimensionField appends
    // _value / _unit to it, and the submit handler reads those same keys).
    $this->assertStringContainsString(
      "'width__type_' . \$type",
      $subscriber,
      'The per-bundle width field base key drifted off width__type_{bundle}.',
    );
  }

  /**
   * The misordered key (width__type_value_/unit_{bundle}) must never return.
   */
  public function testMisorderedKeyIsAbsent(): void {
    $subscriber = $this->classSource(ThemeSettingsSubscriber::class);

    $this->assertStringNotContainsString(
      'width__type_value_',
      $subscriber,
      'Misordered per-bundle width key reintroduced (should be '
      . 'width__type_{bundle}_value).',
    );
    $this->assertStringNotContainsString(
      'width__type_unit_',
      $subscriber,
      'Misordered per-bundle width key reintroduced (should be '
      . 'width__type_{bundle}_unit).',
    );
  }

  /**
   * Reads a class's source file via reflection.
   *
   * @param class-string $class
   *   The fully-qualified class name.
   *
   * @return string
   *   The file contents.
   */
  private function classSource(string $class): string {
    $file = (new \ReflectionClass($class))->getFileName();

    return (string) file_get_contents((string) $file);
  }

}
