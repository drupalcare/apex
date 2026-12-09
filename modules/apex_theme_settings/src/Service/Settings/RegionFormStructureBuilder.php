<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

use Drupal\apex\Form\ApexFormLocation;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Builds region form structures for the theme settings form.
 *
 * Creates accordion containers and vertical tabs for individual regions and
 * grouped container regions.
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionFormStructureBuilder implements RegionFormStructureBuilderInterface {

  use StringTranslationTrait;

  /**
   * Single regions that get their own Accessibility tab.
   *
   * Listed when `apex_a11y` adds fields to the region (ARIA landmarks and
   * labels, skip links). Other single regions get the "enable apex_a11y"
   * message inside Region Configuration. Grouped containers and the header
   * build their own Accessibility tab, so they are not listed.
   *
   * @var list<string>
   */
  private const A11Y_TAB_REGIONS = [
    'hero',
    'highlight',
    'nav_primary',
    'nav_footer',
    'nav_offcanvas',
    'copyright',
  ];

  /**
   * Single regions that carry an apex_display visibility select.
   *
   * Apex_display serves only 'highlight' and 'hero' at single-region
   * granularity, so the "enable apex_display" notice belongs only there.
   *
   * Mirrors \Drupal\apex_display\EventSubscriber\ThemeSettingsSubscriber::
   * SINGLE_REGIONS_SERVED; it cannot be read from there because the module
   * may be disabled and not autoloadable. DisplayRegionsDriftTest keeps the
   * two in sync.
   *
   * @var list<string>
   */
  private const DISPLAY_SINGLE_REGIONS = ['highlight', 'hero'];

  /**
   * Constructs a RegionFormStructureBuilder service.
   *
   * @param \Drupal\apex_theme_settings\Service\Settings\ModuleInfoMessageBuilderInterface $moduleInfoMessage
   *   Builds the "enable this module" notice for a disabled module's tab.
   * @param \Drupal\apex_theme_settings\Service\Settings\AccordionTitleBuilderInterface $accordionTitle
   *   Builds the styled accordion titles.
   */
  public function __construct(
    private readonly ModuleInfoMessageBuilderInterface $moduleInfoMessage,
    private readonly AccordionTitleBuilderInterface $accordionTitle,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildSingleRegion(array &$form, string $regionId, array $regionInfo): void {
    $label = $regionInfo['label'];

    $form['apex_settings'][$regionId] = [
      '#type' => 'details',
      '#title' => $this->accordionTitle->build($label, $regionId),
      '#description' => $this->t('Configure the @region region display, accessibility, and styling options.', [
        '@region' => $label,
      ]),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
    ];

    // Create vertical tabs container.
    $form['apex_settings'][$regionId][$regionId . '_tabs'] = [
      '#type' => 'vertical_tabs',
      '#default_tab' => ApexFormLocation::paneId($regionId, 'region_configuration'),
    ];

    // Overlay Search Tabs (5 tabs for overlay_search region).
    if ($regionId === 'overlay_search') {
      $form['apex_settings'][$regionId]['trigger_settings'] = [
        '#type' => 'details',
        '#title' => $this->t('Trigger Settings'),
        '#group' => $regionId . '_tabs',
        '#id' => ApexFormLocation::paneId($regionId, 'trigger_settings'),
        '#weight' => -20,
      ];
      $this->moduleInfoMessage->addTo(
        $form['apex_settings'][$regionId]['trigger_settings'],
        'apex_overlay_search',
        'trigger_info'
      );

      $form['apex_settings'][$regionId]['behavior_settings'] = [
        '#type' => 'details',
        '#title' => $this->t('Behavior Settings'),
        '#group' => $regionId . '_tabs',
        '#id' => ApexFormLocation::paneId($regionId, 'behavior_settings'),
        '#weight' => -19,
      ];
      $this->moduleInfoMessage->addTo(
        $form['apex_settings'][$regionId]['behavior_settings'],
        'apex_overlay_search',
        'behavior_info'
      );

      $form['apex_settings'][$regionId]['accessibility'] = [
        '#type' => 'details',
        '#title' => $this->t('Accessibility'),
        '#group' => $regionId . '_tabs',
        '#id' => ApexFormLocation::paneId($regionId, 'accessibility'),
        '#weight' => 50,
      ];
      $this->moduleInfoMessage->addTo(
        $form['apex_settings'][$regionId]['accessibility'],
        'apex_overlay_search',
        'accessibility_info'
      );

      $form['apex_settings'][$regionId]['layout_settings'] = [
        '#type' => 'details',
        '#title' => $this->t('Layout Settings'),
        '#group' => $regionId . '_tabs',
        '#id' => ApexFormLocation::paneId($regionId, 'layout_settings'),
        '#weight' => -17,
      ];
      $this->moduleInfoMessage->addTo(
        $form['apex_settings'][$regionId]['layout_settings'],
        'apex_overlay_search',
        'layout_info'
      );

      $form['apex_settings'][$regionId]['advanced_settings'] = [
        '#type' => 'details',
        '#title' => $this->t('Advanced Settings'),
        '#group' => $regionId . '_tabs',
        '#id' => ApexFormLocation::paneId($regionId, 'advanced_settings'),
        '#weight' => -16,
      ];
      $this->moduleInfoMessage->addTo(
        $form['apex_settings'][$regionId]['advanced_settings'],
        'apex_overlay_search',
        'advanced_info'
      );
    }

    // Region Configuration Tab (weight -30 ensures it's always first).
    $form['apex_settings'][$regionId]['region_configuration'] = [
      '#type' => 'details',
      '#title' => $this->t('Region Configuration'),
      '#group' => $regionId . '_tabs',
      '#id' => ApexFormLocation::paneId($regionId, 'region_configuration'),
      '#weight' => -30,
    ];

    // See DISPLAY_SINGLE_REGIONS.
    if (in_array($regionId, self::DISPLAY_SINGLE_REGIONS, TRUE)) {
      $this->moduleInfoMessage->addTo(
        $form['apex_settings'][$regionId]['region_configuration'],
        'apex_display',
        'visibility_info'
      );
    }

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$regionId]['region_configuration'],
      'apex_style',
      'style_info'
    );

    // Regions with a dedicated Accessibility tab carry the a11y info there;
    // every other region gets it in Region Configuration.
    if (!in_array($regionId, self::A11Y_TAB_REGIONS, TRUE)) {
      $this->moduleInfoMessage->addTo(
        $form['apex_settings'][$regionId]['region_configuration'],
        'apex_a11y',
        'a11y_info'
      );
    }

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$regionId]['region_configuration'],
      'apex_width',
      'width_info'
    );

    // Message Design Tab (only for messages region). apex_form fills it
    // (ApexFormLocation::MESSAGES_DESIGN): the design picker and Dark.
    if ($regionId === 'messages') {
      $form['apex_settings'][$regionId]['design'] = [
        '#type' => 'details',
        '#title' => $this->t('Appearance'),
        '#group' => $regionId . '_tabs',
        '#id' => ApexFormLocation::paneId($regionId, 'design'),
        '#weight' => -9,
      ];
      $this->moduleInfoMessage->addTo(
        $form['apex_settings'][$regionId]['design'],
        'apex_form',
        'design_info'
      );
    }

    // Toast Notifications Tab (only for messages region).
    if ($regionId === 'messages') {
      $form['apex_settings'][$regionId]['toast'] = [
        '#type' => 'details',
        '#title' => $this->t('Toast Notifications'),
        '#group' => $regionId . '_tabs',
        '#id' => ApexFormLocation::paneId($regionId, 'toast'),
        '#weight' => -8,
      ];
      $this->moduleInfoMessage->addTo(
        $form['apex_settings'][$regionId]['toast'],
        'apex_toast',
        'toast_info'
      );
    }

    // Typography Settings Tab (only for title region).
    if ($regionId === 'title') {
      $form['apex_settings'][$regionId]['typography_settings'] = [
        '#type' => 'details',
        '#title' => $this->t('Typography Settings'),
        '#group' => $regionId . '_tabs',
        '#id' => ApexFormLocation::paneId($regionId, 'typography_settings'),
        '#weight' => -9,
      ];

      $this->moduleInfoMessage->addTo(
        $form['apex_settings'][$regionId]['typography_settings'],
        'apex_typography',
        'typography_info'
      );
    }

    // Accessibility Tab (ARIA landmarks, labels, skip links). Weight 50 sits
    // between Region Configuration (-30) and Backgrounds (100).
    if (in_array($regionId, self::A11Y_TAB_REGIONS, TRUE)) {
      $form['apex_settings'][$regionId]['accessibility'] = [
        '#type' => 'details',
        '#title' => $this->t('Accessibility'),
        '#group' => $regionId . '_tabs',
        '#id' => ApexFormLocation::paneId($regionId, 'accessibility'),
        '#weight' => 50,
      ];

      $this->moduleInfoMessage->addTo(
        $form['apex_settings'][$regionId]['accessibility'],
        'apex_a11y',
        'a11y_info'
      );
    }

    // Backgrounds Tab (weight 100 ensures it is always last). When
    // apex_region_backgrounds is enabled, its EventSubscriber
    // overwrites this placeholder with the real field set.
    $form['apex_settings'][$regionId]['backgrounds'] = [
      '#type' => 'details',
      '#title' => $this->t('Backgrounds'),
      '#group' => $regionId . '_tabs',
      '#id' => ApexFormLocation::paneId($regionId, 'backgrounds'),
      '#weight' => 100,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$regionId]['backgrounds'],
      'apex_region_backgrounds',
      'region_backgrounds_info'
    );

  }

  /**
   * {@inheritdoc}
   */
  public function buildGroupedContainer(array &$form, string $containerId, array $containerInfo, array $regionsWithBlocks): void {
    $label = $containerInfo['label'];
    $childRegions = $containerInfo['regions'];

    // Build region label list for description.
    $activeLabels = [];
    foreach ($childRegions as $regionData) {
      if ($regionData['has_blocks']) {
        $activeLabels[] = $regionData['label'];
      }
    }
    $regionLabelStr = implode(', ', $activeLabels);

    $form['apex_settings'][$containerId] = [
      '#type' => 'details',
      '#title' => $this->accordionTitle->build($label, $containerId),
      '#description' => $this->t('The settings for @regions.', [
        '@regions' => $regionLabelStr,
      ]),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
    ];

    // Create vertical tabs container.
    $form['apex_settings'][$containerId][$containerId . '_tabs'] = [
      '#type' => 'vertical_tabs',
      '#default_tab' => ApexFormLocation::paneId($containerId, 'region_configuration'),
    ];

    // Region Configuration Tab (first tab - includes CSS Classes and Layout).
    $form['apex_settings'][$containerId]['region_configuration'] = [
      '#type' => 'details',
      '#title' => $this->t('Region Configuration'),
      '#group' => $containerId . '_tabs',
      '#id' => ApexFormLocation::paneId($containerId, 'region_configuration'),
      '#weight' => -10,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$containerId]['region_configuration'],
      'apex_style',
      'style_info'
    );

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$containerId]['region_configuration'],
      'apex_layout',
      'layout_info'
    );

    // Styling & Design Tab.
    $form['apex_settings'][$containerId]['styling_design'] = [
      '#type' => 'details',
      '#title' => $this->t('Styling & Design'),
      '#group' => $containerId . '_tabs',
      '#id' => ApexFormLocation::paneId($containerId, 'styling_design'),
      '#weight' => -8,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$containerId]['styling_design'],
      'apex_animation',
      'animation_info'
    );

    // Accessibility Tab (weight 50 ensures it is always the last tab).
    $form['apex_settings'][$containerId]['accessibility'] = [
      '#type' => 'details',
      '#title' => $this->t('Accessibility'),
      '#group' => $containerId . '_tabs',
      '#id' => ApexFormLocation::paneId($containerId, 'accessibility'),
      '#weight' => 50,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$containerId]['accessibility'],
      'apex_display',
      'visibility_info'
    );

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$containerId]['accessibility'],
      'apex_a11y',
      'a11y_info'
    );

    // Individual Region Tabs.
    $weight = 0;
    foreach ($childRegions as $regionId => $regionData) {
      if (!is_string($regionId)) {
        continue;
      }
      if (!$regionData['has_blocks']) {
        continue;
      }

      $childLabel = $regionData['label'];

      $form['apex_settings'][$containerId]['region_' . $regionId] = [
        '#type' => 'details',
        '#title' => $this->t('@region Settings', ['@region' => $childLabel]),
        '#group' => $containerId . '_tabs',
        '#id' => ApexFormLocation::paneId($containerId, 'region_' . $regionId),
        '#weight' => $weight++,
      ];

      $this->moduleInfoMessage->addTo(
        $form['apex_settings'][$containerId]['region_' . $regionId],
        'apex_style',
        'style_info'
      );

      $this->moduleInfoMessage->addTo(
        $form['apex_settings'][$containerId]['region_' . $regionId],
        'apex_width',
        'width_info'
      );

    }

    // Backgrounds Tab (weight 100 ensures it is always last). When
    // apex_region_backgrounds is enabled, its EventSubscriber
    // overwrites this placeholder with the real field set.
    $form['apex_settings'][$containerId]['backgrounds'] = [
      '#type' => 'details',
      '#title' => $this->t('Backgrounds'),
      '#group' => $containerId . '_tabs',
      '#id' => ApexFormLocation::paneId($containerId, 'backgrounds'),
      '#weight' => 100,
    ];

    $this->moduleInfoMessage->addTo(
      $form['apex_settings'][$containerId]['backgrounds'],
      'apex_region_backgrounds',
      'region_backgrounds_info'
    );
  }

}
