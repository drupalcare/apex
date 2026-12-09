<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\Form;

use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\Service\Color\ColorFieldDefinitionProviderInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Builds the region color grid form section.
 *
 * The accordion-based color editing UI as a reusable service, following
 * the ColorSchemeFormBuilder pattern.
 *
 * @package Drupal\apex_schemes\Service\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionColorFormBuilder implements RegionColorFormBuilderInterface {

  use StringTranslationTrait;

  /**
   * Constructs a RegionColorFormBuilder.
   *
   * @param \Drupal\apex_color\Service\Color\ColorFieldDefinitionProviderInterface $fieldProvider
   *   The color field definitions, categories and legend.
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   The canonical regions provider.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   Builds every region color input: the pattern, the picker wrapper, the
   *   server-side hex check, and the `#maxlength` derived from the config
   *   schema, so the form is never stricter than what storage allows.
   */
  public function __construct(
    private readonly ColorFieldDefinitionProviderInterface $fieldProvider,
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   A Form API render array for the regions section.
   */
  public function buildRegionsSection(
    array $existingRegions,
  ): array {
    $section = [
      '#type' => 'details',
      '#title' => $this->t('Region Colors'),
      '#open' => TRUE,
    ];

    // Expand/Collapse all buttons.
    $section['accordion_controls'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['accordion-controls']],
    ];

    $section['accordion_controls']['expand_all'] = [
      '#type' => 'button',
      '#value' => $this->t('Expand All'),
      '#attributes' => [
        'class' => ['button--small'],
        'data-apex-action' => 'expand-all',
      ],
    ];

    $section['accordion_controls']['collapse_all'] = [
      '#type' => 'button',
      '#value' => $this->t('Collapse All'),
      '#attributes' => [
        'class' => ['button--small'],
        'data-apex-action' => 'collapse-all',
      ],
    ];

    // Regions wrapper for Ajax.
    $section['regions'] = [
      '#type' => 'container',
      '#attributes' => ['id' => 'regions-wrapper'],
    ];

    $regions = $this->regionsProvider->getRegionLabels();
    $colorFields = $this->fieldProvider->getFields();
    $colorLegend = $this->fieldProvider->getCategoryLegend();
    $regionGroups = $this->getRegionGroups();

    foreach ($regionGroups as $groupName => $groupRegions) {
      // Recursive domain guard: the config object cannot prove its key
      // types, so the declared shape is a promise, not a fact.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($groupName)) {
        continue;
      }

      $section['regions'][$groupName . '_group'] = [
        '#type' => 'details',
        '#title' => $this->t(
          '@group',
          ['@group' => $groupName],
        ),
        '#open' => FALSE,
        '#attributes' => ['class' => ['region-group']],
      ];

      foreach ($groupRegions as $regionId) {
        if (!isset($regions[$regionId])) {
          continue;
        }

        $regionLabel = $regions[$regionId];
        $regionColors = $existingRegions[$regionId] ?? [];

        $section['regions'][$groupName . '_group'][$regionId] = [
          '#type' => 'details',
          '#title' => $regionLabel,
          '#open' => FALSE,
          '#attributes' => ['class' => ['region-accordion']],
        ];

        // Color legend per region.
        $section['regions'][$groupName . '_group'][$regionId]['legend'] =
          $this->buildColorLegend($colorLegend);

        // Color fields grid.
        $section['regions'][$groupName . '_group'][$regionId]['colors'] =
          $this->buildColorFieldsGrid(
            $regionId,
            $colorFields,
            $regionColors,
          );
      }
    }

    return $section;
  }

  /**
   * Builds the color legend element.
   *
   * @param array<string, array{label: string, color: string}> $colorLegend
   *   The category legend data.
   *
   * @return array<string, mixed>
   *   A Form API render array for the legend.
   */
  private function buildColorLegend(array $colorLegend): array {
    $legend = [
      '#type' => 'container',
      '#attributes' => ['class' => ['apex-color-legend']],
    ];

    foreach ($colorLegend as $categoryId => $legendItem) {
      $legend[$categoryId] = [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => [
          'class' => [
            'apex-color-legend__item',
            'apex-color-legend--' . $categoryId,
          ],
        ],
        'color' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#attributes' => [
            'class' => [
              'apex-color-legend__color',
              'apex-color-legend__color--' . $categoryId,
            ],
          ],
        ],
        'label' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#value' => $legendItem['label'],
          '#attributes' => [
            'class' => ['apex-color-legend__label'],
          ],
        ],
      ];
    }

    return $legend;
  }

  /**
   * Builds the color fields grid for a region.
   *
   * @param string $regionId
   *   The region machine name.
   * @param array<string, string> $colorFields
   *   All color field definitions: field_id => label.
   * @param array<string, string> $regionColors
   *   Existing color values: field_id => hex value.
   *
   * @return array<string, mixed>
   *   A Form API render array for the fields grid.
   */
  private function buildColorFieldsGrid(
    string $regionId,
    array $colorFields,
    array $regionColors,
  ): array {
    $grid = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-color__fields-grid'],
      ],
    ];

    foreach ($colorFields as $fieldId => $fieldLabel) {
      // Recursive domain guard: the config object cannot prove its key
      // types, so the declared shape is a promise, not a fact.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($fieldId)) {
        continue;
      }

      $defaultValue = $regionColors[$fieldId] ?? '';
      $category = $this->fieldProvider->getFieldCategory(
        $fieldId,
      );

      // Empty stays legal (unset, not an error). `#maxlength` comes from the
      // schema; a form stricter than storage fails saves of untouched fields.
      $categoryClass = 'apex-color-field__wrapper--' . $category;
      $grid[$fieldId] = $this->colorFieldBuilder->build(
        $fieldLabel,
        $defaultValue,
        'apex_schemes.region_colors',
        $fieldId,
        attributes: [
          'data-region' => $regionId,
          'data-field' => $fieldId,
          'data-group' => $category,
        ],
        wrapperAttributes: [
          'class' => [$categoryClass],
          'data-group' => $category,
        ],
      );
    }

    return $grid;
  }

  /**
   * Gets region groups with apex_page isolated first.
   *
   * Uses RegionsProviderInterface as the canonical source for
   * region-to-UI-group mapping. Separates apex_page into its
   * own leading group because it is the CSS cascade root.
   *
   * @return array<string, string[]>
   *   Group label => region ID list.
   */
  private function getRegionGroups(): array {
    $labeled = $this->regionsProvider
      ->getRegionsByUiGroupLabeled();

    $pageGroup = 'Apex Page';
    $pageRegion = 'apex_page';
    $result = [$pageGroup => [$pageRegion]];

    foreach ($labeled as $groupLabel => $regionIds) {
      $filtered = array_values(
        array_filter(
          $regionIds,
          static fn(string $id): bool
            => $id !== $pageRegion,
        ),
      );
      if ($filtered !== []) {
        $result[$groupLabel] = $filtered;
      }
    }

    return $result;
  }

}
