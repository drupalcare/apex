<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_responsive_image\Service\Context\RegionContextTrackerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for apex_responsive_image module.
 *
 * OOP hooks, auto-discovered from src/Hook/.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexResponsiveImageHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexResponsiveImageHooks.
   *
   * @param \Drupal\apex_responsive_image\Service\Context\RegionContextTrackerInterface $tracker
   *   The region context tracker service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   */
  public function __construct(
    private readonly RegionContextTrackerInterface $tracker,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly StateInterface $state,
  ) {}

  /**
   * Implements hook_preprocess_page().
   *
   * Records all populated regions for the current page so the
   * tracker state is available for any downstream consumers.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $page = $variables['page'] ?? [];
    $populatedRegions = [];

    foreach ($page as $key => $value) {
      // Skip render array properties (keys starting with #).
      if (is_string($key) && $key !== '' && $key[0] !== '#' && !empty($value)) {
        $populatedRegions[] = $key;
      }
    }

    $this->tracker->setPopulatedRegions($populatedRegions);
  }

  /**
   * Implements hook_preprocess_region().
   *
   * Attaches #apex_region to child render arrays so downstream consumers
   * can resolve region context through the render tree.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   */
  #[Hook('preprocess_region')]
  public function preprocessRegion(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $region = $variables['region'] ?? '';
    if ($region === '') {
      return;
    }

    // Attach region context to render array children so downstream
    // consumers can read it explicitly.
    if (isset($variables['elements']) && is_array($variables['elements'])) {
      foreach ($variables['elements'] as $key => &$child) {
        if (is_string($key) && $key !== '' && $key[0] !== '#' && is_array($child)) {
          $child['#apex_region'] = $region;
        }
      }
      unset($child);
    }
  }

  /**
   * Implements hook_theme().
   *
   * Registers the apex_responsive_image_formatter theme hook used
   * to render images with optional link wrapping.
   *
   * @return array<string, array{variables: array<string, mixed>}>
   *   Theme hook definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'apex_responsive_image_formatter' => [
        'variables' => [
          'image' => NULL,
          'url' => NULL,
        ],
      ],
    ];
  }

  /**
   * Implements hook_page_attachments().
   *
   * Attaches the debug overlay library when the state flag is set.
   *
   * Enable: drush state:set apex_responsive_image.debug 1, then drush cr.
   * Disable: drush state:del apex_responsive_image.debug, then drush cr.
   *
   * The flag carries no cache metadata on purpose: pages cached before a
   * toggle keep the old answer until the rebuild. This follows core's own
   * per-environment dev flags, which invalidate the container on change
   * rather than tagging output (DevelopmentSettingsForm::submitForm()).
   * Pinned by DebugFlagRebuildContractDriftTest.
   *
   * @param array<string, mixed> &$attachments
   *   The page attachments render array.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if ($this->state->get('apex_responsive_image.debug')) {
      $attachments['#attached']['library'][] = 'apex_responsive_image/debug';
    }
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return string
   *   The help page content, or an empty string.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_responsive_image') {
      // One t() call with a placeholder, not concatenated fragments, so
      // translators see the whole sentence.
      return '<p>' . $this->t('Provides layout-aware responsive image sizing for the APEX theme. Calculates accurate %sizes attributes based on actual region slot widths instead of viewport breakpoints. Configure modes under Media → APEX Responsive Image Modes.', [
        '%sizes' => 'sizes',
      ]) . '</p>';
    }
    return '';
  }

}
