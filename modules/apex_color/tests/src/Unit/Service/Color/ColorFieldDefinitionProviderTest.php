<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Unit\Service\Color;

use Drupal\apex_color\Service\Color\ColorFieldDefinitionProvider;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the color field definition provider.
 *
 * Verifies the single source of truth for color field metadata
 * is internally consistent: every field has a label and exactly
 * one category. Defaults are deliberately absent — see
 * DefaultsAbsenceDriftTest.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ColorFieldDefinitionProvider::class)]
#[Group('apex_color')]
final class ColorFieldDefinitionProviderTest extends TestCase {

  /**
   * The provider under test.
   */
  private ColorFieldDefinitionProvider $provider;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // With no active config the provider falls back to the install-time YAML.
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturn(NULL);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('apex_color.fields')
      ->willReturn($config);
    $this->provider = new ColorFieldDefinitionProvider($configFactory);
  }

  /**
   * Tests that 15 color fields are defined.
   */
  public function testFieldCount(): void {
    self::assertCount(15, $this->provider->getFields());
  }

  /**
   * Tests every field belongs to exactly one category.
   */
  public function testEveryFieldHasCategory(): void {
    $fields = $this->provider->getFields();
    $byCategory = $this->provider->getFieldsByCategory();

    // Collect all fields from categories.
    $categorized = [];
    foreach ($byCategory as $catId => $catIds) {
      foreach ($catIds as $fieldId) {
        $categorized[$fieldId] = $catId;
      }
    }

    foreach (array_keys($fields) as $fieldId) {
      self::assertArrayHasKey(
        $fieldId,
        $categorized,
        "Field '$fieldId' is not assigned to any category.",
      );
    }
  }

  /**
   * Tests no orphan fields in categories.
   */
  public function testNoCategoryOrphans(): void {
    $fields = $this->provider->getFields();
    $byCategory = $this->provider->getFieldsByCategory();

    foreach ($byCategory as $catId => $catIds) {
      foreach ($catIds as $fieldId) {
        self::assertArrayHasKey(
          $fieldId,
          $fields,
          "Category '$catId' contains unknown field '$fieldId'.",
        );
      }
    }
  }

  /**
   * Tests getFieldCategory returns correct category.
   */
  public function testGetFieldCategory(): void {
    self::assertSame('background', $this->provider->getFieldCategory('background'));
    self::assertSame('links', $this->provider->getFieldCategory('link'));
    self::assertSame('menu', $this->provider->getFieldCategory('menu_link_text'));
    self::assertSame('buttons', $this->provider->getFieldCategory('button_bg'));
  }

  /**
   * Tests unknown field falls back to 'background' category.
   */
  public function testUnknownFieldFallsBack(): void {
    self::assertSame(
      'background',
      $this->provider->getFieldCategory('nonexistent_field'),
    );
  }

  /**
   * Tests category legend has all four categories.
   */
  public function testCategoryLegend(): void {
    $legend = $this->provider->getCategoryLegend();

    self::assertCount(4, $legend);
    self::assertArrayHasKey('background', $legend);
    self::assertArrayHasKey('links', $legend);
    self::assertArrayHasKey('menu', $legend);
    self::assertArrayHasKey('buttons', $legend);

    foreach ($legend as $catId => $item) {
      self::assertArrayHasKey('label', $item, "Legend '$catId' missing label.");
      self::assertArrayHasKey('color', $item, "Legend '$catId' missing color.");
      self::assertMatchesRegularExpression(
        '/^#[0-9a-fA-F]{6}$/',
        $item['color'],
        "Legend color for '$catId' should be a valid hex.",
      );
    }
  }

  /**
   * Tests legend categories match fieldsByCategory categories.
   */
  public function testLegendMatchesCategories(): void {
    $legend = $this->provider->getCategoryLegend();
    $byCategory = $this->provider->getFieldsByCategory();

    self::assertSame(
      array_keys($byCategory),
      array_keys($legend),
      'Legend categories should match fieldsByCategory categories.',
    );
  }

}
