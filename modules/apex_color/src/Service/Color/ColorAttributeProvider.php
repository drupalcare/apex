<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\Component\Utility\Color;

/**
 * Provides color attribute definitions.
 *
 * ColorFieldDefinitionProviderInterface is the single source of truth for
 * color field definitions, including the UI grouping: `getColorGroups()`
 * derives categories, order and labels from `apex_color.fields` rather than
 * restating them.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorAttributeProvider implements ColorAttributeProviderInterface {

  /**
   * Cached regions.
   *
   * @var array<string, string>|null
   */
  private ?array $regions = NULL;

  /**
   * Constructs a ColorAttributeProvider service.
   *
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   The canonical regions provider for region groups
   *   and labels.
   * @param \Drupal\apex_color\Service\Color\ColorFieldDefinitionProviderInterface $fieldProvider
   *   The color field definition provider.
   */
  public function __construct(
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly ColorFieldDefinitionProviderInterface $fieldProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getColorGroups(): array {
    $legend = $this->fieldProvider->getCategoryLegend();

    $groups = [];
    $weight = 0;
    foreach ($this->fieldProvider->getFieldsByCategory() as $categoryId => $ids) {
      // Config cannot prove its key types.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($categoryId)) {
        continue;
      }
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_array($ids)) {
        continue;
      }

      // The category holds attribute ids as values; same guard.
      $keys = [];
      foreach ($ids as $fieldId) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (is_string($fieldId)) {
          $keys[] = $fieldId;
        }
      }

      $groups[$categoryId] = [
        'label' => isset($legend[$categoryId])
          ? $legend[$categoryId]['label']
          : $categoryId,
        'weight' => $weight,
        'color' => $this->legendSwatch($legend, $categoryId),
        'fields' => $keys,
      ];
      $weight++;
    }

    return $groups;
  }

  /**
   * {@inheritdoc}
   */
  public function getAllAttributes(): array {
    return $this->getColorFieldsFromSource();
  }

  /**
   * {@inheritdoc}
   */
  public function getAttributeKeys(): array {
    return array_keys($this->getColorFieldsFromSource());
  }

  /**
   * {@inheritdoc}
   */
  public function getAttribute(string $attributeKey): ?array {
    $fields = $this->getColorFieldsFromSource();
    if (!isset($fields[$attributeKey])) {
      return NULL;
    }
    return [
      'label' => $fields[$attributeKey],
      'key' => $attributeKey,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getColorAttributeLabels(): array {
    return $this->getColorFieldsFromSource();
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionGroups(): array {
    return $this->regionsProvider->getRegionsByUiGroupLabeled();
  }

  /**
   * {@inheritdoc}
   */
  public function getRegions(): array {
    if ($this->regions !== NULL) {
      return $this->regions;
    }

    $this->regions = $this->regionsProvider->getRegionLabels();
    return $this->regions;
  }

  /**
   * Reads one category's legend swatch color, validated.
   *
   * The value reaches an inline `background-color` in the live editor's
   * panel, so config is a trust boundary even though only an administrator
   * edits `apex_color.fields`. Core's `Color::validateHex()` is the
   * allowlist; anything it rejects becomes '' and the consumer falls back to
   * its own neutral default.
   *
   * @param array<string, mixed> $legend
   *   The `category_legend` map as read from config.
   * @param string $categoryId
   *   The category whose swatch is wanted.
   *
   * @return string
   *   A validated hex color, or '' when the category declares none.
   */
  private function legendSwatch(array $legend, string $categoryId): string {
    $color = $legend[$categoryId]['color'] ?? NULL;
    if (!is_string($color) || !Color::validateHex($color)) {
      return '';
    }
    return $color;
  }

  /**
   * Gets color fields from the single source of truth.
   *
   * @return array<string, string>
   *   Array of field_key => label.
   */
  private function getColorFieldsFromSource(): array {
    return $this->fieldProvider->getFields();
  }

}
