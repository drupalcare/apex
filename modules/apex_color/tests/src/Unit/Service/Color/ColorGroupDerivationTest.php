<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Unit\Service\Color;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\Service\Color\ColorAttributeProvider;
use Drupal\apex_color\Service\Color\ColorFieldDefinitionProvider;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins the Live Editor's accordion to the owner of the grouping.
 *
 * `apex_color.fields` is the source of truth for the color attributes and
 * their categories. `apex_color_editor` renders its accordion from
 * `getColorGroups()` while `apex_schemes` reads `getFieldsByCategory()`, so a
 * PHP literal restating the grouping would diverge silently and
 * asymmetrically.
 *
 * These assertions re-derive from the owner and demand equality; a hardcoded
 * expectation would just be a third copy.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ColorAttributeProvider::class)]
#[Group('apex_color')]
final class ColorGroupDerivationTest extends TestCase {

  /**
   * The field definition provider — the owner of the grouping.
   */
  private ColorFieldDefinitionProvider $fields;

  /**
   * The attribute provider under test.
   */
  private ColorAttributeProvider $attributes;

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
    $this->attributes = new ColorAttributeProvider(
      $this->createMock(RegionsProviderInterface::class),
      $this->fields,
    );
  }

  /**
   * The groups are exactly the owner's categories, in the owner's order.
   */
  public function testGroupKeysAndOrderComeFromTheOwner(): void {
    self::assertSame(
      array_keys($this->fields->getFieldsByCategory()),
      array_keys($this->attributes->getColorGroups()),
      'The UI grouping no longer matches apex_color.fields.',
    );
  }

  /**
   * Each group carries the owner's field keys, and only those.
   */
  public function testGroupFieldsComeFromTheOwner(): void {
    $byCategory = $this->fields->getFieldsByCategory();

    foreach ($this->attributes->getColorGroups() as $categoryId => $group) {
      self::assertSame(
        array_values($byCategory[$categoryId]),
        $group['fields'],
        "Category '$categoryId' states a field list of its own.",
      );
    }
  }

  /**
   * Each group's label is the owner's legend label.
   */
  public function testGroupLabelsComeFromTheLegend(): void {
    $legend = $this->fields->getCategoryLegend();

    foreach ($this->attributes->getColorGroups() as $categoryId => $group) {
      self::assertSame(
        $legend[$categoryId]['label'],
        $group['label'],
        "Category '$categoryId' states a label of its own.",
      );
    }
  }

  /**
   * Each group's swatch color is the owner's legend color.
   *
   * Editing `category_legend.<key>.color` must move the swatch on screen.
   */
  public function testGroupSwatchColorsComeFromTheLegend(): void {
    $legend = $this->fields->getCategoryLegend();
    $groups = $this->attributes->getColorGroups();

    self::assertNotEmpty($groups);
    foreach ($groups as $categoryId => $group) {
      self::assertSame(
        $legend[$categoryId]['color'],
        $group['color'],
        "Category '$categoryId' states a swatch color of its own.",
      );
    }
  }

  /**
   * A swatch color that is not a hex value never reaches the group.
   *
   * The value ends up in an inline `background-color` in the editor panel,
   * so config is a trust boundary here. Core's `Color::validateHex()` is the
   * allowlist; anything else collapses to '' and the consumer falls back to
   * its own neutral default.
   */
  public function testANonHexSwatchColorIsRejected(): void {
    $legend = $this->fields->getCategoryLegend();
    $categoryId = (string) array_key_first($legend);
    $legend[$categoryId]['color'] = 'red; background-image: url(evil)';

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['category_legend', $legend],
      ['fields_by_category', NULL],
      ['fields', NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('apex_color.fields')
      ->willReturn($config);

    $attributes = new ColorAttributeProvider(
      $this->createMock(RegionsProviderInterface::class),
      new ColorFieldDefinitionProvider($configFactory),
    );

    self::assertSame('', $attributes->getColorGroups()[$categoryId]['color']);
  }

  /**
   * Weights are a dense, ascending sequence — the categories' own order.
   *
   * The weight has no counterpart in the YAML; it is derived from position.
   */
  public function testWeightsFollowTheOwnersOrder(): void {
    $weights = [];
    foreach ($this->attributes->getColorGroups() as $group) {
      $weights[] = $group['weight'];
    }

    self::assertSame(range(0, count($weights) - 1), $weights);
  }

  /**
   * Every grouped field is a real color attribute.
   *
   * A typo in `fields_by_category` would put a phantom attribute in the
   * editor's accordion.
   */
  public function testEveryGroupedFieldIsARealAttribute(): void {
    $known = $this->attributes->getAttributeKeys();

    foreach ($this->attributes->getColorGroups() as $categoryId => $group) {
      foreach ($group['fields'] as $fieldId) {
        self::assertContains(
          $fieldId,
          $known,
          "Category '$categoryId' groups unknown attribute '$fieldId'.",
        );
      }
    }
  }

}
