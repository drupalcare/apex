<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Builds the "this feature is available, enable the module" notice.
 *
 * Shared by ThemeSettingsBuilder and RegionFormStructureBuilder so a disabled
 * module gets the same notice everywhere.
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ModuleInfoMessageBuilder implements ModuleInfoMessageBuilderInterface {

  use StringTranslationTrait;

  /**
   * Constructs a ModuleInfoMessageBuilder service.
   *
   * @param \Drupal\apex\Service\Feature\ApexFeatureRegistryInterface $registry
   *   The APEX feature registry, holding a provider for enabled modules only.
   * @param \Drupal\apex_theme_settings\Service\Settings\ApexModuleDetectorInterface $moduleDetector
   *   Supplies the label and description for a module that is NOT enabled and
   *   therefore has no provider to ask.
   */
  public function __construct(
    private readonly ApexFeatureRegistryInterface $registry,
    private readonly ApexModuleDetectorInterface $moduleDetector,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function addTo(array &$element, string $moduleName, string $messageKey): void {
    if ($this->registry->has($moduleName)) {
      return;
    }

    $feature = $this->moduleDetector->getModuleFeature($moduleName);

    // Label and description are already TranslatableMarkup.
    $availableText = $this->t('@label feature available', [
      '@label' => $feature['label'],
    ]);
    $enableText = $this->t('Enable the %module module.', [
      '%module' => $moduleName,
    ]);

    $element[$messageKey] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['messages', 'messages--info'],
      ],
      'heading' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        'strong' => [
          '#type' => 'html_tag',
          '#tag' => 'strong',
          '#value' => $availableText,
        ],
      ],
      'description' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $feature['description'] . ' ' . $enableText,
      ],
    ];
  }

}
