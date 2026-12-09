<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_performance\Unit;

use Drupal\apex_performance\PerformanceDefaults;
use Drupal\Tests\apex_performance\Traits\PerformanceSchemaTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards the single-source-of-truth contract for performance enum defaults.
 *
 * The config schema YAML cannot reference PHP, so this test asserts every
 * enum default_value equals the matching PerformanceDefaults constant. If any
 * copy drifts (schema, form, or settings reader all derive from the
 * constant), this fails.
 *
 * @package Drupal\apex_performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(PerformanceDefaults::class)]
#[Group('apex_performance')]
#[Group('apex')]
final class PerformanceDefaultsDriftTest extends UnitTestCase {

  use PerformanceSchemaTrait;

  /**
   * Every canonical constant matches its schema default_value.
   */
  public function testSchemaMatchesDefaults(): void {
    $mapping = $this->performanceSchema();

    foreach (PerformanceDefaults::SCHEMA_DEFAULTS as $key => $expected) {
      self::assertArrayHasKey(
        $key,
        $mapping,
        sprintf('Schema is missing key "%s".', $key),
      );
      self::assertArrayHasKey(
        'default_value',
        $mapping[$key],
        sprintf('Schema key "%s" has no default_value.', $key),
      );
      self::assertSame(
        $expected,
        $mapping[$key]['default_value'],
        sprintf(
          'Default drift for "%s": schema default_value does not match '
          . 'PerformanceDefaults.',
          $key,
        ),
      );
    }
  }

  /**
   * Every value a toggle restores is the value the schema declares.
   *
   * The rule-27a map is a third copy of the same defaults, and it is the one
   * the user actually gets back: a value here that drifted from the schema
   * would restore something a fresh install never had, so "switched off" and
   * "never switched on" would stop being the same state.
   */
  public function testEveryGatedDefaultMatchesTheSchema(): void {
    $defaults = $this->performanceSchemaDefaults();

    foreach (PerformanceDefaults::GATED_SETTINGS as $toggle => $gated) {
      self::assertArrayHasKey(
        $toggle,
        $defaults,
        sprintf('The gating toggle "%s" is not in the schema.', $toggle),
      );

      foreach ($gated as $setting => $default) {
        self::assertArrayHasKey(
          $setting,
          $defaults,
          sprintf('The gated setting "%s" is not in the schema.', $setting),
        );
        self::assertSame(
          $defaults[$setting],
          $default,
          sprintf(
            'Reset drift for "%s": the value restored when %s goes off is not '
            . 'the schema default.',
            $setting,
            $toggle,
          ),
        );
      }
    }
  }

}
