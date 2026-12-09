<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex\Service\Color\HexColorInterface;
use Drupal\apex_schemes\ColorSchemeInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Resolves the active scheme's region colors from the source each kind owns.
 *
 * Dispatches on the registry's scheme type, as SchemeStylesheets::uriFor()
 * does: predefined colors come from the generator, custom ones from the
 * entity. Signature schemes have none server-side and answer NULL.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ActiveSchemeColorsResolver implements ActiveSchemeColorsResolverInterface {

  /**
   * Constructs an ActiveSchemeColorsResolver.
   *
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiatorInterface $negotiator
   *   Decides which scheme, page mode and ground set the page uses.
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface $registry
   *   Tells the kinds of scheme apart.
   * @param \Drupal\apex_schemes\Service\ColorScheme\PredefinedSchemeColorsInterface $predefinedColors
   *   Resolves a predefined scheme's generated grid.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads a custom scheme entity.
   * @param \Drupal\apex\Service\Color\HexColorInterface $hexColor
   *   Decides which stored custom values are colors.
   */
  public function __construct(
    private readonly ColorSchemeNegotiatorInterface $negotiator,
    private readonly ColorSchemeRegistryInterface $registry,
    private readonly PredefinedSchemeColorsInterface $predefinedColors,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly HexColorInterface $hexColor,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function resolve(?string $themeName = NULL): ActiveSchemeColors {
    $result = $this->negotiator->negotiate($themeName);
    $cacheability = clone $result->cacheability;
    $schemeId = $result->schemeId;
    if ($schemeId === NULL) {
      return new ActiveSchemeColors(NULL, NULL, $cacheability);
    }

    $scheme = $this->registry->getScheme($schemeId);
    $colors = match ($scheme['type'] ?? NULL) {
      'predefined' => $result->mode === NULL || $result->groundSet === NULL
        ? NULL
        : $this->predefinedColors->colorsFor($schemeId, $result->mode, $result->groundSet),
      'custom' => $this->customColors($schemeId, $cacheability),
      default => NULL,
    };

    return new ActiveSchemeColors($schemeId, $colors, $cacheability);
  }

  /**
   * A custom scheme's stored region colors.
   *
   * @param string $schemeId
   *   The id, bare or `custom:`-prefixed.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Receives the entity's cache tags, so an edit to it invalidates.
   *
   * @return array<string, array<string, string>>|null
   *   Region id => [field id => hex or 'transparent'], or NULL without an
   *   entity or any color.
   */
  private function customColors(string $schemeId, CacheableMetadata $cacheability): ?array {
    $bareId = str_starts_with($schemeId, 'custom:')
      ? substr($schemeId, 7)
      : $schemeId;
    $entity = $this->entityTypeManager->getStorage('color_scheme')->load($bareId);
    if (!$entity instanceof ColorSchemeInterface) {
      return NULL;
    }
    $cacheability->addCacheableDependency($entity);

    $colors = [];
    foreach ($entity->getRegions() as $region => $fields) {
      if (!is_string($region) || !is_array($fields)) {
        continue;
      }
      foreach ($fields as $field => $value) {
        if (is_string($field) && ($value === 'transparent' || $this->hexColor->isStoredHex($value))) {
          $colors[$region][$field] = $value;
        }
      }
    }

    return $colors === [] ? NULL : $colors;
  }

}
