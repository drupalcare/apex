<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Unit\Service\Color;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\Service\Color\ColorFieldDefinitionProvider;
use Drupal\apex_color\Service\Color\ColorGenerator;
use Drupal\apex_color\Service\Color\ColorUtility;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins the generator's attribute vocabulary to the config that owns it.
 *
 * `apex_color.fields` is the canonical list of per-region color attributes.
 * `ColorGenerator::generateColorsFromPalette()` writes it out again as the
 * keys of its result; the copy is deliberate because each attribute has its
 * own expression. A 16th attribute in the YAML would reach the Live Editor,
 * schema and CSS pipeline while this method kept returning fifteen, leaving
 * it blank on every generated scheme with no error.
 *
 * The comparison is by set, not order: neither order is a promise to the
 * other.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ColorGenerator::class)]
#[Group('apex_color')]
final class ColorGeneratorVocabularyDriftTest extends TestCase {

  /**
   * A mid-lightness, clearly-hued seed. Hue 204, lightness 53.
   */
  private const BASE = '#3498db';

  /**
   * The owner of the attribute vocabulary.
   */
  private ColorFieldDefinitionProvider $fields;

  /**
   * The generator under test.
   */
  private ColorGenerator $generator;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // No active config, so the provider falls back to the install-time YAML.
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturn(NULL);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('apex_color.fields')
      ->willReturn($config);
    $this->fields = new ColorFieldDefinitionProvider($configFactory);

    // Real ColorUtility: stubbing the color maths would test the stub. The
    // regions provider is never reached by generateRegionColors().
    $this->generator = new ColorGenerator(
      new ColorUtility(),
      $this->createMock(RegionsProviderInterface::class),
    );
  }

  /**
   * Light mode returns exactly the canonical attribute set.
   */
  public function testGeneratedKeysMatchTheCanonicalVocabulary(): void {
    $generated = array_keys($this->generator->generateRegionColors(
      self::BASE,
      'light',
    ));
    $canonical = array_keys($this->fields->getFields());

    sort($generated);
    sort($canonical);

    self::assertSame($canonical, $generated);
  }

  /**
   * Dark mode takes a different branch and must return the same set.
   *
   * The light and dark arms compute separately, so a key could drift in one.
   */
  public function testDarkModeReturnsTheSameVocabulary(): void {
    $dark = array_keys($this->generator->generateRegionColors(
      self::BASE,
      'dark',
    ));
    $light = array_keys($this->generator->generateRegionColors(
      self::BASE,
      'light',
    ));

    sort($dark);
    sort($light);

    self::assertSame($light, $dark);
  }

  /**
   * Every generated attribute carries a value, not an empty string.
   *
   * A blank key would satisfy the set comparison while painting nothing.
   */
  public function testEveryGeneratedAttributeProducesHexColor(): void {
    foreach ($this->generator->generateRegionColors(self::BASE) as $attr => $value) {
      self::assertMatchesRegularExpression(
        '/^#[0-9a-fA-F]{6}$/',
        $value,
        sprintf('Attribute "%s" did not produce a hex color.', $attr),
      );
    }
  }

}
