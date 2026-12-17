<?php

declare(strict_types=1);

namespace Drupal\apex_layout\Service\Layout;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Provides form element generation for layout theme settings.
 *
 * @package Drupal\apex_layout\Service\Layout
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class LayoutFormBuilder implements LayoutFormBuilderInterface {

  /**
   * Cached list of content types.
   *
   * @var array<string, string>|null
   */
  private ?array $contentTypes = NULL;

  /**
   * Constructs a LayoutFormBuilder service.
   *
   * @param \Drupal\apex_layout\Service\Layout\LayoutOptionsProviderInterface $optionsProvider
   *   The layout options provider service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   */
  public function __construct(
    private readonly LayoutOptionsProviderInterface $optionsProvider,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TranslationInterface $stringTranslation,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildTwoColumnSelect(string $region, mixed $defaultValue = NULL): array {
    $default = $defaultValue ?? $this->optionsProvider->getDefaultLayout($region, 2);
    $options = $this->getOptionsForColumnCount($region, 2);

    return [
      '#type' => 'select',
      '#title' => $this->t("The two columns' settings for @region region", ['@region' => ucfirst($region)]),
      '#description' => $this->t('Sets the column widths used when two columns in this region have content. With one column, this region uses a single column.'),
      '#default_value' => $default,
      '#options' => $options,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildThreeColumnSelect(string $region, mixed $defaultValue = NULL): array {
    $default = $defaultValue ?? $this->optionsProvider->getDefaultLayout($region, 3);

    return [
      '#type' => 'select',
      '#title' => $this->t("The three columns' settings for @region region", ['@region' => ucfirst($region)]),
      '#description' => $this->t('Sets the column widths used when three columns in this region have content. With two columns, the two-column setting is used.'),
      '#default_value' => $default,
      '#options' => $this->optionsProvider->getThreeColumnOptions(),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildFourColumnSelect(string $region, mixed $defaultValue = NULL): array {
    $default = $defaultValue ?? $this->optionsProvider->getDefaultLayout($region, 4);

    return [
      '#type' => 'select',
      '#title' => $this->t("The four columns' settings for @region region", ['@region' => ucfirst($region)]),
      '#description' => $this->t('Sets the column widths used when four columns in this region have content. With three columns, the three-column setting is used.'),
      '#default_value' => $default,
      '#options' => $this->optionsProvider->getFourColumnOptions(),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildMobileLayoutSelect(mixed $defaultValue = NULL): array {
    return [
      '#type' => 'select',
      '#title' => $this->t('Mobile Layout Order'),
      '#description' => $this->t('Choose how the main content and sidebars should be ordered on mobile devices.'),
      '#default_value' => $defaultValue ?? LayoutOptionsProviderInterface::DEFAULT_MOBILE_ORDER,
      '#options' => $this->optionsProvider->getMobileLayoutOptions(),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildPerTypeEnableCheckbox(string $region, mixed $defaultValue = NULL): array {
    return [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable per-content-type layout overrides for @region', ['@region' => $region]),
      '#description' => $this->t('When enabled, you can set different column layouts for each content type.'),
      '#default_value' => $defaultValue ?? FALSE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildPerTypeLayoutSelects(string $region, int $columnCount, array $defaultValues = [], string $statesSelector = ''): array {
    $contentTypesList = $this->getContentTypes();
    $options = $this->getOptionsForColumnCount($region, $columnCount);
    $defaultLayout = $this->optionsProvider->getDefaultLayout($region, $columnCount);

    // Falls back to the flat key name outside the theme settings form.
    $selector = $statesSelector !== '' ? $statesSelector : ':input[name="layout__per_type_' . $region . '_on"]';

    $elements = [
      '#type' => 'container',
      '#states' => [
        'visible' => [
          $selector => ['checked' => TRUE],
        ],
      ],
    ];

    foreach ($contentTypesList as $typeId => $typeLabel) {
      $settingKey = "layout__{$region}_{$columnCount}col_{$typeId}";
      $elements[$settingKey] = [
        '#type' => 'select',
        '#title' => $this->t('@column-column layout for @type', [
          '@column' => $columnCount,
          '@type' => $typeLabel,
        ]),
        '#default_value' => $defaultValues[$settingKey] ?? $defaultLayout,
        '#options' => $options,
      ];
    }

    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public function buildPerTypeLayoutAccordion(string $region, array $columnCounts, string $statesSelector = ''): array {
    $contentTypesList = $this->getContentTypes();
    $selector = $statesSelector !== ''
      ? $statesSelector
      : ':input[name="layout__per_type_' . $region . '_on"]';

    $accordion = [
      '#type' => 'container',
      '#states' => [
        'visible' => [
          $selector => ['checked' => TRUE],
        ],
      ],
    ];

    foreach ($contentTypesList as $typeId => $typeLabel) {
      $details = [
        '#type' => 'details',
        '#title' => $this->t('Layout for @type', ['@type' => $typeLabel]),
        '#open' => FALSE,
      ];

      foreach ($columnCounts as $columnCount) {
        $options = $this->getOptionsForColumnCount($region, $columnCount);
        $defaultLayout = $this->optionsProvider->getDefaultLayout($region, $columnCount);
        $settingKey = "layout__{$region}_{$columnCount}col_{$typeId}";
        $details[$settingKey] = [
          '#type' => 'select',
          '#title' => $this->t('@count-column layout', ['@count' => $columnCount]),
          '#default_value' => $defaultLayout,
          '#options' => $options,
        ];
      }

      $accordion["per_type_{$typeId}"] = $details;
    }

    return $accordion;
  }

  /**
   * {@inheritdoc}
   */
  public function buildRegionLayoutFieldset(string $region, array $defaults = []): array {
    $regionLabel = ucfirst($region);

    $fieldset = [
      '#type' => 'details',
      '#title' => $this->t('@region Region Layout', ['@region' => $regionLabel]),
      '#open' => FALSE,
    ];

    // Add column layout selects.
    $fieldset["layout__{$region}_2col"] = $this->buildTwoColumnSelect(
      $region,
      $defaults["layout__{$region}_2col"] ?? NULL
    );

    $fieldset["layout__{$region}_3col"] = $this->buildThreeColumnSelect(
      $region,
      $defaults["layout__{$region}_3col"] ?? NULL
    );

    // Only add 4-column for the bottom region (only container with 4 regions).
    if ($region === 'bottom') {
      $fieldset["layout__{$region}_4col"] = $this->buildFourColumnSelect(
        $region,
        $defaults["layout__{$region}_4col"] ?? NULL
      );
    }

    // Add per-content-type override section.
    $fieldset["layout__per_type_{$region}_on"] = $this->buildPerTypeEnableCheckbox(
      $region,
      $defaults["layout__per_type_{$region}_on"] ?? NULL
    );

    // Add accordion: one details per content type containing all column
    // selects.
    $columnCounts = $region === 'bottom' ? [2, 3, 4] : [2, 3];
    $fieldset["per_type_overrides_{$region}"] = $this->buildPerTypeLayoutAccordion($region, $columnCounts);

    return $fieldset;
  }

  /**
   * Gets the list of content types.
   *
   * @return array<string, string>
   *   Array of content type id => label.
   */
  private function getContentTypes(): array {
    if ($this->contentTypes !== NULL) {
      return $this->contentTypes;
    }

    $this->contentTypes = [];
    $nodeTypes = $this->entityTypeManager
      ->getStorage('node_type')
      ->loadMultiple();

    foreach ($nodeTypes as $type) {
      $this->contentTypes[$type->id()] = $type->label();
    }

    return $this->contentTypes;
  }

  /**
   * Gets the layout options for a region at a given column count.
   *
   * Main's two-column list leads with "automatic" (the empty value). The
   * global and per-type selects both read this, so they cannot disagree.
   *
   * @param string $region
   *   The container region.
   * @param int $columnCount
   *   The number of columns.
   *
   * @return array<string, string>
   *   The layout options array.
   */
  private function getOptionsForColumnCount(string $region, int $columnCount): array {
    if ($region === 'main' && $columnCount === 2) {
      return [
        LayoutOptionsProviderInterface::MAIN_TWO_COLUMNS_AUTO => (string) $this->t('Automatic: a single sidebar gets the narrower column'),
      ] + $this->optionsProvider->getTwoColumnOptions();
    }

    return match ($columnCount) {
      2 => $this->optionsProvider->getTwoColumnOptions(),
      3 => $this->optionsProvider->getThreeColumnOptions(),
      4 => $this->optionsProvider->getFourColumnOptions(),
      default => [],
    };
  }

  /**
   * Translates a string.
   *
   * @param string $string
   *   The string to translate.
   * @param array<string, mixed> $args
   *   Replacement arguments.
   * @param array<string, mixed> $options
   *   Translation options.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The translated string.
   */
  private function t(string $string, array $args = [], array $options = []) {
    return $this->stringTranslation->translate($string, $args, $options);
  }

}
