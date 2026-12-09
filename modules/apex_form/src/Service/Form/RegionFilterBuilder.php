<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Form;

use Drupal\apex_form\ApexFormDefaults;
use Drupal\Component\Utility\Html;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Builds the "Filter links" box for the side navigation regions.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionFilterBuilder implements RegionFilterBuilderInterface {

  use StringTranslationTrait;

  /**
   * Constructs a RegionFilterBuilder.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   Reads the per-region switches.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    TranslationInterface $stringTranslation,
  ) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * {@inheritdoc}
   */
  public function isOn(string $region, string $themeName): bool {
    $key = ApexFormDefaults::FILTER_REGIONS[$region] ?? NULL;
    if ($key === NULL) {
      return FALSE;
    }

    $value = $this->themeSettingsProvider->getSetting($key, $themeName);

    // NULL means "never saved" and reads as the default.
    if ($value === NULL) {
      return ApexFormDefaults::FILTER_ON;
    }

    return $value === TRUE || $value === 1 || $value === '1';
  }

  /**
   * {@inheritdoc}
   */
  public function build(string $region, string $themeName): array {
    $base = 'apex-form-filter-' . Html::getClass($region);
    $inputId = Html::getUniqueId($base . '-input');
    $statusId = Html::getUniqueId($base . '-status');
    $resultsId = Html::getUniqueId($base . '-results');

    return [
      '#type' => 'container',
      // First in the region, before every block.
      '#weight' => -1000,
      '#attributes' => [
        'class' => ['apex-form-filter', 'apex-form-filter--' . Html::getClass($region)],
        'data-apex-form-filter' => $region,
        // Shown by the behavior: without JavaScript the box would do nothing.
        'hidden' => 'hidden',
      ],
      'input' => [
        '#type' => 'search',
        '#id' => $inputId,
        '#name' => $inputId,
        '#value' => '',
        '#title' => $this->t('Filter links'),
        '#title_display' => 'before',
        '#attributes' => [
          'class' => ['apex-form-filter__input'],
          'autocomplete' => 'off',
          'spellcheck' => 'false',
          'aria-controls' => $resultsId,
          'aria-describedby' => $statusId,
          'data-apex-form-filter-input' => '',
        ],
      ],
      'status' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => [
          'id' => $statusId,
          'class' => ['apex-form-filter__status'],
          'data-apex-form-filter-status' => '',
        ],
      ],
      'results' => [
        '#type' => 'html_tag',
        '#tag' => 'ul',
        '#attributes' => [
          'id' => $resultsId,
          'class' => ['apex-form-filter__results'],
          'data-apex-form-filter-results' => '',
          'hidden' => 'hidden',
        ],
      ],
      '#attached' => [
        'library' => [ApexFormDefaults::FILTER_LIBRARY],
      ],
      '#cache' => [
        'tags' => ['config:' . $themeName . '.settings'],
      ],
    ];
  }

}
