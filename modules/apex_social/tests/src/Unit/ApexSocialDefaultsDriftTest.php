<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_social\Unit;

use Drupal\apex_social\ApexSocialDefaults;
use Drupal\apex_social\Plugin\Block\SocialIconsBlock;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards Social Icons block setting defaults against drift.
 *
 * Asserts every `default_value` under block.settings.apex_social_icons matches
 * the canonical constant in ApexSocialDefaults, and that the block plugin's
 * defaultConfiguration() resolves to the same literals — so the schema, the
 * block form defaults, and build() fallbacks can never disagree again.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexSocialDefaults::class)]
#[Group('apex_social')]
final class ApexSocialDefaultsDriftTest extends UnitTestCase {

  /**
   * Maps each scalar block setting to its canonical owner default.
   *
   * @return array<string, string|bool>
   *   Setting key keyed to expected default value.
   */
  private function ownerDefaults(): array {
    return [
      'social__size' => ApexSocialDefaults::SIZE,
      'social__color_mode' => ApexSocialDefaults::COLOR_MODE,
      'social__custom_color' => ApexSocialDefaults::CUSTOM_COLOR,
      'social__shape' => ApexSocialDefaults::SHAPE,
      'social__fill' => ApexSocialDefaults::FILL,
      'social__hover' => ApexSocialDefaults::HOVER,
      'social__entrance' => ApexSocialDefaults::ENTRANCE,
      'social__tooltip_on' => ApexSocialDefaults::TOOLTIP,
    ];
  }

  /**
   * Every schema default_value equals its canonical owner constant.
   */
  public function testSchemaDefaultsMatchOwnerConstants(): void {
    $schemaFile = dirname(__DIR__, 3)
      . '/config/schema/apex_social.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($schemaFile));
    $mapping = $schema['block.settings.apex_social_icons']['mapping'];

    foreach ($this->ownerDefaults() as $key => $ownerDefault) {
      $this->assertArrayHasKey(
        $key,
        $mapping,
        sprintf('Schema is missing mapping for "%s".', $key),
      );
      $this->assertArrayHasKey(
        'default_value',
        $mapping[$key],
        sprintf('Schema key "%s" is missing default_value.', $key),
      );
      $this->assertSame(
        $ownerDefault,
        $mapping[$key]['default_value'],
        sprintf('Schema default for "%s" drifted from the owner.', $key),
      );
    }
  }

  /**
   * The block plugin's defaultConfiguration() matches the owner constants.
   */
  public function testBlockDefaultConfigurationMatchesOwnerConstants(): void {
    $reflection = new \ReflectionMethod(
      SocialIconsBlock::class,
      'defaultConfiguration',
    );
    // defaultConfiguration() reads no instance state for scalar keys, so an
    // uninitialized instance is safe to invoke for this assertion.
    $instance = $reflection->getDeclaringClass()
      ->newInstanceWithoutConstructor();
    $config = $reflection->invoke($instance);

    foreach ($this->ownerDefaults() as $key => $ownerDefault) {
      $this->assertSame(
        $ownerDefault,
        $config[$key],
        sprintf('Block default for "%s" drifted from the owner.', $key),
      );
    }
  }

}
