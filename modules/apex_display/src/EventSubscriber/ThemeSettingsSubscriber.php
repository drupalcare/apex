<?php

declare(strict_types=1);

namespace Drupal\apex_display\EventSubscriber;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_display\Service\Display\RegionVisibilityInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_display theme settings form integration.
 *
 * Adds visibility dropdowns for regions to theme settings form.
 * Priority 45 ensures display settings are added after layout and style.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * Single regions that get their own apex_display visibility select.
   *
   * The individual (non-container) regions this module serves; the top,
   * bottom and footer toggles are container-level.
   *
   * `apex_theme_settings`'s RegionFormStructureBuilder mirrors this list for
   * its "enable apex_display" notice. It cannot read this constant at runtime
   * because it must work when apex_display is disabled, so
   * DisplayRegionsDriftTest keeps the two lists in sync.
   *
   * @var list<string>
   */
  public const SINGLE_REGIONS_SERVED = ['highlight', 'hero'];

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_display\Service\Display\RegionVisibilityInterface $regionVisibility
   *   The region visibility service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly RegionVisibilityInterface $regionVisibility,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 45],
    ];
  }

  /**
   * Adds visibility dropdowns for regions.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    $theme = $event->getThemeName();
    if (!$this->themeDetection->isApexBasedTheme($theme)) {
      return;
    }

    $form = $event->getForm();

    // Every select as [setting key, location, region]: containers sit on the
    // accessibility tab, highlight and hero on their region-configuration tab.
    $selects = [
      ['display__top_visibility', ApexFormLocation::TOP_CONTAINER_A11Y, 'top'],
      ['display__bottom_visibility', ApexFormLocation::BOTTOM_CONTAINER_A11Y, 'bottom'],
      ['display__footer_visibility', ApexFormLocation::FOOTER_CONTAINER_A11Y, 'footer'],
      ['display__highlight_visibility', ApexFormLocation::HIGHLIGHT_REGION_CONFIG, 'highlight'],
      ['display__hero_visibility', ApexFormLocation::HERO_REGION_CONFIG, 'hero'],
    ];

    foreach ($selects as [$key, $location, $region]) {
      // Accordions exist only for regions holding a block, so check first.
      if ($location->exists($form)) {
        $location->addField($form, $key, $this->buildSelect($region, $key, $theme));
      }
    }

    // Add display enhancement features to Interface Behavior tab.
    $this->addInterfaceBehaviorFeatures($form, $theme);

    $event->setForm($form);
  }

  /**
   * Builds one region-visibility select, tagged with the module that owns it.
   *
   * `data-module` is what the settings page's own filter reads, so a select
   * that loses it still renders but disappears from the module filter.
   *
   * @param string $region
   *   The region name shown in the select's label.
   * @param string $key
   *   The theme-settings key the select writes.
   * @param string $theme
   *   The theme machine name.
   *
   * @return array<string, mixed>
   *   The select's render array.
   */
  private function buildSelect(string $region, string $key, string $theme): array {
    $field = $this->regionVisibility->buildVisibilitySelect(
      $region,
      $this->visibilitySetting($key, $theme),
    );
    $field['#attributes']['data-module'] = 'apex_display';

    return $field;
  }

  /**
   * Adds display enhancement features to the Interface Behavior tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $theme
   *   The theme machine name.
   *
   * @param-out array<mixed> $form
   */
  private function addInterfaceBehaviorFeatures(array &$form, string $theme): void {
    $location = ApexFormLocation::GLOBAL_INTERFACE_BEHAVIOR;
    if (!$location->exists($form)) {
      return;
    }

    $fileExtDefault = $this->themeSettingsProvider
      ->getSetting('display__file_extensions_on', $theme) ?? 0;
    $clickableDefault = $this->themeSettingsProvider
      ->getSetting('display__clickable_images_on', $theme) ?? 0;

    // File extension classes feature.
    $location->addField($form, 'display__file_extensions_on', [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable file extension icons'),
      '#description' => $this->t('Displays SVG file type icons next to file links. Requires file fields to use the "Generic file" formatter. Supports 70+ file types including documents (PDF, DOCX, ODT), spreadsheets (XLSX, CSV, ODS), presentations (PPTX, KEY), images, video, audio, archives (ZIP, RAR, TAR), and code files. Also adds extension-based CSS classes for custom styling.'),
      '#default_value' => $fileExtDefault,
      '#weight' => 20,
      '#attributes' => ['data-module' => 'apex_display'],
    ]);

    // Clickable images feature.
    $location->addField($form, 'display__clickable_images_on', [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable clickable image detection'),
      '#description' => $this->t('Makes images wrapped in links full-width, with a zoom-in effect on hover, pointer cursor, and a visible focus ring for keyboard navigation. Excludes the site logo, user pictures, comment and author images, images inside rich-text body fields, menus, the toolbar, form fields, and icons.'),
      '#default_value' => $clickableDefault,
      '#weight' => 21,
      '#attributes' => ['data-module' => 'apex_display'],
    ]);
  }

  /**
   * Reads a region-visibility setting for the given theme.
   *
   * @param string $key
   *   The theme-settings key.
   * @param string $theme
   *   The theme machine name.
   *
   * @return int
   *   The stored visibility value, or VISIBLE_ALL when unset.
   */
  private function visibilitySetting(string $key, string $theme): int {
    $value = $this->themeSettingsProvider->getSetting($key, $theme);
    return (int) ($value ?? RegionVisibilityInterface::VISIBLE_ALL);
  }

}
